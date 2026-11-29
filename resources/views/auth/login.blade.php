@extends('layouts.auth')

@section('title', 'Sign in')

@section('content')
    <h1 class="h4 mb-1">{{ site_text('auth-login.sign-in', 'Sign in') }}</h1>
    <p class="text-muted small mb-4">{{ site_text('auth-login.clients-applicants-and-staff-all-sign-in-here', 'Clients, applicants and staff all sign in here — you are taken to the right place automatically.') }}</p>

    {{-- Carries the outcome of confirming an address, which happens on the way here. --}}
    @if(session('status'))
        <div class="alert alert-success small d-flex align-items-start gap-2" role="status">
            <i class="fa-solid fa-circle-check mt-1"></i>
            <div>{{ session('status') }}</div>
        </div>
    @endif

    <form method="POST" action="{{ route('login') }}" novalidate>
        @csrf

        <div class="mb-3">
            <label for="email" class="form-label">Email address</label>
            <input id="email" type="email"
                   class="form-control @error('email') is-invalid @enderror"
                   name="email" value="{{ old('email') }}" required autocomplete="email" autofocus>
            @error('email')
                <span class="invalid-feedback" role="alert">{{ $message }}</span>
            @enderror
        </div>

        <div class="mb-3">
            <div class="d-flex justify-content-between align-items-center">
                <label for="password" class="form-label mb-0">Password</label>
                @if(Route::has('password.otp.request'))
                    <a class="small" href="{{ route('password.otp.request') }}">{{ site_text('auth-login.forgotten', 'Forgotten?') }}</a>
                @endif
            </div>
            <input id="password" type="password"
                   class="form-control mt-1 @error('password') is-invalid @enderror"
                   name="password" required autocomplete="current-password">
            @error('password')
                <span class="invalid-feedback" role="alert">{{ $message }}</span>
            @enderror
        </div>

        <button type="submit" class="btn btn-primary w-100 btn-lg">
            <i class="fa-solid fa-right-to-bracket me-2"></i>{{ site_text('auth-login.sign-in', 'Sign in') }}</button>
    </form>

    @include('auth.partials.google-button', ['label' => 'Sign in with Google'])

    @if(Route::has('register'))
        <div class="text-center mt-4">
            <p class="text-muted small mb-2">{{ site_text('auth-login.new-here-create-a-free-account-to-request-a-q', 'New here? Create a free account to request a quotation, apply for vacancies and track everything you send us.') }}</p>
            <a href="{{ route('register') }}" class="btn btn-outline-primary w-100">
                <i class="fa-solid fa-user-plus me-2"></i>{{ site_text('auth-login.create-an-account', 'Create an account') }}</a>
        </div>
    @endif

    <hr class="my-4">

    {{--
        Fills in the HR email only — never a password. Signing in still goes
        through the normal form, so this is a convenience and not a second
        way into the application.
    --}}
    @if($hrEmail = \App\Support\Navigation::hrSignInAddress())
        <div class="text-center">
            <a href="#" class="small text-decoration-none" data-signin-as="{{ $hrEmail }}">
                <i class="fa-solid fa-user-shield me-1"></i>{{ site_text('auth-login.sign-in-as-hr', 'Sign in as HR') }}</a>
        </div>

        @push('scripts')
        <script>
            document.querySelectorAll('[data-signin-as]').forEach((link) => {
                link.addEventListener('click', (event) => {
                    event.preventDefault();
                    const email = document.getElementById('email');
                    email.value = link.dataset.signinAs;
                    document.getElementById('password').focus();
                });
            });
        </script>
        @endpush
    @endif

    <p class="text-muted text-center mb-0 mt-3" style="font-size:.78rem;">{{ site_text('auth-login.staff-accounts-are-created-by-an-administrato', 'Staff accounts are created by an administrator — contact your ICT manager if you need access to the control panel.') }}</p>
@endsection
