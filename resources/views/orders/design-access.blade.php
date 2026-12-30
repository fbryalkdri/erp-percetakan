<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="description" content="Masukkan PIN dari admin Contoh untuk membuka desain undangan Anda.">
    <title>Masukkan PIN · Persetujuan Desain</title>
    <link rel="stylesheet" href="{{ asset('contoh.css') }}?v={{ filemtime(public_path('contoh.css')) }}">
    <link rel="stylesheet" href="{{ asset('contoh-acc.css') }}?v={{ filemtime(public_path('contoh-acc.css')) }}">
    <script src="{{ asset('contoh-review.js') }}?v={{ filemtime(public_path('contoh-review.js')) }}" defer></script>
</head>
<body class="acc-page">
    <header class="acc-top">
        <div class="acc-wrap acc-top-row">
            <x-contoh-logo class="acc-logo" />
            <span class="acc-top-meta">Persetujuan desain</span>
        </div>
    </header>
    <main class="acc-wrap acc-narrow">
        <form action="{{ $unlockLink }}" method="post" class="acc-pin-form" data-design-pin>
            @csrf
            <h1>Masukkan PIN untuk membuka desain</h1>
            <p class="acc-lede">PIN 6 angka dikirim admin Contoh bersama tautan ini melalui WhatsApp.</p>
            <label class="acc-pin-field" for="pin">PIN akses</label>
            <input class="acc-pin-input" id="pin" name="pin" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus placeholder="••••••" aria-describedby="pin-help" @error('pin') aria-invalid="true" @enderror>
            @error('pin')
                <p class="acc-helper is-error" id="pin-help" role="alert">{{ $message }}</p>
            @else
                <p class="acc-helper" id="pin-help">Terlalu banyak percobaan akan dikunci sementara. Tunggu satu menit sebelum mencoba lagi.</p>
            @enderror
            <button class="acc-button" type="submit">Buka desain</button>
        </form>
        <p class="acc-help">Tidak menerima PIN? <a href="https://wa.me/{{ preg_replace('/\D/', '', config('contoh.business.phone')) }}" rel="noreferrer">Chat admin CONTOH</a></p>
    </main>
</body>
</html>
