<?php

namespace App\Models;

use App\Casts\CalendarDate;
use App\Services\Deadline;
use App\Services\Pricing;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\URL;

class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    protected $fillable = ['request_token', 'request_fingerprint', 'number', 'invoice_number', 'order_date', 'customer_name', 'phone', 'type', 'product_id', 'product_name', 'additional_items', 'package_pricing', 'event_date', 'quantity', 'unit_price', 'unit_cost', 'express_name', 'express_percent', 'base_total', 'addon_total', 'express_total', 'rental_total', 'normal_total', 'grand_total', 'total_override', 'dp_target', 'supplier_express_cost', 'supplier_addon_cost', 'supplier_shipping_cost', 'current_stage', 'stage_updated_at', 'estimated_arrival_date', 'mitra_due_date', 'bank_key', 'notes', 'version', 'invoice_attachment_path', 'design_owner', 'design_activity_at', 'production_vendor', 'design_review', 'approved_design_path', 'cost_lines', 'acc_workflow'];

    protected $hidden = ['acc_workflow'];

    protected function casts(): array
    {
        return ['acc_workflow' => 'array', 'cost_lines' => 'array', 'design_review' => 'array', 'design_activity_at' => 'datetime', 'package_pricing' => 'array', 'additional_items' => 'array', 'order_date' => CalendarDate::class, 'event_date' => CalendarDate::class, 'estimated_arrival_date' => CalendarDate::class, 'mitra_due_date' => CalendarDate::class, 'stage_updated_at' => 'datetime', 'express_percent' => 'float', 'quantity' => 'integer', 'unit_price' => 'integer', 'unit_cost' => 'integer', 'grand_total' => 'integer', 'dp_target' => 'integer', 'version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (Order $order): void {
            $order->order_date ??= today();
        });
    }

    public function addons(): HasMany
    {
        return $this->hasMany(OrderAddon::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderByDesc('payment_date')->orderByDesc('id');
    }

    public function rentalBookings(): HasMany
    {
        return $this->hasMany(RentalBooking::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNotIn('current_stage', config('contoh.completed_stages'));
    }

    public function getDisplayInvoiceNumberAttribute(): string
    {
        $number = (string) $this->invoice_number;

        if (preg_match('/^INV_(\d{4})_([A-Z]+)_(\d{2})_\d{4}_CONTOH_(\d{4,})$/D', $number, $parts)) {
            $months = ['JANUARI', 'FEBRUARI', 'MARET', 'APRIL', 'MEI', 'JUNI', 'JULI', 'AGUSTUS', 'SEPTEMBER', 'OKTOBER', 'NOVEMBER', 'DESEMBER'];
            $month = array_search($parts[2], $months, true);
            if ($month !== false) {
                return sprintf('INV_%s_%02d_%s_contoh_%s', substr($parts[1], -2), $month + 1, $parts[3], $parts[4]);
            }
        }

        if (preg_match('/^(\d{1,2})_(\d{1,2})_(\d{2})_(\d{4,})$/D', $number, $parts)) {
            return sprintf('INV_%s_%02d_%02d_contoh_%s', $parts[3], $parts[2], $parts[1], $parts[4]);
        }

        return $number;
    }

    public function getPaidTotalAttribute(): int
    {
        return $this->relationLoaded('payments') ? (int) $this->payments->sum('signed_amount') : Payment::netTotal($this->payments());
    }

    public function getRefundedTotalAttribute(): int
    {
        return (int) ($this->relationLoaded('payments') ? $this->payments->where('type', 'Refund')->sum('amount') : $this->payments()->where('type', 'Refund')->sum('amount'));
    }

    public function getBalanceAttribute(): int
    {
        return $this->grand_total - $this->paid_total;
    }

    public function getFeeTotalAttribute(): int
    {
        return array_sum(array_map(fn (array $line): int => ($line['product_source'] ?? '') === 'fee' ? $line['unit_price'] : 0, $this->additional_items ?? []));
    }

    public function getInternalFeeTotalAttribute(): int
    {
        return array_sum(array_map(fn (array $line): int => ($line['product_source'] ?? '') === 'fee' && ($line['fee_scope'] ?? 'customer') === 'internal' ? $line['unit_price'] : 0, $this->additional_items ?? []));
    }

    public function getProductSubtotalAttribute(): int
    {
        return Pricing::productTotal($this->quantity, $this->unit_price, $this->package_pricing);
    }

    public function getTypeLabelAttribute(): string
    {
        return config('contoh.types.'.$this->type.'.label', $this->type);
    }

    public function getCustomerEventKeyAttribute(): string
    {
        return json_encode([$this->customer_name, $this->event_date?->toDateString()], JSON_THROW_ON_ERROR);
    }

    public function getIsCompleteAttribute(): bool
    {
        return in_array($this->current_stage, config('contoh.completed_stages'), true);
    }

    public function getStageDurationAttribute(): string
    {
        $minutes = (int) max(0, ($this->stage_updated_at ?? $this->created_at)->diffInMinutes(now(), false));

        return match (true) {
            $minutes >= 1440 => intdiv($minutes, 1440).' hari '.intdiv($minutes % 1440, 60).' jam',
            $minutes >= 60 => intdiv($minutes, 60).' jam '.($minutes % 60).' menit',
            default => $minutes.' menit',
        };
    }

    public function designReviewUrl(string $route = 'design.review'): string
    {
        $review = $this->design_review;

        $parameters = ['order' => $this, 'revision' => $review['token']];

        return isset($review['cycle'])
            ? URL::signedRoute($route, $parameters)
            : URL::temporarySignedRoute($route, Carbon::parse($review['deadline'])->endOfDay(), $parameters);
    }

    public function getAccTimingAttribute(): ?array
    {
        if ($this->current_stage !== 'ACC' || ! isset($this->acc_workflow['deadline_at'])) {
            return null;
        }

        $start = Carbon::parse($this->acc_workflow['started_at']);
        $deadline = Carbon::parse($this->acc_workflow['deadline_at']);
        $now = now();
        $remaining = (int) $now->diffInSeconds($deadline, false);
        $elapsed = (int) max(0, $start->diffInSeconds($now, false));

        return [
            'started_at' => $start->toIso8601String(),
            'deadline_at' => $deadline->toIso8601String(),
            'elapsed_seconds' => $elapsed,
            'remaining_seconds' => max(0, $remaining),
            'expired' => $now->gte($deadline),
            'color' => match (true) {
                $remaining <= 6 * 3600 => 'red',
                $elapsed > 12 * 3600 => 'yellow',
                default => 'green',
            },
        ];
    }

    public function hasCurrentDesignApproval(): bool
    {
        $review = $this->design_review;

        return isset($this->acc_workflow['cycle'], $review['cycle'], $this->acc_workflow['approval']['signature_path'])
            && $this->acc_workflow['cycle'] === $review['cycle']
            && $review['status'] === 'approved'
            && $this->approved_design_path
            && $this->approved_design_path === $review['path']
            && $review['product'] === $this->product_name
            && $review['quantity'] === $this->quantity
            && $review['event_date'] === $this->event_date?->toDateString();
    }

    public function getDesignStaleAttribute(): bool
    {
        return $this->type === 'undangan_produksi' && $this->current_stage === 'Design'
            && ($this->design_activity_at ?? $this->stage_updated_at ?? $this->created_at)->lte(now()->subHours(24));
    }

    public function getHasDownPaymentAttribute(): bool
    {
        return $this->payments->contains('type', 'DP');
    }

    public function getHppAttribute(): int
    {
        return array_sum($this->hpp_breakdown);
    }

    public function getHppIsPendingAttribute(): bool
    {
        foreach ($this->cost_lines ?? [] as $line) {
            if (! isset($line['actual'])) {
                return true;
            }
        }

        return $this->cost_lines === [];
    }

    /**
     * HPP carried by each payment, in proportion to how much of the bill it settles.
     *
     * Shares are cumulative, so a fully paid order recognises exactly its HPP and a refund takes its portion back.
     *
     * @return array<int, int> HPP keyed by payment id
     */
    public function hppShares(): array
    {
        $billed = $this->grand_total + $this->refunded_total;
        $hpp = $this->hpp;
        $paid = 0;
        $recognised = 0;
        $shares = [];
        foreach ($this->payments->sortBy([['payment_date', 'asc'], ['id', 'asc']]) as $payment) {
            $paid += $payment->signed_amount;
            $target = $billed > 0
                ? BigDecimal::of($hpp)->multipliedBy(max(0, min($paid, $billed)))->dividedBy($billed, 0, RoundingMode::HalfUp)->toInt()
                : 0;
            $shares[$payment->id] = $target - $recognised;
            $recognised = $target;
        }

        return $shares;
    }

    /** @return array<string, int> */
    public function getHppBreakdownAttribute(): array
    {
        if ($this->cost_lines !== null) {
            return ['vendor' => array_sum(array_column($this->cost_lines, 'actual'))];
        }

        return [
            'product' => $this->unit_cost * $this->quantity,
            'additional' => array_sum(array_map(fn (array $line): int => ($line['product_source'] ?? '') === 'fee' ? 0 : $line['quantity'] * $line['unit_cost'], $this->additional_items ?? [])),
            'addons' => (int) $this->addons->sum(fn (OrderAddon $addon): int => $addon->quantity * $addon->unit_cost),
            'supplier' => $this->supplier_express_cost + $this->supplier_addon_cost + $this->supplier_shipping_cost,
            'fee' => $this->internal_fee_total,
        ];
    }

    public function getPaymentStatusAttribute(): string
    {
        if ($this->grand_total === 0 && $this->refunded_total > 0 && $this->paid_total === 0) {
            return 'Refund penuh';
        }

        return $this->balance <= 0 ? 'Lunas' : ($this->paid_total > 0 ? 'Sebagian' : 'Belum dibayar');
    }

    public function getDeadlineAttribute(): ?array
    {
        return app(Deadline::class)->forOrder($this);
    }
}
