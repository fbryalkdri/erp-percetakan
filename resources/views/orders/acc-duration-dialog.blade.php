<dialog class="panel acc-dialog" data-acc-dialog aria-labelledby="acc-dialog-title">
    <form method="dialog" data-acc-dialog-form>
        <div class="panel-heading">
            <h2 id="acc-dialog-title">Pindah ke ACC</h2>
            <button type="button" class="icon-button" data-acc-dialog-cancel aria-label="Tutup"><x-icon name="close" /></button>
        </div>
        <div class="panel-pad stack gap-16">
            <p class="note" data-acc-dialog-order>Tentukan berapa lama pelanggan dapat memeriksa dan menyetujui desain.</p>
            <fieldset class="acc-duration-options" data-acc-duration-options>
                <legend>Durasi persetujuan desain</legend>
                @foreach([6 => '6 jam', 12 => '12 jam', 24 => '24 jam', 48 => '2 hari', 72 => '3 hari'] as $hours => $label)
                    <label class="acc-duration-chip"><input type="radio" name="acc_choice" value="{{ $hours }}" @checked($hours === 24)><span>{{ $label }}</span></label>
                @endforeach
                <label class="acc-duration-chip"><input type="radio" name="acc_choice" value="custom"><span>Lainnya</span></label>
            </fieldset>
            <label class="field" data-acc-custom hidden>Durasi (jam)
                <input type="number" min="1" max="8760" step="1" inputmode="numeric" placeholder="Contoh: 36" data-acc-custom-hours>
                <small>1 sampai 8760 jam.</small>
            </label>
            <p class="small muted">Waktu dihitung sejak order masuk ACC. Kartu berubah kuning setelah 12 jam dan merah saat sisa waktu 6 jam atau kurang.</p>
            <label class="checkbox-line acc-legacy" data-acc-legacy hidden><input type="checkbox" data-acc-legacy-skip> Order lama: tetap pakai alur lama tanpa PIN dan tanda tangan</label>
            <p class="field-error" data-acc-dialog-error role="alert" hidden></p>
            <div class="actions">
                <button type="submit" class="button primary" value="confirm">Pindah ke ACC</button>
                <button type="button" class="button" data-acc-dialog-cancel>Batal</button>
            </div>
        </div>
    </form>
</dialog>
