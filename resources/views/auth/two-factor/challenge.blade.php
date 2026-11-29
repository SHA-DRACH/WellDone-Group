@extends('layouts.auth')

@section('title', 'Two-step sign-in')

@section('content')
    <form method="POST" action="{{ route('logout') }}" class="mb-3">
        @csrf
        <button type="submit" class="btn btn-link p-0 text-decoration-none fw-semibold">
            <i class="fa-solid fa-arrow-left me-2"></i>Back to sign in
        </button>
    </form>

    <h1 class="h3 mb-2">Two-step sign-in</h1>
    <p class="text-muted mb-4">
        Open your authenticator app and type the 6-digit code for
        {{ rtrim((string) setting('company.name'), '.') }}. Lost your phone? Type one of your
        recovery codes instead.
    </p>

    <form method="POST" action="{{ route('two-factor.verify') }}" novalidate>
        @csrf

        <label for="code" class="form-label fw-semibold">Code</label>
        <div class="input-group input-group-lg mb-4 has-validation">
            <span class="input-group-text bg-white"><i class="fa-solid fa-shield-halved text-muted"></i></span>
            <input id="code" type="text" name="code" maxlength="20" required autofocus
                   class="form-control border-start-0 @error('code') is-invalid @enderror"
                   autocomplete="one-time-code" autocapitalize="off" spellcheck="false" placeholder="123 456">
            @error('code')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>

        <button type="submit" class="btn btn-primary btn-lg w-100">
            Verify and sign in <i class="fa-solid fa-arrow-right ms-2"></i>
        </button>
    </form>

    <p class="text-muted small text-center mt-4 mb-0">
        No phone and no recovery code? Ask the administrator to reset your two-step sign-in.
    </p>
@endsection
