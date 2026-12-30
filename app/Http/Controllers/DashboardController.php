<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Expense;
use App\Models\Order;
use App\Models\Payment;
use App\Services\ScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function updates(): JsonResponse
    {
        return response()->json(['revision' => (string) (DB::table('audit_logs')->max('id') ?? 0)]);
    }

    public function index(Request $request, ScheduleService $service): View
    {
        $request->validate(['type' => ['nullable', Rule::in(array_keys(config('contoh.types')))]]);
        $type = $request->input('type', 'undangan_produksi');
        $activeOrders = Order::with(['payments', 'rentalBookings'])->active()->orderBy('event_date')->get();
        $counts = $activeOrders->countBy('type');
        $boardOrders = $activeOrders->where('type', $type);
        $monthStart = now()->startOfMonth();
        $monthEnd = $monthStart->copy()->addMonth();
        $stats = [
            'active' => $activeOrders->count(),
            'receivables' => $activeOrders->sum(fn (Order $order): int => max(0, $order->balance)),
            'income' => Payment::netTotal(Payment::where('payment_date', '>=', $monthStart->toDateString())->where('payment_date', '<', $monthEnd->toDateString())),
            'expenses' => Expense::where('expense_date', '>=', $monthStart->toDateString())->where('expense_date', '<', $monthEnd->toDateString())->sum('amount'),
        ];
        $upcoming = $service->events(today(), today()->addDays(7))->take(5);
        $appointments = Appointment::whereBetween('appointment_date', [today()->toDateString(), today()->addDay()->toDateString()])->orderBy('appointment_date')->orderBy('appointment_time')->limit(5)->get();

        return view('dashboard', compact('type', 'counts', 'boardOrders', 'stats', 'upcoming', 'appointments'));
    }
}
