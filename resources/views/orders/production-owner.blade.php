{{-- Designer and production location. Shown first outside ACC, and after the approval work while the order waits in ACC. --}}
<form action="{{ route('orders.production', $order) }}" method="post" class="stack gap-16 production-owner">
    @csrf
    @method('PATCH')
    <input type="hidden" name="version" value="{{ $order->version }}">
    <div class="form-grid">
        <label class="field">Penanggung jawab design{{ $newFlow ? ' *' : '' }}
            <input name="design_owner" maxlength="150" value="{{ old('design_owner', $order->design_owner) }}" placeholder="Nama desainer" @required($newFlow)>
            @error('design_owner')<span class="field-error">{{ $message }}</span>@enderror
        </label>
        <label class="field">Sedang diproses di
            <select name="production_vendor">
                <option value="">Pilih lokasi produksi</option>
                @foreach(config('contoh.production_vendors') as $vendor)
                    <option @selected($order->production_vendor === $vendor)>{{ $vendor }}</option>
                @endforeach
            </select>
        </label>
    </div>
    <div class="actions">
        <button class="button" type="submit">Simpan penanggung jawab dan lokasi</button>
        @if($order->current_stage === 'Design')
            <button class="button" type="submit" name="design_progress" value="1">Catat pembaruan design</button>
        @endif
    </div>
    @if($order->current_stage === 'Design')
        <p class="note">Tekan <strong>Catat pembaruan design</strong> setiap ada progres agar peringatan 24 jam tidak muncul.</p>
    @endif
</form>
