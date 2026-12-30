@php
    $availableTypes = $total > $paid ? ['DP', 'Cicilan', 'Pelunasan'] : [];
    if ($paid > 0) {
        $availableTypes[] = 'Refund';
    }
    $selectedType = in_array(old('type'), $availableTypes, true) ? old('type') : ($availableTypes[0] ?? 'DP');
    $refundSelected = $selectedType === 'Refund';
    $paymentValue = fn (string $name, mixed $default = '') => is_scalar(old($name, $default)) ? old($name, $default) : '';
@endphp
<form method="post" enctype="multipart/form-data" action="{{ $combined ? route('invoices.payments.store') : route('orders.payments.store', $orders->first()) }}" data-payment-entry data-balance="{{ max(0, $total - $paid) }}" data-refundable="{{ max(0, $paid) }}">
    @csrf<input type="hidden" name="request_token" value="{{ $paymentValue('request_token', (string) \Illuminate\Support\Str::uuid()) }}">@if($combined)@foreach($orders as $source)<input type="hidden" name="orders[]" value="{{ $source->id }}">@endforeach @endif
    <div class="form-grid">
        <label class="field full"><span data-payment-label>{{ $refundSelected ? 'Nominal refund (Rp)' : 'Nominal diterima (Rp)' }}</span><input type="number" name="amount" min="1" max="{{ max(0, $total - $paid, $paid) }}" required value="{{ $paymentValue('amount') }}" placeholder="Masukkan nominal"></label>
        <label class="field">Jenis<select name="type">@foreach($availableTypes as $kind)<option @selected($selectedType === $kind)>{{ $kind }}</option>@endforeach</select></label>
        <label class="field"><span data-payment-date-label>{{ $refundSelected ? 'Tanggal refund' : 'Tanggal diterima' }}</span><input type="date" name="payment_date" required value="{{ $paymentValue('payment_date', now()->toDateString()) }}"></label>
        <label class="field full">Catatan<textarea name="notes" maxlength="1000" rows="2">{{ $paymentValue('notes') }}</textarea></label>
        <label class="field full">Foto bukti transfer atau pembayaran (opsional)<input type="file" name="proof" accept=".jpg,.jpeg,.png,.pdf"><span class="note">JPG, PNG, atau PDF; maksimal 8 MB.</span></label>
    </div>
    <p class="note mt-14" data-refund-note @if(!$refundSelected) hidden @endif>Refund mencatat uang yang sudah dikembalikan kepada pelanggan dan mengurangi tagihan sebesar nominal yang sama. Maksimum {{ \App\Support\Format::money($paid) }}.</p>
    <div class="form-footer"><button class="button {{ $refundSelected ? 'danger' : 'primary' }}" type="submit" data-payment-submit>{{ $refundSelected ? 'Catat refund' : 'Catat pembayaran' }}</button>
    </div>
    @if($combined)
    <p class="note mt-14" data-payment-allocation>{{ $refundSelected ? 'Refund dibagi proporsional menurut pembayaran bersih setiap order.' : 'Pembayaran dibagi proporsional menurut sisa tagihan setiap order.' }}</p>@endif
</form>
