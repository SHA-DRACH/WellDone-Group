@extends('layouts.dashboard', [
    'area' => 'Staff Portal',
    'menu' => [
        ['label' => 'Overview', 'icon' => 'fa-gauge-high', 'route' => 'portal.dashboard'],
        ['label' => 'Announcements', 'icon' => 'fa-bullhorn', 'route' => 'portal.announcements', 'active' => 'portal.announcements*'],
        ['label' => 'My Details', 'icon' => 'fa-id-card', 'route' => 'portal.profile'],
    ],
])

@section('page-title', $employee->full_name)
@section('page-subtitle', ($employee->position?->title ?? 'Employee').' · '.$employee->employee_number.' · '.$employee->status_label)

@section('page-actions')
    @if($hr = setting('contact.email_hr'))
        <a href="mailto:{{ $hr }}" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-envelope me-2"></i>Contact HR</a>
    @endif
@endsection

@section('dashboard-content')
    @yield('portal-content')
@endsection
