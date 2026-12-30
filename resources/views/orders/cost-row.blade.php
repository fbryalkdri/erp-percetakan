@php
    $text = fn (string $key): string => is_scalar($line[$key] ?? null) ? (string) $line[$key] : '';
    $usesUsage = $text('usage_quantity') !== '';
@endphp
<div class="cost-line" data-cost-row>
    <div class="cost-line-main">
        <label class="field"><span class="cost-label">Uraian biaya *</span><input name="cost_lines[{{ $index }}][description]" value="{{ $text('description') }}" maxlength="150" placeholder="Kertas, tinta, sablon, …" required></label>
        <label class="field"><span class="cost-label">Vendor *</span><input name="cost_lines[{{ $index }}][vendor]" value="{{ $text('vendor') }}" maxlength="150" placeholder="Nama vendor" required></label>
        <label class="field"><span class="cost-label">Perkiraan total (Rp)</span><input name="cost_lines[{{ $index }}][estimate]" type="number" inputmode="numeric" min="0" max="1000000000000" value="{{ $text('estimate') }}" placeholder="Opsional" data-cost-estimate></label>
        <button class="icon-button danger cost-remove" type="button" data-remove-cost aria-label="Hapus baris biaya" title="Hapus baris"><x-icon name="trash" /></button>
    </div>
    <div class="cost-line-usage">
        <label class="field"><span class="cost-label">Pemakaian</span><input name="cost_lines[{{ $index }}][usage_quantity]" type="number" inputmode="decimal" min="0.001" max="1000000" step="0.001" value="{{ $text('usage_quantity') }}" placeholder="0" data-cost-qty></label>
        <label class="field"><span class="cost-label">Satuan</span><input name="cost_lines[{{ $index }}][usage_unit]" value="{{ $text('usage_unit') }}" maxlength="30" placeholder="lembar, liter, …" list="cost-unit-options" data-cost-unit></label>
        <span class="cost-operator" aria-hidden="true">&times;</span>
        <label class="field"><span class="cost-label">Harga satuan aktual (Rp)</span><input name="cost_lines[{{ $index }}][actual_unit_cost]" type="number" inputmode="numeric" min="0" max="1000000000" value="{{ $text('actual_unit_cost') }}" placeholder="Belum ada" data-cost-unit-price></label>
        <span class="cost-operator" aria-hidden="true">=</span>
        <label class="field cost-actual"><span class="cost-label">Biaya aktual (Rp)</span><input name="cost_lines[{{ $index }}][actual]" type="number" inputmode="numeric" min="0" max="1000000000000" value="{{ $text('actual') }}" placeholder="Belum ada" data-cost-actual @if($usesUsage) readonly @endif></label>
    </div>
</div>
