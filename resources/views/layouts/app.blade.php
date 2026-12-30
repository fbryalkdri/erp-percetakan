<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title', 'Dashboard') &middot; Contoh ERP</title>
<link rel="icon" href="{{ asset('assets/contoh-favicon.png') }}" type="image/png" sizes="64x64">
<link rel="stylesheet" href="{{ asset('contoh.css') }}?v={{ filemtime(public_path('contoh.css')) }}">
@if(is_file(public_path('contoh-acc.css')))<link rel="stylesheet" href="{{ asset('contoh-acc.css') }}?v={{ filemtime(public_path('contoh-acc.css')) }}">@endif
<link rel="stylesheet" href="{{ asset('notifications.css') }}?v={{ filemtime(public_path('notifications.css')) }}">
@stack('styles')
<script src="{{ asset('contoh.js') }}?v={{ filemtime(public_path('contoh.js')) }}" defer></script>
<script src="{{ asset('workspace-live.js') }}?v={{ is_file(public_path('workspace-live.js')) ? filemtime(public_path('workspace-live.js')) : '1' }}" defer></script>
<script src="{{ asset('workspace-search.js') }}?v={{ is_file(public_path('workspace-search.js')) ? filemtime(public_path('workspace-search.js')) : '1' }}" defer></script>
<script src="{{ asset('notifications.js') }}?v={{ filemtime(public_path('notifications.js')) }}" defer></script>
<script src="{{ asset('session-idle.js') }}?v={{ is_file(public_path('session-idle.js')) ? filemtime(public_path('session-idle.js')) : '1' }}" defer></script>
</head>
<body data-draft-owner="{{ auth()->id() }}" data-login-url="{{ route('login') }}" data-activity-url="{{ route('session.activity') }}" data-clear-draft="{{ session('clear_order_draft') ? '1' : '0' }}" data-updates-url="{{ route('workspace.updates') }}" data-live-page="{{ request()->route()->getName() }}">
<a class="skip-link" href="#main">Lewati navigasi</a>
<header class="topbar no-print">
    <button type="button" class="icon-button mobile-menu" aria-label="Buka menu" aria-controls="sidebar" aria-expanded="false" data-menu-toggle><x-icon name="menu" /></button>
    <a class="brand" href="{{ route('dashboard') }}" aria-label="Contoh ERP &middot; Dashboard"><x-contoh-logo /><span class="brand-erp">ERP</span></a>

    <form action="{{ route('orders.index') }}" class="global-search" role="search"><x-icon name="search" /><input name="q" maxlength="150" autocomplete="off" aria-label="Cari nama atau nomor order" placeholder="Cari pelanggan atau nomor order&hellip;" value="{{ is_string(request('q')) ? mb_substr(request('q'), 0, 150) : '' }}"><kbd>/</kbd>
    </form>
    <x-notification-center />
</header>
<div class="app-shell">

    <div class="nav-overlay" data-menu-close>
    </div>

    <aside id="sidebar" class="sidebar no-print" aria-label="Navigasi utama">

        <div class="workspace"><span class="workspace-mark"><img src="{{ asset('assets/contoh-favicon.png') }}" alt="" width="30" height="30"></span>
            <div><strong>{{ config('contoh.business.name') }}</strong><small>Ruang kerja operasional</small>
            </div>
        </div>

        <nav>
            <span class="nav-group">Operasional</span>
            @foreach([['dashboard', 'Dashboard', 'grid'], ['orders.index', 'Order', 'orders'], ['rentals.index', 'Sewa Tempat', 'box'], ['calendar', 'Kalender', 'calendar'], ['appointments.index', 'Janji Temu', 'clock']] as [$name, $label, $icon])
            <a href="{{ route($name) }}" class="nav-link {{ ($name === 'orders.index' ? request()->routeIs('orders.*', 'invoices.*') : request()->routeIs($name)) ? 'active' : '' }}" @if($name === 'orders.index' ? request()->routeIs('orders.*', 'invoices.*') : request()->routeIs($name)) aria-current="page" @endif><x-icon :name="$icon" />{{ $label }}</a>
            @endforeach
            <span class="nav-group">Keuangan</span>
            <a href="{{ route('finance.index') }}" class="nav-link {{ request()->routeIs('finance.*') ? 'active' : '' }}" @if(request()->routeIs('finance.*')) aria-current="page" @endif><x-icon name="wallet" />Keuangan</a>
            <span class="nav-group">Master data</span>
            <a href="{{ route('products.index') }}" class="nav-link {{ request()->routeIs('products.*') ? 'active' : '' }}" @if(request()->routeIs('products.*')) aria-current="page" @endif><x-icon name="tag" />Kelola Produk</a>
            <a href="{{ route('addons.index') }}" class="nav-link {{ request()->routeIs('addons.*') ? 'active' : '' }}" @if(request()->routeIs('addons.*')) aria-current="page" @endif><x-icon name="layers" />Kelola Add-on</a>
            <a href="{{ route('bank-accounts.index') }}" class="nav-link {{ request()->routeIs('bank-accounts.*') ? 'active' : '' }}" @if(request()->routeIs('bank-accounts.*')) aria-current="page" @endif><x-icon name="wallet" />Kelola Rekening</a>

        </nav>

        <div class="sidebar-footer">

            <div class="account-details"><strong>{{ auth()->user()->name }}</strong><span class="small muted">{{ auth()->user()->role->label() }}</span>
            </div>

            <form method="POST" action="{{ route('logout') }}" data-logout>@csrf<button class="button account-logout" type="submit">Keluar</button>
            </form>
            <span class="small muted">{{ now()->locale('id')->translatedFormat('d F Y') }} &middot; Asia/Jakarta</span>

        </div>

    </aside>

    <main id="main" class="main-content" tabindex="-1">

        <div class="page-heading no-print">
            <div>
                <div class="breadcrumb">Contoh / @yield('breadcrumb', 'Operasional')
                </div>
                <h1>@yield('title', 'Dashboard')</h1>@hasSection('subtitle')
                <p class="muted">@yield('subtitle')</p>@endif
            </div>
            <div class="heading-actions">@yield('actions')
            </div>
        </div>
        <p class="live-status small muted no-print" data-live-status role="status" aria-live="polite" hidden></p>
        @if(session('success'))
        <div class="notice success no-print" role="status"><x-icon name="check" />{{ session('success') }}
        </div>@endif
        @if($errors->any())
        <div class="notice error no-print" role="alert">
            <div><strong>Periksa kembali isian Anda.</strong>
                <ul>@foreach($errors->all() as $error)
                    <li>{{ $error }}
                    </li>@endforeach
                </ul>
            </div>
        </div>@endif
        @yield('content')

    </main>
</div>
@include('partials.confirm-dialog')
<div class="toast" role="status" aria-live="polite" hidden>
</div>
</body>
</html>
