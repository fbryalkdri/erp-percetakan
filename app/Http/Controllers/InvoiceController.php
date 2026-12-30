<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Services\BankAccounts;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceController extends Controller
{
    public function show(Request $request, Order $order): View
    {
        return $this->render($request, collect([$order->load(['addons', 'payments', 'rentalBookings.item'])]));
    }

    public function combined(Request $request): View
    {
        $data = $request->validate(['orders' => 'required|array|min:1|max:50', 'orders.*' => 'required|integer|distinct|exists:orders,id']);
        $orders = Order::with(['addons', 'payments', 'rentalBookings.item'])->whereIn('id', $data['orders'])->orderBy('id')->get();
        $this->assertSameCustomer($orders);

        return $this->render($request, $orders, true);
    }

    public function payment(Request $request, OrderService $service, ?Order $order = null): RedirectResponse
    {
        $data = $request->validate(['request_token' => 'required|uuid', 'amount' => 'required|integer|min:1|max:1000000000000', 'type' => ['required', Rule::in(['DP', 'Cicilan', 'Pelunasan', 'Refund'])], 'payment_date' => 'required|date_format:Y-m-d', 'notes' => 'nullable|string|max:1000', 'orders' => [$order ? 'nullable' : 'required', 'array', 'min:1', 'max:50'], 'orders.*' => 'integer|distinct|exists:orders,id', 'proof' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:8192']);
        $path = $request->file('proof')?->store('payments', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['proof' => 'Bukti pembayaran gagal disimpan. Coba lagi.']);
        }
        try {
            $service->pay($order ? [$order->id] : $data['orders'], $data + ['proof_path' => $path]);
        } finally {
            if ($path && ! Payment::where('proof_path', $path)->exists()) {
                Storage::disk('local')->delete($path);
            }
        }

        return back()->with('success', $data['type'] === 'Refund' ? 'Refund berhasil dicatat. Tagihan dan pembayaran bersih diperbarui.' : 'Pembayaran berhasil dicatat.');
    }

    public function updatePayment(Request $request, Order $order, Payment $payment): RedirectResponse
    {
        abort_unless($payment->order_id === $order->id, 404);
        $errorBag = 'payment_'.$payment->id;
        $data = $request->validateWithBag($errorBag, [
            'payment_update' => ['required', 'array:amount,payment_date,original_amount,original_payment_date'],
            'payment_update.amount' => ['required', 'integer', 'min:1', 'max:1000000000000'],
            'payment_update.payment_date' => ['required', 'date_format:Y-m-d'],
            'payment_update.original_amount' => ['required', 'integer', 'min:0', 'max:1000000000000'],
            'payment_update.original_payment_date' => ['required', 'date_format:Y-m-d'],
        ])['payment_update'];

        DB::transaction(function () use ($order, $payment, $data, $errorBag): void {
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $lockedPayment = $lockedOrder->payments()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($lockedPayment->amount !== (int) $data['original_amount'] || $lockedPayment->payment_date->toDateString() !== $data['original_payment_date']) {
                throw ValidationException::withMessages(['payment_update' => 'Catatan pembayaran telah berubah. Muat ulang halaman untuk melihat tanggal dan nominal terbaru sebelum mengoreksi.'])->errorBag($errorBag);
            }
            $isRefund = $lockedPayment->type === 'Refund';
            $newPaidTotal = $lockedOrder->paid_total - $lockedPayment->signed_amount + ($isRefund ? -1 : 1) * (int) $data['amount'];
            $newGrandTotal = $lockedOrder->grand_total - ($isRefund ? (int) $data['amount'] - $lockedPayment->amount : 0);
            if ($newPaidTotal < 0 || $newGrandTotal < 0) {
                throw ValidationException::withMessages(['payment_update.amount' => 'Refund tidak boleh melebihi pembayaran yang diterima.'])->errorBag($errorBag);
            }
            if ($newPaidTotal > $newGrandTotal) {
                throw ValidationException::withMessages(['payment_update.amount' => 'Total pembayaran tidak boleh melebihi total tagihan.'])->errorBag($errorBag);
            }
            $lockedPayment->fill(['amount' => (int) $data['amount'], 'payment_date' => $data['payment_date']]);
            if ($lockedPayment->isDirty()) {
                $lockedPayment->save();
                $lockedOrder->grand_total = $newGrandTotal;
                $lockedOrder->dp_target = min($lockedOrder->dp_target, $newGrandTotal);
                $lockedOrder->version++;
                $lockedOrder->save();
            }
        }, 3);

        return to_route('orders.show', $order)->with('success', 'Tanggal dan nominal pembayaran berhasil diperbarui.');
    }

    public function deletePayment(Payment $payment): RedirectResponse
    {
        $path = $payment->proof_path;
        DB::transaction(function () use ($payment): void {
            $order = $payment->order()->lockForUpdate()->firstOrFail();
            $current = $order->payments()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $newPaidTotal = $order->paid_total - $current->signed_amount;
            $newGrandTotal = $order->grand_total + ($current->type === 'Refund' ? $current->amount : 0);
            if ($newPaidTotal < 0 || $newPaidTotal > $newGrandTotal) {
                throw ValidationException::withMessages(['amount' => 'Catatan tidak dapat dihapus karena pembayaran dan refund akan tidak sesuai. Koreksi refund terlebih dahulu.']);
            }
            $current->delete();
            if ($current->type === 'Refund') {
                $order->grand_total = $newGrandTotal;
                $order->version++;
                $order->save();
            }
        }, 3);
        if ($path && ! Payment::where('proof_path', $path)->exists()) {
            Storage::disk('local')->delete($path);
        }

        return back()->with('success', 'Catatan pembayaran dihapus. Tagihan dan saldo diperbarui.');
    }

    public function paymentProof(Payment $payment): StreamedResponse
    {
        abort_unless($payment->proof_path && Storage::disk('local')->exists($payment->proof_path), 404);

        return Storage::disk('local')->download($payment->proof_path);
    }

    public function uploadPaymentProof(Request $request, Payment $payment): RedirectResponse
    {
        $request->validate(['proof' => 'required|file|mimes:jpg,jpeg,png,pdf|max:8192']);
        $path = $request->file('proof')->store('payments', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['proof' => 'Bukti pembayaran gagal disimpan. Coba lagi.']);
        }
        try {
            $previous = DB::transaction(function () use ($payment, $path): array {
                $payments = Payment::where('request_token', $payment->request_token)->lockForUpdate()->get();
                abort_if($payments->isEmpty(), 404);
                $previous = $payments->pluck('proof_path')->filter()->unique()->all();
                Payment::whereIn('id', $payments->modelKeys())->update(['proof_path' => $path]);

                return $previous;
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }
        foreach ($previous as $oldPath) {
            if (! Payment::where('proof_path', $oldPath)->exists()) {
                Storage::disk('local')->delete($oldPath);
            }
        }

        return back()->with('success', 'Bukti pembayaran disimpan.');
    }

    public function uploadInvoiceAttachment(Request $request, Order $order): RedirectResponse
    {
        $request->validate(['attachment' => 'required|file|mimes:jpg,jpeg,png,pdf|max:8192']);
        $path = $request->file('attachment')->store('invoices', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['attachment' => 'Lampiran invoice gagal disimpan. Coba lagi.']);
        }
        $previous = $order->invoice_attachment_path;
        try {
            $order->update(['invoice_attachment_path' => $path]);
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }
        if ($previous) {
            Storage::disk('local')->delete($previous);
        }

        return back()->with('success', 'Lampiran invoice disimpan.');
    }

    public function invoiceAttachment(Order $order): StreamedResponse
    {
        abort_unless($order->invoice_attachment_path && Storage::disk('local')->exists($order->invoice_attachment_path), 404);

        return Storage::disk('local')->download($order->invoice_attachment_path);
    }

    private function render(Request $request, Collection $orders, bool $combined = false): View
    {
        $banks = app(BankAccounts::class)->options($orders->first()->bank_key);
        $request->validate(['bank' => ['nullable', Rule::in(array_keys($banks))], 'dp_mode' => ['nullable', Rule::in(['combined', 'per_order'])]]);
        $bankKey = $request->query->has('bank') ? $request->input('bank') : $orders->first()->bank_key;
        $bank = $bankKey ? ($banks[$bankKey] ?? null) : null;
        $total = $orders->sum('grand_total');
        $paid = $orders->sum('paid_total');
        $dp = $orders->sum('dp_target');
        $payments = $orders->flatMap->payments;
        $invoiceSummary = [
            'subtotal' => (int) $orders->sum('normal_total'),
            'discount' => (int) $orders->sum(fn (Order $order): int => max(0, $order->normal_total - $order->grand_total - $order->refunded_total)),
            'surcharge' => (int) $orders->sum(fn (Order $order): int => max(0, $order->grand_total + $order->refunded_total - $order->normal_total)),
            'dp_paid' => (int) $payments->where('type', 'DP')->sum('amount'),
            'other_paid' => (int) $payments->whereNotIn('type', ['DP', 'Refund'])->sum('amount'),
            'refunded' => (int) $payments->where('type', 'Refund')->sum('amount'),
        ];

        return view('invoices.show', compact('orders', 'combined', 'total', 'paid', 'dp', 'bank', 'bankKey', 'banks', 'invoiceSummary'));
    }

    private function assertSameCustomer(Collection $orders): void
    {
        if ($orders->pluck('customer_event_key')->unique()->count() !== 1) {
            throw ValidationException::withMessages(['orders' => 'Invoice gabungan hanya untuk pelanggan dan tanggal acara yang sama.']);
        }
    }
}
