<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrderRequest;
use App\Models\Addon;
use App\Models\Order;
use App\Models\Product;
use App\Models\RentalItem;
use App\Services\BankAccounts;
use App\Services\OrderService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate(['q' => 'nullable|string|max:150', 'type' => ['nullable', Rule::in(array_keys(config('contoh.types')))], 'stage' => 'nullable|string|max:80', 'month' => 'nullable|date_format:Y-m', 'completed' => 'nullable|boolean']);
        $orders = Order::with('payments')->latest('order_date')->latest('id')
            ->when(! $request->boolean('completed'), fn ($query) => $query->active())
            ->when($filters['q'] ?? null, fn ($query, $q) => $query->where(fn ($search) => $search->whereLike('customer_name', '%'.$q.'%')->orWhereLike('number', '%'.$q.'%')->orWhereLike('phone', '%'.$q.'%')->orWhereLike('invoice_number', '%'.$q.'%')))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->when($filters['stage'] ?? null, fn ($query, $stage) => $query->where('current_stage', $stage))
            ->when($filters['month'] ?? null, fn ($query, $month) => $query->whereBetween('event_date', [$month.'-01', Carbon::parse($month.'-01')->endOfMonth()->toDateString()]))
            ->paginate(20)->withQueryString();

        return view('orders.index', compact('orders', 'filters'));
    }

    public function create(Request $request): View
    {
        $prefill = $request->validate(['customer_name' => 'nullable|string|max:150', 'phone' => 'nullable|string|max:40', 'event_date' => 'nullable|date_format:Y-m-d', 'type' => ['nullable', Rule::in(array_keys(config('contoh.types')))]]);

        return $this->form(new Order, $prefill);
    }

    public function conflicts(Request $request): JsonResponse
    {
        $data = $request->validate(['product_id' => 'required|integer|exists:products,id', 'event_date' => 'required|date_format:Y-m-d', 'except' => 'nullable|integer']);
        $date = Carbon::parse($data['event_date']);
        $orders = Order::active()->where('type', 'hantaran')->where('product_id', $data['product_id'])
            ->whereBetween('event_date', [$date->copy()->subDays(11)->toDateString(), $date->copy()->addDays(11)->toDateString()])
            ->when($data['except'] ?? null, fn ($query, $id) => $query->whereKeyNot($id))->get(['id', 'number', 'customer_name']);

        return response()->json(['orders' => $orders]);
    }

    public function store(StoreOrderRequest $request, OrderService $service): RedirectResponse
    {
        $order = $service->save($request->validated());

        return to_route('orders.show', $order)->with('success', 'Order '.$order->number.' berhasil disimpan.')->with('clear_order_draft', true);
    }

    public function show(Order $order): View
    {
        $order->load(['addons', 'payments', 'rentalBookings.item']);
        $related = Order::with('payments')->where('customer_name', $order->customer_name)
            ->when($order->event_date, fn ($query) => $query->whereDate('event_date', $order->event_date), fn ($query) => $query->whereNull('event_date'))
            ->orderBy('id')->get();

        $reviewLink = $order->design_review ? $order->designReviewUrl() : null;

        return view('orders.show', compact('order', 'related', 'reviewLink'));
    }

    public function edit(Order $order): View
    {
        return $this->form($order->load(['addons', 'payments', 'rentalBookings.item']));
    }

    public function update(StoreOrderRequest $request, Order $order, OrderService $service): RedirectResponse
    {
        $service->save($request->validated(), $order);

        return to_route('orders.show', $order)->with('success', 'Perubahan order berhasil disimpan.');
    }

    public function stage(Request $request, Order $order): RedirectResponse|JsonResponse
    {
        $data = $request->validate([
            'stage' => ['required', Rule::in(config('contoh.types.'.$order->type.'.stages'))],
            'version' => ['required', 'integer'],
            'acc_duration_hours' => ['nullable', 'integer', 'between:1,8760'],
        ]);
        $current = DB::transaction(function () use ($order, $data): Order {
            $current = Order::lockForUpdate()->findOrFail($order->id);
            if ($current->version !== (int) $data['version']) {
                throw ValidationException::withMessages(['version' => 'Order telah diubah. Muat ulang halaman.']);
            }
            if ($current->current_stage === $data['stage']) {
                return $current;
            }

            $changes = ['current_stage' => $data['stage'], 'stage_updated_at' => now(), 'version' => $current->version + 1];
            if ($current->type === 'undangan_produksi') {
                $target = $data['stage'];
                $workflow = $current->acc_workflow;
                $waiting = $workflow !== null
                    ? ! $current->hasCurrentDesignApproval()
                    : $current->current_stage === 'ACC' && ($current->design_review['status'] ?? null) === 'pending';

                if ($waiting && in_array($target, ['QC', 'Produksi dan Finishing', 'QC Kedua', 'Pelunasan dan Pengiriman', 'Selesai'], true)) {
                    throw ValidationException::withMessages(['stage' => 'Tunggu persetujuan desain pelanggan sebelum melanjutkan.']);
                }

                if ($target === 'ACC' && ($workflow !== null || isset($data['acc_duration_hours']))) {
                    if (! isset($data['acc_duration_hours'])) {
                        throw ValidationException::withMessages(['acc_duration_hours' => 'Isi durasi persetujuan desain sebelum pindah ke ACC.']);
                    }
                    $started = now()->setMicrosecond(0);
                    $changes['acc_workflow'] = array_replace($workflow ?? [], [
                        'cycle' => (string) Str::uuid(),
                        'started_at' => $started->toIso8601String(),
                        'deadline_at' => $started->copy()->addHours((int) $data['acc_duration_hours'])->toIso8601String(),
                    ]);
                }
            }
            if ($current->type === 'undangan_produksi' && $data['stage'] === 'Design') {
                $changes['design_activity_at'] = now();
            }

            $current->update($changes);

            return $current;
        }, 3);

        return $request->expectsJson()
            ? response()->json(['ok' => true, 'version' => $current->version, 'acc_timing' => $current->acc_timing])
            : back()->with('success', 'Tahap pekerjaan diperbarui.');
    }

    public function destroy(Order $order): RedirectResponse
    {
        $attachments = DB::transaction(function () use ($order): array {
            $current = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($current->payments()->lockForUpdate()->first(['id'])) {
                throw ValidationException::withMessages(['order' => 'Order yang memiliki pembayaran atau refund tidak dapat dihapus. Gunakan koreksi pembayaran atau refund agar riwayat keuangan tetap tercatat.']);
            }
            $current->rentalBookings()->update(['notes' => 'Order '.$current->number.' telah dihapus; peminjaman tetap tercatat.']);
            $attachments = array_filter([
                $current->invoice_attachment_path,
                $current->design_review['path'] ?? null,
                ...$current->design_review['previews'] ?? [],
                $current->approved_design_path,
                $current->acc_workflow['approval']['signature_path'] ?? null,
            ]);
            $current->delete();

            return $attachments;
        }, 3);
        Storage::disk('local')->delete($attachments);

        return to_route('orders.index')->with('success', 'Order dihapus. Peminjaman yang belum kembali tetap dapat dilihat di Sewa Tempat.');
    }

    private function form(Order $order, array $prefill = []): View
    {
        $selectedProductIds = collect($order->additional_items ?? [])->pluck('product_id')->push($order->product_id)->filter()->unique()->all();
        $products = Product::with('tiers')->where(fn ($query) => $query->where('active', true)->orWhereIn('id', $selectedProductIds))->orderBy('name')->get();
        $addons = Addon::where(fn ($query) => $query->where('active', true)->when($order->exists, fn ($q) => $q->orWhereIn('id', $order->addons->pluck('addon_id'))))->orderBy('name')->get();
        $rentalItems = RentalItem::where('active', true)->orderBy('name')->get();
        $banks = app(BankAccounts::class)->options($order->bank_key);

        return view('orders.form', compact('order', 'prefill', 'products', 'addons', 'rentalItems', 'banks'));
    }
}
