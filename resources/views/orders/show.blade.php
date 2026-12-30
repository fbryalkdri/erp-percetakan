@extends('layouts.app')
@section('title', $order->number)
@section('breadcrumb', 'Order / Detail')
@section('subtitle', $order->type_label)
@section('actions')<a class="button" href="{{ route('orders.edit', $order) }}">Edit order</a><a class="button primary" href="{{ route('orders.invoice', $order) }}"><x-icon name="print" />Invoice</a>@endsection
@section('content')
@php
    $stages = config('contoh.types.'.$order->type.'.stages');
@endphp
<div class="stage-track" aria-label="Tahap pekerjaan">@foreach($stages as $stage)<span class="stage-step {{ $stage === $order->current_stage ? 'current' : (array_search($stage,$stages) < array_search($order->current_stage,$stages) ? 'past' : '') }}">{{ $stage }}</span>@endforeach
</div>
@if($order->deadline)
<div class="notice {{ in_array($order->deadline['level'], ['late','danger'], true) ? 'error' : ($order->deadline['level'] === 'warning' ? 'warning' : '') }}"><strong>{{ $order->deadline['label'] }} &middot; {{ \App\Support\Format::date($order->deadline['date']) }}</strong><span>{{ $order->deadline['caption'] }}</span>
</div>@endif
<div class="two-columns">
    <div class="stack">
        <section class="panel panel-pad">
            <div class="section-bar">
                <div>
                    <h2 class="detail-title">{{ $order->customer_name }}</h2>
                    <p>{{ $order->phone ?: 'Nomor telepon belum diisi' }}</p>
                </div><span class="card-badges">@if($order->has_down_payment)<span class="badge good">DP tercatat</span>@endif<span class="badge {{ $order->balance <= 0 ? 'good' : 'warning' }}">{{ $order->payment_status }}</span></span>
            </div>
            @if($order->design_stale)<p class="deadline-line danger">Design belum diperbarui selama 24 jam.</p>@endif
            <dl class="detail-grid">
            <div><dt>Tanggal acara</dt><dd>{{ \App\Support\Format::eventDate($order->event_date) }}</dd>
            </div>
            <div><dt>Produk</dt><dd>{{ $order->product_name }}</dd>
            </div>
            <div><dt>Kuantitas</dt><dd>{{ number_format($order->quantity,0,',','.') }} unit</dd>
            </div>
            <div><dt>Nomor invoice</dt><dd>{{ $order->display_invoice_number }}</dd>
            </div>
            <div><dt>Tanggal order</dt><dd>{{ \App\Support\Format::date($order->order_date ?? $order->created_at) }}</dd>
            </div>
            <div><dt>Diinput</dt><dd>{{ \App\Support\Format::date($order->created_at) }}</dd>
            </div>
            <div><dt>Tahap diperbarui</dt><dd>{{ \App\Support\Format::date($order->stage_updated_at, 'd M Y H:i') }} · {{ $order->stage_duration }} di tahap ini</dd>
            </div></dl>
            <form action="{{ route('orders.stage', $order) }}" method="post" class="filter-bar m-0" @if($order->type === 'undangan_produksi' && $order->current_stage !== 'ACC') data-acc-stage-form data-acc-flow="{{ $order->acc_workflow !== null ? 'new' : 'legacy' }}" data-order-label="{{ $order->number }} · {{ $order->customer_name }}" @endif>@csrf @method('PATCH')<input type="hidden" name="version" value="{{ $order->version }}">
                <label class="field flex-1">Tahap pekerjaan<select name="stage">@foreach($stages as $stage)<option @selected($order->current_stage === $stage)>{{ $stage }}</option>@endforeach</select></label><button class="button self-end">Ubah tahap</button>
            </form>
        </section>
        @if($order->type === 'undangan_produksi')
            @include('orders.production')
            @include('orders.acc-duration-dialog')
        @endif
        <section class="panel">
            <div class="panel-heading">
                <h2>Rincian pesanan</h2>
            </div>
            <div class="panel-pad">
                <div class="summary-row"><span>{{ $order->product_name }} &times; {{ $order->quantity }} @include('orders.package-pricing-note', ['quantity' => $order->quantity, 'unitPrice' => $order->unit_price, 'packagePricing' => $order->package_pricing])</span><strong>{{ \App\Support\Format::money($order->product_subtotal) }}</strong>
                </div>@foreach($order->additional_items ?? [] as $item)
                @continue(($item['product_source'] ?? '') === 'fee' && ($item['fee_scope'] ?? 'customer') === 'internal')
                @if(($item['product_source'] ?? '') === 'fee')
                <div class="summary-row"><span>Tambahan biaya: {{ $item['product_name'] }}</span><span>{{ \App\Support\Format::money($item['unit_price']) }}</span></div>
                @else
                <div class="summary-row"><span>{{ $item['product_name'] }} &times; {{ $item['quantity'] }} @include('orders.package-pricing-note', ['quantity' => $item['quantity'], 'unitPrice' => $item['unit_price'], 'packagePricing' => $item['package_pricing'] ?? null])</span><span>{{ \App\Support\Format::money(\App\Services\Pricing::productTotal($item['quantity'], $item['unit_price'], $item['package_pricing'] ?? null)) }}</span></div>
                @endif
                @endforeach @foreach($order->addons as $addon)
                <div class="summary-row"><span>{{ $addon->name }} &times; {{ $addon->quantity }}</span><span>{{ \App\Support\Format::money($addon->quantity * $addon->unit_price) }}</span>
                </div>@endforeach @if($order->express_total > 0)
                <div class="summary-row"><span>{{ $order->express_name ?: 'Express' }} ({{ $order->express_percent }}%)</span><span>{{ \App\Support\Format::money($order->express_total) }}</span>
                </div>@endif @foreach($order->rentalBookings as $booking)
                <div class="summary-row"><span>Rental &middot; {{ $booking->item->name }} &times; {{ $booking->quantity }}</span><span>{{ \App\Support\Format::money($booking->quantity * $booking->unit_price) }}</span>
                </div>@endforeach @if($order->grand_total + $order->refunded_total !== $order->normal_total)
                <div class="summary-row"><span>Penyesuaian harga</span><span>{{ \App\Support\Format::money($order->grand_total + $order->refunded_total - $order->normal_total) }}</span>
                </div>@endif
                @if($order->refunded_total > 0)<div class="summary-row negative"><span>Pengurang tagihan (refund)</span><span>{{ \App\Support\Format::money(-$order->refunded_total) }}</span></div>@endif
                <div class="summary-total"><span>Total tagihan</span><strong>{{ \App\Support\Format::money($order->grand_total) }}</strong>
                </div>@if($order->notes)
                <div class="summary-divider">
                </div>
                <h3>Catatan</h3>
                <p class="note whitespace-pre-wrap mt-8">{{ $order->notes }}</p>@endif
            </div>
        </section>
        @if($order->type === 'undangan_reseller')
        <section class="panel panel-pad">
            <h2>Jadwal pemasok</h2><dl class="detail-grid">
            <div><dt>Target tiba H-14</dt><dd>{{ \App\Support\Format::eventDate($order->event_date?->copy()->subDays(14)) }}</dd>
            </div>
            <div><dt>Estimasi tiba</dt><dd>{{ \App\Support\Format::date($order->estimated_arrival_date) }}</dd>
            </div>
            <div><dt>Selesai Mitra</dt><dd>{{ \App\Support\Format::date($order->mitra_due_date) }}</dd>
            </div></dl><a href="{{ route('orders.edit', $order) }}" class="button small">Ubah estimasi</a>
        </section>@endif
        @if($order->rentalBookings->isNotEmpty())
        <section class="panel">
            <div class="panel-heading">
                <h2>Peminjaman wadah</h2><a class="small" href="{{ route('rentals.index') }}">Sewa Tempat</a>
            </div>
            <div class="panel-pad">@foreach($order->rentalBookings as $booking)
                <div class="compact-row">
                    <div><strong>{{ $booking->item->name }} &middot; {{ $booking->quantity }} unit</strong><span class="subline">{{ $booking->returned_at ? 'Kembali '.\App\Support\Format::date($booking->returned_at) : ($booking->item->category === 'hantaran' && $order->event_date ? "Belum kembali \u{00B7} Target ".\App\Support\Format::date($order->event_date->copy()->addDays(4)) : 'Belum kembali') }}</span>
                    </div>@if(!$booking->returned_at)
                    <form method="post" action="{{ route('rentals.return', $booking) }}" data-confirm="Tandai seluruh {{ $booking->quantity }} unit {{ $booking->item->name }} sudah kembali?" data-confirm-button="Ya, sudah kembali">@csrf @method('PATCH')<button class="button small">Sudah kembali</button>
                    </form>@else<span class="badge good">Kembali</span>@endif
                </div>@endforeach
            </div>
        </section>@endif
        @include('orders.cost-lines')
        @if($order->cost_lines === null)
        <details class="panel panel-pad"><summary>Rincian HPP dari biaya produk</summary>
        <div class="mt-16">
            <div class="summary-row"><span>Biaya produk</span><span>{{ \App\Support\Format::money($order->quantity * $order->unit_cost) }}</span>
            </div>
            @foreach($order->additional_items ?? [] as $item)@if(($item['product_source'] ?? '') !== 'fee')<div class="summary-row"><span>Biaya {{ $item['product_name'] }}</span><span>{{ \App\Support\Format::money($item['quantity'] * $item['unit_cost']) }}</span></div>@endif @endforeach
            @foreach($order->additional_items ?? [] as $item)@if(($item['product_source'] ?? '') === 'fee' && ($item['fee_scope'] ?? 'customer') === 'internal')<div class="summary-row"><span>Fee internal: {{ $item['product_name'] }}</span><span>{{ \App\Support\Format::money($item['unit_price']) }}</span></div>@endif @endforeach
            <div class="summary-row"><span>Biaya add-on</span><span>{{ \App\Support\Format::money($order->addons->sum(fn ($line) => $line->quantity * $line->unit_cost)) }}</span>
            </div>
            <div class="summary-row"><span>Express / add-on / ongkir pemasok</span><span>{{ \App\Support\Format::money($order->supplier_express_cost + $order->supplier_addon_cost + $order->supplier_shipping_cost) }}</span>
            </div>
            <div class="summary-total"><span>Total HPP</span><strong>{{ \App\Support\Format::money($order->hpp) }}</strong>
            </div>
            <div class="summary-row"><span>Estimasi laba order</span><strong class="{{ $order->grand_total - $order->hpp < 0 ? 'negative' : 'positive' }}">{{ \App\Support\Format::money($order->grand_total - $order->hpp) }}</strong></div>
            <p class="note">Total tagihan dikurangi HPP, termasuk fee internal. Pengeluaran operasional terpisah belum termasuk.</p>
        </div></details>
        @endif
    </div>
    <aside class="stack">
        <section class="panel">
            <div class="panel-heading">
                <h2>Pembayaran pelanggan</h2>
            </div>
            <div class="panel-pad">
                <div class="summary-row"><span>Total tagihan</span><span>{{ \App\Support\Format::money($order->grand_total) }}</span>
                </div>
                <div class="summary-row"><span>Target DP</span><span>{{ \App\Support\Format::money($order->dp_target) }}</span>
                </div>
                <div class="summary-row"><span>{{ $order->refunded_total > 0 ? 'Pembayaran bersih' : 'Sudah dibayar' }}</span><span>{{ \App\Support\Format::money($order->paid_total) }}</span>
                </div>
                @if($order->refunded_total > 0)<div class="summary-row negative"><span>Total dana dikembalikan</span><span>{{ \App\Support\Format::money(-$order->refunded_total) }}</span></div>@endif
                <div class="summary-total"><span>Sisa tagihan</span><strong>{{ \App\Support\Format::money($order->balance) }}</strong>
                </div>
                <div class="summary-divider">
                </div>@forelse($order->payments as $payment)
                @php
                    $paymentErrors = $errors->getBag('payment_'.$payment->id);
                    $paymentValues = ['amount' => $payment->amount, 'payment_date' => $payment->payment_date->toDateString(), 'original_amount' => $payment->amount, 'original_payment_date' => $payment->payment_date->toDateString()];
                    if ($paymentErrors->any()) {
                        foreach ($paymentValues as $field => $default) {
                            $submitted = old('payment_update.'.$field, $default);
                            $paymentValues[$field] = is_scalar($submitted) ? $submitted : '';
                        }
                    }
                @endphp
                <div class="stack gap-10 mt-16" id="payment-{{ $payment->id }}">
                    <div class="summary-row">
                        <div><strong>{{ $payment->type }}</strong><div class="small muted">{{ \App\Support\Format::date($payment->payment_date) }}</div>@if($payment->proof_path)<a class="small" href="{{ route('payments.proof', $payment) }}">Unduh bukti</a>@endif</div>
                        <span class="{{ $payment->type === 'Refund' ? 'negative' : '' }}">{{ \App\Support\Format::money($payment->signed_amount) }}</span>
                    </div>
                    <form method="post" enctype="multipart/form-data" action="{{ route('payments.proof.store', $payment) }}" class="actions">
                        @csrf
                        <label class="field">{{ $payment->proof_path ? 'Ganti bukti pembayaran' : 'Tambahkan bukti pembayaran' }}<input type="file" name="proof" accept=".jpg,.jpeg,.png,.pdf" required></label>
                        <button class="button small" type="submit">Simpan bukti</button>
                    </form>
                    <details @if($paymentErrors->any()) open @endif>
                        <summary class="small" aria-label="Ubah pembayaran {{ $payment->type }} tanggal {{ \App\Support\Format::date($payment->payment_date) }}">Ubah pembayaran</summary>
                        <form id="payment-edit-{{ $payment->id }}" method="post" action="{{ route('orders.payments.update', [$order, $payment]) }}" class="stack gap-16 mt-14">
                            @csrf @method('PATCH')
                            <input type="hidden" name="payment_update[original_amount]" value="{{ $paymentValues['original_amount'] }}">
                            <input type="hidden" name="payment_update[original_payment_date]" value="{{ $paymentValues['original_payment_date'] }}">
                            @if($paymentErrors->any())
                            <div class="notice error" role="alert"><div><strong>Pembayaran belum diperbarui.</strong><ul>@foreach($paymentErrors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div></div>
                            @endif
                            <div class="form-grid">
                                <label class="field">{{ $payment->type === 'Refund' ? 'Nominal refund (Rp)' : 'Nominal pembayaran (Rp)' }}<input type="number" name="payment_update[amount]" min="1" max="{{ max(0, ($payment->type === 'Refund' ? $order->paid_total : $order->grand_total - $order->paid_total) + $payment->amount) }}" step="1" required value="{{ $paymentValues['amount'] }}"></label>
                                <label class="field">Tanggal diterima<input type="date" name="payment_update[payment_date]" required value="{{ $paymentValues['payment_date'] }}"></label>
                            </div>
                            <p class="note">Mengoreksi catatan ini akan memperbarui saldo, invoice, dan laporan keuangan sesuai tanggal pembayaran.</p>
                            <div class="actions"><button type="submit" class="button primary small">Simpan pembayaran</button></div>
                        </form>
                    </details>
                </div>@empty
                <p class="note">Belum ada pembayaran.</p>@endforelse
            </div>
        </section>
        <section class="panel">
            <div class="panel-heading">
                <h2>Catat pembayaran</h2>
            </div>
            <div class="panel-pad">@if($order->balance <= 0)<p class="positive">{{ $order->refunded_total > 0 && $order->paid_total === 0 ? 'Seluruh pembayaran sudah direfund.' : 'Tagihan sudah lunas.' }}</p>@endif
                @if($order->balance > 0 || $order->paid_total > 0)@include('invoices.payment-form', ['combined' => false, 'orders' => collect([$order]), 'total' => $order->grand_total, 'paid' => $order->paid_total])@endif
            </div>
        </section>
        <section class="panel">
            <div class="panel-heading">
                <h2>Order pelanggan yang sama</h2>
            </div>
            <div class="panel-pad">@php($otherOrders = $related->reject(fn ($other) => $other->is($order)))@forelse($otherOrders as $other)
                <div class="compact-row">
                    <div><a href="{{ route('orders.show', $other) }}">{{ $other->number }}</a><span class="subline">{{ $other->type_label }}</span>
                    </div><span class="small">{{ \App\Support\Format::money($other->grand_total) }}</span>
                </div>@empty
                <p class="note">Belum ada order lain untuk pelanggan dan tanggal acara ini.</p>@endforelse
                <div class="stack gap-10 mt-16"><a class="button" href="{{ route('orders.create', ['customer_name' => $order->customer_name, 'phone' => $order->phone, 'event_date' => $order->event_date?->toDateString()]) }}"><x-icon name="plus" />Order lain</a>@if($related->count() > 1)<a class="button" href="{{ route('invoices.combined', ['orders' => $related->modelKeys()]) }}">Invoice gabungan</a>@endif
                </div>
            </div>
        </section>
    </aside>
</div>
<div class="danger-zone">
    @if($order->payments->isNotEmpty())
    <p class="note"><strong>Riwayat pembayaran dipertahankan.</strong> Order yang memiliki pembayaran atau refund tidak dapat dihapus. Gunakan koreksi pembayaran atau refund agar laporan keuangan tetap sesuai.</p>
    @else
    <p class="note">Order tanpa pembayaran dapat dihapus beserta add-on dan rinciannya. Peminjaman wadah tetap tercatat.</p>
    <form action="{{ route('orders.destroy', $order) }}" method="post" data-confirm="Hapus order {{ $order->number }} beserta rinciannya? Tindakan ini tidak dapat dibatalkan. Peminjaman wadah tetap tercatat.">@csrf @method('DELETE')<button class="button danger"><x-icon name="trash" />Hapus order</button>
    </form>
    @endif
</div>
@endsection
