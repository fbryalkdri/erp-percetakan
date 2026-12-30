@extends('errors.layout')
@section('code', '409')
@section('heading', 'Tidak dapat diproses')
@php($detail = isset($exception) ? trim($exception->getMessage()) : '')
@section('message'){{ $detail !== '' ? $detail : (request()->routeIs('design.*') ? 'Persetujuan desain ini sudah tidak dapat diproses karena status pesanan berubah. Hubungi admin CONTOH.' : 'Data sudah berubah sejak halaman dibuka. Muat ulang halaman lalu coba lagi.') }}@endsection
