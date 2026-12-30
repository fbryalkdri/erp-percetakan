@php
    $costLines = old('cost_lines', $order->cost_lines ?? [[]]);
    $costLines = is_array($costLines) && count($costLines) ? array_slice(array_values($costLines), 0, 50) : [[]];
    $lineActual = function ($line): ?int {
        if (! is_array($line)) return null;
        if (is_numeric($line['usage_quantity'] ?? null)) {
            return is_numeric($line['actual_unit_cost'] ?? null) ? (int) round((float) $line['usage_quantity'] * (int) $line['actual_unit_cost']) : null;
        }
        return is_numeric($line['actual'] ?? null) ? (int) $line['actual'] : null;
    };
    $savedEstimate = array_sum(array_map(fn ($line) => is_array($line) && is_numeric($line['estimate'] ?? null) ? (int) $line['estimate'] : 0, $costLines));
    $savedActual = array_sum(array_map(fn ($line) => $lineActual($line) ?? 0, $costLines));
    $profit = $order->grand_total - $order->hpp;
    $filledLines = array_filter($costLines, fn ($line) => is_array($line) && collect($line)->filter(fn ($value) => is_scalar($value) && trim((string) $value) !== '')->isNotEmpty());
    $missingActual = collect($filledLines)->contains(fn ($line) => $lineActual($line) === null);
@endphp
<section class="panel cost-panel">
    <div class="panel-heading">
        <h2>Biaya vendor / HPP</h2>
        <span class="cost-heading-meta">@if($order->hpp_is_pending)<span class="badge warning">HPP belum final</span>@endif<span class="small muted" data-cost-count>{{ count($filledLines) ? count($filledLines).' baris' : 'Belum diisi' }}</span></span>
    </div>
    <div class="panel-pad stack gap-16">
        @if($order->cost_lines === null)
            <p class="note">Catat bahan dan jasa yang dipakai per vendor, misalnya kertas dari Asia Mandiri atau sablon dari Vendor Sablon. Setelah disimpan, HPP order dihitung dari biaya aktual pada daftar ini.</p>
        @endif
        <form action="{{ route('orders.costs', $order) }}" method="post" class="stack gap-16" data-cost-form>
            @csrf
            @method('PUT')
            <input type="hidden" name="version" value="{{ $order->version }}">
            <p class="small muted cost-help">Isi <strong>pemakaian &times; harga satuan aktual</strong>, misalnya 100 lembar &times; Rp2.500; biaya aktual dihitung otomatis. Untuk biaya borongan, kosongkan pemakaian dan isi biaya aktual langsung.</p>
            <datalist id="cost-unit-options"><option value="lembar"><option value="pcs"><option value="rim"><option value="meter"><option value="liter"><option value="kg"><option value="set"><option value="paket"></datalist>
            <div class="stack gap-10" data-cost-rows>
                @foreach($costLines as $line)
                    @include('orders.cost-row', ['index' => $loop->index, 'line' => is_array($line) ? $line : []])
                @endforeach
            </div>
            <template data-cost-template>
                @include('orders.cost-row', ['index' => '__ROW__', 'line' => []])
            </template>
            <div><button type="button" class="button small" data-add-cost><x-icon name="plus" />Tambah baris biaya</button></div>
            <div class="cost-summary">
                <div class="summary-row"><span>Total perkiraan</span><span data-cost-total="estimate">{{ \App\Support\Format::money($savedEstimate) }}</span></div>
                <div class="summary-row"><span>Total biaya aktual</span><span data-cost-total="actual">{{ \App\Support\Format::money($savedActual) }}</span></div>
                <p class="small muted" data-cost-missing @unless($missingActual) hidden @endunless>Ada baris tanpa biaya aktual. HPP hanya menjumlahkan biaya aktual yang sudah diisi; isi biaya aktual (boleh Rp0) agar HPP final.</p>
                <div class="summary-total"><span>Total HPP tersimpan</span><strong>{{ \App\Support\Format::money($order->hpp) }}</strong></div>
                @if($order->cost_lines !== null)
                <div class="summary-row"><span>Estimasi laba order</span><strong class="{{ $profit < 0 ? 'negative' : 'positive' }}">{{ \App\Support\Format::money($profit) }}</strong></div>
                <p class="small muted">Total tagihan dikurangi HPP tersimpan. Pengeluaran operasional belum termasuk.</p>
                @endif
            </div>
            <div class="actions"><button class="button primary">Simpan biaya vendor</button></div>
        </form>
    </div>
</section>
