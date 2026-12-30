<article class="invoice-sheet invoice-sheet--contoh" aria-label="Dokumen invoice">
    <div class="invoice-document-body">
        <header class="invoice-head">
            <h2 class="invoice-document-title">INVOICE</h2>
            <div class="invoice-logo"><x-contoh-logo /></div>
        </header>

        <div class="invoice-profile">
            <div class="invoice-contact">
                <p class="invoice-tagline">{{ config('contoh.invoice.tagline') }}</p>
                <p>{{ config('contoh.business.address') }}</p>
                @if(config('contoh.business.phone'))<p class="invoice-phone">{{ config('contoh.business.phone') }}</p>@endif
            </div>
            <dl class="invoice-metadata">
                <div><dt>Tanggal invoice</dt><dd>{{ \App\Support\Format::date($first->order_date ?? $first->created_at, 'd F Y') }}</dd></div>
                <div><dt>Nomor invoice</dt><dd>{{ $first->display_invoice_number ?: $first->number }}</dd></div>
            </dl>
        </div>

        <div class="invoice-parties">
            <div class="invoice-customer">
                <h3>Tagihan kepada</h3>
                <p><strong>{{ \App\Support\Format::customerLabel($first->customer_name) }}</strong></p>
                @if($first->phone)<p>{{ $first->phone }}</p>@endif
            </div>
            <div class="invoice-event">
                <h3>Tanggal acara</h3><p>{{ \App\Support\Format::eventDate($first->event_date) }}</p>
                <p class="invoice-order-number">{{ $combined ? 'Gabungan '.$orders->count().' order' : $first->number }}</p>
            </div>
        </div>

        <p class="invoice-scroll-hint no-print" data-scroll-hint>Geser tabel ke kiri untuk melihat harga satuan dan total &rarr;</p>
        <div class="table-wrap invoice-lines-wrap" tabindex="0" role="region" aria-label="Rincian invoice, dapat digeser ke samping">
            <table class="invoice-lines">
                <caption class="invoice-visually-hidden">Rincian produk dan biaya invoice</caption>
                <thead><tr><th scope="col">Deskripsi</th><th scope="col" class="num">Qty</th><th scope="col" class="num">Harga satuan</th><th scope="col" class="num">Total</th></tr></thead>
                <tbody>
                    @foreach($orders as $source)
                        @if($combined)<tr><th scope="rowgroup" colspan="4" class="invoice-order-label">{{ $source->number }} &middot; {{ $source->type_label }}</th></tr>@endif
                        <tr><td>{{ \App\Support\Format::customerLabel($source->product_name) }} @include('orders.package-pricing-note', ['quantity' => $source->quantity, 'unitPrice' => $source->unit_price, 'packagePricing' => $source->package_pricing])</td><td class="num">{{ number_format($source->quantity, 0, ',', '.') }}</td><td class="num nowrap">{{ \App\Support\Format::money($source->unit_price) }}@if($source->package_pricing)<span class="subline">Harga satuan normal</span>@endif</td><td class="num nowrap">{{ \App\Support\Format::money($source->product_subtotal) }}</td></tr>
                        @foreach($source->additional_items ?? [] as $item)
                            @continue(($item['product_source'] ?? '') === 'fee' && ($item['fee_scope'] ?? 'customer') === 'internal')
                            @if(($item['product_source'] ?? '') === 'fee')
                            <tr><td>{{ $item['product_name'] }}<span class="subline">Biaya tambahan</span></td><td class="num">&mdash;</td><td class="num">&mdash;</td><td class="num nowrap">{{ \App\Support\Format::money($item['unit_price']) }}</td></tr>
                            @else
                            <tr><td>{{ $item['product_name'] }} @include('orders.package-pricing-note', ['quantity' => $item['quantity'], 'unitPrice' => $item['unit_price'], 'packagePricing' => $item['package_pricing'] ?? null])</td><td class="num">{{ number_format($item['quantity'], 0, ',', '.') }}</td><td class="num nowrap">{{ \App\Support\Format::money($item['unit_price']) }}@if(!empty($item['package_pricing']))<span class="subline">Harga satuan normal</span>@endif</td><td class="num nowrap">{{ \App\Support\Format::money(\App\Services\Pricing::productTotal($item['quantity'], $item['unit_price'], $item['package_pricing'] ?? null)) }}</td></tr>
                            @endif
                        @endforeach
                        @foreach($source->addons as $addon)
                            <tr><td>{{ $addon->name }}</td><td class="num">{{ number_format($addon->quantity, 0, ',', '.') }}</td><td class="num nowrap">{{ \App\Support\Format::money($addon->unit_price) }}</td><td class="num nowrap">{{ \App\Support\Format::money($addon->quantity * $addon->unit_price) }}</td></tr>
                        @endforeach
                        @if($source->express_total > 0)<tr><td>Express {{ $source->express_name }} ({{ $source->express_percent }}%)</td><td class="num">&mdash;</td><td class="num">&mdash;</td><td class="num nowrap">{{ \App\Support\Format::money($source->express_total) }}</td></tr>@endif
                        @foreach($source->rentalBookings as $booking)
                            <tr><td>Rental &middot; {{ $booking->item->name }}</td><td class="num">{{ number_format($booking->quantity, 0, ',', '.') }}</td><td class="num nowrap">{{ \App\Support\Format::money($booking->unit_price) }}</td><td class="num nowrap">{{ \App\Support\Format::money($booking->quantity * $booking->unit_price) }}</td></tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="invoice-bottom">
            <section class="invoice-instructions" aria-labelledby="invoice-instructions-heading">
                <h3 id="invoice-instructions-heading">Catatan / Instruksi pembayaran</h3>
                <p class="invoice-payment-copy">{{ config('contoh.invoice.payment_instructions') }}</p>
                <p class="mt-8"><strong>Minimal DP 50% dari total tagihan.</strong></p>
                @if($dp > 0)
                    <p class="invoice-target-dp">
                        <strong>{{ $combined ? 'Target DP gabungan' : 'Target DP' }}: {{ \App\Support\Format::money($dp) }}</strong>
                        @if($total > 0)
                            <br><span>{{ number_format($dp / $total * 100, 2, ',', '.') }}% dari total tagihan</span>
                        @endif
                    </p>
                @endif
                @if($combined && request('dp_mode') === 'per_order')
                    <dl class="invoice-dp-targets">@foreach($orders as $source)<div><dt>{{ $source->number }}</dt><dd>{{ \App\Support\Format::money($source->dp_target) }}</dd></div>@endforeach</dl>
                @endif
                @if($bank && isset($bank['account']))
                    <div class="invoice-bank"><p>Pembayaran dapat ditransfer ke:</p><p><strong>{{ $bank['name'] }}: {{ $bank['account'] }}</strong><br>a.n. {{ $bank['holder'] }}</p><p>{{ config('contoh.invoice.transfer_instructions') }}</p></div>
                @endif
            </section>

            <dl class="invoice-totals">
                <div class="invoice-total-line"><dt>Subtotal</dt><dd>{{ \App\Support\Format::money($invoiceSummary['subtotal']) }}</dd></div>
                <div class="invoice-total-line"><dt>Diskon</dt><dd>{{ $invoiceSummary['discount'] > 0 ? "\u{2212}" : '' }}{{ \App\Support\Format::money($invoiceSummary['discount']) }}</dd></div>
                @if($invoiceSummary['surcharge'] > 0)<div class="invoice-total-line"><dt>Penyesuaian tambahan</dt><dd>{{ \App\Support\Format::money($invoiceSummary['surcharge']) }}</dd></div>@endif
                @if($invoiceSummary['refunded'] > 0)<div class="invoice-total-line"><dt>Pengurang tagihan (refund)</dt><dd>{{ \App\Support\Format::money(-$invoiceSummary['refunded']) }}</dd></div>@endif
                <div class="invoice-total-line invoice-grand-total"><dt>Total tagihan</dt><dd>{{ \App\Support\Format::money($total) }}</dd></div>
                <div class="invoice-total-line"><dt>DP diterima</dt><dd>{{ \App\Support\Format::money($invoiceSummary['dp_paid']) }}</dd></div>
                @if($invoiceSummary['other_paid'] > 0)<div class="invoice-total-line"><dt>Cicilan / pelunasan</dt><dd>{{ \App\Support\Format::money($invoiceSummary['other_paid']) }}</dd></div>@endif
                @if($invoiceSummary['refunded'] > 0)<div class="invoice-total-line"><dt>Dana dikembalikan</dt><dd>{{ \App\Support\Format::money(-$invoiceSummary['refunded']) }}</dd></div><div class="invoice-total-line"><dt>Pembayaran bersih</dt><dd>{{ \App\Support\Format::money($paid) }}</dd></div>@endif
                <div class="invoice-total-line invoice-balance">
                    <dt>Sisa tagihan
                        @if($total <= $paid)
                            <span class="invoice-paid-badge">{{ $invoiceSummary['refunded'] > 0 && $total === 0 && $paid === 0 ? 'REFUND PENUH' : 'LUNAS' }}</span>
                        @endif
                    </dt>
                    <dd>{{ \App\Support\Format::money($total - $paid) }}</dd>
                </div>
            </dl>
        </div>

        @if($orders->flatMap->payments->isNotEmpty())
            <section class="invoice-payment">
                <h3>Riwayat pembayaran</h3>
                <table><thead><tr><th scope="col">Tanggal</th><th scope="col">Jenis / order</th><th scope="col" class="num">Nominal</th></tr></thead>
                    <tbody>@foreach($orders->flatMap->payments->sortBy('payment_date') as $payment)<tr><td>{{ \App\Support\Format::date($payment->payment_date) }}</td><td>{{ $payment->type }}@if($combined)<span class="subline">{{ $orders->firstWhere('id', $payment->order_id)->number }}</span>@endif</td><td class="num nowrap {{ $payment->type === 'Refund' ? 'negative' : '' }}">{{ \App\Support\Format::money($payment->signed_amount) }}</td></tr>@endforeach</tbody>
                </table>
            </section>
        @endif
    </div>
    <footer class="invoice-foot">Terima kasih telah mempercayakan hari istimewa Anda kepada Contoh.</footer>
</article>
