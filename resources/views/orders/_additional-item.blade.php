@php
    $source = $item['product_source'] ?? (!empty($item['product_id']) ? 'catalog' : 'custom');
    $manualSource = $source !== 'catalog';
    $isFee = $source === 'fee';
    $selectedProductId = (int) ($item['product_id'] ?? 0);
    $savedItem = collect($order->additional_items ?? [])->firstWhere('id', $item['id'] ?? '');
    $legacyCustomerFee = $savedItem && ($savedItem['product_source'] ?? '') === 'fee' && ($savedItem['fee_scope'] ?? 'customer') === 'customer';
    $feeScope = $item['fee_scope'] ?? ($legacyCustomerFee ? 'customer' : 'internal');
    $availablePackage = $savedItem && $savedItem['product_id'] === $selectedProductId ? ($savedItem['package_pricing'] ?? $products->firstWhere('id', $selectedProductId)?->package_pricing) : $products->firstWhere('id', $selectedProductId)?->package_pricing;
    $usePackage = $item['use_package_pricing'] ?? ($savedItem ? !empty($savedItem['package_pricing']) : $availablePackage !== null);
@endphp
<div class="panel panel-pad stack gap-16" data-additional-item data-index="{{ $index }}" data-manual-price="{{ $manualPrice ? '1' : '0' }}" data-legacy-fee="{{ $legacyCustomerFee ? '1' : '0' }}">
    <div class="actions"><strong data-item-heading>{{ $isFee ? ($feeScope === 'internal' ? 'Fee / biaya internal' : 'Tambahan biaya (lama)') : 'Barang tambahan' }}</strong><button type="button" class="button small danger" data-remove-item>{{ $isFee ? 'Hapus fee' : 'Hapus barang' }}</button></div>
    <input type="hidden" name="additional_items[{{ $index }}][id]" value="{{ $item['id'] ?? '' }}">
    @error('additional_items.'.$index.'.id')<p class="field-error">{{ $message }}</p>@enderror
    <div class="form-grid">
        <label class="field full">Pilihan barang / biaya *<select name="additional_items[{{ $index }}][product_source]" data-item-field="product_source" required><option value="catalog" @selected($source === 'catalog')>Produk katalog</option><option value="custom" @selected($source === 'custom')>Barang custom</option><option value="fee" @selected($isFee)>Fee / biaya internal</option></select></label>
        <label class="field full" data-item-fee-scope @if(!$isFee || !$legacyCustomerFee) hidden @endif>Perlakuan fee lama<select name="additional_items[{{ $index }}][fee_scope]" data-item-field="fee_scope" @disabled(!$isFee)><option value="internal" @selected($feeScope === 'internal')>Biaya internal / komisi (mengurangi laba)</option>@if($legacyCustomerFee)<option value="customer" @selected($feeScope === 'customer')>Tambahan tagihan pelanggan (data lama)</option>@endif</select><small>Konversi mengeluarkan fee dari tagihan otomatis. Jika memakai Total khusus, periksa nilainya. Total baru harus tetap mencukupi pembayaran yang tercatat.</small>@error('additional_items.'.$index.'.fee_scope')<span class="field-error">{{ $message }}</span>@enderror</label>
        <label class="field full" data-item-catalog @if($manualSource) hidden @endif>Produk katalog *
            <select name="additional_items[{{ $index }}][product_id]" data-item-field="product_id" @disabled($manualSource) @if(!$manualSource) required @endif>
                <option value="">Pilih produk</option>
                @if($selectedProductId && !$products->contains('id', $selectedProductId))<option value="{{ $selectedProductId }}" selected>{{ $item['product_name'] ?? 'Produk lama' }} (katalog tidak tersedia)</option>@endif
                @foreach($products as $catalogProduct)
                    @if($catalogProduct->active || $catalogProduct->id === $selectedProductId)<option value="{{ $catalogProduct->id }}" @selected($catalogProduct->id === $selectedProductId)>{{ $catalogProduct->name }} &middot; {{ config('contoh.types.'.$catalogProduct->type.'.label', $catalogProduct->type) }}{{ !$catalogProduct->active ? ' (nonaktif)' : '' }}</option>@endif
                @endforeach
            </select>
            @error('additional_items.'.$index.'.product_id')<span class="field-error">{{ $message }}</span>@enderror
        </label>
        <label class="field full" data-item-custom @if(!$manualSource) hidden @endif><span data-item-name-label>{{ $isFee ? 'Nama fee / komisi *' : 'Nama barang custom *' }}</span><input name="additional_items[{{ $index }}][product_name]" data-item-field="product_name" maxlength="180" value="{{ $item['product_name'] ?? '' }}" @disabled(!$manualSource) @if($manualSource) required @endif>@error('additional_items.'.$index.'.product_name')<span class="field-error">{{ $message }}</span>@enderror</label>
        <label class="field" data-item-quantity @if($isFee) hidden @endif>Kuantitas *<input type="number" name="additional_items[{{ $index }}][quantity]" data-item-field="quantity" min="1" max="1000000" required value="{{ $isFee ? 1 : ($item['quantity'] ?? 1) }}" @if($isFee) readonly @endif>@error('additional_items.'.$index.'.quantity')<span class="field-error">{{ $message }}</span>@enderror</label>
        <label class="field"><span data-item-price-label>{{ $isFee ? 'Nominal fee (Rp) *' : 'Harga satuan (Rp) *' }}</span><input type="number" name="additional_items[{{ $index }}][unit_price]" data-item-field="unit_price" min="1" max="1000000000" required value="{{ $item['unit_price'] ?? '' }}">@error('additional_items.'.$index.'.unit_price')<span class="field-error">{{ $message }}</span>@enderror</label>
        <label class="field" data-item-cost @if($isFee) hidden @endif>Biaya / HPP satuan (Rp)<input type="number" name="additional_items[{{ $index }}][unit_cost]" data-item-field="unit_cost" min="0" max="1000000000" value="{{ $isFee ? 0 : ($item['unit_cost'] ?? 0) }}" @disabled($isFee)>@error('additional_items.'.$index.'.unit_cost')<span class="field-error">{{ $message }}</span>@enderror</label>
        <div class="field"><span data-item-subtotal-label>{{ $isFee ? 'Subtotal fee' : 'Subtotal barang' }}</span><strong data-item-subtotal>{{ \App\Support\Format::money(($isFee ? 1 : (int) ($item['quantity'] ?? 1)) * (int) ($item['unit_price'] ?? 0)) }}</strong></div>
        <p class="note field full" data-item-fee-note @if(!$isFee) hidden @endif>{{ $feeScope === 'internal' ? 'Biaya yang ditanggung perusahaan, misalnya komisi mitra. Mengurangi laba melalui HPP, tidak menambah tagihan dan tidak tampil pada invoice pelanggan. Hindari mencatat biaya yang sama lagi sebagai pengeluaran.' : 'Catatan lama ini masih menambah tagihan pelanggan. Pilih biaya internal untuk mengubahnya menjadi pengurang laba setelah memeriksa pembayaran.' }}</p>
        <fieldset class="field full" data-item-package @disabled(!$availablePackage || $manualSource) @if(!$availablePackage || $manualSource) hidden @endif>
            <input type="hidden" name="additional_items[{{ $index }}][use_package_pricing]" value="0"><input type="hidden" name="additional_items[{{ $index }}][package_quote]" data-item-package-quote value="{{ $availablePackage ? $availablePackage['quantity'].':'.$availablePackage['price'] : '' }}"><label class="check-label"><input type="checkbox" name="additional_items[{{ $index }}][use_package_pricing]" value="1" data-item-package-toggle @checked($usePackage)>Gunakan harga paket</label>
            <p class="note" data-item-package-note></p>
            @error('additional_items.'.$index.'.use_package_pricing')<span class="field-error">{{ $message }}</span>@enderror
        </fieldset>
    </div>
</div>
