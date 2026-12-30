<?php

namespace App\Services;

use Brick\Math\BigInteger;

class Pricing
{
    /** @return array<string, int> */
    public function calculate(int $quantity, int $unitPrice, array $addons, float $expressPercent, int $rentalTotal = 0, ?int $override = null, array $additionalItems = [], ?array $packagePricing = null, int $refundTotal = 0): array
    {
        $base = self::productTotal($quantity, $unitPrice, $packagePricing);
        $feeTotal = 0;
        foreach ($additionalItems as $line) {
            if (($line['product_source'] ?? '') === 'fee') {
                if (($line['fee_scope'] ?? 'customer') === 'customer') {
                    $feeTotal += $line['unit_price'];
                }
            } else {
                $base += self::productTotal($line['quantity'], $line['unit_price'], $line['package_pricing'] ?? null);
            }
        }
        $addonTotal = array_sum(array_map(fn (array $line): int => $line['quantity'] * $line['unit_price'], $addons));
        $basisPoints = (int) round($expressPercent * 100, 0, PHP_ROUND_HALF_UP);
        $express = BigInteger::of($base + $addonTotal)->multipliedBy($basisPoints)->plus(5000)->quotient(10000)->toInt();
        $normal = $base + $addonTotal + $express + $rentalTotal + $feeTotal;

        return ['base_total' => $base, 'addon_total' => $addonTotal, 'express_total' => $express, 'rental_total' => $rentalTotal, 'normal_total' => $normal, 'grand_total' => ($override ?? $normal) - $refundTotal];
    }

    /** @param array{quantity: int, price: int}|null $packagePricing */
    public static function productTotal(int $quantity, int $unitPrice, ?array $packagePricing = null): int
    {
        if (! $packagePricing) {
            return $quantity * $unitPrice;
        }

        return intdiv($quantity, $packagePricing['quantity']) * $packagePricing['price'] + ($quantity % $packagePricing['quantity']) * $unitPrice;
    }
}
