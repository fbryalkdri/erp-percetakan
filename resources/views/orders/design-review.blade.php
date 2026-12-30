@php
    $pending = $review['status'] === 'pending' && $order->current_stage === 'ACC';
    $signatureRequired = $signatureRequired ?? false;
    $deadlineText = ($deadlineAt ?? null)
        ? \App\Support\Format::date(\Carbon\Carbon::parse($deadlineAt), 'd M Y, H:i')
        : \App\Support\Format::date(\Carbon\Carbon::parse($review['deadline']));
    $heading = match (true) {
        $pending => 'Periksa desain undangan Anda',
        $review['status'] === 'approved' => 'Desain final sudah disetujui.',
        $review['status'] === 'revision' => 'Permintaan revisi sudah diterima.',
        default => 'Hubungi admin untuk melanjutkan persetujuan.',
    };
    $step = 0;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="description" content="Periksa dan setujui desain undangan order {{ $order->number }}.">
    <title>Persetujuan Desain · {{ $order->number }}</title>
    <link rel="stylesheet" href="{{ asset('contoh.css') }}?v={{ filemtime(public_path('contoh.css')) }}">
    <link rel="stylesheet" href="{{ asset('contoh-acc.css') }}?v={{ filemtime(public_path('contoh-acc.css')) }}">
    @unless(str_starts_with($review['mime'], 'image/'))
    <script src="{{ asset('vendor/pdfjs/pdf.min.js') }}?v={{ is_file(public_path('vendor/pdfjs/pdf.min.js')) ? filemtime(public_path('vendor/pdfjs/pdf.min.js')) : '1' }}" defer></script>
    <script src="{{ asset('contoh-pdf.js') }}?v={{ is_file(public_path('contoh-pdf.js')) ? filemtime(public_path('contoh-pdf.js')) : '1' }}" defer></script>
    @endunless
    <script src="{{ asset('contoh-review.js') }}?v={{ filemtime(public_path('contoh-review.js')) }}" defer></script>
