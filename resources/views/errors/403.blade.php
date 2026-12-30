@extends('errors.layout')
@section('code', '403')
@section('heading', 'Akses ditolak')
@php($detail = isset($exception) && request()->routeIs('design.*') ? trim($exception->getMessage()) : '')
@section('message'){{ $detail !== '' && $detail !== 'Invalid signature.' ? $detail : (request()->routeIs('design.*') ? 'Tautan persetujuan ini sudah kedaluwarsa atau tidak lengkap. Minta tautan terbaru kepada admin CONTOH.' : 'Anda tidak memiliki akses ke halaman ini, atau tautannya sudah tidak berlaku.') }}@endsection
