@extends('layouts.auth')

@section('title', 'Two-step sign-in')

@section('content')
    <h1 class="h3 mb-2">Two-step sign-in</h1>

    @if(session('status'))
        <div class="alert alert-success small" role="status">{{ session('status') }}</div>
    @endif

    @if($codes = session('recovery_codes'))
        <div class="alert alert-warning">
            <strong>Save these recovery codes now.</strong>
            <p class="small mb-2">Each works once, if you lose your phone. They are not shown again.</p>
            <div class="row row-cols-2 g-1 font-monospace small">
                @foreach($codes as $code)<div class="col">{{ $code }}</div>@endforeach
            </div>
        </div>
    @endif

    @if($enabled)
        <p class="text-muted">
            <i class="fa-solid fa-circle-check text-success me-1"></i>
            On. You have {{ $remaining }} recovery {{ \Illuminate\Support\Str::plural('code', $remaining) }} left.
        </p>

        <a href="{{ $home }}" class="btn btn-primary btn-lg w-100 mb-4">Continue to my dashboard <i class="fa-solid fa-arrow-right ms-2"></i></a>

        <details @if($errors->any()) open @endif>
            <summary class="small fw-semibold text-primary" style="cursor:pointer;">Change these settings</summary>
            <form method="POST" action="{{ route('two-factor.recovery') }}" class="mt-3" novalidate>
                @csrf
                @include('auth.two-factor._password', ['id' => 'pw-recovery'])
                <button class="btn btn-outline-primary w-100">Create new recovery codes</button>
            </form>

            @unless($required)
                <form method="POST" action="{{ route('two-factor.disable') }}" class="mt-3" novalidate>
                    @csrf @method('DELETE')
                    @include('auth.two-factor._password', ['id' => 'pw-disable'])
                    <button class="btn btn-outline-danger w-100">Turn off two-step sign-in</button>
                </form>
            @endunless
        </details>
    @elseif($pending)
        <ol class="text-muted small ps-3">
            <li>Install Google Authenticator or Microsoft Authenticator on your phone.</li>
            <li>In the app, choose <strong>Add</strong> and scan this code.</li>
            <li>Type the 6-digit code the app shows.</li>
        </ol>

        <div class="text-center my-3">
            <img src="{{ $qr }}" alt="QR code for your authenticator app" width="200" height="200" class="border rounded-3 p-2">
            <div class="small text-muted mt-2">Cannot scan? Type this key:</div>
            <code class="user-select-all">{{ trim(chunk_split($user->two_factor_secret, 4, ' ')) }}</code>
        </div>

        <form method="POST" action="{{ route('two-factor.confirm') }}" novalidate>
            @csrf
            <label for="code" class="form-label fw-semibold">Code</label>
            <input id="code" type="text" name="code" inputmode="numeric" maxlength="7" required autofocus autocomplete="one-time-code"
                   class="form-control form-control-lg mb-3 @error('code') is-invalid @enderror" placeholder="123 456">
            @error('code')<span class="invalid-feedback d-block mb-3">{{ $message }}</span>@enderror
            <button class="btn btn-primary btn-lg w-100">Turn on two-step sign-in</button>
        </form>
    @else
        <p class="text-muted">
            After your password you will also type a code from an app on your phone, so a
            stolen password is not enough to get in.
            @if($required)<strong>It is required for staff accounts.</strong>@endif
        </p>

        <form method="POST" action="{{ route('two-factor.enable') }}" novalidate>
            @csrf
            @include('auth.two-factor._password', ['id' => 'pw-enable'])
            <button class="btn btn-primary btn-lg w-100">Set it up</button>
        </form>
    @endif

    <form method="POST" action="{{ route('logout') }}" class="text-center mt-4">
        @csrf
        <button class="btn btn-link btn-sm text-muted">Sign out</button>
    </form>
@endsection
