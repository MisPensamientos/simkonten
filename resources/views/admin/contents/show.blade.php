@extends('layouts.app')

@section('title', 'Detail Konten - ' . $content->title)
@section('page-title', 'Detail Konten')
@section('breadcrumb')
    <a href="{{ route(auth()->user()->isAdmin() ? 'admin.dashboard' : 'workspace.dashboard') }}" class="transition hover:text-navy-900">Dashboard</a>
    <span class="mx-1.5 text-line-300">/</span>
    <a href="{{ route('admin.contents.index') }}" class="transition hover:text-navy-900">Konten</a>
    <span class="mx-1.5 text-line-300">/</span>
    <span class="truncate text-soft-500">{{ $content->title }}</span>
@endsection
@section('content')
    <x-content-detail :content="$content" :available-platforms="$availablePlatforms" :instagram-accounts="$instagramAccounts ?? collect()" :is-admin="auth()->user()->isAdmin()" />
@endsection
