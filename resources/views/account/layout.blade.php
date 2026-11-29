@extends('layouts.dashboard', [
    'area' => 'Client Dashboard',
    'menu' => [
        ['label' => 'Overview', 'icon' => 'fa-gauge-high', 'route' => 'account.dashboard'],
        ['label' => 'My Requests', 'icon' => 'fa-file-invoice-dollar', 'route' => 'account.quotes', 'active' => 'account.quotes*'],
        ['label' => 'My Applications', 'icon' => 'fa-briefcase', 'route' => 'account.applications'],
        ['label' => 'My Enquiries', 'icon' => 'fa-envelope', 'route' => 'account.messages'],
        ['label' => 'My Details', 'icon' => 'fa-user', 'route' => 'account.profile'],
    ],
])

@section('dashboard-content')
    @unless(auth()->user()->hasVerifiedEmail())
        <div class="alert alert-warning d-flex align-items-start gap-2 mb-4">
            <i class="fa-solid fa-triangle-exclamation mt-1"></i>
            <div>
                <strong>Please confirm your email address.</strong>
                We sent a verification link to <strong>{{ auth()->user()->email }}</strong>.
                Until it is confirmed you can browse, but you cannot submit a quotation
                request, an application or an enquiry.
                <form method="POST" action="{{ route('verification.resend') }}" class="mt-2">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-warning">Resend the link</button>
                </form>
            </div>
        </div>
    @endunless

    @yield('account-content')
@endsection
