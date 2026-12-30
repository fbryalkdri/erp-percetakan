<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Order;
use App\Support\Format;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class ScheduleService
{
    public function events(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $start = $from->copy()->subDays(4)->toDateString();
        $end = $to->copy()->addDays(14)->toDateString();
        $orders = Order::with('rentalBookings')->where(function ($query) use ($start, $end, $from, $to): void {
            $query->whereBetween('event_date', [$start, $end])->orWhereBetween('estimated_arrival_date', [$from->toDateString(), $to->toDateString()])->orWhereBetween('mitra_due_date', [$from->toDateString(), $to->toDateString()]);
        })->get();
        $events = collect();
        foreach ($orders as $order) {
            $add = function (CarbonInterface|string|null $date, string $label, string $kind = 'deadline') use ($events, $order, $from, $to): void {
                if ($date) {
                    $day = Carbon::parse($date)->toDateString();
                    if ($day >= $from->toDateString() && $day <= $to->toDateString()) {
                        $events->push(['date' => $day, 'label' => $label, 'customer' => $order->customer_name, 'order_id' => $order->id, 'number' => $order->number, 'kind' => $kind]);
                    }
                }
            };
            if (! $order->is_complete) {
                $add($order->event_date, "Acara \u{00B7} ".$order->customer_name, 'event');
                if ($order->type === 'undangan_reseller') {
                    $add($order->event_date?->copy()->subDays(14), 'Target tiba reseller');
                    $add($order->estimated_arrival_date, 'Estimasi tiba Kota Contoh');
                    $add($order->mitra_due_date, 'Selesai Mitra');
                }
                if ($order->type === 'hantaran') {
                    $add($order->event_date?->copy()->subDays(7), 'Barang hantaran masuk');
                }
                if ($order->type === 'pokok_telur') {
                    $add($order->event_date?->copy()->subDays(7), 'Mulai produksi pokok telur');
                }
            }
            if ($order->type === 'hantaran' && ($order->rentalBookings->contains(fn ($booking): bool => ! $booking->returned_at) || ($order->rentalBookings->isEmpty() && ! $order->is_complete))) {
                $add($order->event_date?->copy()->addDays(4), 'Box hantaran kembali', 'rental');
            }
        }
        foreach (Appointment::whereBetween('appointment_date', [$from->toDateString(), $to->toDateString()])->get() as $appointment) {
            $events->push(['date' => $appointment->appointment_date->toDateString(), 'label' => $appointment->title, 'customer' => $appointment->customer_name, 'order_id' => null, 'number' => null, 'kind' => 'appointment']);
        }

        return $events->sortBy('date')->values();
    }

    public function dailyReport(): string
    {
        $today = today();
        $lines = ['LAPORAN HARIAN CONTOH', Format::date($today, 'l, d F Y'), ''];
        foreach (['Hari ini' => $today, 'Besok' => $today->copy()->addDay()] as $label => $date) {
            $lines[] = "JANJI TEMU \u{2014} ".mb_strtoupper($label);
            $appointments = Appointment::whereDate('appointment_date', $date)->orderBy('appointment_time')->get();
            if ($appointments->isEmpty()) {
                $lines[] = 'Tidak ada janji temu.';
            }
            foreach ($appointments as $appointment) {
                $lines[] = "\u{2022} ".($appointment->appointment_time ? substr($appointment->appointment_time, 0, 5)." \u{00B7} " : '').$appointment->title.($appointment->customer_name ? " \u{2014} ".$appointment->customer_name : '');
            }
            $lines[] = '';
        }
        $orders = Order::active()->whereNotIn('current_stage', ['Pelunasan', 'Pelunasan dan Pengiriman'])->orderBy('event_date')->get();
        foreach (['UNDANGAN DIPROSES' => $orders->whereIn('type', ['undangan_produksi', 'undangan_reseller', 'undangan_digital']), 'HANTARAN 7 HARI KE DEPAN' => $orders->where('type', 'hantaran')->filter(fn ($order): bool => $order->event_date?->betweenIncluded($today, $today->copy()->addDays(7)) ?? false), 'POKOK TELUR 14 HARI KE DEPAN' => $orders->where('type', 'pokok_telur')->filter(fn ($order): bool => $order->event_date?->betweenIncluded($today, $today->copy()->addDays(14)) ?? false)] as $label => $group) {
            $lines[] = $label;
            if ($group->isEmpty()) {
                $lines[] = 'Tidak ada order.';
            }
            foreach ($group as $order) {
                $lines[] = "\u{2022} ".$order->number." \u{00B7} ".$order->customer_name." \u{00B7} ".Format::eventDate($order->event_date)." \u{00B7} ".$order->current_stage;
            }
            $lines[] = '';
        }

        return implode("\n", $lines);
    }
}
