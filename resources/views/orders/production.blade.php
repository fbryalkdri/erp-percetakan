@php
    $review = $order->design_review;
    $newFlow = $order->acc_workflow !== null;
    $timing = $order->acc_timing;
    $inAcc = $order->current_stage === 'ACC';
    $currentCycle = $newFlow && isset($review['cycle'], $order->acc_workflow['cycle']) && $review['cycle'] === $order->acc_workflow['cycle'];
    $reviewDeadline = $review && ! $newFlow ? \Carbon\Carbon::parse($review['deadline'])->endOfDay() : null;
    $reviewOpen = $newFlow ? ($currentCycle && $timing && ! $timing['expired']) : ($reviewDeadline && now()->lte($reviewDeadline));
    $designLocked = $order->approved_design_path && $order->grand_total > 0 && $order->balance <= 0;
    $canUploadDesign = $inAcc && ! $designLocked && (! $newFlow || ($timing && ! $timing['expired']));
    $reviewStatus = $review ? match($review['status']) { 'approved' => ['Disetujui pelanggan', 'good'], 'revision' => ['Pelanggan minta revisi', 'danger'], default => ['Menunggu ACC pelanggan', 'warning'] } : null;
    // Only show the signer of the current ACC cycle; the backend keeps the previous approval when a new cycle starts.
    $approval = $currentCycle && ($review['status'] ?? null) === 'approved' ? ($order->acc_workflow['approval'] ?? null) : null;
    $phone = preg_replace('/\D/', '', (string) $order->phone);
    $waPhone = $phone !== '' ? (str_starts_with($phone, '0') ? '62'.substr($phone, 1) : $phone) : '';
    $durations = [6 => '6 jam', 12 => '12 jam', 24 => '24 jam', 48 => '2 hari', 72 => '3 hari'];
    // Steps of the PIN flow, derived only from stored state: a file in this cycle, then the customer's signature.
    $cycleStatus = $currentCycle ? ($review['status'] ?? null) : null;
    $accSteps = [
        ['Unggah desain', in_array($cycleStatus, ['pending', 'approved'], true)],
        ['Kirim tautan dan PIN', $cycleStatus === 'approved'],
        ['Tanda tangan pelanggan', $cycleStatus === 'approved'],
    ];
    $accCurrent = match (true) { $cycleStatus === 'approved' => null, $cycleStatus === 'pending' => 1, default => 0 };
    $showSteps = $newFlow && ($inAcc || $cycleStatus === 'approved');
