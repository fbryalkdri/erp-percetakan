@php
    $customerLink = request()->routeIs('design.*');
    $signedIn = auth()->check();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('heading') · {{ $customerLink ? 'CONTOH' : 'Contoh ERP' }}</title>
    <link rel="icon" href="{{ asset('assets/contoh-favicon.png') }}" type="image/png">
    <link rel="stylesheet" href="{{ asset('contoh.css') }}?v={{ filemtime(public_path('contoh.css')) }}">
</head>
<body class="error-page {{ $customerLink ? 'design-review-page' : '' }}">
    <main class="error-card">
        <div class="error-mark"><img src="{{ asset('assets/contoh-favicon.png') }}" alt="" width="40" height="40"></div>
        <p class="error-code">Kode @yield('code')</p>
        <h1>@yield('heading')</h1>
        <p>@yield('message')</p>
        <div class="actions error-actions">
            @if($customerLink)
                <a class="button primary" href="https://wa.me/{{ preg_replace('/\D/', '', config('contoh.business.phone')) }}" rel="noreferrer">Chat admin CONTOH</a>
            @elseif($signedIn)
                <a class="button primary" href="{{ route('dashboard') }}">Kembali ke Dashboard</a>
                <a class="button" href="{{ url()->previous() !== url()->current() ? url()->previous() : route('orders.index') }}">Halaman sebelumnya</a>
            @else
                <a class="button primary" href="{{ route('login') }}">Masuk</a>
            @endif
        </div>
    </main>
</body>
</html>
