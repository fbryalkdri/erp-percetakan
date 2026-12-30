@extends('layouts.app')
@section('title', 'Keuangan')
@section('breadcrumb', 'Keuangan')
@section('subtitle', 'Penerimaan, pengeluaran, dan ringkasan operasional bulanan.')
@section('actions')
@include('partials.page-guide', ['steps' => [
    'Pilih bulan di kanan atas, lalu tekan Tampilkan.',
    'Uang masuk dari pelanggan tercatat otomatis dari pembayaran di detail order.',
    'Biaya toko dicatat lewat form Catat pengeluaran, lalu lampirkan buktinya.',
]])
<form class="actions" method="get"><input type="month" name="month" value="{{ $month->format('Y-m') }}" aria-label="Periode keuangan"><input type="hidden" name="tab" value="{{ request('tab', 'income') }}"><button class="button">Tampilkan</button>
</form>@endsection
@section('content')
<div class="metrics">
    <div class="metric">
        <div class="metric-label">Pemasukan bersih
        </div>
        <div class="metric-value">{{ \App\Support\Format::money($income) }}
        </div>
        <div class="metric-note">{{ \App\Support\Format::date($month, 'F Y') }}@if($refundTotal > 0) &middot; Setelah refund {{ \App\Support\Format::money($refundTotal) }}@endif
        </div>
    </div>
    <div class="metric">
        <div class="metric-label">Pengeluaran
        </div>
        <div class="metric-value">{{ \App\Support\Format::money($expenseTotal) }}
        </div>
        <div class="metric-note">Transaksi uang keluar
        </div>
    </div>
    <div class="metric">
        <div class="metric-label">HPP / modal
        </div>
        <div class="metric-value">{{ \App\Support\Format::money($hpp) }}
        </div>
        <div class="metric-note">Porsi dari pembayaran bulan ini &middot; <a href="{{ route('finance.index', ['month' => $month->format('Y-m'), 'tab' => 'hpp']) }}">Lihat rincian</a>
        </div>
    </div>
    <div class="metric">
        <div class="metric-label">Laba bersih operasional
        </div>
        <div class="metric-value {{ $net < 0 ? 'negative' : '' }}">{{ \App\Support\Format::money($net) }}
        </div>
        <div class="metric-note">Pemasukan &minus; HPP &minus; pengeluaran
        </div>
    </div>
</div>
<div class="notice">
    <div><strong>Dasar perhitungan laporan</strong>
        <ul class="basis-list">
            <li><strong>Pemasukan</strong> dihitung menurut tanggal pembayaran diterima.</li>
            <li><strong>Pengeluaran</strong> dihitung menurut tanggal transaksi.</li>
            <li><strong>HPP</strong> ikut tanggal pembayaran: setiap pembayaran membawa bagian HPP sebesar porsi tagihan yang dibayar. Angkanya berasal dari biaya pada order, bukan dari pengeluaran.</li>
            <li><strong>Laba kotor</strong> {{ \App\Support\Format::money($gross) }} = pemasukan &minus; HPP. <strong>Laba bersih</strong> = laba kotor &minus; pengeluaran.</li>
        </ul>
    </div>
