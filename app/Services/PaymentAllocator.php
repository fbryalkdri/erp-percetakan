<?php

namespace App\Services;

use Brick\Math\BigInteger;
use InvalidArgumentException;

class PaymentAllocator
{
    /** @param array<int, int> $balances
     * @return array<int, int>
     */
    public function allocate(int $amount, array $balances): array
    {
        $balances = array_filter($balances, fn (int $balance): bool => $balance > 0);
        $total = array_sum($balances);
        if ($amount <= 0 || $amount > $total) {
            throw new InvalidArgumentException('Nominal harus positif dan tidak melebihi sisa tagihan.');
        }
        ksort($balances);
        $allocations = [];
        $remainders = [];
        foreach ($balances as $id => $balance) {
            [$quotient, $remainder] = BigInteger::of($amount)->multipliedBy($balance)->quotientAndRemainder($total);
            $allocations[$id] = $quotient->toInt();
            $remainders[$id] = $remainder->toInt();
        }
        arsort($remainders, SORT_NUMERIC);
        $remaining = $amount - array_sum($allocations);
        foreach ($remainders as $id => $remainder) {
            if ($remaining === 0) {
                break;
            }
            $allocations[$id]++;
            $remaining--;
        }

        return $allocations;
    }
}
