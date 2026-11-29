@extends('site.layouts.app')

@section('content')
    @include('site.partials.page-header', [
        'title' => site_text('brochure.company-brochure', 'Company Brochure'),
        'subtitle' => site_text('brochure.view-our-brochure-here-or-download-it-to-keep', 'View our brochure here, or download it to keep or share.'),
        'breadcrumbs' => ['About' => route('site.about'), 'Brochure' => null],
    ])

    <section class="section">
        <div class="container">
            <div class="row g-4">
                @forelse($files as $file)
                    <div class="col-lg-6">
                        <div class="card-soft p-3 h-100">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <h2 class="h6 mb-0">{{ $file['label'] }}</h2>
                                <div class="d-flex gap-2">
                                    <a class="btn btn-sm btn-outline-primary" href="{{ $file['url'] }}" target="_blank" rel="noopener"><i class="fa-solid fa-eye me-1"></i>{{ site_text('brochure.view', 'View') }}</a>
                                    <a class="btn btn-sm btn-primary" href="{{ $file['url'] }}" download><i class="fa-solid fa-download me-1"></i>{{ site_text('brochure.download', 'Download') }}</a>
                                </div>
                            </div>
                            {{-- Phones show the buttons; most cannot show a PDF inside a page. --}}
                            <iframe class="d-none d-md-block w-100 border rounded-3" style="height: 520px;" src="{{ $file['url'] }}" title="{{ $file['label'] }}" loading="lazy"></iframe>
                        </div>
                    </div>
                @empty
                    <div class="col-12"><div class="empty-state"><i class="fa-solid fa-book-open"></i><p>{{ site_text('brochure.the-brochure-will-be-published-here-soon', 'The brochure will be published here soon.') }}</p></div></div>
                @endforelse
            </div>
        </div>
    </section>
@endsection
