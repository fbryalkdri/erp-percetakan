<div class="tier-row">
    <label class="field">Minimum<input type="number" name="tiers[{{ $index }}][min_quantity]" min="1" required value="{{ $tier['min_quantity'] }}"></label>
    <label class="field">Maksimum<input type="number" name="tiers[{{ $index }}][max_quantity]" min="1" value="{{ $tier['max_quantity'] ?? '' }}" placeholder="&infin;"></label>
    <label class="field">Harga per undangan (Rp)<input type="number" name="tiers[{{ $index }}][unit_price]" min="1" required value="{{ $tier['unit_price'] }}"></label>
    <label class="field">Biaya per undangan (Rp)<input type="number" name="tiers[{{ $index }}][unit_cost]" min="0" required value="{{ $tier['unit_cost'] }}"></label><button class="icon-button danger remove-tier" type="button" aria-label="Hapus tier" data-remove-tier><x-icon name="close" /></button>
</div>
