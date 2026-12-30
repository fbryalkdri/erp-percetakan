<?php

namespace App\Services;

use App\Models\BankAccount;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BankAccounts
{
    /** @return Collection<int, array{key: string, name: string, account: string, holder: string, active: bool}> */
    public function all(): Collection
    {
        $accounts = collect(config('contoh.banks', []))->map(fn (array $bank, string|int $key): array => $bank + ['key' => (string) $key, 'active' => true]);
        foreach (BankAccount::orderBy('name')->get() as $bank) {
            $accounts->put($bank->key, $bank->only(['key', 'name', 'account', 'holder', 'active']));
        }

        return $accounts->sortBy('name')->values();
    }

    /** @return array<string, array{name: string, account: string, holder: string}> */
    public function options(?string $selected = null): array
    {
        return $this->all()->filter(fn (array $bank): bool => $bank['active'] || $bank['key'] === $selected)
            ->mapWithKeys(fn (array $bank): array => [$bank['key'] => Arr::only($bank, ['name', 'account', 'holder'])])->all();
    }

    /** @param array{name: string, account: string, holder: string, active?: bool|int|string} $data */
    public function save(array $data, ?string $key = null): BankAccount
    {
        if ($key !== null) {
            abort_unless($this->all()->contains('key', $key), 404);
        }

        return DB::transaction(function () use ($data, $key): BankAccount {
            $bank = $key ? BankAccount::where('key', $key)->lockForUpdate()->first() : null;
            $bank ??= new BankAccount(['key' => $key ?? (string) Str::uuid()]);
            $bank->fill(Arr::only($data, ['name', 'account', 'holder']));
            $bank->active = (bool) ($data['active'] ?? true);
            $bank->save();

            return $bank;
        }, 3);
    }

    public function deactivate(string $key): void
    {
        $bank = $this->all()->firstWhere('key', $key);
        abort_unless($bank, 404);
        $this->save(Arr::only($bank, ['name', 'account', 'holder']) + ['active' => false], $key);
    }
}