@endphp
<section class="panel production-panel">
    <div class="panel-heading">
        <h2>Design dan Produksi</h2>
        @if($reviewStatus)<span class="badge {{ $reviewStatus[1] }}">{{ $reviewStatus[0] }}</span>@endif
    </div>
    <div class="panel-pad stack gap-16">
        @unless($inAcc)
            @include('orders.production-owner')
        @endunless

        @if($showSteps)
            <ol class="acc-steps" aria-label="Langkah persetujuan desain">
                @foreach($accSteps as $index => [$label, $done])
                    <li class="acc-step {{ $done ? 'is-done' : '' }}" @if($accCurrent === $index) aria-current="step" @endif>
                        <span class="acc-step-mark" aria-hidden="true">@if($done)<x-icon name="check" />@else{{ $index + 1 }}@endif</span>
                        <span>{{ $label }}</span>
                    </li>
                @endforeach
            </ol>
        @endif

        @if($timing)
            <div class="acc-timer acc-timer--{{ $timing['expired'] ? 'expired' : $timing['color'] }}" data-acc-timer data-started="{{ $timing['started_at'] }}" data-deadline="{{ $timing['deadline_at'] }}" role="status">
                <div class="acc-timer-text">
                    <span class="acc-timer-label">{{ $timing['expired'] ? 'Tenggat ACC sudah lewat' : 'Sisa waktu ACC' }}</span>
                    <strong data-acc-remaining>{{ $timing['expired'] ? 'Akses pelanggan ditutup' : (intdiv($timing['remaining_seconds'], 86400) ? intdiv($timing['remaining_seconds'], 86400).' hari ' : '').intdiv($timing['remaining_seconds'] % 86400, 3600).' jam '.intdiv($timing['remaining_seconds'] % 3600, 60).' menit' }}</strong>
                    <span class="acc-timer-deadline">Tenggat {{ \App\Support\Format::date(\Carbon\Carbon::parse($timing['deadline_at']), 'd M Y H:i') }}</span>
                </div>
                <div class="acc-timer-bar" aria-hidden="true"><span data-acc-progress></span></div>
            </div>
            @if($timing['expired'])
                <form action="{{ route('orders.design.renew', $order) }}" method="post" class="acc-renew">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="version" value="{{ $order->version }}">
                    <div class="acc-renew-text">
                        <h3>Buka lagi akses pelanggan</h3>
                        <p class="note">Tautan dan PIN tetap sama; pelanggan cukup memasukkan PIN lagi.</p>
                    </div>
                    <div class="acc-renew-controls">
                        <label class="field">Durasi tambahan
                            <select name="acc_duration_hours">@foreach($durations as $hours => $label)<option value="{{ $hours }}" @selected($hours === 24)>{{ $label }}</option>@endforeach</select>
                        </label>
                        <button class="button primary" type="submit">Buka akses lagi</button>
                    </div>
                    @error('acc_duration_hours')<span class="field-error">{{ $message }}</span>@enderror
                </form>
            @endif
        @endif

        @if($review && $review['status'] === 'revision' && ($review['revision_notes'] ?? null))
            <div class="acc-revision" role="note">
                <h3>Catatan revisi dari pelanggan</h3>
                <p class="whitespace-pre-wrap">{{ $review['revision_notes'] }}</p>
            </div>
        @endif

        @if($review && $review['status'] === 'pending')
            @if($newFlow && $reviewOpen)
                <div class="acc-share" data-acc-share="{{ route('orders.design.share', $order) }}" data-wa-phone="{{ $waPhone }}" aria-busy="true">
                    <div class="acc-share-head">
                        <h3>Kirim ke pelanggan</h3>
                        <p class="note">Pelanggan membuka desain dengan tautan dan PIN di bawah. Pengiriman tetap dilakukan admin.</p>
                    </div>
                    <div class="acc-share-body">
                        <div class="acc-share-pin">
                            <span class="acc-share-label" id="design-review-pin-label">PIN akses</span>
                            <output class="acc-pin-figure" id="design-review-pin" data-acc-share-pin aria-labelledby="design-review-pin-label"></output>
                            <button class="button small" type="button" data-copy="#design-review-pin" data-copy-message="PIN disalin." disabled data-acc-share-ready><x-icon name="copy" />Salin PIN</button>
                        </div>
                        <figure class="acc-message">
                            <figcaption class="acc-share-label">Pesan untuk {{ $order->customer_name }}@if($order->phone), {{ $order->phone }}@endif</figcaption>
                            <p class="acc-bubble" data-acc-share-bubble><span class="acc-skeleton"></span><span class="acc-skeleton"></span><span class="acc-skeleton is-short"></span></p>
                        </figure>
                    </div>
                    <label class="field acc-share-link">Tautan untuk pelanggan
                        <span class="acc-link-row">
                            <input class="select-text" type="url" readonly id="design-review-link" data-acc-share-link placeholder="Memuat tautan…">
                            <button class="button" type="button" data-copy="#design-review-link" data-copy-message="Tautan ACC disalin." disabled data-acc-share-ready><x-icon name="copy" />Salin tautan</button>
                        </span>
                    </label>
                    <textarea id="design-review-message" class="visually-hidden" readonly tabindex="-1" aria-hidden="true" data-acc-share-message></textarea>
                    <div class="actions">
                        <a class="button primary" target="_blank" rel="noopener" data-acc-share-wa aria-disabled="true">{{ $waPhone ? 'Kirim lewat WhatsApp' : 'Buka WhatsApp' }}</a>
                        <button class="button" type="button" data-copy="#design-review-message" data-copy-message="Pesan berisi tautan dan PIN disalin. Tempel di WhatsApp pelanggan." disabled data-acc-share-ready><x-icon name="copy" />Salin pesan</button>
                        <a class="button quiet" href="#" target="_blank" rel="noopener" data-acc-share-preview hidden>Pratinjau halaman pelanggan</a>
                    </div>
                    <p class="small muted" data-acc-share-status aria-live="polite">@unless($waPhone)Nomor HP pelanggan belum diisi; pilih kontaknya di WhatsApp.@endunless</p>
                </div>
            @elseif(! $newFlow && $reviewOpen)
                <div class="acc-share">
                    <div class="acc-share-head">
                        <h3>Kirim ke pelanggan</h3>
                        <p class="note">Berlaku sampai {{ \App\Support\Format::date($reviewDeadline) }}.</p>
                    </div>
                    <label class="field acc-share-link">Tautan untuk pelanggan
                        <span class="acc-link-row">
                            <input class="select-text" type="url" value="{{ $reviewLink }}" readonly id="design-review-link">
                            <button class="button" type="button" data-copy="#design-review-link" data-copy-message="Tautan ACC disalin. Kirimkan ke pelanggan."><x-icon name="copy" />Salin tautan</button>
                        </span>
                    </label>
                    <div class="actions">
                        <a class="button quiet" href="{{ $reviewLink }}" target="_blank" rel="noopener">Pratinjau halaman pelanggan</a>
                    </div>
                </div>
            @elseif(! $newFlow)
                <p class="note">Tautan persetujuan sudah kedaluwarsa pada {{ \App\Support\Format::date($reviewDeadline) }}. Kirim ulang desain untuk membuat tautan baru.</p>
            @endif
        @endif

        @if(!$newFlow && $inAcc && in_array($review['status'] ?? null, [null, 'pending'], true))
            <form action="{{ route('orders.design.renew', $order) }}" method="post" class="acc-renew">
                @csrf
                @method('PATCH')
                <input type="hidden" name="version" value="{{ $order->version }}">
                <div class="acc-renew-text">
                    <h3>Aktifkan ACC dengan PIN</h3>
                    <p class="note">Pelanggan membuka desain dengan PIN, mengisi nama, lalu menandatangani persetujuan. Bagikan tautan baru setelah diaktifkan.</p>
                </div>
                <div class="acc-renew-controls">
                    <label class="field">Durasi ACC
                        <select name="acc_duration_hours">@foreach($durations as $hours => $label)<option value="{{ $hours }}" @selected($hours === 24)>{{ $label }}</option>@endforeach</select>
                    </label>
                    <button class="button" type="submit">Aktifkan</button>
                </div>
                @error('acc_duration_hours')<span class="field-error">{{ $message }}</span>@enderror
                @error('version')<span class="field-error">{{ $message }}</span>@enderror
            </form>
        @endif

        @if($canUploadDesign)
            <details class="production-upload" @if(!$review || $review['status'] === 'revision' || !$reviewOpen || ($newFlow && !$currentCycle) || $errors->has('design') || $errors->has('deadline')) open @endif>
                <summary>{{ $review && (! $newFlow || $currentCycle) ? 'Kirim versi desain baru' : 'Siapkan persetujuan desain' }}</summary>
                <form action="{{ route('orders.design.store', $order) }}" method="post" enctype="multipart/form-data" class="stack gap-16 mt-14">
                    @csrf
                    <input type="hidden" name="version" value="{{ $order->version }}">
                    <label class="field">File desain final
                        <input type="file" name="design" accept=".jpg,.jpeg,.png,.webp,.pdf" required data-max-mb="30" @error('design') aria-invalid="true" @enderror>
                        <small>JPG, PNG, WebP, atau PDF; maksimal 30 MB. File ini yang diperiksa dan disetujui pelanggan.</small>
                        <span class="field-error" data-file-error role="alert" @unless($errors->has('design')) hidden @endunless>{{ $errors->first('design') }}</span>
                    </label>
                    <div class="form-grid">
                        @unless($newFlow)
                            <label class="field">Batas ACC <input type="date" name="deadline" min="{{ today()->toDateString() }}" value="{{ old('deadline', today()->addDays(2)->toDateString()) }}" required></label>
                        @endunless
                        <label class="field">Estimasi kirim <input type="date" name="shipping_date" value="{{ old('shipping_date', $review['shipping_date'] ?? '') }}"></label>
                    </div>
                    @if($newFlow)
                        <p class="small muted">Tenggat mengikuti durasi ACC di atas. Tautan dan PIN tetap sama saat Anda mengunggah versi file baru.</p>
                    @endif
                    <details class="production-shipping" @if($errors->hasAny(['production_days', 'recipient', 'shipping_phone', 'address', 'finishing_notes'])) open @endif>
                        <summary>Data produksi dan pengiriman (opsional)</summary>
                        <div class="stack gap-16 mt-14">
                            <div class="form-grid">
                                <label class="field">Masa produksi setelah pelunasan (hari kerja) <input type="number" name="production_days" min="1" max="365" value="{{ old('production_days', $review['production_days'] ?? 21) }}"></label>
                                <label class="field">Nama penerima <input name="recipient" maxlength="150" value="{{ old('recipient', $review['recipient'] ?? $order->customer_name) }}"></label>
                                <label class="field">No. HP penerima <input name="shipping_phone" maxlength="40" value="{{ old('shipping_phone', $review['shipping_phone'] ?? $order->phone) }}"></label>
                            </div>
                            <label class="field">Alamat kirim <textarea name="address" maxlength="1000" rows="2">{{ old('address', $review['address'] ?? '') }}</textarea></label>
                            <label class="field">Catatan finishing <textarea name="finishing_notes" maxlength="1000" rows="2">{{ old('finishing_notes', $review['finishing_notes'] ?? '') }}</textarea></label>
                        </div>
                    </details>
                    <div class="actions"><button class="button primary" type="submit">{{ $newFlow ? 'Unggah dan buat tautan + PIN' : 'Buat tautan ACC' }}</button></div>
                </form>
            </details>
        @elseif($inAcc && $designLocked)
            <p class="note">Desain sudah disetujui dan tagihan lunas, sehingga file desain terkunci.</p>
        @elseif(!$review && in_array($order->current_stage, ['Order Masuk', 'Design'], true))
            <p class="note">Tautan persetujuan desain dapat dibuat setelah order dipindahkan ke tahap ACC.@if($newFlow) Saat memindahkan ke ACC, Anda akan diminta durasi persetujuan.@endif</p>
        @endif

        @if($approval || $order->approved_design_path)
            <div class="acc-approved">
                @if($approval)
                    <div class="acc-approved-row">
                        <div>
                            <h3>Disetujui oleh {{ $approval['name'] }}</h3>
                            <p class="note">{{ \App\Support\Format::date(\Carbon\Carbon::parse($approval['approved_at']), 'd M Y H:i') }}, dengan tanda tangan digital</p>
                        </div>
                        <a class="button small" href="{{ route('orders.design.signature', $order) }}">Unduh tanda tangan</a>
                    </div>
                @endif
                @if($order->approved_design_path)
                    <div class="acc-approved-row">
                        <div>
                            <h3>File design terakhir yang disetujui</h3>
                            <p class="note">Dipakai sebagai acuan cetak.</p>
                        </div>
                        <a class="button small" href="{{ route('orders.design.approved', $order) }}">Unduh file</a>
                    </div>
                @endif
            </div>
        @endif

        @if($review['address'] ?? null)
            <div class="acc-ship">
                <span class="acc-share-label">Kirim ke</span>
                <p><strong>{{ $review['recipient'] }}</strong>@if($review['shipping_phone'])<br>{{ $review['shipping_phone'] }}@endif</p>
                <p class="whitespace-pre-wrap">{{ $review['address'] }}</p>
            </div>
        @endif

        @if($inAcc)
            @include('orders.production-owner')
        @endif
    </div>
</section>