</head>
<body class="acc-page">
    <header class="acc-top">
        <div class="acc-wrap acc-top-row">
            <x-contoh-logo class="acc-logo" />
            <span class="acc-top-meta">Order {{ $order->number }}</span>
        </div>
    </header>
    <main class="acc-wrap acc-main">
        <div class="acc-intro">
            <h1>{{ $heading }}</h1>
            @if($pending)
                <p class="acc-lede">Setujui jika semua sudah benar, atau minta revisi di bagian bawah.</p>
                <p class="acc-deadline" @if($deadlineAt ?? null) data-review-deadline="{{ $deadlineAt }}" @endif><x-icon name="clock" />Batas ACC {{ $deadlineText }}</p>
            @elseif($review['status'] === 'revision')
                <p class="acc-lede">Admin Contoh akan mengirim tautan untuk desain versi berikutnya.</p>
            @endif
        </div>

        <div class="acc-layout">
            <section class="acc-proof" aria-labelledby="design-heading">
                <h2 id="design-heading" class="visually-hidden">Desain final</h2>
                @if(str_starts_with($review['mime'], 'image/'))
                    <a class="acc-sheet" href="{{ $fileLink }}" target="_blank" rel="noopener noreferrer" data-zoom aria-label="Perbesar desain final">
                        <img src="{{ $fileLink }}" alt="Desain final order {{ $order->number }}">
                        <span class="acc-zoom-chip" aria-hidden="true"><x-icon name="zoom-in" />Perbesar</span>
                    </a>
                    <p class="acc-caption">Ketuk gambar untuk memperbesar. File ini akan digunakan untuk mencetak.</p>
                @else
                    <div class="acc-pdf" data-pdf-preview data-src="{{ $fileLink }}" data-label="Desain final order {{ $order->number }}"
                        data-worker="{{ asset('vendor/pdfjs/pdf.worker.min.js') }}?v={{ is_file(public_path('vendor/pdfjs/pdf.worker.min.js')) ? filemtime(public_path('vendor/pdfjs/pdf.worker.min.js')) : '1' }}" data-fonts="{{ asset('vendor/pdfjs/standard_fonts') }}/">
                        <div class="acc-pdf-pages" data-pdf-pages></div>
                        <p class="acc-caption acc-pdf-status" data-pdf-status role="status" hidden></p>
                        <div class="acc-sheet acc-sheet--file" data-pdf-fallback>
                            <p data-pdf-message>Desain final berupa file PDF.</p>
                            <a class="acc-button" href="{{ $fileLink }}" target="_blank" rel="noopener noreferrer">Buka desain final (PDF)</a>
                        </div>
                        <p class="acc-caption" data-pdf-note hidden>Ketuk desain untuk memperbesar. File ini akan digunakan untuk mencetak.</p>
                    </div>
                @endif
            </section>

            <div class="acc-flow">
                <section class="acc-section">
                    <div class="acc-title">@if($pending)<span class="acc-num" aria-hidden="true">{{ ++$step }}</span>@endif<h2>Detail pesanan</h2></div>
                    <dl class="acc-facts">
                        <div><dt>Tipe</dt><dd>{{ $review['product'] }}</dd></div>
                        <div><dt>Jumlah</dt><dd>{{ number_format($review['quantity'], 0, ',', '.') }} pcs</dd></div>
                        <div><dt>Tanggal acara</dt><dd>{{ $review['event_date'] ? \App\Support\Format::date(\Carbon\Carbon::parse($review['event_date'])) : 'Belum ditentukan' }}</dd></div>
                        <div><dt>Estimasi kirim</dt><dd>{{ $review['shipping_date'] ? \App\Support\Format::date(\Carbon\Carbon::parse($review['shipping_date'])) : 'Belum ditentukan' }}</dd></div>
                    </dl>
                    @if($review['production_days'] ?? null)<p class="acc-note">Masa produksi {{ $review['production_days'] }} hari kerja dihitung sejak pelunasan.</p>@endif
                    @if($review['finishing_notes'])
                        <div class="acc-finishing"><h3>Catatan finishing</h3><p class="whitespace-pre-wrap">{{ $review['finishing_notes'] }}</p></div>
                    @endif
                </section>

                @if($pending)
                    <form action="{{ $link }}" method="post" class="acc-form" data-design-approval @if($signatureRequired) enctype="multipart/form-data" data-signature-required @endif>
                        @csrf
                        <input type="hidden" name="design_version" value="{{ $designVersion }}">
                        @if($errors->any())
                            <div class="acc-alert" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                        @endif
                        <section class="acc-section">
                            <div class="acc-title"><span class="acc-num" aria-hidden="true">{{ ++$step }}</span><h2>Cek sebelum menyetujui</h2></div>
                            <div class="acc-checks">
                                @foreach(config('contoh.design_checklist') as $key => $label)
                                    <label class="acc-check"><input type="checkbox" name="checklist[{{ $key }}]" value="1" @checked(is_array(old('checklist')) && old('checklist.'.$key) === '1')><span>{{ $label }}</span></label>
                                @endforeach
                            </div>
                        </section>

                        @if($signatureRequired)
                            <section class="acc-section">
                                <div class="acc-title"><span class="acc-num" aria-hidden="true">{{ ++$step }}</span><h2>Data penerima</h2></div>
                                <label class="acc-field">Nama lengkap *<input name="recipient" value="{{ is_string(old('recipient')) ? old('recipient') : $review['recipient'] }}" maxlength="150" autocomplete="name" required></label>
                                <label class="acc-field">Alamat kirim lengkap *<textarea name="address" maxlength="1000" rows="3" autocomplete="street-address" required>{{ is_string(old('address')) ? old('address') : $review['address'] }}</textarea></label>
                                <label class="acc-check acc-check--confirm"><input type="checkbox" name="address_confirmed" value="1" required @checked(old('address_confirmed') === '1') data-address-confirm><span>Nama dan alamat kirim di atas sudah benar.</span></label>
                            </section>
                            <section class="acc-section">
                                <div class="acc-section-head">
                                    <div class="acc-title"><span class="acc-num" aria-hidden="true">{{ ++$step }}</span><h2>Tanda tangan</h2></div>
                                    <button type="button" class="acc-text-button" data-signature-clear>Hapus</button>
                                </div>
                                <p class="acc-note" id="signature-help">Tanda tangani dengan jari atau mouse di kotak ini sebagai bukti persetujuan.</p>
                                <canvas class="signature-pad" width="600" height="220" data-signature-pad role="img" aria-label="Kotak tanda tangan" aria-describedby="signature-help"></canvas>
                                <input type="file" name="signature_image" accept="image/png" class="visually-hidden" tabindex="-1" aria-hidden="true" data-signature-file>
                                <p class="acc-helper is-error" data-signature-error role="alert" hidden>Tanda tangan wajib diisi sebelum menyetujui desain.</p>
                            </section>
                        @else
                            <section class="acc-section">
                                <div class="acc-title"><span class="acc-num" aria-hidden="true">{{ ++$step }}</span><h2>Alamat kirim</h2></div>
                                <p>{{ $review['recipient'] }}@if($review['shipping_phone'])<br>{{ $review['shipping_phone'] }}@endif<br>{{ $review['address'] ?: 'Alamat belum diisi' }}</p>
                                <details class="acc-more">
                                    <summary>Ubah alamat</summary>
                                    <div class="acc-more-body">
                                        <label class="acc-field">Nama penerima <input name="recipient" value="{{ $review['recipient'] }}" maxlength="150" autocomplete="name"></label>
                                        <label class="acc-field">No. HP <input name="shipping_phone" value="{{ $review['shipping_phone'] }}" maxlength="40" inputmode="tel" autocomplete="tel"></label>
                                        <label class="acc-field">Alamat lengkap <textarea name="address" maxlength="1000" autocomplete="street-address">{{ $review['address'] }}</textarea></label>
                                    </div>
                                </details>
                            </section>
                        @endif

                        <div class="acc-submit">
                            <p class="acc-note">Pesanan dicetak sesuai desain yang disetujui. Ajukan revisi sebelum pelunasan jika masih ada perubahan.</p>
                            <button class="acc-button" type="submit" name="decision" value="approve">Setujui desain final</button>
                            <p class="acc-progress" data-checked-count aria-live="polite">Centang semua poin sebelum menyetujui desain.</p>
                        </div>

                        <details class="acc-more acc-revise">
                            <summary>Minta revisi</summary>
                            <div class="acc-more-body">
                                <label class="acc-field">Bagian yang perlu direvisi <textarea name="revision_notes" maxlength="2000">{{ is_string(old('revision_notes')) ? old('revision_notes') : '' }}</textarea></label>
                                <button class="acc-button acc-button--secondary" type="submit" name="decision" value="revise" formnovalidate>Kirim permintaan revisi</button>
                            </div>
                        </details>
                    </form>
                @elseif($review['status'] === 'revision' && ($review['revision_notes'] ?? null))
                    <section class="acc-section">
                        <h2>Catatan revisi Anda</h2>
                        <p class="whitespace-pre-wrap">{{ $review['revision_notes'] }}</p>
                    </section>
                @endif

                @if($signatureLink ?? null)
                    <section class="acc-section acc-record">
                        <h2>Bukti persetujuan</h2>
                        <dl class="acc-facts acc-facts--single">
                            <div><dt>Disetujui oleh</dt><dd>{{ $review['recipient'] }}</dd></div>
                            @if($review['decided_at'] ?? null)<div><dt>Waktu</dt><dd>{{ \App\Support\Format::date(\Carbon\Carbon::parse($review['decided_at']), 'd M Y, H:i') }}</dd></div>@endif
                            <div><dt>Alamat kirim</dt><dd class="whitespace-pre-wrap">{{ $review['address'] }}</dd></div>
                        </dl>
                        <a class="acc-signature" href="{{ $signatureLink }}" target="_blank" rel="noopener noreferrer" data-zoom aria-label="Perbesar tanda tangan">
                            <img src="{{ $signatureLink }}" alt="Tanda tangan persetujuan {{ $review['recipient'] }}">
                        </a>
                    </section>
                @endif
            </div>
        </div>
        <p class="acc-help">Butuh bantuan? <a href="https://wa.me/{{ preg_replace('/\D/', '', config('contoh.business.phone')) }}" rel="noreferrer">Chat admin CONTOH</a></p>
    </main>
    <dialog class="acc-zoom" data-zoom-dialog aria-label="Pratinjau gambar">
        <div class="acc-zoom-bar">
            <output class="acc-zoom-level" data-zoom-level>100%</output>
            <div class="acc-zoom-tools">
                <button type="button" class="acc-zoom-button" data-zoom-out aria-label="Perkecil"><x-icon name="minus" /></button>
                <button type="button" class="acc-zoom-button" data-zoom-in aria-label="Perbesar"><x-icon name="plus" /></button>
                <button type="button" class="acc-zoom-button" data-zoom-fit aria-label="Pas layar"><x-icon name="fit" /></button>
                <button type="button" class="acc-zoom-button acc-zoom-close" data-zoom-close aria-label="Tutup"><x-icon name="close" /></button>
            </div>
        </div>
        <div class="acc-zoom-stage" data-zoom-stage>
            <img class="acc-zoom-image" data-zoom-image alt="" draggable="false">
        </div>
        <p class="acc-zoom-hint" data-zoom-hint>Cubit atau ketuk dua kali untuk memperbesar, lalu geser untuk melihat detail.</p>
    </dialog>
</body>
</html>
