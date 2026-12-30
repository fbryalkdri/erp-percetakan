<?php

namespace App\Http\Controllers;

use App\Models\Addon;
use App\Models\Order;
use App\Models\OrderAddon;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function products(Request $request): View
    {
        $filters = $request->validate(['q' => 'nullable|string|max:150', 'edit' => 'nullable|integer|exists:products,id']);
        $products = Product::with('tiers')->when($request->filled('q'), fn ($query) => $query->whereLike('name', '%'.$filters['q'].'%'))->orderBy('type')->orderBy('name')->get();
        $editing = $request->filled('edit') ? Product::with('tiers')->findOrFail($filters['edit']) : null;

        return view('catalog.products', compact('products', 'editing', 'filters'));
    }

    public function saveProduct(Request $request, ?Product $product = null): RedirectResponse
    {
        $usesTiers = is_string($request->input('type')) && Product::usesPriceTiers($request->input('type'));
        $legacyUnitPrice = ! $usesTiers && ! $request->has('unit_price') && $request->has('tiers');
        $flatPrice = ! $usesTiers && ! $legacyUnitPrice;
        $data = $request->validate(['name' => 'required|string|max:180', 'type' => ['required', 'string', Rule::in(array_keys(config('contoh.types')))], 'active' => 'nullable|boolean', 'unit_price' => [$flatPrice ? 'required' : 'exclude', 'integer', 'min:1', 'max:1000000000'], 'unit_cost' => [$flatPrice ? 'required' : 'exclude', 'integer', 'min:0', 'max:1000000000'], 'tiers' => [$flatPrice ? 'exclude' : 'required', 'array', 'min:1', 'max:30'], 'tiers.*.min_quantity' => 'required|integer|min:1|max:1000000', 'tiers.*.max_quantity' => 'nullable|integer|min:1|max:1000000', 'tiers.*.unit_price' => 'required|integer|min:1|max:1000000000', 'tiers.*.unit_cost' => 'required|integer|min:0|max:1000000000']);
        $tiers = $flatPrice ? collect([['min_quantity' => 1, 'max_quantity' => null, 'unit_price' => $data['unit_price'], 'unit_cost' => $data['unit_cost']]]) : collect($data['tiers'])->sortBy('min_quantity')->values();
        if ($legacyUnitPrice) {
            $tiers = collect([array_replace($tiers->first(), ['min_quantity' => 1, 'max_quantity' => null])]);
        }
        $packageEnabled = ! $usesTiers && $request->boolean('package_enabled');
        $packageData = $request->validate(['package_enabled' => ['sometimes', 'boolean'], 'package_quantity' => [$packageEnabled ? 'required' : 'exclude', 'integer', 'min:2', 'max:1000000'], 'package_price' => [$packageEnabled ? 'required' : 'exclude', 'integer', 'min:1', 'max:1000000000000']]);
        $package = $usesTiers ? null : $product?->package_pricing;
        if ($request->has('package_enabled')) {
            $package = $packageEnabled ? ['quantity' => (int) $packageData['package_quantity'], 'price' => (int) $packageData['package_price']] : null;
        }
        if ($package && $package['price'] > $package['quantity'] * (int) $tiers->first()['unit_price']) {
            throw ValidationException::withMessages(['package_price' => 'Harga paket tidak boleh melebihi jumlah barang dikali harga satuan.']);
        }
        if ($product && $product->type !== $data['type'] && Order::where('product_id', $product->id)->exists()) {
            throw ValidationException::withMessages(['type' => 'Jenis produk yang sudah dipakai pada order tidak dapat diubah.']);
        }
        $lastMax = 0;
        foreach ($tiers as $tier) {
            if ($lastMax === null || $tier['min_quantity'] <= $lastMax || (isset($tier['max_quantity']) && $tier['max_quantity'] < $tier['min_quantity'])) {
                throw ValidationException::withMessages(['tiers' => 'Rentang tier tidak boleh tumpang tindih dan batas maksimum harus minimal sama dengan minimum.']);
            }
            $lastMax = $tier['max_quantity'] ?? null;
        }
        DB::transaction(function () use ($request, $data, $tiers, $product, $package): void {
            $record = $product ?? new Product;
            $record->fill(['name' => $data['name'], 'type' => $data['type'], 'active' => $request->boolean('active'), 'package_pricing' => $package])->save();
            $record->tiers()->get()->each->delete();
            $record->tiers()->createMany($tiers->all());
        });

        return to_route('products.index')->with('success', $usesTiers ? 'Produk dan tier harga disimpan.' : 'Produk dan harga per barang disimpan.');
    }

    public function deleteProduct(Product $product): RedirectResponse
    {
        DB::transaction(function () use ($product): void {
            if (Order::where('product_id', $product->id)->exists()) {
                $product->update(['active' => false]);
            } else {
                $product->delete();
            }
        });

        return to_route('products.index')->with('success', 'Produk dihapus atau dinonaktifkan jika sudah dipakai pada order.');
    }

    public function addons(Request $request): View
    {
        $filters = $request->validate(['q' => 'nullable|string|max:150', 'edit' => 'nullable|integer|exists:addons,id']);
        $addons = Addon::when($request->filled('q'), fn ($query) => $query->whereLike('name', '%'.$filters['q'].'%'))->orderBy('name')->get();
        $editing = $request->filled('edit') ? Addon::findOrFail($filters['edit']) : null;

        return view('catalog.addons', compact('addons', 'editing', 'filters'));
    }

    public function saveAddon(Request $request, ?Addon $addon = null): RedirectResponse
    {
        $data = $request->validate(['name' => 'required|string|max:180', 'unit_price' => 'required|integer|min:0|max:1000000000', 'unit_cost' => 'required|integer|min:0|max:1000000000', 'active' => 'nullable|boolean']);
        $record = $addon ?? new Addon;
        DB::transaction(function () use ($record, $data, $request): void {
            $record->fill($data + ['active' => false]);
            $record->active = $request->boolean('active');
            $record->save();
        });

        return to_route('addons.index')->with('success', 'Add-on disimpan.');
    }

    public function deleteAddon(Addon $addon): RedirectResponse
    {
        DB::transaction(function () use ($addon): void {
            if (OrderAddon::where('addon_id', $addon->id)->exists()) {
                $addon->update(['active' => false]);
            } else {
                $addon->delete();
            }
        });

        return to_route('addons.index')->with('success', 'Add-on dihapus atau dinonaktifkan jika sudah dipakai pada order.');
    }
}
