@extends('errors.layout')
@section('code', '419')
@section('heading', 'Halaman kedaluwarsa')
@section('message'){{ request()->routeIs('design.*') ? 'Halaman sudah terbuka terlalu lama. Muat ulang tautan persetujuan lalu ulangi pilihan Anda.' : 'Sesi formulir sudah kedaluwarsa. Muat ulang halaman lalu kirim kembali isian Anda.' }}@endsection
