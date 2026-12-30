<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Masuk &middot; Contoh ERP</title>
<link rel="icon" href="{{ asset('assets/contoh-favicon.png') }}" type="image/png" sizes="64x64">
<link rel="stylesheet" href="{{ asset('contoh.css') }}?v={{ filemtime(public_path('contoh.css')) }}">
<link rel="stylesheet" href="{{ asset('login.css') }}?v={{ filemtime(public_path('login.css')) }}">
<script src="{{ asset('contoh.js') }}?v={{ filemtime(public_path('contoh.js')) }}" defer></script>
</head>
<body class="login-page" data-clear-draft="{{ session('clear_order_draft') ? '1' : '0' }}">

<main class="login-main">

    <div class="login-brand" aria-label="Contoh ERP">
        <x-contoh-logo />
        <span class="login-brand-erp">ERP</span>

    </div>

    <section class="login-panel" aria-labelledby="login-heading">

        <h1 id="login-heading">Masuk ke Contoh</h1>

        <p class="login-intro">Selamat datang kembali. Masuk untuk mengelola operasional Anda.</p>

        <form method="POST" action="{{ route('login.store') }}" class="login-form" data-login-form>
            @csrf

            <div class="login-field">

                <label for="email">Alamat email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" placeholder="nama@example.com" autocomplete="username" inputmode="email" maxlength="254" required autofocus @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                @error('email')
                <p class="field-error" id="email-error" role="alert">{{ $message }}</p>@enderror

            </div>

            <div class="login-field">

                <label for="password">Kata sandi</label>

                <div class="login-password">
                    <input id="password" name="password" type="password" autocomplete="current-password" maxlength="1024" required @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                    <button type="button" class="password-toggle" aria-controls="password" aria-pressed="false" data-password-toggle hidden>Tampilkan</button>

                </div>
                @error('password')
                <p class="field-error" id="password-error" role="alert">{{ $message }}</p>@enderror

            </div>

            <button type="submit" class="button primary login-submit" data-login-submit>Masuk</button>

        </form>

        <p class="login-help">Belum memiliki akun? Hubungi pengelola Contoh.</p>

        <p class="note" role="status" data-draft-notice hidden></p>

    </section>

    <footer class="login-footer">{{ config('contoh.business.name') }}
    </footer>

</main>
</body>
</html>
