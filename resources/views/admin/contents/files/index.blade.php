@extends('layouts.app')

@section('title', 'Materi & File Konten - ' . $content->title)
@section('page-title', 'Materi & Versi File')
@section('breadcrumb')
    <div class="flex items-center gap-2 text-sm text-structural-500"><a href="{{ route('admin.contents.index') }}" class="hover:text-primary-700">Manajemen Konten</a><span>/</span><a href="{{ route('admin.contents.show', $content) }}" class="max-w-40 truncate hover:text-primary-700">{{ $content->title }}</a><span>/</span><span class="font-medium text-structural-800">Materi</span></div>
@endsection
@section('content')
    <x-content-file-versions :content="$content" :files="$files" :latest-file="$latestFile" :can-upload="$canUpload" :is-admin="true" />
@endsection
