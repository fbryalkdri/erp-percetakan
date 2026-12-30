<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Services\ScheduleService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ScheduleController extends Controller
{
    public function calendar(Request $request, ScheduleService $service): View
    {
        $request->validate(['month' => 'nullable|date_format:Y-m', 'day' => 'nullable|date_format:Y-m-d']);
        $month = Carbon::parse(($request->input('month') ?: now()->format('Y-m')).'-01');
        $gridStart = $month->copy()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $month->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
        $events = $service->events($gridStart, $gridEnd);
        $selected = $request->filled('day') ? Carbon::parse($request->day) : ($month->isSameMonth(today()) ? today() : $month->copy());
        $upcoming = $service->events(today(), today()->addDays(7));

        return view('schedule.calendar', compact('month', 'gridStart', 'gridEnd', 'events', 'selected', 'upcoming'));
    }

    public function appointments(Request $request, ScheduleService $service): View
    {
        $request->validate(['edit' => 'nullable|integer|exists:appointments,id']);
        $appointments = Appointment::whereDate('appointment_date', '>=', today())->orderBy('appointment_date')->orderBy('appointment_time')->paginate(25)->withQueryString();
        $editing = $request->filled('edit') ? Appointment::findOrFail($request->edit) : null;
        $report = $service->dailyReport();

        return view('schedule.appointments', compact('appointments', 'editing', 'report'));
    }

    public function saveAppointment(Request $request, ?Appointment $appointment = null): RedirectResponse
    {
        $data = $request->validate(['title' => 'required|string|max:180', 'appointment_date' => 'required|date_format:Y-m-d', 'appointment_time' => 'nullable|date_format:H:i', 'customer_name' => 'nullable|string|max:150', 'notes' => 'nullable|string|max:2000']);
        $record = $appointment ?? new Appointment;
        DB::transaction(fn () => $record->fill($data)->save());

        return to_route('appointments.index')->with('success', 'Janji temu disimpan.');
    }

    public function deleteAppointment(Appointment $appointment): RedirectResponse
    {
        DB::transaction(fn () => $appointment->delete());

        return to_route('appointments.index')->with('success', 'Janji temu dihapus.');
    }
}
