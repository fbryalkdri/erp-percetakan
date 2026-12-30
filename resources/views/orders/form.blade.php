@extends('layouts.app')
@section('title', $order->exists ? 'Edit order' : 'Order baru')
@section('breadcrumb', 'Order')
@section('subtitle', $order->exists ? $order->number." \u{00B7} ".$order->customer_name : 'Catat pesanan dan tinjau rincian tagihan sebelum menyimpan.')
@section('actions')<a class="button" href="{{ $order->exists ? route('orders.show', $order) : route('orders.index') }}">Kembali</a>@endsection
@section('content')
@php
    $value = fn ($name, $default = '') => old($name, $order->exists ? ($order->{$name} ?? $default) : ($prefill[$name] ?? $default));
    $productSource = old('product_source', $order->exists ? ($order->product_id ? 'catalog' : 'custom') : ($value('type', 'undangan_produksi') === 'lainnya' ? 'custom' : 'catalog'));
    $selectedAddons = collect(old('addons', $order->exists ? $order->addons->map(fn ($line) => ['id' => $line->addon_id, 'quantity' => $line->quantity])->all() : []))->filter(fn ($line) => !empty($line['id']))->keyBy('id');
    $selectedRentals = collect(old('rentals', []))->filter(fn ($line) => !empty($line['id']))->keyBy('id');
    $additionalItems = collect(old('additional_items', $order->additional_items ?? []))
        ->filter(fn (mixed $line): bool => is_array($line))
        ->map(fn (array $line): array => array_map(fn (mixed $value): mixed => is_scalar($value) ? $value : '', \Illuminate\Support\Arr::only($line, ['id', 'product_source', 'fee_scope', 'product_id', 'product_name', 'quantity', 'unit_price', 'unit_cost', 'use_package_pricing'])))
        ->values();
    $paymentUpdates = collect(old('payment_updates', []))
        ->filter(fn (mixed $line): bool => is_array($line) && is_scalar($line['id'] ?? null))
        ->map(fn (array $line): array => ['id' => $line['id'], 'amount' => is_scalar($line['amount'] ?? null) ? $line['amount'] : '', 'original_amount' => is_scalar($line['original_amount'] ?? null) ? $line['original_amount'] : ''])
        ->keyBy('id');
    $selectedProduct = $products->firstWhere('id', (int) $value('product_id'));
    $mainPackage = $order->exists && $order->product_id === $selectedProduct?->id ? ($order->package_pricing ?? $selectedProduct?->package_pricing) : $selectedProduct?->package_pricing;
    $useMainPackage = old('use_package_pricing', $order->exists ? $order->package_pricing !== null : $mainPackage !== null);
    $formData = ['editing' => $order->exists, 'prefilled' => !empty($prefill), 'hasOldInput' => session()->hasOldInput(), 'rentalTotal' => $order->rental_total ?? 0, 'paid' => $order->exists ? $order->paid_total : 0, 'refunded' => $order->exists ? $order->refunded_total : 0, 'productId' => $order->product_id, 'packageSnapshot' => $order->package_pricing, 'additionalPackageSnapshots' => collect($order->additional_items ?? [])->keyBy('id')->map(fn (array $item): array => ['product_id' => $item['product_id'], 'package_pricing' => $item['package_pricing'] ?? null]), 'products' => $products->map(fn ($product) => ['id' => $product->id, 'uses_tiers' => \App\Models\Product::usesPriceTiers($product->type), 'package_pricing' => $product->package_pricing, 'tiers' => $product->tiers->map(fn ($tier) => $tier->only(['min_quantity','max_quantity','unit_price','unit_cost']))])];
