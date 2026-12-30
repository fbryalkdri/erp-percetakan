<?php

namespace App\Services;

use App\Models\Order;

class Deadline
{
    public function forOrder(Order $order): ?array
    {
        $hasOutstandingRental = $order->rentalBookings->contains(fn ($booking): bool => ! $booking->returned_at);
        if ($order->is_complete && ($order->type !== 'hantaran' || ! $hasOutstandingRental)) {
            return null;
        }
        $date = $order->event_date?->copy();
        $label = 'Tanggal acara';
        $stage = $order->current_stage;
        if ($order->type === 'undangan_reseller' && ! in_array($stage, ['Tiba', 'Pelunasan', 'Selesai'], true)) {
            $date?->subDays(14);
            $label = 'Target tiba H-14';
            if ($order->mitra_due_date && ! in_array($stage, ['Kirim Kota Contoh', 'Tiba', 'Pelunasan', 'Selesai'], true) && (! $date || $order->mitra_due_date->lt($date))) {
                $date = $order->mitra_due_date->copy();
                $label = 'Selesai Mitra';
            }
        }
        if (! $date) {
            return null;
        }
        if ($order->type === 'hantaran') {
            if (in_array($stage, ['Order Masuk', 'DP / Booking', 'Barang Masuk H-7'], true)) {
                $date->subDays(7);
                $label = 'Barang masuk H-7';
            } elseif ($hasOutstandingRental) {
                $date->addDays(4);
                $label = 'Box kembali H+4';
            }
        }
        if ($order->type === 'pokok_telur' && in_array($stage, ['Order Masuk', 'DP'], true)) {
            $date->subDays(7);
            $label = 'Mulai produksi H-7';
        }
        $days = (int) today()->diffInDays($date, false);
        $level = match (true) {
            $days < 0 => 'late',
            $days <= config('contoh.deadlines.danger_days') => 'danger',
            $days <= config('contoh.deadlines.warning_days') => 'warning',
            default => 'normal',
        };
        $caption = $days < 0 ? 'Terlambat '.abs($days).' hari' : ($days === 0 ? 'Jatuh tempo hari ini' : $days.' hari lagi');

        return ['label' => $label, 'date' => $date, 'level' => $level, 'caption' => $caption];
    }
}
