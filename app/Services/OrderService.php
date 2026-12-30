<?php

namespace App\Services;

use App\Models\Addon;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Support\OrderCosts;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class OrderService
{
    public function __construct(private Pricing $pricing, private RentalService $rentals, private PaymentAllocator $allocator) {}

    public function save(array $data, ?Order $existing = null): Order
    {
        $initialPayment = $data['initial_payment'] ?? (! empty($data['dp_received']) ? 'DP' : 'none');
        if (! in_array($initialPayment, ['none', 'DP', 'Pelunasan'], true)) {
            throw ValidationException::withMessages(['initial_payment' => 'Pilih belum ada pembayaran, DP, atau pelunasan.']);
        }
        $productSource = $data['product_source'] ?? (! empty($data['product_id']) || ($data['type'] ?? $existing?->type) !== 'lainnya' ? 'catalog' : 'custom');
        if (! in_array($productSource, ['catalog', 'custom'], true)) {
            throw ValidationException::withMessages(['product_source' => 'Pilih produk katalog atau barang custom.']);
        }
        if ($productSource === 'custom') {
            unset($data['product_id']);
        }
        unset($data['product_source']);
        $data['event_date'] ??= null;

        return DB::transaction(function () use ($data, $existing, $productSource, $initialPayment): Order {
            $fingerprintData = Arr::except($data, ['request_token']);
            if (empty($fingerprintData['additional_items'])) {
                unset($fingerprintData['additional_items']);
            }
            $fingerprint = hash('sha256', json_encode($fingerprintData, JSON_THROW_ON_ERROR));
            if (! $existing && ($saved = Order::where('request_token', $data['request_token'])->first())) {
                if (! $saved->request_fingerprint || ! hash_equals($saved->request_fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['request_token' => 'Draft ini sudah digunakan untuk order lain. Isian Anda tetap tersimpan; periksa lalu simpan ulang untuk membuat order baru.']);
                }

                return $saved;
            }
            $order = $existing ? Order::lockForUpdate()->findOrFail($existing->id) : new Order;
            $order->load(['addons', 'payments' => function (HasMany $payments): void {
                $payments->lockForUpdate();
            }, 'rentalBookings.item']);
            if ($existing && (int) ($data['version'] ?? 0) !== $order->version) {
                throw ValidationException::withMessages(['version' => 'Order telah diubah. Muat ulang halaman untuk melihat data terbaru.']);
            }
            $type = $order->exists ? $order->type : $data['type'];
            $product = ! empty($data['product_id']) ? Product::findOrFail($data['product_id']) : null;
            if (($productSource === 'catalog' && ! $product) || ($product && ($product->type !== $type || (! $product->active && $product->id !== $order->product_id)))) {
                throw ValidationException::withMessages(['product_id' => 'Pilih produk yang sesuai dengan jenis order.']);
            }
            if ($productSource === 'custom' && trim((string) ($data['product_name'] ?? '')) === '') {
                throw ValidationException::withMessages(['product_name' => 'Isi nama barang custom.']);
            }
            $addonLines = [];
            foreach ($data['addons'] ?? [] as $line) {
                if (empty($line['id'])) {
                    continue;
                }
                $old = $order->addons->firstWhere('addon_id', (int) $line['id']);
                $master = Addon::findOrFail($line['id']);
                if (! $old && ! $master->active) {
                    throw ValidationException::withMessages(['addons' => 'Add-on yang dipilih sudah tidak aktif.']);
                }
                $addonLines[] = ['addon_id' => $master->id, 'name' => $old?->name ?? $master->name, 'quantity' => (int) $line['quantity'], 'unit_price' => $old?->unit_price ?? $master->unit_price, 'unit_cost' => $old?->unit_cost ?? $master->unit_cost];
            }
            $fields = Arr::only($data, ['customer_name', 'phone', 'order_date', 'event_date', 'quantity', 'unit_price', 'unit_cost', 'express_name', 'express_percent', 'total_override', 'dp_target', 'supplier_express_cost', 'supplier_addon_cost', 'supplier_shipping_cost', 'estimated_arrival_date', 'mitra_due_date', 'bank_key', 'notes']);
            $fields['type'] = $type;
            if ($type === 'undangan_produksi') {
                if (array_key_exists('design_owner', $data)) {
                    if ($order->acc_workflow !== null && blank($data['design_owner'])) {
                        throw ValidationException::withMessages(['design_owner' => 'Isi nama penanggung jawab desain.']);
                    }
                    $fields['design_owner'] = $data['design_owner'];
                }
                if (! $existing && filled($fields['design_owner'] ?? null)) {
                    $fields['acc_workflow'] = [];
                }
            }
            if (array_key_exists('cost_lines', $data)) {
                $fields['cost_lines'] = OrderCosts::normalize($data['cost_lines']);
            }

            $fields['product_id'] = $product?->id;
            $fields['product_name'] = $product && $product->id === $order->product_id ? $order->product_name : ($product?->name ?? $data['product_name']);
            $sameProduct = $order->exists && $product && $product->id === $order->product_id;
            $availablePackage = $sameProduct ? ($order->package_pricing ?? $product->package_pricing) : $product?->package_pricing;
            $usePackage = array_key_exists('use_package_pricing', $data) ? (bool) $data['use_package_pricing'] : ($sameProduct ? $order->package_pricing !== null : $availablePackage !== null);
            $fields['package_pricing'] = $this->packagePricing($availablePackage, $usePackage, (int) $data['unit_price'], 'use_package_pricing', $data['package_quote'] ?? null);
            if ($order->approved_design_path && $order->grand_total > 0 && $order->balance <= 0
                && ($order->product_id !== $fields['product_id'] || $order->product_name !== $fields['product_name'] || $order->quantity !== (int) $fields['quantity'])) {
                throw ValidationException::withMessages(['quantity' => 'Produk dan jumlah terkunci setelah desain disetujui dan tagihan lunas.']);
            }
            $fields['additional_items'] = array_key_exists('additional_items', $data) ? $this->additionalItems($order, $data['additional_items'] ?? [], $type) : ($order->additional_items ?? []);
            $fields['express_percent'] = (float) ($data['express_percent'] ?? 0);
            $fields['total_override'] = $data['total_override'] ?? null;
            $fields['unit_cost'] = (int) ($data['unit_cost'] ?? 0);
            $fields['dp_target'] = (int) ($data['dp_target'] ?? 0);
            foreach (['supplier_express_cost', 'supplier_addon_cost', 'supplier_shipping_cost'] as $costField) {
                $fields[$costField] = $type === 'undangan_reseller' ? (int) ($data[$costField] ?? 0) : 0;
            }
            if (empty($fields['order_date'])) {
                unset($fields['order_date']);
            }
            if (! $order->exists) {
                $orderDate = Carbon::parse($fields['order_date'] ?? today()->toDateString());
                $fields['order_date'] = $orderDate->toDateString();
                $fields['request_token'] = $data['request_token'];
                $fields['request_fingerprint'] = $fingerprint;
                $prefix = config('contoh.types.'.$type.'.prefix');
                $fields['number'] = $this->uniqueNumber('number', $prefix.'-'.$orderDate->format('ym'), fn (int $sequence): string => $prefix.'-'.$orderDate->format('ym').'-'.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT));
                $fields['invoice_number'] = $this->formatInvoiceNumber($orderDate);
                $fields['current_stage'] = 'Order Masuk';
                $fields['stage_updated_at'] = now();
            }
            $order->fill($fields);
            $review = $order->design_review;
            if ($existing && ($review['status'] ?? null) === 'pending') {
                // Tautan ACC yang sudah dibagikan harus menampilkan detail order terbaru.
                $order->design_review = array_replace($review, [
                    'product' => $order->product_name,
                    'quantity' => $order->quantity,
                    'event_date' => $order->event_date?->toDateString(),
                ]);
            }
            $order->save();
            if (! $existing) {
                foreach ($data['rentals'] ?? [] as $line) {
                    if (! empty($line['id'])) {
                        $this->rentals->book(['rental_item_id' => $line['id'], 'quantity' => $line['quantity'], 'event_date' => $data['event_date'], 'customer_name' => $data['customer_name']], $order);
                    }
                }
            } else {
                foreach ($order->rentalBookings as $booking) {
                    if (! $booking->returned_at) {
                        $item = $booking->item()->lockForUpdate()->first();
                        $this->rentals->assertAvailable($item, $booking->quantity, $booking->id);
                    }
                    $booking->update(['event_date' => $data['event_date'], 'customer_name' => $data['customer_name']]);
                }
            }
            $rentalTotal = (int) $order->rentalBookings()->get()->sum(fn ($booking): int => $booking->quantity * $booking->unit_price);
            if ($existing) {
                $this->updatePaymentAmounts($order, $data['payment_updates'] ?? []);
            }
            $totals = $this->pricing->calculate($order->quantity, $order->unit_price, $addonLines, $fields['express_percent'], $rentalTotal, $fields['total_override'], $order->additional_items ?? [], $order->package_pricing, $order->refunded_total);
            if ($order->paid_total < 0) {
                throw ValidationException::withMessages(['payment_updates' => 'Refund tidak boleh melebihi pembayaran yang diterima.']);
            }
            if ($totals['grand_total'] < 0) {
                throw ValidationException::withMessages(['total_override' => 'Nilai tagihan sebelum refund tidak boleh kurang dari total refund.']);
            }
            if ($totals['normal_total'] > 1000000000000 || $totals['grand_total'] > 1000000000000) {
                throw ValidationException::withMessages(['total_override' => 'Total tidak boleh melebihi Rp1 triliun atau kurang dari pembayaran yang sudah tercatat.']);
            }
            if ($totals['grand_total'] < $order->paid_total) {
                throw ValidationException::withMessages([empty($data['payment_updates']) ? 'total_override' : 'payment_updates' => 'Total pembayaran tidak boleh melebihi total tagihan.']);
            }
            $totals['dp_target'] = isset($data['dp_target']) ? (int) $data['dp_target'] : (int) round($totals['grand_total'] / 2);
            if ($order->refunded_total > 0) {
                $totals['dp_target'] = min($totals['dp_target'], $totals['grand_total']);
            }
            if ($totals['dp_target'] > $totals['grand_total']) {
                throw ValidationException::withMessages(['dp_target' => 'Target DP tidak boleh melebihi total tagihan.']);
            }
            $order->fill($totals);
            if ($existing) {
                $order->version++;
            }
            $order->save();
            $order->addons()->delete();
            $order->addons()->createMany($addonLines);
            if (! $existing && $initialPayment !== 'none') {
                $amount = $initialPayment === 'Pelunasan' ? $order->grand_total : $order->dp_target;
                if ($amount <= 0) {
                    throw ValidationException::withMessages([$initialPayment === 'DP' ? 'dp_target' : 'initial_payment' => 'Nominal pembayaran yang diterima harus lebih dari nol.']);
                }
                $this->pay([$order->id], ['request_token' => $order->request_token, 'amount' => $amount, 'type' => $initialPayment, 'payment_date' => $data['payment_date'], 'notes' => $data['payment_notes'] ?? null]);
            }

            return $order->fresh(['addons', 'payments', 'rentalBookings.item']);
        }, 3);
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return list<array{id: string, product_id: int|null, product_name: string, type: string, quantity: int, unit_price: int, unit_cost: int, package_pricing: array{quantity: int, price: int}|null, product_source?: string, fee_scope?: string}>
     */
    private function additionalItems(Order $order, array $lines, string $type): array
    {
        $previous = collect($order->additional_items ?? [])->keyBy('id');
        $products = Product::whereIn('id', collect($lines)->pluck('product_id')->filter()->all())->get()->keyBy('id');
        $items = [];
        foreach ($lines as $index => $line) {
            $isFee = $line['product_source'] === 'fee';
            $old = $previous->get($line['id'] ?? '');
            if (! empty($line['id']) && ! $old) {
                throw ValidationException::withMessages(['additional_items.'.$index.'.id' => 'Barang tambahan tidak ditemukan pada order ini. Muat ulang halaman.']);
            }
            $legacyCustomerFee = $old && ($old['product_source'] ?? '') === 'fee' && ($old['fee_scope'] ?? 'customer') === 'customer';
            $feeScope = $line['fee_scope'] ?? ($legacyCustomerFee ? 'customer' : 'internal');
            if ($isFee && $feeScope === 'customer' && ! $legacyCustomerFee) {
                throw ValidationException::withMessages(['additional_items.'.$index.'.fee_scope' => 'Fee baru merupakan biaya internal yang mengurangi laba, bukan tambahan tagihan pelanggan.']);
            }
            $productId = $line['product_source'] === 'catalog' ? (int) $line['product_id'] : null;
            $product = $productId ? $products->get($productId) : null;
            $sameProduct = $productId && $old && $old['product_id'] === $productId;
            if ($productId && ! $sameProduct && (! $product || ! $product->active)) {
                throw ValidationException::withMessages(['additional_items.'.$index.'.product_id' => 'Pilih produk katalog yang masih aktif.']);
            }
            $name = $productId ? ($sameProduct ? $old['product_name'] : $product->name) : trim((string) ($line['product_name'] ?? ''));
            if ($name === '') {
                throw ValidationException::withMessages(['additional_items.'.$index.'.product_name' => 'Isi nama barang tambahan.']);
            }
            $availablePackage = $sameProduct ? ($old['package_pricing'] ?? $product?->package_pricing) : $product?->package_pricing;
            $usePackage = array_key_exists('use_package_pricing', $line) ? (bool) $line['use_package_pricing'] : ($sameProduct ? ! empty($old['package_pricing']) : $availablePackage !== null);
            $package = $isFee ? null : $this->packagePricing($availablePackage, $usePackage, (int) $line['unit_price'], 'additional_items.'.$index.'.use_package_pricing', $line['package_quote'] ?? null);
            $items[] = ['id' => $old['id'] ?? (string) Str::uuid(), 'product_id' => $productId, 'product_name' => $name, 'type' => $productId ? ($sameProduct ? $old['type'] : $product->type) : $type, 'quantity' => $isFee ? 1 : (int) $line['quantity'], 'unit_price' => (int) $line['unit_price'], 'unit_cost' => $isFee ? 0 : (int) ($line['unit_cost'] ?? 0), 'package_pricing' => $package] + ($isFee ? ['product_source' => 'fee', 'fee_scope' => $feeScope] : []);
        }

        return $items;
    }

    /**
     * @param  array{quantity: int, price: int}|null  $available
     * @return array{quantity: int, price: int}|null
     */
    private function packagePricing(?array $available, bool $enabled, int $unitPrice, string $field, ?string $quote = null): ?array
    {
        if (! $enabled) {
            return null;
        }
        if (! $available || ($available['quantity'] ?? 0) < 2 || ($available['price'] ?? 0) < 1 || $available['price'] > $available['quantity'] * $unitPrice) {
            throw ValidationException::withMessages([$field => 'Harga paket tidak tersedia atau melebihi harga satuan. Nonaktifkan paket atau periksa harga produk.']);
        }
        if ($quote !== null && $quote !== $available['quantity'].':'.$available['price']) {
            throw ValidationException::withMessages([$field => 'Harga paket telah berubah. Muat ulang halaman dan periksa total terbaru sebelum menyimpan.']);
        }

        return ['quantity' => (int) $available['quantity'], 'price' => (int) $available['price']];
    }

    /** @param array<int, array{id: int|string, amount: int|string, original_amount: int|string}> $updates */
    private function updatePaymentAmounts(Order $order, array $updates): void
    {
        $payments = $order->payments->keyBy('id');
        foreach ($updates as $index => $update) {
            $payment = $payments->get((int) $update['id']);
            if (! $payment || $payment->amount !== (int) $update['original_amount']) {
                throw ValidationException::withMessages(['payment_updates.'.$index.'.amount' => 'Catatan pembayaran telah berubah atau dihapus. Muat ulang halaman untuk melihat nominal terbaru sebelum mengoreksi.']);
            }
            $payment->update(['amount' => (int) $update['amount']]);
        }
    }

    public function pay(array $ids, array $data): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        $fingerprint = hash('sha256', json_encode([
            'orders' => $ids,
            'amount' => (int) $data['amount'],
            'type' => $data['type'],
            'payment_date' => $data['payment_date'],
            'notes' => $data['notes'] ?? null,
        ], JSON_THROW_ON_ERROR));

        DB::transaction(function () use ($ids, $data, $fingerprint): void {
            $created = DB::table('payment_requests')->insertOrIgnore([
                'request_token' => $data['request_token'], 'fingerprint' => $fingerprint, 'created_at' => now(),
            ]);
            $request = DB::table('payment_requests')->where('request_token', $data['request_token'])->lockForUpdate()->first();
            if (! $request || ! hash_equals($request->fingerprint, $fingerprint)) {
                throw ValidationException::withMessages(['request_token' => 'Token pembayaran sudah dipakai untuk rincian berbeda. Muat ulang invoice sebelum mencatat pembayaran baru.']);
            }
            if (! $created) {
                return;
            }

            $previous = Payment::where('request_token', $data['request_token'])->lockForUpdate()->get();
            if ($previous->isNotEmpty()) {
                $this->assertLegacyPaymentMatches($previous, $ids, $data);

                return;
            }
            $orders = Order::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->load(['payments' => function (HasMany $payments): void {
                $payments->lockForUpdate();
            }]);
            if ($orders->count() !== count(array_unique($ids))) {
                throw ValidationException::withMessages(['orders' => 'Ada order yang tidak ditemukan.']);
            }
            if ($orders->pluck('customer_event_key')->unique()->count() > 1) {
                throw ValidationException::withMessages(['orders' => 'Pembayaran gabungan harus untuk pelanggan dan tanggal acara yang sama.']);
            }
            try {
                $allocations = $this->allocator->allocate((int) $data['amount'], $orders->mapWithKeys(fn (Order $order): array => [$order->id => $data['type'] === 'Refund' ? $order->paid_total : $order->balance])->all());
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['amount' => $data['type'] === 'Refund' ? 'Refund harus lebih dari nol dan tidak boleh melebihi pembayaran bersih yang tersedia.' : $exception->getMessage()]);
            }
            foreach ($allocations as $id => $amount) {
                if ($amount > 0) {
                    Payment::create(Arr::only($data, ['request_token', 'type', 'payment_date', 'notes', 'proof_path']) + ['order_id' => $id, 'amount' => $amount]);
                    if ($data['type'] === 'Refund') {
                        $order = $orders->firstWhere('id', $id);
                        $order->grand_total -= $amount;
                        $order->dp_target = min($order->dp_target, $order->grand_total);
                        $order->version++;
                        $order->save();
                    }
                }
            }
        }, 3);
    }

    /** @param Collection<int, Payment> $payments */
    private function assertLegacyPaymentMatches(Collection $payments, array $ids, array $data): void
    {
        $storedIds = $payments->pluck('order_id')->map(fn (mixed $id): int => (int) $id)->sort()->values()->all();
        $matches = $storedIds === $ids && (int) $payments->sum('amount') === (int) $data['amount']
            && $payments->every(fn (Payment $payment): bool => $payment->type === $data['type']
                && $payment->payment_date->toDateString() === $data['payment_date']
                && $payment->notes === ($data['notes'] ?? null));
        if (! $matches) {
            throw ValidationException::withMessages(['request_token' => 'Token pembayaran lama tidak cocok dengan rincian ini. Muat ulang invoice sebelum mencatat pembayaran baru.']);
        }
    }

    private function formatInvoiceNumber(Carbon $date): string
    {
        return $this->uniqueNumber('invoice_number', 'INV_'.$date->format('Y_m'), fn (int $sequence): string => 'INV_'.$date->format('y_m_d').'_contoh_'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT));
    }

    /**
     * Take the next sequence for a month, skipping numbers already used by orders entered for that month.
     *
     * @param  callable(int): string  $format
     */
    private function uniqueNumber(string $column, string $scope, callable $format): string
    {
        do {
            $number = $format($this->nextNumber($scope));
        } while (Order::where($column, $number)->exists());

        return $number;
    }

    private function nextNumber(string $scope): int
    {
        DB::table('number_sequences')->insertOrIgnore(['scope' => $scope, 'value' => 0]);
        $row = DB::table('number_sequences')->where('scope', $scope)->lockForUpdate()->first();
        $value = $row->value + 1;
        DB::table('number_sequences')->where('scope', $scope)->update(['value' => $value]);

        return $value;
    }
}
