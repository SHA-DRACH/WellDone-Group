@unless($user->usesSocialLogin())
    <div class="mb-3">
        <label for="{{ $id }}" class="form-label">Your password</label>
        <input id="{{ $id }}" type="password" name="current_password" required autocomplete="current-password"
               class="form-control @error('current_password') is-invalid @enderror">
        @error('current_password')<span class="invalid-feedback">{{ $message }}</span>@enderror
    </div>
@else
    @if($enabled)
        <div class="mb-3">
            <label for="{{ $id }}" class="form-label">Code from your authenticator app</label>
            <input id="{{ $id }}" type="text" name="current_code" required autocomplete="one-time-code"
                   class="form-control @error('current_code') is-invalid @enderror">
            @error('current_code')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
    @endif
@endunless