@endphp
<script type="application/json" id="order-form-data">@json($formData)</script>
<form id="order-form" method="post" action="{{ $order->exists ? route('orders.update', $order) : route('orders.store') }}" data-create-url="{{ route('orders.create') }}" data-conflicts-url="{{ route('orders.conflicts') }}" data-order-id="{{ $order->id }}">
    @csrf @if($order->exists) @method('PUT')<input type="hidden" name="version" value="{{ $order->version }}">@else<input type="hidden" name="request_token" value="{{ $errors->has('request_token') ? (string) \Illuminate\Support\Str::uuid() : old('request_token', (string) \Illuminate\Support\Str::uuid()) }}">@endif
    <nav class="form-steps" aria-label="Bagian form order" data-form-steps>
        <a href="#order-step-customer"><span class="form-step-number">1</span>Pelanggan</a>
        <a href="#order-step-product"><span class="form-step-number">2</span>Produk</a>
        <a href="#order-step-extras"><span class="form-step-number">3</span>Tambahan</a>
        <a href="#order-step-invoice"><span class="form-step-number">4</span>Invoice</a>
    </nav>
    <div class="form-layout">
        <div class="stack">

            <section class="panel form-step" id="order-step-customer" aria-labelledby="order-step-customer-title">
                <div class="panel-heading">
                    <h2 id="order-step-customer-title"><span class="form-step-number">1</span>Pelanggan & acara</h2><span class="small muted">Wajib diisi *</span>
                </div>
                <div class="panel-pad form-grid">

                    <label class="field">Nama pelanggan *<input name="customer_name" required maxlength="150" value="{{ $value('customer_name') }}" autocomplete="name" placeholder="Nama pelanggan atau pasangan">@error('customer_name')<span class="field-error">{{ $message }}</span>@enderror</label>

                    <label class="field">Nomor telepon<input name="phone" maxlength="40" value="{{ $value('phone') }}" autocomplete="tel" inputmode="tel" placeholder="08&hellip;"></label>

                    <label class="field">Tanggal order *<input type="date" name="order_date" required max="{{ today()->toDateString() }}" value="{{ old('order_date', $order->order_date?->format('Y-m-d') ?? today()->toDateString()) }}"><small>Untuk order lama, isi tanggal pelanggan memesan agar masuk ke bulan yang benar.</small>@error('order_date')<span class="field-error">{{ $message }}</span>@enderror</label>

                    <label class="field">Tanggal acara<input type="date" name="event_date" value="{{ old('event_date', $order->event_date?->format('Y-m-d') ?? ($prefill['event_date'] ?? '')) }}"><small>Boleh dikosongkan jika belum ditentukan. Dapat diubah melalui Edit Order.</small>@error('event_date')<span class="field-error">{{ $message }}</span>@enderror</label>

                </div>
            </section>

            <section class="panel form-step" id="order-step-product" aria-labelledby="order-step-product-title">
                <div class="panel-heading">
                    <h2 id="order-step-product-title"><span class="form-step-number">2</span>Produk & harga</h2><a class="small" href="{{ route('products.index') }}">Kelola katalog</a>
                </div>
                <div class="panel-pad form-grid">

                    <label class="field full">Jenis produk *<select name="type" @if($order->exists) data-fixed-type @endif>@foreach(config('contoh.types') as $key => $type)<option value="{{ $key }}" @selected($value('type', 'undangan_produksi') === $key) @disabled($order->exists && $order->type !== $key)>{{ $type['label'] }}</option>@endforeach</select></label>

                    @php($designerRequired = $order->exists ? $order->acc_workflow !== null : true)

                    <label class="field full" data-design-owner-field data-required="{{ $designerRequired ? '1' : '0' }}">Penanggung jawab desain{{ $designerRequired ? ' *' : '' }}<input name="design_owner" maxlength="150" value="{{ $value('design_owner') }}" placeholder="Nama desainer, internal atau eksternal" autocomplete="off">@error('design_owner')<span class="field-error">{{ $message }}</span>@enderror<small>Khusus Undangan Produksi. Nama ini tampil di kartu dan detail order pada setiap tahap.</small></label>

                    <label class="field full">Pilihan barang *<select name="product_source" required><option value="catalog" @selected($productSource === 'catalog')>Produk katalog</option><option value="custom" @selected($productSource === 'custom')>Barang custom</option></select><small>Pilih barang custom untuk mengisi nama dan harga sendiri pada jenis order ini.</small>@error('product_source')<span class="field-error">{{ $message }}</span>@enderror</label>

                    <label class="field full" data-catalog-product @if($productSource === 'custom') hidden @endif>Produk katalog *<select name="product_id" @disabled($productSource === 'custom') @if($productSource !== 'custom') required @endif><option value="">Pilih produk</option>@foreach($products as $product)<option value="{{ $product->id }}" data-type="{{ $product->type }}" @selected((int)$value('product_id') === $product->id)>{{ $product->name }}{{ !$product->active ? ' (nonaktif)' : '' }}</option>@endforeach</select><small data-tier-hint>Harga otomatis mengikuti kuantitas pada katalog.</small>@error('product_id')<span class="field-error">{{ $message }}</span>@enderror</label>

                    <div class="notice field full" data-conflict-warning role="status" hidden>
                    </div>

                    <label class="field full" data-custom-product @if($productSource !== 'custom') hidden @endif>Nama barang custom *<input name="product_name" maxlength="180" value="{{ $value('product_name') }}" @if($productSource === 'custom') required @endif placeholder="Contoh: Undangan digital desain khusus atau hampers">@error('product_name')<span class="field-error">{{ $message }}</span>@enderror</label>

                    <label class="field">Kuantitas *<input type="number" name="quantity" min="1" max="1000000" required value="{{ $value('quantity', 1) }}"></label>

                    <label class="field">Harga satuan (Rp) *<input type="number" name="unit_price" min="1" max="1000000000" required value="{{ $value('unit_price') }}"></label>

                    <label class="field">Biaya / HPP satuan (Rp)<input type="number" name="unit_cost" min="0" max="1000000000" value="{{ $value('unit_cost', 0) }}"><small>Biaya internal, tidak dicetak pada invoice.</small></label>
                    <fieldset class="field full" data-main-package @disabled(!$mainPackage || $productSource === 'custom') @if(!$mainPackage || $productSource === 'custom') hidden @endif>
                        <input type="hidden" name="use_package_pricing" value="0"><input type="hidden" name="package_quote" data-main-package-quote value="{{ $mainPackage ? $mainPackage['quantity'].':'.$mainPackage['price'] : '' }}"><label class="check-label"><input type="checkbox" name="use_package_pricing" value="1" data-main-package-toggle @checked($useMainPackage)>Gunakan harga paket</label>
                        <p class="note" data-main-package-note></p>
                        @error('use_package_pricing')<span class="field-error">{{ $message }}</span>@enderror
                    </fieldset>

                </div>
            </section>

            <section class="panel" data-supplier-costs hidden>
                <div class="panel-heading">
                    <h2>Biaya & jadwal Mitra</h2><span class="small muted">Internal</span>
                </div>
                <div class="panel-pad form-grid">@foreach(['supplier_express_cost' => 'Express pemasok (Rp)', 'supplier_addon_cost' => 'Add-on pemasok (Rp)', 'supplier_shipping_cost' => 'Ongkir pemasok (Rp)'] as $key => $label)
                    <label class="field">{{ $label }}<input type="number" name="{{ $key }}" value="{{ $value($key, 0) }}" min="0" max="1000000000"></label>@endforeach
                    <label class="field">Estimasi tiba Kota Contoh<input type="date" name="estimated_arrival_date" value="{{ old('estimated_arrival_date', $order->estimated_arrival_date?->format('Y-m-d')) }}"></label>
                    <label class="field">Estimasi selesai Mitra<input type="date" name="mitra_due_date" value="{{ old('mitra_due_date', $order->mitra_due_date?->format('Y-m-d')) }}"></label>
                </div>
            </section>

            @php($openExtras = $errors->any())
            <section class="panel form-step" id="order-step-extras" aria-labelledby="order-step-extras-title">
                <div class="panel-heading">
                    <h2 id="order-step-extras-title"><span class="form-step-number">3</span>Tambahan</h2><span class="small muted">Opsional</span>
                </div>
                <div class="panel-pad option-groups">
                    <details class="option-group" data-option-group="items" @if($openExtras || $additionalItems->isNotEmpty()) open @endif aria-labelledby="additional-items-heading">
                        <summary><span class="option-title" id="additional-items-heading">Barang tambahan</span><span class="option-status @if($additionalItems->isNotEmpty()) is-active @endif" data-option-status>{{ $additionalItems->isNotEmpty() ? $additionalItems->count().' barang' : 'Belum ada' }}</span></summary>
                        <div class="option-body stack gap-16">
                            <p class="note">Tambahkan barang katalog atau custom ke invoice yang sama. Fee / biaya internal seperti komisi hanya mengurangi laba perusahaan, tanpa menambah tagihan pelanggan.</p>
                            <input type="hidden" name="additional_items" value="">
                            <div data-additional-items class="stack gap-16">
                                @foreach($additionalItems as $index => $item)
                                    @include('orders._additional-item', ['item' => $item, 'index' => $index, 'manualPrice' => true])
                                @endforeach
                            </div>
                            <p class="note" data-additional-empty @if($additionalItems->isNotEmpty()) hidden @endif>Belum ada barang tambahan.</p>
                            <p class="note" data-additional-status role="status" aria-live="polite">{{ $additionalItems->count() }} / 50 barang tambahan</p>
                            <p class="notice" data-additional-override hidden>Total khusus sedang digunakan sebagai total invoice. Periksa nilainya setelah menambah barang, atau kosongkan Total khusus untuk mengikuti perhitungan otomatis. Fee internal tetap menjadi biaya perusahaan.</p>
                            @error('additional_items')<p class="field-error">{{ $message }}</p>@enderror
                <template id="additional-item-template">@include('orders._additional-item', ['item' => ['product_source' => 'catalog', 'quantity' => 1, 'unit_cost' => 0], 'index' => '__INDEX__', 'manualPrice' => false])</template>
                            <div><button type="button" class="button small" data-add-item><x-icon name="plus" />Tambah barang</button></div>
                        </div>
                    </details>

                    <details class="option-group" data-option-group="addons" @if($openExtras || $selectedAddons->isNotEmpty()) open @endif>
                        <summary><span class="option-title">Add-on</span><span class="option-status @if($selectedAddons->isNotEmpty()) is-active @endif" data-option-status>{{ $selectedAddons->isNotEmpty() ? $selectedAddons->count().' dipilih' : 'Tidak dipakai' }}</span></summary>
                        <div class="option-body">
                    @forelse($addons as $addon)@php($snapshot = $order->exists ? $order->addons->firstWhere('addon_id', $addon->id) : null)
                    <div class="line-option" data-addon-option data-price="{{ $snapshot?->unit_price ?? $addon->unit_price }}">
                        <div class="line-label">
                            <label class="check-label"><input type="checkbox" name="addons[{{ $addon->id }}][id]" value="{{ $addon->id }}" @checked($selectedAddons->has($addon->id))>{{ $snapshot?->name ?? $addon->name }}</label><span class="line-price">{{ \App\Support\Format::money($snapshot?->unit_price ?? $addon->unit_price) }} / unit</span>
                        </div><input type="number" name="addons[{{ $addon->id }}][quantity]" min="1" max="1000000" value="{{ $selectedAddons->get($addon->id)['quantity'] ?? 1 }}" aria-label="Kuantitas {{ $addon->name }}">
                    </div>@empty
                    <p class="note">Belum ada add-on. Anda dapat menambahkannya melalui Kelola Add-on.</p>@endforelse
                            <p class="mt-12"><a class="small" href="{{ route('addons.index') }}">Kelola add-on</a></p>
                        </div>
                    </details>

                    <details class="option-group" data-option-group="express" @if($openExtras || (float) $value('express_percent', 0) > 0) open @endif>
                        <summary><span class="option-title">Layanan express</span><span class="option-status @if((float) $value('express_percent', 0) > 0) is-active @endif" data-option-status>{{ (float) $value('express_percent', 0) > 0 ? ($value('express_name') ?: 'Express').' · '.$value('express_percent').'%' : 'Reguler' }}</span></summary>
                        <div class="option-body form-grid">
                    <label class="field">Layanan<select data-express-service><option value="0">Reguler</option>@foreach(config('contoh.express') as $service)<option value="{{ $service['percent'] }}" data-label="{{ $service['name'] }}" @selected($value('express_name') === $service['name'])>{{ $service['name'] }} &middot; {{ $service['days'] }} hari kerja</option>@endforeach</select><input type="hidden" name="express_name" value="{{ $value('express_name') }}"></label>
                    <label class="field">Biaya express (%)<input type="number" name="express_percent" min="0" max="100" step="0.01" value="{{ $value('express_percent', 0) }}"></label>
                    <p class="note field full">Priority I&ndash;III: durasi tidak termasuk desain dan revisi. Biaya express dikenakan pada produk dan add-on.</p>
                        </div>
                    </details>

                    @php($existingRentals = $order->exists ? $order->rentalBookings->count() : 0)
                    <details class="option-group" data-option-group="rental" data-existing="{{ $existingRentals }}" @if($openExtras || $existingRentals || $selectedRentals->isNotEmpty()) open @endif>
                        <summary><span class="option-title">Rental / peminjaman wadah</span><span class="option-status @if($existingRentals || $selectedRentals->isNotEmpty()) is-active @endif" data-option-status>{{ ($existingRentals + $selectedRentals->count()) ? ($existingRentals + $selectedRentals->count()).' wadah' : 'Tidak dipakai' }}</span></summary>
                        <div class="option-body">
                    @if($order->exists)@forelse($order->rentalBookings as $booking)
                    <div class="summary-row"><span>{{ $booking->item->name }} &times; {{ $booking->quantity }}</span><span>{{ \App\Support\Format::money($booking->quantity * $booking->unit_price) }}</span>
                    </div>@empty
                    <p class="note">Order ini tidak memiliki rental.</p>@endforelse
                    <p class="note">Pengembalian dan pengelolaan peminjaman tersedia di Sewa Tempat.</p>
                    @else @forelse($rentalItems as $item)
                    <div class="line-option" data-rental-option data-price="{{ $item->unit_price }}">
                        <div class="line-label">
                            <label class="check-label"><input type="checkbox" name="rentals[{{ $item->id }}][id]" value="{{ $item->id }}" @checked($selectedRentals->has($item->id))>{{ $item->name }}</label><span class="line-price">{{ \App\Support\Format::money($item->unit_price) }} / unit &middot; {{ $item->available }} tersedia</span>
                        </div><input type="number" name="rentals[{{ $item->id }}][quantity]" min="1" max="1000000" value="{{ $selectedRentals->get($item->id)['quantity'] ?? 1 }}" aria-label="Kuantitas {{ $item->name }}">
                    </div>@empty
                    <p class="note">Belum ada inventaris rental. Tambahkan wadah di Sewa Tempat bila diperlukan.</p>@endforelse @endif
                            <p class="mt-12"><a class="small" href="{{ route('rentals.index') }}">Inventaris</a></p>
                        </div>
                    </details>
                </div>
            </section>

            <section class="panel form-step" id="order-step-invoice" aria-labelledby="order-step-invoice-title">
                <div class="panel-heading">
                    <h2 id="order-step-invoice-title"><span class="form-step-number">4</span>Invoice & catatan</h2>
                </div>
                <div class="panel-pad form-grid">
                    <label class="field full">Catatan order<textarea name="notes" maxlength="5000" placeholder="Spesifikasi, permintaan pelanggan, atau catatan pekerjaan">{{ $value('notes') }}</textarea></label>
                    <div class="field full">
                        <label for="order-bank">Rekening pada invoice</label>
                        <select id="order-bank" name="bank_key"><option value="">Belum dipilih</option>@foreach($banks as $key => $bank)<option value="{{ $key }}" @selected($value('bank_key') === $key)>{{ $bank['name'] }} &middot; {{ $bank['account'] }}</option>@endforeach</select>
                        <div class="actions"><button type="button" class="button small" data-bank-open aria-controls="bank-account-dialog"><x-icon name="plus" />Tambah rekening</button><a class="small" href="{{ route('bank-accounts.index') }}" target="_blank" rel="noopener">Kelola rekening</a></div>
                        @error('bank_key')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                    <details class="option-group field full" @if($value('total_override') !== '' && $value('total_override') !== null) open @endif>
                        <summary><span class="option-title">Total khusus</span><span class="option-status @if($value('total_override') !== '' && $value('total_override') !== null) is-active @endif">{{ $value('total_override') !== '' && $value('total_override') !== null ? 'Dipakai' : 'Perhitungan normal' }}</span></summary>
                        <div class="option-body">
                    <label class="field full">{{ $order->refunded_total > 0 ? 'Total khusus sebelum refund (Rp)' : 'Total khusus (Rp)' }}<input type="number" name="total_override" min="0" max="1000000000000" value="{{ $value('total_override') }}" placeholder="Kosongkan untuk memakai perhitungan normal"><small>Selisih total ditampilkan sebagai penyesuaian pada invoice. Refund dikurangkan setelah perhitungan harga.</small></label>
                        </div>
                    </details>
                </div>
            </section>
        </div>
        <aside class="stack sticky-summary">
            <section class="panel">
                <div class="panel-heading">
                    <h2>Ringkasan tagihan</h2>
                </div>
                <div class="panel-pad">
                    <div class="summary-row"><span>Produk</span><span data-total="base">Rp0</span>
                    </div>
                    <div class="summary-row"><span>Add-on</span><span data-total="addon">Rp0</span>
                    </div>
                    <div class="summary-row"><span>Express</span><span data-total="express">Rp0</span>
                    </div>
                    <div class="summary-row"><span>Rental</span><span data-total="rental">Rp0</span>
                    </div>
                    <div class="summary-row" data-customer-fee-summary hidden><span>Tambahan biaya pelanggan (lama)</span><span data-total="customer_fee">Rp0</span></div>
                    <div class="summary-row muted"><span>Penyesuaian</span><span data-total="adjustment">Rp0</span>
                    </div>
                    @if($order->refunded_total > 0)<div class="summary-row negative"><span>Pengurang tagihan (refund)</span><span data-total="refund">{{ \App\Support\Format::money(-$order->refunded_total) }}</span></div>@endif
                    <div class="summary-total"><span>Total</span><strong data-total="total">Rp0</strong>
                    </div>
                    <div class="summary-divider"></div>
                    <div data-fee-summary>
                    <div class="summary-row negative"><span>Fee internal (pengurang laba)</span><span data-total="fee">Rp0</span></div>
                    <p class="note">Fee masuk biaya internal / HPP. Total tagihan pelanggan tetap.</p>
                    <div class="summary-divider">
                    </div>
                    </div>
                    <label class="field">Target DP (Rp)<input type="number" name="dp_target" min="0" max="1000000000000" value="{{ $value('dp_target') }}"><small data-dp-percent>50% dari total</small></label>
                    @if(!$order->exists)
                    <div class="summary-divider">
                    </div>
                    @php($initialPayment = old('initial_payment', old('dp_received') ? 'DP' : 'none'))
                    <label class="field">Pembayaran saat order dibuat<select name="initial_payment" aria-controls="initial-payment-fields" required><option value="none" @selected($initialPayment === 'none')>Belum ada pembayaran</option><option value="DP" @selected($initialPayment === 'DP')>Terima DP</option><option value="Pelunasan" @selected($initialPayment === 'Pelunasan')>Lunaskan sekarang</option></select><small>Pilih DP atau pelunasan setelah uang diterima.</small>@error('initial_payment')<span class="field-error">{{ $message }}</span>@enderror</label>
                    <div class="stack mt-16" id="initial-payment-fields" data-dp-fields @if(!in_array($initialPayment, ['DP', 'Pelunasan'], true)) hidden @endif>
                        <div class="summary-row"><span>Nominal diterima</span><strong data-total="initial_payment_amount">Rp0</strong></div>
                        <div class="summary-row"><span>Sisa setelah pembayaran</span><strong data-total="initial_balance">Rp0</strong></div>
                        <label class="field">Tanggal uang diterima<input type="date" name="payment_date" value="{{ old('payment_date', now()->toDateString()) }}" @disabled(!in_array($initialPayment, ['DP', 'Pelunasan'], true)) @if(in_array($initialPayment, ['DP', 'Pelunasan'], true)) required @endif>@error('payment_date')<span class="field-error">{{ $message }}</span>@enderror</label>
                        <label class="field">Catatan pembayaran<textarea name="payment_notes" maxlength="1000" @disabled(!in_array($initialPayment, ['DP', 'Pelunasan'], true))>{{ old('payment_notes') }}</textarea></label>
                    </div>@else
                    <div class="summary-divider"></div>
                    <div class="stack gap-16">
                        @forelse($order->payments as $payment)
                        @php($submittedPayment = $paymentUpdates->get($payment->id))
                        <label class="field">{{ $order->payments->count() === 1 ? 'Sudah dibayar (Rp)' : $payment->type.' (Rp)' }}
                            <input type="hidden" name="payment_updates[{{ $loop->index }}][id]" value="{{ $payment->id }}">
                            <input type="hidden" name="payment_updates[{{ $loop->index }}][original_amount]" value="{{ $submittedPayment['original_amount'] ?? $payment->amount }}">
                            <input type="number" name="payment_updates[{{ $loop->index }}][amount]" data-payment-amount data-payment-direction="{{ $payment->type === 'Refund' ? '-1' : '1' }}" min="1" max="1000000000000" step="1" required value="{{ $submittedPayment['amount'] ?? $payment->amount }}">
                            <small>{{ $payment->type }} &middot; {{ \App\Support\Format::date($payment->payment_date) }}</small>
                            @error('payment_updates.'.$loop->index.'.amount')<span class="field-error">{{ $message }}</span>@enderror
                        </label>
                        @empty
                        <p class="note">Belum ada pembayaran. <a href="{{ route('orders.show', $order) }}">Catat pembayaran</a> melalui detail order.</p>
                        @endforelse
                    </div>
                    @if($order->payments->isNotEmpty())<p class="note mt-14">Koreksi nominal di atas akan memperbarui invoice dan keuangan setelah disimpan.</p>@endif
                    @error('payment_updates')<p class="field-error mt-14">{{ $message }}</p>@enderror
                    <p class="field-error mt-14" data-payment-error role="alert" hidden>Total pembayaran tidak boleh melebihi total tagihan.</p>
                    <div class="summary-row mt-16"><span>Total sudah dibayar</span><span data-total="paid">{{ \App\Support\Format::money($order->paid_total) }}</span>
                    </div>
                    <div class="summary-row"><span>Sisa tagihan</span><strong data-total="balance">{{ \App\Support\Format::money($order->balance) }}</strong>
                    </div>@endif
                    <button class="button primary w-full mt-22" type="submit">{{ $order->exists ? 'Simpan perubahan' : 'Simpan order' }}</button>
                    <p class="note mt-14">Target DP merupakan rencana pembayaran. Uang masuk dicatat saat pembayaran diterima.</p>
                </div>
            </section>@if(!$order->exists)
            <div>
                <p class="small muted" data-draft-status>Draft tersimpan otomatis saat Anda mengisi form.</p><button type="button" class="button quiet small danger" data-reset-draft>Reset draft</button>
            </div>@endif
        </aside>
    </div>
    <div class="form-savebar" data-form-savebar>
        <div><span class="small muted">Total tagihan</span><strong data-total="total">Rp0</strong></div>
        <button class="button primary" type="submit">{{ $order->exists ? 'Simpan perubahan' : 'Simpan order' }}</button>
    </div>
</form>
<x-bank-account-dialog target="order-bank" />
@endsection
