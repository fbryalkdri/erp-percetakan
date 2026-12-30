@extends('layouts.app')
@section('title', 'Janji Temu')
@section('breadcrumb', 'Janji Temu')
@section('subtitle', 'Konsultasi, pertemuan, dan laporan pekerjaan harian Contoh.')
@section('actions')<a class="button" href="{{ route('calendar') }}"><x-icon name="calendar" />Kalender</a>@endsection
@section('content')
<div class="two-columns">
    <div class="stack">
        <section class="panel">
            <div class="panel-heading">
                <h2>Jadwal mendatang</h2><span class="small muted">{{ $appointments->total() }} janji</span>
            </div>
            <div class="panel-pad">@forelse($appointments->groupBy(fn ($appointment) => $appointment->appointment_date->toDateString()) as $date => $group)
                <div class="appointment-date mt-12">{{ \Carbon\Carbon::parse($date)->isToday() ? 'Hari ini' : (\Carbon\Carbon::parse($date)->isTomorrow() ? 'Besok' : \App\Support\Format::date($date,'l')) }} &middot; {{ \App\Support\Format::date($date) }}
                </div>@foreach($group as $appointment)
                <article class="appointment">
                    <div class="appointment-head">
                        <h3>{{ $appointment->title }}</h3><span class="badge">{{ $appointment->appointment_time ? substr($appointment->appointment_time,0,5).' WIB' : 'Jam belum diisi' }}</span>
                    </div>@if($appointment->customer_name)
                    <p>{{ $appointment->customer_name }}</p>@endif @if($appointment->notes)
                    <p>{{ $appointment->notes }}</p>@endif
                    <div class="actions mt-12"><a class="button small" href="{{ route('appointments.index',['edit' => $appointment->id]) }}">Edit jadwal</a>
                        <form method="post" action="{{ route('appointments.destroy',$appointment) }}" data-confirm="Hapus janji temu {{ $appointment->title }} pada {{ \App\Support\Format::date($appointment->appointment_date) }}?">@csrf @method('DELETE')<button class="button quiet small danger">Hapus</button>
                        </form>
                    </div>
                </article>@endforeach @empty
                <div class="empty compact"><strong>Belum ada janji temu</strong>
                    <p>Catat pertemuan pelanggan melalui form di samping.</p>
                </div>@endforelse<x-pagination :paginator="$appointments" />
            </div>
        </section>
        <section class="panel">
            <div class="panel-heading">
                <div>
                    <h2>Laporan harian</h2>
                    <p>Pratinjau untuk dibagikan melalui WhatsApp.</p>
                </div><button class="button small" type="button" data-copy="#daily-report"><x-icon name="copy" />Salin untuk WA</button>
            </div>
            <div class="panel-pad"><pre id="daily-report" class="report-text">{{ $report }}</pre>
            </div>
        </section>
    </div>
    <aside class="panel">
        <div class="panel-heading">
            <h2>{{ $editing ? 'Edit janji temu' : 'Tambah janji temu' }}</h2>@if($editing)<a href="{{ route('appointments.index') }}" class="small danger">Batal</a>@endif
        </div>
        <div class="panel-pad">
            <form method="post" action="{{ $editing ? route('appointments.update',$editing) : route('appointments.store') }}">@csrf @if($editing) @method('PUT') @endif
                <div class="stack gap-16">
                    <label class="field">Judul janji *<input name="title" required maxlength="180" value="{{ old('title',$editing?->title) }}" placeholder="Contoh: Konsultasi hantaran"></label>
                    <div class="form-grid">
                        <label class="field">Tanggal *<input type="date" name="appointment_date" required value="{{ old('appointment_date',$editing?->appointment_date?->toDateString() ?? now()->toDateString()) }}"></label>
                        <label class="field">Jam (WIB)<input type="time" name="appointment_time" value="{{ old('appointment_time',$editing?->appointment_time ? substr($editing->appointment_time,0,5) : '') }}"></label>
                    </div>
                    <label class="field">Nama pelanggan<input name="customer_name" maxlength="150" value="{{ old('customer_name',$editing?->customer_name) }}"></label>
                    <label class="field">Catatan<textarea name="notes" maxlength="2000">{{ old('notes',$editing?->notes) }}</textarea></label>
                </div>
                <div class="form-footer"><button class="button primary">Simpan janji temu</button>
                </div>
            </form>
        </div>
    </aside>
</div>
@endsection
