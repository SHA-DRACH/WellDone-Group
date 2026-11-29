@extends('admin.layouts.app')

@section('title', $document->exists ? 'Edit document' : 'New document')
@section('page-title', $document->exists ? 'Edit document' : 'New document')
@section('page-subtitle', 'Saved as a draft. It gets its Document ID and QR code when it is issued.')

@section('content')
    <form method="POST" enctype="multipart/form-data" novalidate class="card-soft p-4" style="max-width: 900px;"
          action="{{ $document->exists ? route('admin.company-documents.update', $document) : route('admin.company-documents.store') }}">
        @csrf
        @if($document->exists) @method('PUT') @endif
        <x-form.input name="title" label="Title" :value="$document->title" required />
        <x-form.textarea name="recipient" label="Addressed to" :value="$document->recipient" :rows="3" help="Name and address, one line each. Leave blank for a notice." />
        <x-form.editor name="body" label="Text" :value="$document->body" />
        <div class="mb-3">
            <label class="form-label" for="source">…or upload a finished Word document</label>
            <input id="source" type="file" name="source" accept=".docx" class="form-control @error('source') is-invalid @enderror">
            <div class="form-text">.docx, up to 15 MB. Its QR code and Document ID are added to the end when it is issued.@if($document->source_path) A file is already uploaded.@endif</div>
            @error('source')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <button class="btn btn-primary">Save draft</button>
        <a href="{{ route('admin.company-documents.index') }}" class="btn btn-outline-secondary">Cancel</a>
    </form>
@endsection
