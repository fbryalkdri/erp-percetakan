<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBankAccountRequest;
use App\Services\BankAccounts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BankAccountController extends Controller
{
    public function index(Request $request, BankAccounts $service): View
    {
        $request->validate(['edit' => ['nullable', 'string', 'max:64']]);
        $accounts = $service->all();
        $editing = $request->filled('edit') ? $accounts->firstWhere('key', $request->input('edit')) : null;
        abort_if($request->filled('edit') && ! $editing, 404);

        return view('catalog.bank-accounts', compact('accounts', 'editing'));
    }

    public function store(StoreBankAccountRequest $request, BankAccounts $service): JsonResponse|RedirectResponse
    {
        $bank = $service->save($request->validated());
        if ($request->expectsJson()) {
            return response()->json(['key' => $bank->key, 'label' => $bank->name." \u{00B7} ".$bank->account], 201);
        }

        return to_route('bank-accounts.index')->with('success', 'Rekening berhasil ditambahkan dan tersedia pada order serta invoice.');
    }

    public function update(StoreBankAccountRequest $request, string $key, BankAccounts $service): RedirectResponse
    {
        $service->save($request->validated(), $key);

        return to_route('bank-accounts.index')->with('success', 'Rekening diperbarui.');
    }

    public function destroy(string $key, BankAccounts $service): RedirectResponse
    {
        $service->deactivate($key);

        return to_route('bank-accounts.index')->with('success', 'Rekening dinonaktifkan. Invoice yang sudah memakai rekening ini tetap dapat dibuka.');
    }
}
