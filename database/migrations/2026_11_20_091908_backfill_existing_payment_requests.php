<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('payments')->select('request_token')->distinct()->orderBy('request_token')->chunk(200, function (Collection $tokens): void {
            foreach ($tokens as $token) {
                $payments = DB::table('payments')->where('request_token', $token->request_token)->orderBy('order_id')->get();
                $first = $payments->first();
                if (! $first) {
                    continue;
                }
                $fingerprint = hash('sha256', json_encode([
                    'orders' => $payments->pluck('order_id')->map(fn (mixed $id): int => (int) $id)->values()->all(),
                    'amount' => (int) $payments->sum('amount'),
                    'type' => $first->type,
                    'payment_date' => $first->payment_date,
                    'notes' => $first->notes,
                ], JSON_THROW_ON_ERROR));
                DB::table('payment_requests')->insertOrIgnore([
                    'request_token' => $token->request_token,
                    'fingerprint' => $fingerprint,
                    'created_at' => $first->created_at ?? now(),
                ]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Request history is retained to prevent replay; rolling back its table removes it.
    }
};
