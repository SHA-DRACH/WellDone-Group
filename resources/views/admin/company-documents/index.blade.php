@extends('admin.layouts.app')

@section('title', 'Company Documents')
@section('page-title', 'Company Documents')
@section('page-subtitle', 'Letters and notices on the company letterhead, with a watermark, Document ID and QR code.')

@section('page-actions')
    @can('company_documents.create')
        <a href="{{ route('admin.company-documents.template') }}" class="btn btn-outline-primary"><i class="fa-solid fa-file-word me-2"></i>Word template</a>
        <a href="{{ route('admin.company-documents.create') }}" class="btn btn-primary"><i class="fa-solid fa-plus me-2"></i>New document</a>
    @endcan
@endsection

@section('content')
    <div class="table-card">
        <div class="table-responsive">
            <table class="table align-middle">
                <thead><tr><th>Document</th><th>Document ID</th><th>Status</th><th>Emailed</th><th></th></tr></thead>
                <tbody>
                    @forelse($documents as $document)
                        <tr>
                            <td><a class="fw-semibold text-decoration-none" href="{{ route('admin.company-documents.show', $document) }}">{{ $document->title }}</a>
                                <div class="small text-muted">{{ $document->author?->name }} · {{ $document->created_at->format('d M Y') }}</div></td>
                            <td class="font-monospace small">{{ $document->registeredDocument?->doc_id ?? '—' }}</td>
                            <td><span class="badge bg-{{ $document->isIssued() ? 'success' : 'secondary' }}-subtle text-{{ $document->isIssued() ? 'success' : 'secondary' }}">{{ $document->isIssued() ? 'Issued' : 'Draft' }}</span></td>
                            <td class="small">{{ $document->emails_sent }}</td>
                            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.company-documents.show', $document) }}">Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-5">No documents yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($documents->hasPages())<div class="p-3 border-top">{{ $documents->links() }}</div>@endif
    </div>
@endsection
