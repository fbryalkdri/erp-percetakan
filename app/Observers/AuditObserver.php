<?php

namespace App\Observers;

use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

class AuditObserver
{
    private const array FIELDS = [
        'Order' => ['number', 'invoice_number', 'type', 'product_id', 'quantity', 'unit_price', 'unit_cost', 'package_pricing', 'base_total', 'addon_total', 'express_total', 'rental_total', 'normal_total', 'grand_total', 'total_override', 'dp_target', 'current_stage', 'version', 'event_date', 'design_owner', 'design_activity_at', 'production_vendor', 'cost_lines'],
        'Payment' => ['order_id', 'amount', 'type', 'payment_date'],
        'Expense' => ['order_id', 'category', 'amount', 'expense_date'],
        'RentalBooking' => ['rental_item_id', 'order_id', 'quantity', 'unit_price', 'event_date', 'returned_at'],
        'RentalItem' => ['name', 'category', 'total_quantity', 'unit_price', 'active'],
        'Product' => ['name', 'type', 'active', 'package_pricing'],
        'ProductPriceTier' => ['product_id', 'min_quantity', 'max_quantity', 'unit_price', 'unit_cost'],
        'Addon' => ['name', 'unit_price', 'unit_cost', 'active'],
        'Appointment' => ['appointment_date', 'appointment_time'],
        'User' => ['role'],
        'BankAccount' => ['key', 'name', 'active'],
    ];

    public function __construct(private AuditLogger $audit) {}

    public function created(Model $model): void
    {
        $this->audit->record($this->action($model, 'created'), $model, ['after' => $this->values($model)]);
    }

    public function updated(Model $model): void
    {
        $fields = array_values(array_diff(array_keys($model->getChanges()), ['updated_at', 'remember_token', 'request_token', 'request_fingerprint']));
        if ($fields === []) {
            return;
        }
        $after = Arr::only($this->values($model), $fields);
        $this->audit->record($this->action($model, 'updated'), $model, [
            'fields' => $fields,
            'before' => Arr::only($model->getRawOriginal(), array_keys($after)),
            'after' => $after,
        ]);
    }

    public function deleted(Model $model): void
    {
        $this->audit->record($this->action($model, 'deleted'), $model, ['before' => $this->values($model)]);
    }

    /** @return array<string, mixed> */
    private function values(Model $model): array
    {
        return Arr::only($model->getAttributes(), self::FIELDS[class_basename($model)] ?? []);
    }

    private function action(Model $model, string $event): string
    {
        return Str::snake(class_basename($model)).'.'.$event;
    }
}
