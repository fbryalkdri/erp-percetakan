<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Order;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller
{
    public function index(Request $request): View
    {
        $request->validate(['month' => 'nullable|date_format:Y-m', 'tab' => ['nullable', Rule::in(['income', 'expenses', 'hpp'])]]);
        $month = Carbon::parse(($request->input('month') ?: now()->format('Y-m')).'-01');
        $end = $month->copy()->addMonth();
        $paymentsQuery = Payment::with('order')->where('payment_date', '>=', $month->toDateString())->where('payment_date', '<', $end->toDateString());
        $expensesQuery = Expense::where('expense_date', '>=', $month->toDateString())->where('expense_date', '<', $end->toDateString());
        $income = Payment::netTotal($paymentsQuery);
        $refundTotal = (int) (clone $paymentsQuery)->where('type', 'Refund')->sum('amount');
        $expenseTotal = (int) (clone $expensesQuery)->sum('amount');
        $hppRows = $this->hppRows($month, $end);
        $hpp = (int) $hppRows->sum('hpp');
        $gross = $income - $hpp;
        $net = $gross - $expenseTotal;
        $payments = $paymentsQuery->orderByDesc('payment_date')->orderByDesc('id')->paginate(20, ['*'], 'income_page')->withQueryString();
        $expenses = $expensesQuery->orderByDesc('expense_date')->orderByDesc('id')->paginate(20, ['*'], 'expense_page')->withQueryString();

        return view('finance.index', compact('month', 'income', 'refundTotal', 'expenseTotal', 'hpp', 'hppRows', 'gross', 'net', 'payments', 'expenses'));
    }

    /**
     * Payments received in the month, each with the share of its order's HPP it carries.
     *
     * @return Collection<int, array{payment: Payment, order: Order, hpp: int}>
     */
    private function hppRows(Carbon $month, Carbon $end): Collection
    {
        $inMonth = fn ($payments) => $payments->where('payment_date', '>=', $month->toDateString())->where('payment_date', '<', $end->toDateString());

        return Order::with(['addons', 'payments'])->whereHas('payments', $inMonth)->get()
            ->flatMap(function (Order $order) use ($month, $end): array {
                $shares = $order->hppShares();

                return $order->payments
                    ->filter(fn (Payment $payment): bool => $payment->payment_date->gte($month) && $payment->payment_date->lt($end))
                    ->map(fn (Payment $payment): array => ['payment' => $payment, 'order' => $order, 'hpp' => $shares[$payment->id] ?? 0])
                    ->all();
            })
            ->sortBy([fn (array $a, array $b): int => $b['payment']->payment_date <=> $a['payment']->payment_date, fn (array $a, array $b): int => $b['payment']->id <=> $a['payment']->id])
            ->values();
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['category' => ['required', Rule::in(config('contoh.expense_categories'))], 'description' => 'required|string|max:255', 'amount' => 'required|integer|min:1|max:1000000000000', 'expense_date' => 'required|date_format:Y-m-d', 'proof' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:8192']);
        $path = $request->file('proof')?->store('expenses', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['proof' => 'Bukti pengeluaran gagal disimpan. Coba lagi.']);
        }
        try {
            DB::transaction(fn () => Expense::create($data + ['proof_path' => $path]));
        } catch (\Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }

        return to_route('finance.index', ['month' => substr($data['expense_date'], 0, 7), 'tab' => 'expenses'])->with('success', 'Pengeluaran dicatat.');
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $path = $expense->proof_path;
        DB::transaction(fn () => $expense->delete());
        if ($path) {
            Storage::disk('local')->delete($path);
        }

        return back()->with('success', 'Pengeluaran dihapus.');
    }

    public function proof(Expense $expense): StreamedResponse
    {
        abort_unless($expense->proof_path && Storage::disk('local')->exists($expense->proof_path), 404);

        return Storage::disk('local')->download($expense->proof_path);
    }

    public function uploadProof(Request $request, Expense $expense): RedirectResponse
    {
        $request->validate(['proof' => 'required|file|mimes:jpg,jpeg,png,pdf|max:8192']);
        $path = $request->file('proof')->store('expenses', 'local');
        if ($path === false) {
            throw ValidationException::withMessages(['proof' => 'Bukti pengeluaran gagal disimpan. Coba lagi.']);
        }
        $previous = $expense->proof_path;
        try {
            $expense->update(['proof_path' => $path]);
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($path);
            throw $error;
        }
        if ($previous) {
            Storage::disk('local')->delete($previous);
        }

        return back()->with('success', 'Bukti pengeluaran disimpan.');
    }
}
