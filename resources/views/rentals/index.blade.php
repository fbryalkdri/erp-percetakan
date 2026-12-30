@extends('layouts.app')
@section('title', 'Sewa Tempat')
@section('breadcrumb', 'Sewa Tempat')
@section('subtitle', 'Peminjaman wadah hantaran dan pokok telur, inventaris, serta pengembalian.')
@section('actions')@include('partials.page-guide', ['steps' => [
    'Tambah wadah dan jumlah unitnya di tab Inventaris.',
    'Sewa wadah di form order langsung tercatat di sini. Peminjaman lain dicatat lewat Peminjaman manual.',
    'Saat wadah kembali, tekan Kembali di tab Belum kembali.',
]])@endsection
@section('content')
<div class="metrics">
    <div class="metric">
        <div class="metric-label">Belum kembali
        </div>
        <div class="metric-value lead">{{ $stats['outstanding'] }}
        </div>
        <div class="metric-note">Peminjaman aktif
        </div>
    </div>
    <div class="metric">
        <div class="metric-label">Unit dipinjam
        </div>
        <div class="metric-value">{{ number_format($stats['units'],0,',','.') }}
        </div>
        <div class="metric-note">Belum diterima kembali
        </div>
    </div>
    <div class="metric">
        <div class="metric-label">Sudah kembali
        </div>
        <div class="metric-value">{{ $stats['returned'] }}
        </div>
        <div class="metric-note">Peminjaman selesai
        </div>
    </div>
    <div class="metric">
        <div class="metric-label">Jenis wadah
        </div>
        <div class="metric-value">{{ $items->count() }}
        </div>
        <div class="metric-note">Master inventaris
        </div>
    </div>
</div>
<div class="tabs">@foreach(['outstanding' => 'Belum kembali', 'all' => 'Semua peminjaman', 'inventory' => 'Inventaris'] as $key => $label)<a class="tab {{ request('tab','outstanding') === $key ? 'active' : '' }}" href="{{ route('rentals.index', ['tab' => $key]) }}">{{ $label }}</a>@endforeach
</div>
@if(request('tab') === 'inventory')
<div class="two-columns">
    <section class="panel">
        <div class="panel-heading">
            <h2>Inventaris wadah</h2>
        </div>
        <div class="panel-pad">@if($items->isEmpty())
            <div class="empty compact"><strong>Tambahkan inventaris pertama</strong>
                <p>Isi jenis wadah, jumlah fisik, dan harga sewa agar dapat dipilih saat mencatat order.</p>
            </div>@else
            <div class="table-wrap">
                <table class="stack-table">
                    <thead>
                        <tr>
                            <th>Wadah</th>
                            <th class="num">Total</th>
                            <th class="num">Dipinjam</th>
                            <th class="num">Tersedia</th>
                            <th class="num">Harga / unit</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>@foreach($items as $item)
                        <tr>
                            <td><strong>{{ $item->name }}</strong><span class="subline">{{ $item->category === 'hantaran' ? 'Hantaran' : 'Pokok Telur' }} &middot; {{ $item->active ? 'Aktif' : 'Nonaktif' }}</span></td>
                            <td class="num">{{ $item->total_quantity }}</td>
                            <td class="num">{{ $item->outstanding_quantity ?? 0 }}</td>
                            <td class="num">{{ max(0, $item->total_quantity - ($item->outstanding_quantity ?? 0)) }}</td>
                            <td class="num nowrap">{{ \App\Support\Format::money($item->unit_price) }}</td>
                            <td><a href="{{ route('rentals.index', ['tab' => 'inventory', 'edit' => $item->id]) }}" class="button small">Edit</a></td>
                        </tr>@endforeach
                    </tbody>
                </table>
            </div>@endif
        </div>
    </section>
    <section class="panel">
        <div class="panel-heading">
            <h2>{{ $editing ? 'Edit inventaris' : 'Tambah inventaris' }}</h2>@if($editing)<a class="small danger" href="{{ route('rentals.index', ['tab' => 'inventory']) }}">Batal</a>@endif
        </div>
        <div class="panel-pad">
            <form method="post" action="{{ $editing ? route('rental-items.update', $editing) : route('rental-items.store') }}">@csrf @if($editing) @method('PUT') @endif
                <div class="stack gap-16">
                    <label class="field">Nama wadah<input name="name" maxlength="180" required value="{{ old('name', $editing?->name) }}"></label>
                    <label class="field">Kategori<select name="category"><option value="hantaran" @selected(old('category',$editing?->category) === 'hantaran')>Hantaran</option><option value="pokok_telur" @selected(old('category',$editing?->category) === 'pokok_telur')>Pokok Telur</option></select></label>
                    <div class="form-grid">
                        <label class="field">Jumlah fisik<input type="number" name="total_quantity" min="0" max="1000000" required value="{{ old('total_quantity', $editing?->total_quantity) }}"></label>
                        <label class="field">Harga / unit (Rp)<input type="number" name="unit_price" min="0" max="1000000000" required value="{{ old('unit_price', $editing?->unit_price) }}"></label>
                    </div><input type="hidden" name="active" value="0">
                    <label class="check-label"><input type="checkbox" name="active" value="1" @checked(old('active', $editing?->active ?? true))>Aktif untuk peminjaman</label>
                </div>
                <div class="form-footer"><button class="button primary">Simpan inventaris</button>
                </div>
            </form>
        </div>
    </section>
