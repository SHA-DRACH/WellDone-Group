@extends('admin.layouts.app')

@section('title', 'Website Text')
@section('page-title', 'Website Text')
@section('page-subtitle', 'Change the wording of the public website. Clear a box to go back to the original.')

@section('content')
    <div class="row g-4">
        <div class="col-lg-3">
            <div class="card-soft p-3 nav flex-column nav-pills">
                @foreach($pages as $p)
                    <a class="nav-link text-start {{ $p === $page ? 'active' : '' }}" href="{{ route('admin.site-text.edit', $p) }}">{{ \Illuminate\Support\Str::headline($p) }}</a>
                @endforeach
            </div>
        </div>
        <div class="col-lg-9">
            <form method="POST" action="{{ route('admin.site-text.update', $page) }}" class="card-soft p-4">
                @csrf @method('PUT')
                <h2 class="h5 mb-3">{{ \Illuminate\Support\Str::headline($page) }}</h2>
                @foreach($items as $key => $default)
                    @php($current = setting('text.'.$key, $default))
                    <div class="mb-3">
                        <label class="form-label small mb-1" for="t-{{ md5($key) }}">{{ \Illuminate\Support\Str::limit($default, 90) }}
                            @if($current !== $default)<span class="badge bg-primary-subtle text-primary">Changed</span>@endif
                        </label>
                        <textarea id="t-{{ md5($key) }}" name="text[{{ md5($key) }}]" rows="{{ max(1, min(5, (int) ceil(strlen($current) / 85))) }}" maxlength="3000" class="form-control">{{ old('text.'.md5($key), $current) }}</textarea>
                    </div>
                @endforeach
                <div class="position-sticky bottom-0 bg-white py-3 border-top">
                    <button class="btn btn-primary"><i class="fa-solid fa-floppy-disk me-2"></i>Save</button>
                </div>
            </form>
        </div>
    </div>
@endsection
