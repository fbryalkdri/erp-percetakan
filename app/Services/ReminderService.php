<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Order;
use App\Models\RentalBooking;
use App\Models\User;
use App\Support\Format;
use Carbon\CarbonInterface;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Ramsey\Uuid\Uuid;

class ReminderService
{
    public const TYPE = 'operational_reminder';

    /**
     * @return array{items: array<int, array<string, mixed>>, unread_count: int}
     */
    public function feed(User $user): array
    {
        $now = now();
        $rows = $this->reminders()->map(function (array $reminder) use ($user, $now): array {
            $id = Uuid::uuid5(Uuid::NAMESPACE_URL, 'contoh:'.$user->getMorphClass().':'.$user->id.':'.$now->toDateString().':'.$reminder['key']);
            unset($reminder['key']);

            return [
                'id' => $id->toString(),
                'type' => self::TYPE,
                'notifiable_type' => $user->getMorphClass(),
                'notifiable_id' => $user->getKey(),
                'data' => json_encode($reminder, JSON_THROW_ON_ERROR),
                'read_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        })->all();

        if ($rows !== []) {
            DatabaseNotification::upsert($rows, ['id'], ['data', 'updated_at']);
        }

        $query = $user->notifications()->where('type', self::TYPE);
        (clone $query)->whereNotIn('id', array_column($rows, 'id'))->delete();
        $notifications = $query->get()->sortBy('data.date')->values();

        return [
            'items' => $notifications->map(fn (DatabaseNotification $notification): array => $notification->data + [
                'id' => $notification->id,
                'read' => $notification->read_at !== null,
                'read_url' => route('notifications.read', $notification->id),
            ])->all(),
            'unread_count' => $notifications->whereNull('read_at')->count(),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function reminders(): Collection
    {
        $reminders = collect();
        $windowEnd = today()->addDays((int) config('contoh.deadlines.warning_days'));
        $orders = Order::with('rentalBookings')->active()->where(function ($query) use ($windowEnd): void {
            $query->where('event_date', '<=', $windowEnd->copy()->addDays(14)->toDateString())
                ->orWhere('mitra_due_date', '<=', $windowEnd->toDateString());
        })->get();

        foreach ($orders as $order) {
            $deadline = $order->deadline;
            if (! $deadline || $deadline['level'] === 'normal' || $deadline['label'] === 'Box kembali H+4') {
                continue;
            }
            $reminders->push([
                'key' => 'order:'.$order->id.':'.$deadline['label'].':'.$deadline['date']->toDateString(),
                'category' => 'Order',
                'title' => $deadline['label'],
                'body' => $order->customer_name." \u{00B7} ".$order->number,
                'date' => $deadline['date']->toDateTimeString(),
                'date_label' => Format::date($deadline['date']),
                'level' => $deadline['level'],
                'caption' => $deadline['caption'],
                'url' => route('orders.show', $order),
            ]);
        }

        $designs = Order::where('type', 'undangan_produksi')->where('current_stage', 'Design')
            ->whereRaw('COALESCE(design_activity_at, stage_updated_at, created_at) <= ?', [now()->subHours(24)])->get();

        foreach ($designs as $order) {
            $since = $order->design_activity_at ?? $order->stage_updated_at ?? $order->created_at;
            $threshold = $since->copy()->addHours(24);
            $reminders->push([
                'key' => 'design:'.$order->id.':'.$since->timestamp,
                'category' => 'Design',
                'title' => 'Design belum diperbarui',
                'body' => $order->customer_name.' · '.$order->number,
                'date' => $threshold->toDateTimeString(),
                'date_label' => Format::date($threshold),
                'level' => 'warning',
                'caption' => 'Tidak ada pembaruan design selama 24 jam',
                'url' => route('orders.show', $order),
            ]);
        }

        $bookings = RentalBooking::with(['item', 'order'])->whereNull('returned_at')
            ->where('event_date', '<=', $windowEnd->toDateString())->get();
        foreach ($bookings as $booking) {
            $hantaran = $booking->item->category === 'hantaran' || $booking->order?->type === 'hantaran';
            $date = $booking->event_date->copy();
            if ($hantaran) {
                $date->addDays(4);
            }
            if ($date->gt($windowEnd) || (! $hantaran && ! $date->lt(today()))) {
                continue;
            }
            $reminders->push([
                'key' => 'rental:'.$booking->id.':'.$date->toDateString(),
                'category' => 'Pengembalian sewa',
                'title' => $hantaran ? 'Box kembali H+4' : 'Periksa pengembalian sewa',
                'body' => $booking->customer_name." \u{00B7} ".$booking->quantity.' unit '.$booking->item->name,
                'date' => $date->toDateTimeString(),
                'date_label' => Format::date($date),
                'level' => $hantaran ? $this->level($date) : 'warning',
                'caption' => $hantaran ? $this->caption($date) : 'Acara '.Format::date($date)." \u{00B7} Belum kembali",
                'url' => route('rentals.index'),
            ]);
        }

        $appointments = Appointment::whereBetween('appointment_date', [today()->toDateString(), today()->addDay()->toDateString()])->get();
        foreach ($appointments as $appointment) {
            $date = $appointment->appointment_date->copy();
            if ($appointment->appointment_time) {
                $date->setTimeFromTimeString($appointment->appointment_time);
                if ($date->lt(now())) {
                    continue;
                }
            }
            $reminders->push([
                'key' => 'appointment:'.$appointment->id.':'.$date->toDateTimeString(),
                'category' => 'Janji temu',
                'title' => $appointment->title,
                'body' => $appointment->customer_name ?: 'Janji temu Contoh',
                'date' => $date->toDateTimeString(),
                'date_label' => Format::date($date),
                'level' => $date->isToday() ? 'danger' : 'warning',
                'caption' => ($date->isToday() ? 'Hari ini' : 'Besok').($appointment->appointment_time ? " \u{00B7} ".$date->format('H:i').' WIB' : " \u{00B7} Jam belum diisi"),
                'url' => route('appointments.index', ['edit' => $appointment->id]),
            ]);
        }

        return $reminders;
    }

    private function level(CarbonInterface $date): string
    {
        $days = (int) today()->diffInDays($date, false);

        return $days < 0 ? 'late' : ($days <= config('contoh.deadlines.danger_days') ? 'danger' : 'warning');
    }

    private function caption(CarbonInterface $date): string
    {
        $days = (int) today()->diffInDays($date, false);

        return $days < 0 ? 'Terlambat '.abs($days).' hari' : ($days === 0 ? 'Jatuh tempo hari ini' : $days.' hari lagi');
    }
}