</div>
@else
<div class="two-columns">
    <section class="panel">
        <div class="panel-heading">
            <h2>{{ request('tab','outstanding') === 'outstanding' ? 'Peminjaman belum kembali' : 'Semua peminjaman' }}</h2><span class="small muted">{{ $bookings->total() }} booking</span>
        </div>
        <div class="panel-pad">@if($bookings->isEmpty())
            <div class="empty compact"><strong>Tidak ada peminjaman {{ request('tab','outstanding') === 'outstanding' ? 'yang belum kembali' : '' }}</strong>
                <p>Peminjaman dari order dan pencatatan manual akan tampil di sini.</p>
            </div>@else
            <div class="table-wrap">
                <table class="stack-table">
                    <thead>
                        <tr>
                            <th>Pelanggan / wadah</th>
                            <th>Acara</th>
                            <th class="num">Unit</th>
                            <th>Status</th>
                            <th>Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>@foreach($bookings as $booking)
                        <tr>
                            <td><strong>{{ $booking->customer_name }}</strong><span class="subline">{{ $booking->item->name }}@if($booking->order) &middot; <a href="{{ route('orders.show', $booking->order) }}">{{ $booking->order->number }}</a>@endif</span>@if($booking->notes)<span class="subline">{{ $booking->notes }}</span>@endif</td>
                            <td class="nowrap">{{ \App\Support\Format::eventDate($booking->event_date) }}@if(!$booking->returned_at && $booking->event_date && $booking->item->category === 'hantaran')<span class="subline">Kembali H+4: {{ \App\Support\Format::date($booking->event_date->copy()->addDays(4), 'd M') }}</span>@endif</td>
                            <td class="num">{{ $booking->quantity }}</td>
                            <td><span class="badge {{ $booking->returned_at ? 'good' : ($booking->event_date && $booking->item->category === 'hantaran' && $booking->event_date->copy()->addDays(4)->lt(today()) ? 'danger' : 'warning') }}">{{ $booking->returned_at ? 'Kembali' : 'Belum kembali' }}</span>@if($booking->returned_at)<span class="subline">{{ \App\Support\Format::date($booking->returned_at) }}</span>@endif</td>
                            <td>
                                <div class="actions">@if(!$booking->returned_at)
                                    <form method="post" action="{{ route('rentals.return', $booking) }}" data-confirm="Seluruh {{ $booking->quantity }} unit {{ $booking->item->name }} sudah diterima kembali?" data-confirm-button="Ya, sudah kembali">@csrf @method('PATCH')<button class="button small">Kembali</button>
                                    </form>@endif
                                    <form method="post" action="{{ route('rentals.destroy', $booking) }}" data-confirm="Hapus peminjaman {{ $booking->item->name }} untuk {{ $booking->customer_name }}? Tagihan order terkait akan dihitung ulang.">@csrf @method('DELETE')<button class="button small danger" aria-label="Hapus peminjaman {{ $booking->id }}"><x-icon name="trash" /></button>
                                    </form>
                                </div></td>
                        </tr>@endforeach
                    </tbody>
                </table>
            </div><x-pagination :paginator="$bookings" />@endif
        </div>
    </section>
    <aside class="stack">
        <section class="panel">
            <div class="panel-heading">
                <h2>Peminjaman manual</h2>
            </div>
            <div class="panel-pad">@if($items->where('active',true)->isEmpty())
                <p class="note">Tambahkan wadah pada <a href="{{ route('rentals.index', ['tab' => 'inventory']) }}">Inventaris</a> sebelum mencatat peminjaman.</p>@else
                <form method="post" action="{{ route('rentals.store') }}">@csrf
                    <div class="stack gap-16">
                        <label class="field">Wadah<select name="rental_item_id" required><option value="">Pilih wadah</option>@foreach($items->where('active',true) as $item)<option value="{{ $item->id }}" @selected((int)old('rental_item_id') === $item->id)>{{ $item->name }} &middot; {{ max(0,$item->total_quantity-($item->outstanding_quantity ?? 0)) }} tersedia</option>@endforeach</select></label>
                        <label class="field">Nama pelanggan<input name="customer_name" maxlength="150" required value="{{ old('customer_name') }}"></label>
                        <div class="form-grid">
                            <label class="field">Jumlah unit<input type="number" name="quantity" min="1" max="1000000" required value="{{ old('quantity',1) }}"></label>
                            <label class="field">Tanggal acara<input type="date" name="event_date" required value="{{ old('event_date') }}"></label>
                        </div>
                        <label class="field">Nomor order (opsional)<input name="order_number" maxlength="60" value="{{ old('order_number') }}"></label>
                        <label class="field">Catatan<textarea name="notes" maxlength="2000">{{ old('notes') }}</textarea></label>
                    </div>
                    <div class="form-footer"><button class="button primary">Catat peminjaman</button>
                    </div>
                    <p class="note mt-14">Nomor order manual dicatat sebagai keterangan. Rental pada form order terhubung langsung dengan tagihan.</p>
                </form>@endif
            </div>
        </section>
    </aside>
</div>
@endif
@endsection
