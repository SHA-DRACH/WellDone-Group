@extends('admin.layouts.app')

@section('title', 'System Administrators')
@section('page-title', 'System Administrators')
@section('page-subtitle', 'Super Administrator accounts have full control of the system. Kept apart from ordinary users.')

@section('content')
    <div class="row g-4">
        <div class="col-xl-7">
            <div class="table-card">
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead><tr><th>Account</th><th>Two-step sign-in</th><th>Last sign-in</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach($administrators as $admin)
                                <tr>
                                    <td><div class="fw-semibold">{{ $admin->name }}</div><div class="small text-muted">{{ $admin->email }}</div></td>
                                    <td>
                                        <span class="badge bg-{{ $admin->hasTwoFactor() ? 'success' : 'warning' }}-subtle text-{{ $admin->hasTwoFactor() ? 'success' : 'warning' }}">
                                            {{ $admin->hasTwoFactor() ? 'On' : 'Not set up yet' }}
                                        </span>
                                    </td>
                                    <td class="small">{{ $admin->last_login_at?->format('d M Y, H:i') ?? 'Never' }}</td>
                                    <td class="small">{{ $admin->is_active ? 'Active' : 'Inactive' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-xl-5">
            <form method="POST" action="{{ route('admin.system-administrators.store') }}" class="card-soft p-4" novalidate>
                @csrf
                <h2 class="h6 mb-3">Create a Super Administrator</h2>
                <x-form.input name="name" label="Full name" required />
                <x-form.input name="email" type="email" label="Email address" required />
                <x-form.input name="phone" label="Phone" />
                <x-form.input name="position" label="Job title" placeholder="System Administrator" />
                <x-form.input name="current_password" type="password" label="Your own password" required autocomplete="current-password"
                              help="Confirms it is you. The new administrator chooses their own password from a link we email them." />
                <div class="alert alert-warning small">The CEO, the Managing Director and every existing Super Administrator are emailed about this.</div>
                <button class="btn btn-primary w-100"><i class="fa-solid fa-user-shield me-2"></i>Create account</button>
            </form>
        </div>
    </div>
@endsection
