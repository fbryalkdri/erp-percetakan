<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

class OrderCosts
{
    public static function rules(): array
    {
        return [
            'cost_lines.*' => ['required', 'array:description,vendor,estimate,actual,usage_quantity,usage_unit,actual_unit_cost'],
            'cost_lines.*.description' => ['required', 'string', 'max:150'],
            'cost_lines.*.vendor' => ['required', 'string', 'max:150'],
            'cost_lines.*.estimate' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'cost_lines.*.actual' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'cost_lines.*.usage_quantity' => ['nullable', 'required_with:cost_lines.*.usage_unit,cost_lines.*.actual_unit_cost', 'numeric', 'decimal:0,3', 'between:0.001,1000000'],
            'cost_lines.*.usage_unit' => ['nullable', 'required_with:cost_lines.*.usage_quantity', 'string', 'max:30'],
            'cost_lines.*.actual_unit_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
        ];
    }

    public static function normalize(array $lines): array
    {
        return array_map(static function (array $line): array {
            $cost = [
                'description' => $line['description'],
                'vendor' => $line['vendor'],
                'estimate' => (int) ($line['estimate'] ?? 0),
                'actual' => isset($line['actual']) ? (int) $line['actual'] : null,
            ];

            if (isset($line['usage_quantity'])) {
                $quantity = BigDecimal::of((string) $line['usage_quantity']);
                $unitCost = isset($line['actual_unit_cost']) ? (int) $line['actual_unit_cost'] : null;
                $cost['usage_quantity'] = (string) $quantity;
                $cost['usage_unit'] = $line['usage_unit'];
                $cost['actual_unit_cost'] = $unitCost;
                $cost['actual'] = $unitCost === null ? null : $quantity->multipliedBy($unitCost)->toScale(0, RoundingMode::HalfUp)->toInt();
            }

            return $cost;
        }, array_values($lines));
    }
}
