@extends('layouts.app')
@section('title', 'Kelola Produk')
@section('breadcrumb', 'Master data')
@section('subtitle', 'Harga per barang untuk produk umum dan tier harga untuk undangan.')
@section('content')
@php
    $hasSearch = isset($filters['q']) && $filters['q'] !== '';
    $selectedType = old('type', $editing?->type ?? 'undangan_produksi');
    $usesTiers = is_string($selectedType) && \App\Models\Product::usesPriceTiers($selectedType);
    $unitPrice = old('unit_price', $editing?->tiers->first()?->unit_price ?? old('tiers.0.unit_price', ''));
    $unitCost = old('unit_cost', $editing?->tiers->first()?->unit_cost ?? old('tiers.0.unit_cost', 0));
    $packageEnabled = old('package_enabled', $editing?->package_pricing !== null);
    $packageQuantity = old('package_quantity', $editing?->package_pricing['quantity'] ?? 10);
    $packagePrice = old('package_price', $editing?->package_pricing['price'] ?? '');
@endphp
<div class="two-columns">
    <section class="panel">
        <div class="panel-heading">
            <h2>Katalog produk</h2><span class="small muted">{{ $products->count() }} produk</span>
        </div>
        <div class="panel-pad">
            <form method="get" action="{{ route('products.index') }}" class="filter-bar" role="search">
                @if($editing)<input type="hidden" name="edit" value="{{ $editing->id }}">@endif
                <div class="search-field"><x-icon name="search" /><input type="search" name="q" maxlength="150" value="{{ $filters['q'] ?? '' }}" placeholder="Cari nama produk" aria-label="Cari produk"></div>
                <button class="button" type="submit">Cari</button>@if($hasSearch)<a class="button quiet" href="{{ route('products.index', ['edit' => $editing?->id]) }}">Reset</a>@endif
            </form>
            @if($products->isEmpty())
            <div class="empty compact"><strong>{{ $hasSearch ? 'Tidak ada produk yang cocok' : 'Mulai dengan produk pertama' }}</strong>
                <p>{{ $hasSearch ? 'Coba kata pencarian lain atau reset pencarian.' : 'Masukkan nama produk beserta harga jual dan biaya satuannya.' }}</p>
            </div>@else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Produk / jenis</th>
                            <th class="num">Harga satuan</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>@foreach($products as $product)
                        <tr>
                            <td><strong>{{ $product->name }}</strong><span class="subline">{{ config('contoh.types.'.$product->type.'.label') }} &middot; {{ \App\Models\Product::usesPriceTiers($product->type) ? $product->tiers->count().' tier' : 'Harga per barang' }}</span>@if($product->package_pricing)<span class="subline">Paket {{ $product->package_pricing['quantity'] }} barang: {{ \App\Support\Format::money($product->package_pricing['price']) }}</span>@endif</td>
                            <td class="num nowrap">{{ \App\Support\Format::money(\App\Models\Product::usesPriceTiers($product->type) ? $product->tiers->min('unit_price') : $product->tiers->first()?->unit_price) }}</td>
                            <td><span class="badge {{ $product->active ? 'good' : '' }}">{{ $product->active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td><a class="button small" href="{{ route('products.index', ['edit' => $product->id, 'q' => $filters['q'] ?? null]) }}">Edit</a></td>
                        </tr>@endforeach
                    </tbody>
                </table>
            </div>@endif
        </div>
    </section>
    <section class="panel">
        <div class="panel-heading">
            <h2>{{ $editing ? 'Edit produk' : 'Tambah produk' }}</h2>@if($editing)<a class="small danger" href="{{ route('products.index', ['q' => $filters['q'] ?? null]) }}">Batal</a>@endif
        </div>
        <div class="panel-pad">
            <form method="post" action="{{ $editing ? route('products.update', $editing) : route('products.store') }}" data-product-catalog-form>@csrf @if($editing) @method('PUT') @endif
                <div class="stack gap-16">
                    <label class="field">Nama produk<input name="name" required maxlength="180" value="{{ old('name', $editing?->name) }}" placeholder="Nama produk pada katalog"></label>
                    <label class="field">Jenis produk<select name="type">@foreach(config('contoh.types') as $key => $type)<option value="{{ $key }}" data-tiered="{{ \App\Models\Product::usesPriceTiers($key) ? '1' : '0' }}" @selected($selectedType === $key)>{{ $type['label'] }}</option>@endforeach</select></label><input type="hidden" name="active" value="0">
                    <label class="check-label"><input type="checkbox" name="active" value="1" @checked(old('active', $editing?->active ?? true))>Produk aktif</label>
                    <fieldset class="form-grid" data-unit-pricing @disabled($usesTiers) @if($usesTiers) hidden @endif>
                        <legend>Harga per barang</legend>
                        <label class="field">Harga per barang (Rp)<input type="number" name="unit_price" min="1" max="1000000000" required value="{{ is_scalar($unitPrice) ? $unitPrice : '' }}">@error('unit_price')<span class="field-error">{{ $message }}</span>@enderror</label>
                        <label class="field">Biaya / HPP per barang (Rp)<input type="number" name="unit_cost" min="0" max="1000000000" required value="{{ is_scalar($unitCost) ? $unitCost : '' }}">@error('unit_cost')<span class="field-error">{{ $message }}</span>@enderror</label>
                        <p class="note field full">Harga satuan digunakan untuk barang yang tersisa di luar paket.</p>
                        <div class="field full"><input type="hidden" name="package_enabled" value="0"><label class="check-label"><input type="checkbox" name="package_enabled" value="1" data-catalog-package-toggle @checked($packageEnabled)>Tambahkan harga paket</label>@error('package_enabled')<span class="field-error">{{ $message }}</span>@enderror</div>
                        <fieldset class="form-grid field full" data-catalog-package-fields @disabled(!$packageEnabled || $usesTiers) @if(!$packageEnabled || $usesTiers) hidden @endif>
                            <legend>Harga paket + sisa satuan</legend>
                            <label class="field">Isi paket (barang)<input type="number" name="package_quantity" min="2" max="1000000" required value="{{ is_scalar($packageQuantity) ? $packageQuantity : '' }}">@error('package_quantity')<span class="field-error">{{ $message }}</span>@enderror</label>
                            <label class="field">Harga total satu paket (Rp)<input type="number" name="package_price" min="1" max="1000000000000" required value="{{ is_scalar($packagePrice) ? $packagePrice : '' }}">@error('package_price')<span class="field-error">{{ $message }}</span>@enderror</label>
                            <p class="note field full">Paket dipakai berulang. Contoh satuan Rp50.000 dan paket 10 barang Rp450.000: 11 barang Rp500.000, 20 barang Rp900.000.</p>
                        </fieldset>
                    </fieldset>
                    <fieldset data-tier-pricing @disabled(!$usesTiers) @if(!$usesTiers) hidden @endif>
                        <legend class="visually-hidden">Tier harga undangan</legend>
                        <div class="section-bar">
                            <h3>Tier harga undangan</h3><button class="button small" type="button" data-add-tier><x-icon name="plus" />Tier</button>
                        </div>@php($tiers = array_values(old('tiers', $editing?->tiers->toArray() ?? [['min_quantity' => 1, 'max_quantity' => null, 'unit_price' => '', 'unit_cost' => 0]])))
                        <div id="tier-list" data-next-index="{{ count($tiers) }}">@foreach($tiers as $index => $tier)@include('catalog.tier', ['index' => $index, 'tier' => $tier])@endforeach
                        </div>
                        <p class="note">Harga pada setiap tier adalah harga per undangan. Kosongkan maksimum untuk jumlah tanpa batas atas. Rentang tier tidak boleh tumpang tindih.</p>
                    </fieldset>
                </div>
                <div class="form-footer"><button class="button primary">Simpan produk</button>
                </div>
            </form>@if($editing)
            <div class="danger-zone">
                <form method="post" action="{{ route('products.destroy', $editing) }}" data-confirm="Hapus {{ $editing->name }}? Produk yang sudah dipakai akan dinonaktifkan agar data order tetap tersimpan.">@csrf @method('DELETE')<button class="button small danger">Hapus produk</button>
                </form>
            </div>@endif
        </div>
    </section>
</div>
<template id="tier-template">@include('catalog.tier', ['index' => '__INDEX__', 'tier' => ['min_quantity' => 1, 'max_quantity' => null, 'unit_price' => '', 'unit_cost' => 0]])
</template>
@endsection
