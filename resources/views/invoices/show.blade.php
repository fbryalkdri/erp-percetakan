@extends('layouts.app')
@section('title', $combined ? 'Invoice gabungan' : 'Invoice')
@section('breadcrumb', 'Order / Invoice')
@section('actions')<a class="button" href="{{ route('orders.show', $orders->first()) }}">Detail order</a><button class="button primary" type="button" data-print><x-icon name="print" />Cetak invoice</button>@endsection
@push('styles')
<link rel="stylesheet" href="{{ asset('invoice.css') }}{{ is_file(public_path('invoice.css')) ? '?v='.filemtime(public_path('invoice.css')) : '' }}">
@endpush
@section('content')
@php($first = $orders->first())
<div class="invoice-controls no-print"><span class="small muted">{{ $orders->count() }} order &middot; {{ \App\Support\Format::customerLabel($first->customer_name) }}</span>
    <form class="actions" method="get">@if($combined)@foreach($orders as $source)<input type="hidden" name="orders[]" value="{{ $source->id }}">@endforeach @endif
        <label class="small" for="invoice-bank">Rekening</label><select id="invoice-bank" name="bank" data-bank-auto-apply><option value="">Belum dipilih</option>@foreach($banks as $key => $option)<option value="{{ $key }}" @selected($bankKey === $key)>{{ $option['name'] }} &middot; {{ $option['account'] }}</option>@endforeach</select>@if($combined)
        <label class="small" for="invoice-dp-mode">Rincian DP</label><select id="invoice-dp-mode" name="dp_mode"><option value="combined" @selected(request('dp_mode', 'combined') === 'combined')>Gabungan</option><option value="per_order" @selected(request('dp_mode') === 'per_order')>Per order</option></select>@endif <button class="button small">Terapkan</button>
    </form>
    <div class="actions"><button type="button" class="button small" data-bank-open aria-controls="bank-account-dialog"><x-icon name="plus" />Tambah rekening</button><a class="small" href="{{ route('bank-accounts.index') }}" target="_blank" rel="noopener">Kelola rekening</a></div>
</div>
<x-bank-account-dialog target="invoice-bank" />
@include('invoices.document')
<section class="panel no-print">
    <div class="panel-heading"><h2>Lampiran invoice pelanggan</h2></div>
    <div class="panel-pad stack gap-16">
        @foreach($orders as $source)
            <form method="post" enctype="multipart/form-data" action="{{ route('orders.invoice.attachment.store', $source) }}" class="stack gap-10">
                @csrf
                <strong>{{ $combined ? $source->number : $source->display_invoice_number }}</strong>
                @if($source->invoice_attachment_path)<a href="{{ route('orders.invoice.attachment.show', $source) }}">Unduh lampiran invoice saat ini</a>@endif
                <label class="field">Foto atau PDF invoice<input type="file" name="attachment" accept=".jpg,.jpeg,.png,.pdf" required><span class="note">JPG, PNG, atau PDF; maksimal 8 MB.</span></label>
                <div><button class="button small" type="submit">{{ $source->invoice_attachment_path ? 'Ganti lampiran' : 'Simpan lampiran' }}</button></div>
            </form>
        @endforeach
    </div>
</section>
<div class="payment-layout no-print">
    <section class="panel">
        <div class="panel-heading">
            <h2>Kelola pembayaran</h2>
        </div>
        <div class="panel-pad">@if($orders->flatMap->payments->isEmpty())
            <p class="note">Belum ada pembayaran yang dicatat.</p>@else @foreach($orders->flatMap->payments->sortByDesc('payment_date') as $payment)
            <div class="compact-row">
                <div><strong class="{{ $payment->type === 'Refund' ? 'negative' : '' }}">{{ $payment->type }} &middot; {{ \App\Support\Format::money($payment->signed_amount) }}</strong><span class="subline">{{ \App\Support\Format::date($payment->payment_date) }} &middot; {{ $orders->firstWhere('id',$payment->order_id)->number }}</span>@if($payment->notes)<span class="subline">{{ $payment->notes }}</span>@endif @if($payment->proof_path)<a class="subline" href="{{ route('payments.proof', $payment) }}">Unduh bukti pembayaran</a>@endif
                    <form method="post" enctype="multipart/form-data" action="{{ route('payments.proof.store', $payment) }}" class="stack gap-10 mt-14">@csrf<label class="field">{{ $payment->proof_path ? 'Ganti bukti' : 'Tambahkan bukti' }}<input type="file" name="proof" accept=".jpg,.jpeg,.png,.pdf" required></label><button class="button small" type="submit">Simpan bukti</button></form>
                </div>
                <form action="{{ route('payments.destroy', $payment) }}" method="post" data-confirm="Hapus catatan {{ $payment->type }} {{ \App\Support\Format::money($payment->amount) }}? {{ $payment->type === 'Refund' ? 'Nilai tagihan dan pembayaran bersih akan dikembalikan.' : 'Saldo order akan diperbarui.' }}">@csrf @method('DELETE')<button class="button small danger" aria-label="Hapus pembayaran {{ $payment->id }}"><x-icon name="trash" /></button>
                </form>
            </div>@endforeach @endif
        </div>
    </section>
    <section class="panel">
        <div class="panel-heading">
            <h2>Catat pembayaran{{ $combined ? ' gabungan' : '' }}</h2>
        </div>
        <div class="panel-pad">@if($total <= $paid)<p class="positive">{{ $invoiceSummary['refunded'] > 0 && $paid === 0 ? 'Seluruh pembayaran sudah direfund.' : 'Tagihan sudah lunas.' }}</p>@endif
            @if($total > $paid || $paid > 0)@include('invoices.payment-form')@endif
        </div>
    </section>
</div>
@endsection
