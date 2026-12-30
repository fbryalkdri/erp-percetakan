@extends('errors.layout')
@section('code', '500')
@section('heading', 'Terjadi kesalahan')
@section('message'){{ request()->routeIs('design.*') ? 'Sistem sedang mengalami gangguan. Coba lagi beberapa saat lagi atau hubungi admin CONTOH.' : 'Sistem sedang mengalami gangguan. Coba lagi beberapa saat lagi; bila berulang, hubungi pengelola sistem.' }}@endsection
