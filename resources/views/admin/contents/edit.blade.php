@extends('layouts.app')
@section('title', 'Edit Konten')
@section('page-title', 'Edit konten')
@section('breadcrumb')
    <a href="{{ route(auth()->user()->isAdmin() ? 'admin.dashboard' : 'workspace.dashboard') }}" class="transition hover:text-navy-900">Dashboard</a>
    <span class="mx-1.5 text-line-300">/</span>
    <a href="{{ route('admin.contents.index') }}" class="transition hover:text-navy-900">Konten</a>
    <span class="mx-1.5 text-line-300">/</span>
    <span class="text-soft-500">Edit</span>
@endsection
@section('content')
    <x-content-form :is-admin="auth()->user()->isAdmin()" :is-edit="true" :content="$content" :content-types="$contentTypes" :statuses="$statuses" />
@endsection
