@extends('layouts.app')
@section('title', 'Tambah Konten')
@section('page-title', 'Tambah konten')
@section('breadcrumb')
    <a href="{{ route(auth()->user()->isAdmin() ? 'admin.dashboard' : 'workspace.dashboard') }}" class="transition hover:text-navy-900">Dashboard</a>
    <span class="mx-1.5 text-line-300">/</span>
    <a href="{{ route('admin.contents.index') }}" class="transition hover:text-navy-900">Konten</a>
    <span class="mx-1.5 text-line-300">/</span>
    <span class="text-soft-500">Baru</span>
@endsection
@section('content')
    <x-content-form :is-admin="auth()->user()->isAdmin()" :content-types="$contentTypes" />
@endsection
