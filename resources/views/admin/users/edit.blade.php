@extends('admin.layouts.app')

@section('title', 'Edit account')
@section('page-title', $record->name)
@section('page-subtitle', $record->position ?: $record->email)

@section('page-actions')
    <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-2"></i>Back to users
    </a>
    @if($record->hasTwoFactor() && $record->id !== auth()->id())
        @can('resetTwoFactor', $record)
            <form method="POST" action="{{ route('admin.users.reset-two-factor', $record) }}"
                  onsubmit="return confirm('Reset two-step sign-in for this person?')">
                @csrf
                <button class="btn btn-outline-danger"><i class="fa-solid fa-shield-halved me-2"></i>Reset two-step sign-in</button>
            </form>
        @endcan
    @endif
@endsection

@section('content')
    @include('admin.users._form')
@endsection
