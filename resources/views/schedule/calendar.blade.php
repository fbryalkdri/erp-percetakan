@extends('layouts.app')
@section('title', 'Kalender')
@section('breadcrumb', 'Kalender')
@section('subtitle', 'Tanggal acara, jadwal pemasok, produksi, dan pengembalian wadah.')
@section('actions')<a class="button" href="{{ route('appointments.index') }}">Janji temu</a><a class="button primary" href="{{ route('orders.create') }}"><x-icon name="plus" />Order baru</a>@endsection
@section('content')
<div class="calendar-toolbar">
    <h2>{{ \App\Support\Format::date($month, 'F Y') }}</h2>
    <div class="actions"><a class="button small" href="{{ route('calendar',['month' => $month->copy()->subMonth()->format('Y-m')]) }}" aria-label="Bulan sebelumnya">Sebelumnya</a><a class="button small" href="{{ route('calendar') }}">Hari ini</a><a class="button small" href="{{ route('calendar',['month' => $month->copy()->addMonth()->format('Y-m')]) }}" aria-label="Bulan berikutnya">Berikutnya</a>
    </div>
</div>
<div class="calendar-layout">
    <div>
        <div class="calendar-grid" aria-label="Kalender {{ \App\Support\Format::date($month,'F Y') }}">@foreach(['Sen','Sel','Rab','Kam','Jum','Sab','Min'] as $dayName)
            <div class="calendar-weekday">{{ $dayName }}
            </div>@endforeach @foreach(\Carbon\CarbonPeriod::create($gridStart,'1 day',$gridEnd) as $day) @php($dayEvents = $events->where('date',$day->toDateString()))
            <div class="calendar-cell {{ $day->month !== $month->month ? 'outside' : '' }} {{ $day->isToday() ? 'today' : '' }}"><a class="calendar-day" href="{{ route('calendar', ['month' => $month->format('Y-m'), 'day' => $day->toDateString()]) }}" aria-label="{{ \App\Support\Format::date($day) }}, {{ $dayEvents->count() }} agenda">{{ $day->day }}</a>@foreach($dayEvents->take(3) as $event)<a class="calendar-event {{ $event['kind'] }}" title="{{ $event['label'] }} &middot; {{ $event['customer'] }}" href="{{ $event['order_id'] ? route('orders.show',$event['order_id']) : route('appointments.index') }}">{{ $event['label'] }}</a>@endforeach @if($dayEvents->count() > 3)<a class="small muted" href="{{ route('calendar', ['month' => $month->format('Y-m'), 'day' => $day->toDateString()]) }}">+{{ $dayEvents->count()-3 }} lainnya</a>@endif
            </div>@endforeach
        </div>
        <div class="calendar-legend"><span><i class="legend-mark"></i>Acara / janji temu</span><span><i class="legend-mark deadline"></i>Tenggat pekerjaan</span><span><i class="legend-mark rental"></i>Pengembalian wadah</span>
        </div>
    </div>
    <aside class="stack">
        <section class="panel">
            <div class="panel-heading">
                <h2>{{ \App\Support\Format::date($selected,'d F Y') }}</h2>
            </div>
            <div class="panel-pad">@forelse($events->where('date',$selected->toDateString()) as $event)
                <div class="compact-row">
                    <div><a href="{{ $event['order_id'] ? route('orders.show',$event['order_id']) : route('appointments.index') }}">{{ $event['label'] }}</a><span class="subline">{{ $event['customer'] ?: 'Janji temu' }}</span>
                    </div>
                </div>@empty
                <p class="note">Tidak ada agenda pada tanggal ini.</p>@endforelse
            </div>
        </section>
        <section class="panel">
            <div class="panel-heading">
                <h2>7 hari ke depan</h2>
            </div>
            <div class="panel-pad">@forelse($upcoming as $event)
                <div class="compact-row">
                    <div><span class="small muted">{{ \App\Support\Format::date($event['date'],'d M') }}</span>
                        <p class="text-sm mt-5"><a href="{{ $event['order_id'] ? route('orders.show',$event['order_id']) : route('appointments.index') }}">{{ $event['label'] }}</a></p><span class="subline">{{ $event['customer'] }}</span>
                    </div>
                </div>@empty
                <p class="note">Belum ada agenda terdekat.</p>@endforelse
            </div>
        </section>
    </aside>
</div>
@endsection
