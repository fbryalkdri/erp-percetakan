@extends('errors.layout')
@section('code', '429')
@section('heading', 'Terlalu banyak percobaan')
@section('message'){{ request()->routeIs('design.*') ? 'Terlalu banyak percobaan dalam waktu singkat. Tunggu sekitar satu menit lalu coba lagi.' : 'Terlalu banyak permintaan dalam waktu singkat. Tunggu sebentar lalu coba lagi.' }}@endsection
