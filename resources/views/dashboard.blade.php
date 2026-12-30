@extends('layouts.app')
@section('title', 'Dashboard')
@section('subtitle', 'Pantau pesanan dan pekerjaan yang perlu diselesaikan.')
@section('actions')<a class="button primary" href="{{ route('orders.create', ['type' => $type]) }}"><x-icon name="plus" />Order baru</a>@endsection
@section('content')
<div class="metrics">
    <div class="metric">
        <div class="metric-label">Order aktif
        </div>
        <div class="metric-value lead">{{ $stats['active'] }}
        </div>
        <div class="metric-note">Dalam proses pengerjaan
        </div>
    </div>
    <div class="metric">
        <div class="metric-label">Piutang order aktif
        </div>
        <div class="metric-value">{{ \App\Support\Format::money($stats['receivables']) }}
        </div>
        <div class="metric-note">Saldo yang belum dibayar
        </div>
    </div>
    <div class="metric">
        <div class="metric-label">Pemasukan bersih bulan ini
        </div>
        <div class="metric-value">{{ \App\Support\Format::money($stats['income']) }}
        </div>
        <div class="metric-note">Sejak {{ \App\Support\Format::date(now()->startOfMonth(), 'd M') }}
        </div>
    </div>
    <div class="metric">
        <div class="metric-label">Pengeluaran bulan ini
        </div>
        <div class="metric-value">{{ \App\Support\Format::money($stats['expenses']) }}
        </div>
        <div class="metric-note"><a href="{{ route('finance.index') }}">Lihat transaksi</a>
        </div>
    </div>
</div>
<div class="section-bar">
    <div>
        <h2>Papan pekerjaan</h2>
        <p>{{ $boardOrders->count() }} order aktif di {{ config('contoh.types.'.$type.'.label') }} &middot; Tahap dapat dipindahkan melalui kartu atau detail order.</p>
    </div>
    <div class="section-bar-actions">
    @include('partials.page-guide', [
        'title' => 'Alur '.config('contoh.types.'.$type.'.label'),
        'steps' => array_map(fn ($step) => ['title' => $step['title'], 'text' => $step['text'], 'note' => 'Kolom: '.implode(', ', $step['stages'])], \App\Support\WorkflowGuide::steps($type)),
        'footnote' => 'Memindahkan tahap tidak mencatat uang masuk. DP dan pelunasan tetap dicatat di detail order.',
    ])
    <div class="view-toggle"><a class="active" href="{{ route('dashboard', ['type' => $type]) }}" aria-label="Tampilan kanban"><x-icon name="kanban" /><span>Kanban</span></a><a href="{{ route('orders.index', ['type' => $type]) }}" aria-label="Tampilan daftar"><x-icon name="list" /><span>Daftar</span></a>
    </div>
    </div>
</div>
<div class="tabs">@foreach(config('contoh.types') as $key => $productType)<a class="tab {{ $type === $key ? 'active' : '' }}" href="{{ route('dashboard', ['type' => $key]) }}">{{ $productType['label'] }}<span class="tab-count">{{ $counts->get($key, 0) }}</span></a>@endforeach
</div>
@if($stats['active'] === 0)
<div class="notice">
    <div><strong>Ruang kerja Contoh siap digunakan.</strong>
        <p class="mt-5">Mulai dengan <a href="{{ route('products.index') }}">mengisi katalog produk</a>, lalu catat pesanan pertama Anda.</p>
    </div>
</div>@endif
@php($boardStages = config('contoh.types.'.$type.'.stages'))
<div class="kanban-toolbar">
    <p class="kanban-hint small muted" data-kanban-hint hidden>Geser papan ke samping untuk melihat tahap lainnya &rarr;</p>
    <p class="small muted kanban-help">Seret kartu ke kolom lain, atau tekan <strong>Lanjut</strong> pada kartu.</p>
