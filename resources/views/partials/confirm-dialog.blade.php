{{-- Replaces the browser's confirm() box. Filled and opened by contoh.js (ask()); lives outside <main> so live page updates keep it. --}}
<dialog class="confirm-dialog" data-confirm-dialog aria-labelledby="confirm-dialog-title" aria-describedby="confirm-dialog-body">
    <form method="dialog" class="confirm-dialog-card">
        <span class="confirm-dialog-icon" aria-hidden="true">
            <span data-confirm-icon="danger"><x-icon name="trash" /></span>
            <span data-confirm-icon="default"><x-icon name="check" /></span>
        </span>
        <div class="confirm-dialog-text">
            <h2 id="confirm-dialog-title" data-confirm-title></h2>
            <p id="confirm-dialog-body" data-confirm-body></p>
        </div>
        <div class="confirm-dialog-actions">
            <button class="button" type="submit" value="cancel" data-confirm-cancel>Batal</button>
            <button class="button primary" type="submit" value="ok" data-confirm-ok>Lanjutkan</button>
        </div>
    </form>
</dialog>
