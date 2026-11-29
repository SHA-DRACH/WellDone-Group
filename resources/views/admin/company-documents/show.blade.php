@extends('admin.layouts.app')

@section('title', $document->title)
@section('page-title', $document->title)
@section('page-subtitle', $document->isIssued() ? 'Issued '.$document->issued_at->format('d M Y').' by '.($document->issuer?->name ?? '—') : 'Draft')

@section('page-actions')
    <a href="{{ route('admin.company-documents.index') }}" class="btn btn-outline-secondary"><i class="fa-solid fa-arrow-left me-2"></i>All documents</a>
    <a href="{{ route('admin.company-documents.download', $document) }}" class="btn btn-outline-primary"><i class="fa-solid fa-file-word me-2"></i>Download Word</a>
    @unless($document->source_path)
        <a href="{{ route('admin.company-documents.print', $document) }}" target="_blank" rel="noopener" class="btn btn-outline-primary"><i class="fa-solid fa-print me-2"></i>Print</a>
    @endunless
@endsection

@section('content')
    @php($entry = $document->registeredDocument)
    <div class="row g-4">
        <div class="col-xl-8">
            <div class="card-soft p-4">
                @if($document->source_path)
                    <p class="mb-0 text-muted"><i class="fa-solid fa-file-word me-2"></i>An uploaded Word document. Download it to read it.</p>
                @else
                    @if($document->recipient)<p style="white-space:pre-line;">{{ $document->recipient }}</p>@endif
                    <div class="prose">{!! $document->body !!}</div>
                @endif
            </div>
        </div>
        <div class="col-xl-4">
            @if($document->isIssued())
                <div class="card-soft p-4 mb-4 text-center">
                    <img src="{{ \App\Support\Qr::dataUri($entry->verify_url) }}" alt="QR code" width="150" height="150">
                    <div class="font-monospace fw-semibold mt-2">{{ $entry->doc_id }}</div>
                    <a class="small" href="{{ $entry->verify_url }}" target="_blank" rel="noopener">Public check page</a>
                </div>
                @can('company_documents.send')
                    <form method="POST" action="{{ route('admin.company-documents.send', $document) }}" class="card-soft p-4" novalidate>
                        @csrf
                        <h2 class="h6 mb-3">Email this document</h2>
                        <div class="form-check"><input class="form-check-input" type="radio" name="audience" id="to-addresses" value="addresses" @checked(old('audience', 'addresses') === 'addresses')><label class="form-check-label" for="to-addresses">These addresses</label></div>
                        <textarea name="addresses" rows="2" class="form-control form-control-sm my-2" placeholder="name@example.com, another@example.com" aria-label="Email addresses">{{ old('addresses') }}</textarea>
                        <div class="form-check"><input class="form-check-input" type="radio" name="audience" id="to-subscribers" value="subscribers" @checked(old('audience') === 'subscribers')><label class="form-check-label" for="to-subscribers">All confirmed subscribers ({{ number_format($subscribers) }})</label></div>
                        <div class="form-check ms-3 mb-2"><input class="form-check-input" type="checkbox" name="confirm" id="confirm" value="1"><label class="form-check-label small" for="confirm">Yes, send to every subscriber</label></div>
                        <textarea name="message" rows="3" class="form-control form-control-sm mb-3" placeholder="Short message (optional)" aria-label="Message">{{ old('message') }}</textarea>
                        <button class="btn btn-primary btn-sm w-100"><i class="fa-solid fa-paper-plane me-2"></i>Send with the Word file attached</button>
                        <div class="form-text text-center">{{ number_format($document->emails_sent) }} sent so far</div>
                    </form>
                @endcan
            @else
                <div class="card-soft p-4">
                    <h2 class="h6">Issue this document</h2>
                    <p class="small text-muted">Gives it a Document ID and QR code and marks it verified. It cannot be changed afterwards.</p>
                    @can('company_documents.issue')
                        <form method="POST" action="{{ route('admin.company-documents.issue', $document) }}">@csrf<button class="btn btn-primary w-100 mb-2"><i class="fa-solid fa-stamp me-2"></i>Issue</button></form>
                    @endcan
                    @can('company_documents.create')<a class="btn btn-outline-secondary w-100" href="{{ route('admin.company-documents.edit', $document) }}">Edit draft</a>@endcan
                </div>
            @endif
        </div>
    </div>
@endsection
