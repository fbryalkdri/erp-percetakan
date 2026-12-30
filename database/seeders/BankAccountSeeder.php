<?php

namespace Database\Seeders;

use App\Models\BankAccount;
use Illuminate\Database\Seeder;

class BankAccountSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (config('contoh.banks', []) as $key => $bank) {
            BankAccount::firstOrCreate(['key' => (string) $key], $bank + ['active' => true]);
        }
    }
}
