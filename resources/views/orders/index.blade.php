@extends('layouts.app')
@section('title', 'Order')
@section('breadcrumb', 'Order')
@section('subtitle', 'Pesanan pelanggan, progres pekerjaan, dan pembayaran.')
@section('actions')@include('partials.page-guide', ['steps' => [
    'Tekan Order baru, isi pelanggan, produk, dan tanggal acara. DP bisa langsung dicatat.',
    'Buka order untuk mencatat pembayaran, mengubah tahap, atau mencetak invoice.',
    'Pindahkan tahap di Dashboard (papan pekerjaan) sampai Selesai.',
]])<a class="button primary" href="{{ route('orders.create') }}"><x-icon name="plus" />Order baru</a>@endsection
@section('content')
<div class="tabs"><a class="tab {{ !request()->boolean('completed') ? 'active' : '' }}" href="{{ route('orders.index', request()->except('completed', 'page')) }}">Order aktif</a><a class="tab {{ request()->boolean('completed') ? 'active' : '' }}" href="{{ route('orders.index', array_merge(request()->except('page'), ['completed' => 1])) }}">Semua order</a>
</div>
<form class="filter-bar" method="get">
    <div class="search-field"><x-icon name="search" /><input name="q" value="{{ request('q') }}" placeholder="Nama, telepon, atau nomor order" aria-label="Cari order">
    </div><select name="type" aria-label="Jenis produk"><option value="">Semua jenis</option>@foreach(config('contoh.types') as $key => $type)<option value="{{ $key }}" @selected(request('type') === $key)>{{ $type['label'] }}</option>@endforeach</select><select name="stage" aria-label="Tahap pekerjaan"><option value="">Semua tahap</option>@foreach(collect(config('contoh.types'))->pluck('stages')->flatten()->unique() as $stage)<option @selected(request('stage') === $stage)>{{ $stage }}</option>@endforeach</select><label class="month-filter"><span>Bulan acara</span><span class="month-input {{ request('month') ? '' : 'is-empty' }}" data-placeholder="Semua bulan"><input type="month" name="month" value="{{ request('month') }}" data-month-input></span></label>@if(request()->boolean('completed'))<input type="hidden" name="completed" value="1">@endif<button class="button" type="submit">Terapkan</button>@if(request()->hasAny(['q','type','stage','month']))<a class="button quiet" href="{{ route('orders.index') }}">Reset</a>@endif
</form>
<div class="section-bar"><span class="small muted">{{ $orders->total() }} order ditemukan</span>
    <form id="invoice-selection" action="{{ route('invoices.combined') }}"><button class="button small" type="submit" data-selection-submit disabled><x-icon name="print" />Invoice gabungan <span class="selection-count" data-selection-count>0</span></button>
    </form>
</div>
@if($orders->isEmpty())
<div class="panel empty"><strong>{{ request()->hasAny(['q','type','stage','month']) ? 'Tidak ada order yang cocok' : 'Belum ada order' }}</strong>
    <p>Catat pesanan pertama untuk mulai memantau pekerjaan dan pembayaran pelanggan.</p><a class="button primary" href="{{ route('orders.create') }}">Buat order</a>
</div>@else
<div class="table-wrap">
    <table class="order-table">
        <thead>
            <tr>
                <th class="check-cell"><input type="checkbox" aria-label="Pilih semua order di halaman ini" data-select-all></th>
                <th>Order / pelanggan</th>
                <th>Produk</th>
                <th>Tanggal acara</th>
                <th>Tahap</th>
                <th class="num">Total / sisa</th>
                <th>Pembayaran</th>
            </tr>
        </thead>
        <tbody>@foreach($orders as $order)
            <tr>
                <td class="check-cell"><input type="checkbox" name="orders[]" value="{{ $order->id }}" form="invoice-selection" aria-label="Pilih {{ $order->number }}" data-order-select></td>
                <td class="cell-identity"><a class="identity" href="{{ route('orders.show', $order) }}">{{ $order->customer_name }}</a><span class="subline">{{ $order->number }}</span></td>
                <td class="cell-product" data-label="Produk">{{ $order->product_name }}<span class="subline">{{ $order->type_label }} &middot; {{ number_format($order->quantity, 0, ',', '.') }} unit</span></td>
                <td class="nowrap" data-label="Tanggal acara">{{ \App\Support\Format::eventDate($order->event_date) }}</td>
                <td data-label="Tahap"><span class="badge">{{ $order->current_stage }}</span></td>
                <td class="num nowrap" data-label="Total / sisa"><strong>{{ \App\Support\Format::money($order->grand_total) }}</strong><span class="subline">Sisa {{ \App\Support\Format::money($order->balance) }}</span></td>
                <td data-label="Pembayaran"><span class="badge {{ $order->balance <= 0 ? 'good' : ($order->paid_total > 0 ? 'warning' : '') }}">{{ $order->payment_status }}</span></td>
            </tr>@endforeach
        </tbody>
    </table>
</div><x-pagination :paginator="$orders" />
<p class="note mt-20">Pilih order dengan nama pelanggan dan tanggal acara yang sama untuk invoice gabungan.</p>
@endif
@endsection
