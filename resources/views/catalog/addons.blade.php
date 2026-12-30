@extends('layouts.app')
@section('title', 'Kelola Add-on')
@section('breadcrumb', 'Master data')
@section('subtitle', 'Pilihan tambahan beserta harga jual dan biaya internal.')
@section('content')
@php($hasSearch = isset($filters['q']) && $filters['q'] !== '')
<div class="two-columns">
    <section class="panel">
        <div class="panel-heading">
            <h2>Daftar add-on</h2><span class="small muted">{{ $addons->count() }} add-on</span>
        </div>
        <div class="panel-pad">
            <form method="get" action="{{ route('addons.index') }}" class="filter-bar" role="search">
                @if($editing)<input type="hidden" name="edit" value="{{ $editing->id }}">@endif
                <div class="search-field"><x-icon name="search" /><input type="search" name="q" maxlength="150" value="{{ $filters['q'] ?? '' }}" placeholder="Cari nama add-on" aria-label="Cari add-on"></div>
                <button class="button" type="submit">Cari</button>@if($hasSearch)<a class="button quiet" href="{{ route('addons.index', ['edit' => $editing?->id]) }}">Reset</a>@endif
            </form>
            @if($addons->isEmpty())
            <div class="empty compact"><strong>{{ $hasSearch ? 'Tidak ada add-on yang cocok' : 'Belum ada add-on' }}</strong>
                <p>{{ $hasSearch ? 'Coba kata pencarian lain atau reset pencarian.' : 'Tambahkan pilihan seperti amplop, pita, atau aksesori yang dapat dipilih saat membuat order.' }}</p>
            </div>@else
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Add-on</th>
                            <th class="num">Harga jual</th>
                            <th class="num">Biaya</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>@foreach($addons as $addon)
                        <tr>
                            <td><strong>{{ $addon->name }}</strong></td>
                            <td class="num nowrap">{{ \App\Support\Format::money($addon->unit_price) }}</td>
                            <td class="num nowrap">{{ \App\Support\Format::money($addon->unit_cost) }}</td>
                            <td><span class="badge {{ $addon->active ? 'good' : '' }}">{{ $addon->active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td><a href="{{ route('addons.index', ['edit' => $addon->id, 'q' => $filters['q'] ?? null]) }}" class="button small">Edit</a></td>
                        </tr>@endforeach
                    </tbody>
                </table>
            </div>@endif
        </div>
    </section>
    <section class="panel">
        <div class="panel-heading">
            <h2>{{ $editing ? 'Edit add-on' : 'Tambah add-on' }}</h2>@if($editing)<a class="small danger" href="{{ route('addons.index', ['q' => $filters['q'] ?? null]) }}">Batal</a>@endif
        </div>
        <div class="panel-pad">
            <form method="post" action="{{ $editing ? route('addons.update', $editing) : route('addons.store') }}">@csrf @if($editing) @method('PUT') @endif
                <div class="stack gap-16">
                    <label class="field">Nama add-on<input name="name" required maxlength="180" value="{{ old('name', $editing?->name) }}"></label>
                    <div class="form-grid">
                        <label class="field">Harga jual (Rp)<input type="number" name="unit_price" min="0" max="1000000000" required value="{{ old('unit_price', $editing?->unit_price) }}"></label>
                        <label class="field">Biaya satuan (Rp)<input type="number" name="unit_cost" min="0" max="1000000000" required value="{{ old('unit_cost', $editing?->unit_cost ?? 0) }}"></label>
                    </div><input type="hidden" name="active" value="0">
                    <label class="check-label"><input type="checkbox" name="active" value="1" @checked(old('active', $editing?->active ?? true))>Add-on aktif</label>
                </div>
                <div class="form-footer"><button class="button primary">Simpan add-on</button>
                </div>
            </form>@if($editing)
            <div class="danger-zone">
                <form method="post" action="{{ route('addons.destroy', $editing) }}" data-confirm="Hapus {{ $editing->name }}? Add-on yang sudah dipakai akan dinonaktifkan dan harga order lama tetap tersimpan.">@csrf @method('DELETE')<button class="button small danger">Hapus add-on</button>
                </form>
            </div>@endif
        </div>
    </section>
</div>
@endsection
