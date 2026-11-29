@extends('site.layouts.app')

@section('content')
    @include('site.partials.page-header', [
        'title' => 'Verify a document',
        'subtitle' => 'Check that a document really came from '.setting('company.name').'.',
        'breadcrumbs' => ['Verify a document' => null],
    ])

    <section class="section">
        <div class="container" style="max-width: 720px;">
            @if($entry)
                <div class="card-soft p-4 mb-4 border-start border-4 border-{{ $entry->status_colour }}">
                    @if($entry->isVerified())
                        <h2 class="h4 text-success"><i class="fa-solid fa-circle-check me-2"></i>Verified document</h2>
                        <p class="text-muted">This document was issued or approved by {{ setting('company.name') }}.</p>
                    @elseif($entry->status === 'withdrawn')
                        <h2 class="h4 text-danger"><i class="fa-solid fa-circle-xmark me-2"></i>Withdrawn</h2>
                        <p class="text-muted">This document is no longer valid.</p>
                    @else
                        <h2 class="h4"><i class="fa-solid fa-folder-open me-2"></i>On file, not verified</h2>
                        <p class="text-muted">We hold a document with this ID, but {{ setting('company.name') }} has not approved it.</p>
                    @endif

                    <dl class="row mb-0">
                        <dt class="col-sm-4">Document ID</dt><dd class="col-sm-8 font-monospace">{{ $entry->doc_id }}</dd>
                        <dt class="col-sm-4">Type</dt><dd class="col-sm-8">{{ $entry->kind }}</dd>
                        @if($entry->titleIsPublic())<dt class="col-sm-4">Title</dt><dd class="col-sm-8">{{ $entry->title }}</dd>@endif
                        <dt class="col-sm-4">Recorded</dt><dd class="col-sm-8">{{ $entry->created_at->format('j F Y') }}</dd>
                        @if($entry->verified_at)<dt class="col-sm-4">Verified</dt><dd class="col-sm-8">{{ $entry->verified_at->format('j F Y') }}</dd>@endif
                    </dl>
                </div>

                @if($entry->isVerified() && $entry->sha256)
                    {{-- A QR code can be copied onto a forgery; the file itself cannot be. --}}
                    <div class="card-soft p-4 mb-4" data-file-check="{{ $entry->sha256 }} {{ $entry->stamped_sha256 }}">
                        <h2 class="h6">Have the file?</h2>
                        <p class="small text-muted">
                            Choose it to check it has not been changed. It stays on your device and is not uploaded.
                        </p>
                        <input type="file" class="form-control" aria-label="File to check">
                        <p class="mt-3 mb-0 fw-semibold" data-file-result role="status"></p>
                    </div>
                @endif
            @elseif($searched)
                <div class="alert alert-danger">We have no document for <strong>{{ $searched }}</strong>. Treat it with caution and contact us.</div>
            @endif

            <form method="POST" action="{{ route('site.verify.search') }}" class="card-soft p-4">
                @csrf
                <label class="form-label fw-semibold" for="doc-id">Document ID</label>
                <div class="input-group has-validation">
                    <input id="doc-id" name="doc_id" class="form-control @error('doc_id') is-invalid @enderror" placeholder="WDG-2026-000001" maxlength="30" required>
                    <button class="btn btn-primary">Check</button>
                    @error('doc_id')<span class="invalid-feedback">{{ $message }}</span>@enderror
                </div>
            </form>
        </div>
    </section>
@endsection