</div>
<div class="two-columns">
    <section class="panel">
        <div class="panel-heading">
            <h2>Transaksi {{ \App\Support\Format::date($month, 'F Y') }}</h2>
        </div>
        <div class="panel-pad">
            <div class="tabs"><a class="tab {{ request('tab', 'income') === 'income' ? 'active' : '' }}" href="{{ route('finance.index', ['month' => $month->format('Y-m'), 'tab' => 'income']) }}">Pemasukan <span class="tab-count">{{ $payments->total() }}</span></a><a class="tab {{ request('tab') === 'expenses' ? 'active' : '' }}" href="{{ route('finance.index', ['month' => $month->format('Y-m'), 'tab' => 'expenses']) }}">Pengeluaran <span class="tab-count">{{ $expenses->total() }}</span></a><a class="tab {{ request('tab') === 'hpp' ? 'active' : '' }}" href="{{ route('finance.index', ['month' => $month->format('Y-m'), 'tab' => 'hpp']) }}">Rincian HPP <span class="tab-count">{{ $hppRows->count() }}</span></a>
            </div>
            @if(request('tab', 'income') === 'income') @if($payments->isEmpty())
            <div class="empty compact"><strong>Belum ada penerimaan pada bulan ini</strong>
                <p>Pembayaran yang dicatat pada order akan muncul di sini.</p>
            </div>@else
            <div class="table-wrap">
                <table class="stack-table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Pelanggan / order</th>
                            <th>Jenis</th>
                            <th class="num">Nominal</th>
                        </tr>
                    </thead>
                    <tbody>@foreach($payments as $payment)
                        <tr>
                            <td class="nowrap">{{ \App\Support\Format::date($payment->payment_date, 'd M') }}</td>
                            <td><a href="{{ route('orders.show', $payment->order) }}">{{ $payment->order->customer_name }}</a><span class="subline">{{ $payment->order->number }}</span></td>
                            <td>{{ $payment->type }}@if($payment->proof_path)<a class="subline" href="{{ route('payments.proof', $payment) }}">Unduh bukti</a>@endif</td>
                            <td class="num nowrap {{ $payment->type === 'Refund' ? 'negative' : '' }}">{{ \App\Support\Format::money($payment->signed_amount) }}</td>
                        </tr>@endforeach
                    </tbody>
                </table>
            </div><x-pagination :paginator="$payments" />@endif
            @elseif(request('tab') === 'hpp') @if($hppRows->isEmpty())
            <div class="empty compact"><strong>Belum ada HPP pada bulan ini</strong>
                <p>HPP tercatat saat pelanggan membayar. Order yang belum dibayar belum menambah HPP.</p>
            </div>@else
            <p class="small muted">Setiap pembayaran membawa porsi HPP order sebesar bagian tagihan yang dibayar. Contoh: DP 50% membawa 50% HPP, dan sisanya tercatat saat pelunasan. HPP order menjumlahkan biaya aktual vendor ketika tersedia pada order. Order yang belum memakai rincian vendor mengikuti biaya produk dan biaya terkait.</p>
            @php($hppLabels = ['product' => 'Produk', 'additional' => 'Barang tambahan', 'addons' => 'Add-on', 'supplier' => 'Biaya pemasok', 'fee' => 'Fee internal', 'vendor' => 'Biaya aktual vendor'])
            <div class="table-wrap">
                <table class="hpp-table stack-table">
                    <thead>
                        <tr>
                            <th class="hpp-date">Tanggal</th>
                            <th>Pelanggan / order</th>
                            <th>Pembayaran</th>
                            <th class="hpp-order">HPP order</th>
                            <th class="num">HPP bulan ini</th>
                        </tr>
                    </thead>
                    <tbody>@foreach($hppRows as $row)
                        @php($billed = $row['order']->grand_total + $row['order']->refunded_total)
                        <tr>
                            <td class="nowrap">{{ \App\Support\Format::date($row['payment']->payment_date, 'd M') }}</td>
                            <td><a href="{{ route('orders.show', $row['order']) }}">{{ $row['order']->customer_name }}</a><span class="subline">{{ $row['order']->number }}</span></td>
                            <td class="nowrap">{{ $row['payment']->type }} {{ \App\Support\Format::money($row['payment']->signed_amount) }}<span class="subline">{{ $billed > 0 ? number_format(100 * $row['payment']->signed_amount / $billed, 1, ',', '.') : '0' }}% dari tagihan {{ \App\Support\Format::money($billed) }}</span></td>
                            <td>{{ \App\Support\Format::money($row['order']->hpp) }}@if($row['order']->hpp_is_pending)<span class="badge warning hpp-pending">HPP belum final</span>@endif @forelse(array_filter($row['order']->hpp_breakdown) as $part => $amount)<span class="subline">{{ $hppLabels[$part] }}: {{ \App\Support\Format::money($amount) }}@if($part === 'product') ({{ number_format($row['order']->quantity, 0, ',', '.') }} &times; {{ \App\Support\Format::money($row['order']->unit_cost) }})@endif</span>@empty<span class="subline">Belum ada isian biaya</span>@endforelse</td>
                            <td class="num nowrap {{ $row['hpp'] < 0 ? 'negative' : '' }}">{{ \App\Support\Format::money($row['hpp']) }}</td>
                        </tr>@endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="4">Total HPP bulan ini</th>
                            <th class="num nowrap">{{ \App\Support\Format::money($hpp) }}</th>
                        </tr>
                    </tfoot>
                </table>
            </div>@endif
            @else @if($expenses->isEmpty())
            <div class="empty compact"><strong>Belum ada pengeluaran pada bulan ini</strong>
                <p>Catat biaya operasional melalui form pengeluaran.</p>
            </div>@else
            <div class="table-wrap">
                <table class="stack-table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Uraian / kategori</th>
                            <th class="num">Nominal</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>@foreach($expenses as $expense)
                        <tr>
                            <td class="nowrap">{{ \App\Support\Format::date($expense->expense_date, 'd M') }}</td>
                            <td>{{ $expense->description }}<span class="subline">{{ $expense->category }}</span>@if($expense->proof_path)<a class="subline" href="{{ route('expenses.proof', $expense) }}">Unduh nota atau bukti</a>@endif
                                <form method="post" enctype="multipart/form-data" action="{{ route('expenses.proof.store', $expense) }}" class="stack gap-10 mt-14">@csrf<label class="field">{{ $expense->proof_path ? 'Ganti lampiran' : 'Tambahkan lampiran' }}<input type="file" name="proof" accept=".jpg,.jpeg,.png,.pdf" required></label><button class="button small" type="submit">Simpan bukti</button></form>
                            </td>
                            <td class="num nowrap">{{ \App\Support\Format::money($expense->amount) }}</td>
                            <td>
                                <form method="post" action="{{ route('expenses.destroy', $expense) }}" data-confirm="Hapus pengeluaran {{ $expense->description }} senilai {{ \App\Support\Format::money($expense->amount) }}?">@csrf @method('DELETE')<button class="button small danger" aria-label="Hapus pengeluaran {{ $expense->description }}"><x-icon name="trash" /></button>
                                </form></td>
                        </tr>@endforeach
                    </tbody>
                </table>
            </div><x-pagination :paginator="$expenses" />@endif @endif
        </div>
    </section>
    <section class="panel">
        <div class="panel-heading">
            <h2>Catat pengeluaran</h2>
        </div>
        <div class="panel-pad">
            <form method="post" enctype="multipart/form-data" action="{{ route('expenses.store') }}">@csrf
                <div class="stack gap-16">
                    <label class="field">Kategori<select name="category">@foreach(config('contoh.expense_categories') as $category)<option @selected(old('category') === $category)>{{ $category }}</option>@endforeach</select></label>
                    <label class="field">Uraian<input name="description" maxlength="255" required value="{{ old('description') }}" placeholder="Untuk keperluan apa?"></label>
                    <label class="field">Nominal (Rp)<input type="number" name="amount" min="1" max="1000000000000" required value="{{ old('amount') }}"></label>
                    <label class="field">Tanggal pengeluaran<input type="date" name="expense_date" required value="{{ old('expense_date', now()->toDateString()) }}"></label>
                    <label class="field">Nota, invoice pemasok, atau bukti transfer (opsional)<input type="file" name="proof" accept=".jpg,.jpeg,.png,.pdf"><span class="note">JPG, PNG, atau PDF; maksimal 8 MB.</span></label>
                </div>
                <div class="form-footer"><button class="button primary">Simpan pengeluaran</button>
                </div>
            </form>
        </div>
    </section>
</div>
@endsection
