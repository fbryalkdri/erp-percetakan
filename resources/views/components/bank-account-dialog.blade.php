@props(['target'])
<dialog id="bank-account-dialog" class="panel bank-dialog" aria-labelledby="bank-dialog-title" data-bank-target="{{ $target }}">
    <div class="panel-heading">
        <h2 id="bank-dialog-title">Tambah rekening</h2>
        <button type="button" class="icon-button danger" data-bank-close aria-label="Tutup tambah rekening"><x-icon name="close" /></button>
    </div>
    <form method="post" action="{{ route('bank-accounts.store') }}" data-bank-create>
        @csrf
        <input type="hidden" name="active" value="1">
        <div class="panel-pad stack gap-16">
            <p class="note">Rekening baru langsung dipilih untuk order atau invoice ini.</p>
            <div class="notice error" data-bank-errors role="alert" tabindex="-1" hidden></div>
            <label class="field">Nama bank *<input name="name" required maxlength="120" placeholder="Contoh: BCA atau Bank Mandiri" autofocus></label>
            <label class="field">Nomor rekening *<input name="account" required maxlength="80" inputmode="numeric" autocomplete="off"></label>
            <label class="field">Atas nama *<input name="holder" required maxlength="150" autocomplete="off"></label>
            <div class="actions">
                <button type="submit" class="button primary">Simpan rekening</button>
                <button type="button" class="button danger" data-bank-close>Batal</button>
            </div>
        </div>
    </form>
</dialog>
