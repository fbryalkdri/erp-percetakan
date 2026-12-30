@extends('layouts.app')
@section('title', 'Kelola Rekening')
@section('breadcrumb', 'Master data')
@section('subtitle', 'Rekening penerima pembayaran yang dapat dipilih pada order dan invoice.')
@section('content')
<div class="two-columns">
    <section class="panel">
        <div class="panel-heading">
            <h2>Daftar rekening</h2><span class="small muted">{{ $accounts->count() }} rekening</span>
        </div>
        <div class="panel-pad">
            @if($accounts->isEmpty())
                <div class="empty compact"><strong>Belum ada rekening</strong><p>Tambahkan nama bank, nomor rekening, dan nama pemilik agar dapat dipilih saat membuat order.</p></div>
            @else
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Bank & pemilik</th><th>Nomor rekening</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                            @foreach($accounts as $account)
                                <tr>
                                    <td><strong>{{ $account['name'] }}</strong><span class="subline">{{ $account['holder'] }}</span></td>
                                    <td>{{ $account['account'] }}</td>
                                    <td><span class="badge {{ $account['active'] ? 'good' : '' }}">{{ $account['active'] ? 'Aktif' : 'Nonaktif' }}</span></td>
                                    <td><a href="{{ route('bank-accounts.index', ['edit' => $account['key']]) }}" class="button small">Edit</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </section>
    <section class="panel">
        <div class="panel-heading">
            <h2>{{ $editing ? 'Edit rekening' : 'Tambah rekening' }}</h2>
            @if($editing)<a class="small danger" href="{{ route('bank-accounts.index') }}">Batal</a>@endif
        </div>
        <div class="panel-pad">
            <form method="post" action="{{ $editing ? route('bank-accounts.update', $editing['key']) : route('bank-accounts.store') }}">
                @csrf
                @if($editing) @method('PUT') @endif
                <div class="stack gap-16">
                    <label class="field">Nama bank *<input name="name" required maxlength="120" value="{{ old('name', $editing['name'] ?? '') }}" placeholder="Contoh: BCA atau Bank Mandiri"></label>
                    <label class="field">Nomor rekening *<input name="account" required maxlength="80" value="{{ old('account', $editing['account'] ?? '') }}" inputmode="numeric" autocomplete="off"></label>
                    <label class="field">Atas nama *<input name="holder" required maxlength="150" value="{{ old('holder', $editing['holder'] ?? '') }}" autocomplete="off"></label>
                    <input type="hidden" name="active" value="0">
                    <label class="check-label"><input type="checkbox" name="active" value="1" @checked(old('active', $editing['active'] ?? true))>Rekening aktif</label>
                    <p class="note">Rekening aktif tersedia untuk order baru. Rekening nonaktif tetap tersimpan pada order yang sudah menggunakannya.</p>
                </div>
                <div class="form-footer"><button class="button primary" type="submit">Simpan rekening</button></div>
            </form>
            @if($editing && $editing['active'])
                <div class="danger-zone">
                    <form method="post" action="{{ route('bank-accounts.destroy', $editing['key']) }}" data-confirm="Nonaktifkan rekening {{ $editing['name'] }}?">
                        @csrf @method('DELETE')
                        <button class="button small danger" type="submit">Nonaktifkan rekening</button>
                    </form>
                </div>
            @endif
        </div>
    </section>
</div>
@endsection
