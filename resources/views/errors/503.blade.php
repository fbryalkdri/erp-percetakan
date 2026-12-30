@extends('errors.layout')
@section('code', '503')
@section('heading', 'Sedang dalam pemeliharaan')
@section('message'){{ request()->routeIs('design.*') ? 'Sistem sedang dalam pemeliharaan singkat. Coba lagi beberapa saat lagi.' : 'Sistem sedang dalam pemeliharaan singkat. Coba lagi beberapa saat lagi.' }}@endsection
