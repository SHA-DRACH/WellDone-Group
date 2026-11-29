{{--
    The signed-in shell for people who are not in the staff panel: registered
    clients (/account) and employees (/portal). Same sidebar + top bar as the
    staff panel, so a dashboard looks like a dashboard and not a website page.

    Expects: $menu  [['label','icon','route','active'?], …]
             $area  e.g. "Client Dashboard"
--}}
@php($me = auth()->user())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', $area) — {{ setting('company.name') }}</title>
    <link rel="icon" href="{{ brand('favicon') }}" sizes="any">
    @vite(['resources/sass/app.scss', 'resources/js/app.js'])
    @stack('head')
</head>
<body class="admin-body" @include('partials.idle-attributes')>
    <aside class="admin-sidebar" aria-label="{{ $area }}">
        <div class="admin-brand">
            @if(\App\Support\Brand::hasLogo())
                <img src="{{ brand('logo') }}" alt="" width="52" height="36" style="object-fit:contain;background:#fff;border-radius:.4rem;padding:3px;">
            @endif
            <span>{{ setting('company.name') }}<small>{{ $area }}</small></span>
        </div>

        <nav class="admin-nav">
            @foreach($menu as $item)
                <a class="nav-link {{ active_when($item['active'] ?? $item['route']) }}" href="{{ route($item['route']) }}">
                    <i class="fa-solid {{ $item['icon'] }}" aria-hidden="true"></i> {{ $item['label'] }}
                </a>
            @endforeach

            <a class="nav-link" href="{{ route('two-factor.settings') }}">
                <i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Two-step sign-in
            </a>

            <form method="POST" action="{{ route('logout') }}" class="mt-3 pt-3" style="border-top:1px solid rgba(255,255,255,.08);">
                @csrf
                <button type="submit" class="nav-link w-100 border-0 bg-transparent">
                    <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i> Sign out
                </button>
            </form>
        </nav>
    </aside>

    <div class="admin-backdrop"></div>

    <div class="admin-main">
        <div class="admin-topbar">
            <button type="button" class="btn btn-outline-secondary btn-sm d-lg-none" data-sidebar-toggle aria-label="Toggle menu">
                <i class="fa-solid fa-bars"></i>
            </button>
            <a href="{{ route('site.home') }}" class="btn btn-outline-primary btn-sm">
                <i class="fa-solid fa-house me-2"></i>Website
            </a>
            <div class="ms-auto d-flex align-items-center gap-2">
                <img src="{{ $me->avatar_url }}" alt="" width="34" height="34" class="rounded-circle" style="object-fit:cover;">
                <div class="d-none d-sm-block lh-sm">
                    <div class="fw-semibold small">{{ $me->name }}</div>
                    <div class="text-muted" style="font-size:.75rem;">{{ $me->email }}</div>
                </div>
            </div>
        </div>

        <main class="admin-content" id="main-content">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
                <div>
                    <h1 class="h3 mb-1">@yield('page-title', $area)</h1>
                    @hasSection('page-subtitle')<p class="text-muted mb-0">@yield('page-subtitle')</p>@endif
                </div>
                <div class="d-flex flex-wrap gap-2">@yield('page-actions')</div>
            </div>

            @if(session('status'))
                <div class="alert alert-success" role="status">{{ session('status') }}</div>
            @endif
            @include('admin.partials.flash')

            @yield('dashboard-content')
        </main>
    </div>
    @stack('scripts')
</body>
</html>
