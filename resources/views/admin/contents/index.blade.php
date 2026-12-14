@extends('layouts.app')
@section('title', 'Manajemen Konten')
@section('page-title', 'Konten')
@section('breadcrumb')
    <a href="{{ route(auth()->user()->isAdmin() ? 'admin.dashboard' : 'workspace.dashboard') }}" class="transition hover:text-navy-900">Dashboard</a>
    <span class="mx-1.5 text-line-300">/</span>
    <span class="text-soft-500">Konten</span>
@endsection
@section('content')
    <x-content-list :is-admin="auth()->user()->isAdmin()" :contents="$contents" :content-types="$contentTypes" :all-statuses="$allStatuses" :stats="$stats" :instagram-accounts="$instagramAccounts" />
@endsection
