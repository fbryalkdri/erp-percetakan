@extends('errors.layout')
@section('code', '404')
@section('heading', 'Halaman tidak ditemukan')
@section('message'){{ request()->routeIs('design.*') ? 'Desain sedang diperbarui, atau tautan ini sudah tidak berlaku. Coba lagi nanti atau hubungi admin CONTOH.' : 'Data yang Anda cari mungkin sudah dihapus atau alamatnya salah.' }}@endsection