</div>
<div class="kanban" data-kanban aria-label="Kanban {{ config('contoh.types.'.$type.'.label') }}">@foreach($boardStages as $stageIndex => $stage) @if(!in_array($stage, config('contoh.completed_stages'), true)) @php($cards = $boardOrders->where('current_stage', $stage))
    <section class="kanban-column {{ $cards->isEmpty() ? 'is-empty' : '' }}" data-stage="{{ $stage }}" aria-label="{{ $stage }}, {{ $cards->count() }} order">
        <div class="kanban-header"><span>{{ $stage }}</span><span class="small muted">{{ $cards->count() }}</span>
        </div>
        <div class="kanban-cards">@forelse($cards as $card)
            @php($nextStage = $boardStages[$stageIndex + 1] ?? null)
            @php($accTiming = $card->acc_timing)
            <article class="kanban-card" draggable="true" data-order-id="{{ $card->id }}" data-version="{{ $card->version }}" data-stage-url="{{ route('orders.stage', $card) }}" @if($card->type === 'undangan_produksi') data-acc-flow="{{ $card->acc_workflow !== null ? 'new' : 'legacy' }}" data-order-label="{{ $card->number }} · {{ $card->customer_name }}" @endif><span class="order-id">{{ $card->number }}</span><a class="customer" href="{{ route('orders.show', $card) }}">{{ $card->customer_name }}</a>
                <p class="product">{{ $card->product_name }} &middot; {{ number_format($card->quantity,0,',','.') }} unit</p>@if($card->deadline)
                <p class="deadline-line {{ $card->deadline['level'] }}">{{ $card->deadline['label'] }} &middot; {{ $card->deadline['caption'] }}</p>@endif
                @if($card->design_stale)<p class="deadline-line danger">Design belum diperbarui selama 24 jam</p>@endif
                @if($accTiming)<p class="acc-chip acc-chip--{{ $accTiming['expired'] ? 'expired' : $accTiming['color'] }}" data-acc-timer data-started="{{ $accTiming['started_at'] }}" data-deadline="{{ $accTiming['deadline_at'] }}"><span data-acc-remaining>{{ $accTiming['expired'] ? 'Tenggat ACC lewat' : 'Sisa '.intdiv($accTiming['remaining_seconds'], 3600).' jam '.intdiv($accTiming['remaining_seconds'] % 3600, 60).' menit' }}</span></p>@endif
                <p class="card-meta">{{ $card->stage_duration }} di tahap ini @if($card->design_owner)<span>Desainer: {{ $card->design_owner }}</span>@endif @if($card->current_stage === 'Produksi dan Finishing')<span>Diproses di: {{ $card->production_vendor ?: 'belum dipilih' }}</span>@endif</p>
                <div class="card-bottom"><span class="{{ $card->event_date && $card->event_date->isPast() && !$card->event_date->isToday() ? 'negative' : 'muted' }}">{{ \App\Support\Format::eventDate($card->event_date, 'd M Y') }}</span><span class="card-badges">@if($card->has_down_payment)<span class="badge good">DP tercatat</span>@endif<span class="badge {{ $card->balance <= 0 ? 'good' : '' }}">{{ $card->payment_status }}</span></span>
                </div>
                @if($card->type === 'undangan_produksi' && $card->current_stage === 'ACC' && $card->acc_workflow !== null)
                <p class="card-waiting">Pindah otomatis ke QC setelah pelanggan menyetujui desain.</p>
                @elseif($nextStage)
                <button type="button" class="card-advance" data-advance-stage="{{ $nextStage }}" @if(in_array($nextStage, config('contoh.completed_stages'), true)) data-advance-final @endif aria-label="Pindahkan {{ $card->number }} ke tahap {{ $nextStage }}">Lanjut ke {{ $nextStage }} &rarr;</button>
                @endif
            </article>@empty
            <div class="kanban-empty">Belum ada order
            </div>@endforelse
        </div>
    </section>@endif @endforeach
</div>
@if($type === 'undangan_produksi')@include('orders.acc-duration-dialog')@endif
<div class="quick-lists">
    <section class="panel">
        <div class="panel-heading">
            <h2>Agenda 7 hari ke depan</h2><a class="small" href="{{ route('calendar') }}">Kalender</a>
        </div>
        <div class="panel-pad">@forelse($upcoming as $event)
            <div class="compact-row">
                <div>@if($event['order_id'])<a href="{{ route('orders.show', $event['order_id']) }}">{{ $event['label'] }}</a>@else{{ $event['label'] }}@endif<span class="subline">{{ $event['customer'] }}</span>
                </div><span class="small nowrap">{{ \App\Support\Format::date($event['date'], 'd M') }}</span>
            </div>@empty
            <div class="empty compact"><strong>Tidak ada agenda terdekat</strong><span>Tanggal acara dan tenggat order akan muncul di sini.</span>
            </div>@endforelse
        </div>
    </section>
    <section class="panel">
        <div class="panel-heading">
            <h2>Janji hari ini & besok</h2><a class="small" href="{{ route('appointments.index') }}">Semua janji</a>
        </div>
        <div class="panel-pad">@forelse($appointments as $appointment)
            <div class="compact-row">
                <div><strong>{{ $appointment->title }}</strong><span class="subline">{{ $appointment->customer_name ?: "\u{2014}" }}</span>
                </div><span class="small nowrap">{{ $appointment->appointment_date->isToday() ? 'Hari ini' : 'Besok' }}{{ $appointment->appointment_time ? " \u{00B7} ".substr($appointment->appointment_time,0,5) : '' }}</span>
            </div>@empty
            <div class="empty compact"><strong>Belum ada janji terjadwal</strong><span>Catat konsultasi, fitting, atau pengambilan barang.</span>
            </div>@endforelse
        </div>
    </section>
</div>
@endsection
