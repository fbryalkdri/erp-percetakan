<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\OrderCosts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductionController extends Controller
{
    public function update(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->type === 'undangan_produksi', 404);
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'design_owner' => ['nullable', 'string', 'max:150'],
            'production_vendor' => ['nullable', Rule::in(config('contoh.production_vendors'))],
            'design_progress' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($order, $data): void {
            $current = $this->lockedOrder($order, (int) $data['version']);
            if ($current->acc_workflow !== null && array_key_exists('design_owner', $data) && blank($data['design_owner'])) {
                throw ValidationException::withMessages(['design_owner' => 'Isi nama penanggung jawab desain.']);
            }
            $current->fill([
                'design_owner' => array_key_exists('design_owner', $data) ? $data['design_owner'] : $current->design_owner,
                'production_vendor' => array_key_exists('production_vendor', $data) ? $data['production_vendor'] : $current->production_vendor,
            ]);

            if ($current->current_stage === 'Design' && ($current->isDirty('design_owner') || ($data['design_progress'] ?? false))) {
                $current->design_activity_at = now();
            }

            if ($current->isDirty()) {
                $current->version++;
                $current->save();
            }
        }, 3);

        return back()->with('success', 'Progres produksi disimpan.');
    }

    public function costs(Request $request, Order $order): RedirectResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer'],
            'cost_lines' => ['present', 'array', 'max:50'],
            ...OrderCosts::rules(),
        ]);

        $lines = OrderCosts::normalize($data['cost_lines']);

        DB::transaction(function () use ($order, $data, $lines): void {
            $current = $this->lockedOrder($order, (int) $data['version']);
            $current->update(['cost_lines' => $lines, 'version' => $current->version + 1]);
        }, 3);

        return back()->with('success', 'Rincian biaya vendor disimpan.');
    }

    private function lockedOrder(Order $order, int $version): Order
    {
        $current = Order::lockForUpdate()->findOrFail($order->id);
        if ($current->version !== $version) {
            throw ValidationException::withMessages(['version' => 'Order telah diubah. Muat ulang halaman.']);
        }

        return $current;
    }
}
