@extends('layouts.app')

@section('title', 'Jadwal & Histori Reschedule - ' . $content->title)
@section('page-title', 'Jadwal & Histori Reschedule')
@section('breadcrumb')
    <div class="flex items-center gap-2 text-sm text-structural-500"><a href="{{ route('admin.contents.index') }}" class="hover:text-primary-700">Manajemen Konten</a><span>/</span><a href="{{ route('admin.contents.show', $content) }}" class="max-w-40 truncate hover:text-primary-700">{{ $content->title }}</a><span>/</span><span class="font-medium text-structural-800">Jadwal</span></div>
@endsection
@section('content')
    <x-content-schedule :content="$content" :schedules="$schedules" :can-reschedule="$canReschedule" :is-admin="auth()->user()->isAdmin()" />
@endsection
