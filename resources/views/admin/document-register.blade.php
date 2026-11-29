@extends('admin.layouts.app')

@section('title', 'Document Register')
@section('page-title', 'Document Register')
@section('page-subtitle', 'Every uploaded or issued document and its Document ID. Verified means issued or approved by the company.')

@section('content')
    <div class="table-card">
        <form method="GET" class="row g-2 p-3 border-bottom">
            <div class="col-md-5"><input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Document ID or title" aria-label="Search"></div>
            <div class="col-6 col-md-3">
                <select name="kind" class="form-select form-select-sm" aria-label="Type">
                    <option value="">All types</option>
                    @foreach($kinds as $kind)<option @selected(request('kind') === $kind)>{{ $kind }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <select name="status" class="form-select form-select-sm" aria-label="Status">
                    <option value="">All</option>
                    @foreach(App\Models\RegisteredDocument::STATUSES as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Filter</button></div>
        </form>
        <div class="table-responsive">
            <table class="table align-middle">
                <thead><tr><th>Document ID</th><th>Document</th><th>Recorded</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse($documents as $entry)
                        <tr>
                            <td class="font-monospace small text-nowrap">{{ $entry->doc_id }}</td>
                            <td><div class="fw-semibold small">{{ $entry->title }}</div><div class="small text-muted">{{ $entry->kind }}</div></td>
                            <td class="small">{{ $entry->created_at->format('d M Y') }}<div class="text-muted">{{ $entry->registrar?->name ?? 'Website' }}</div></td>
                            <td>
                                <span class="badge bg-{{ $entry->status_colour }}-subtle text-{{ $entry->status_colour }}">{{ $entry->status_label }}</span>
                                @if($entry->verifier)<div class="small text-muted">{{ $entry->verifier->name }}</div>@endif
                            </td>
                            <td class="text-end text-nowrap">
                                <a class="btn btn-sm btn-outline-secondary" href="{{ $entry->verify_url }}" target="_blank" rel="noopener" title="Open the public check page"><i class="fa-solid fa-eye"></i></a>
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.document-register.qr', $entry) }}" title="Download the QR code"><i class="fa-solid fa-qrcode"></i></a>
                            </td>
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
