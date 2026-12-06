<!doctype html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'CyberZone') · CyberZone</title>
    <link href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/customer.css') }}" rel="stylesheet">
</head>
<body class="cz-customer">
<nav class="navbar navbar-expand-lg cz-nav sticky-top">
    <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="{{ route('home') }}">
            <span class="cz-logo">CZ</span> CyberZone
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#czNav" aria-label="Menu">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="czNav">
            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link @if (request()->routeIs('home')) active @endif" href="{{ route('home') }}">Home</a></li>
                <li class="nav-item"><a class="nav-link @if (request()->routeIs('pricing')) active @endif" href="{{ route('pricing') }}">Pricing</a></li>
                <li class="nav-item"><a class="nav-link @if (request()->routeIs('machines')) active @endif" href="{{ route('machines') }}">Machines</a></li>
                @can('self.request_pc')
                    <li class="nav-item"><a class="nav-link @if (request()->routeIs('my.requests*')) active @endif" href="{{ route('my.requests') }}">My request</a></li>
                    <li class="nav-item"><a class="nav-link @if (request()->routeIs('my.reservations*')) active @endif" href="{{ route('my.reservations') }}">Book ahead</a></li>
                @endcan
                @can('self.order')
                    <li class="nav-item"><a class="nav-link @if (request()->routeIs('my.orders*')) active @endif" href="{{ route('my.orders') }}">Food &amp; drinks</a></li>
                @endcan
            </ul>
            <div class="d-flex flex-wrap align-items-center gap-2">
                @auth
                    @if (auth()->user()->isStaffSide())
                        <a class="btn btn-sm btn-cz-outline" href="{{ route('admin.dashboard') }}"><i class="bi bi-speedometer2"></i> Dashboard</a>
                    @endif
                    @if (auth()->user()->customer)
                        {{-- Menu tài khoản của khách --}}
                        <div class="dropdown">
                            <button class="btn btn-sm btn-cz-outline dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="bi bi-person-circle"></i> {{ auth()->user()->displayName() }}
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                @can('self.history')
                                    <li><a class="dropdown-item" href="{{ route('my.wallet') }}"><i class="bi bi-wallet2"></i> Wallet</a></li>
                                    <li><a class="dropdown-item" href="{{ route('my.history') }}"><i class="bi bi-clock-history"></i> History &amp; invoices</a></li>
                                @endcan
                                @can('self.profile')
                                    <li><a class="dropdown-item" href="{{ route('my.profile') }}"><i class="bi bi-person-gear"></i> Profile &amp; PIN</a></li>
                                @endcan
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <form method="post" action="{{ route('logout') }}">
                                        @csrf
                                        <button class="dropdown-item text-danger"><i class="bi bi-box-arrow-right"></i> Log out</button>
                                    </form>
                                </li>
                            </ul>
                        </div>
                    @else
                        <span class="small text-muted"><i class="bi bi-person-circle"></i> {{ auth()->user()->displayName() }}</span>
                        <form method="post" action="{{ route('logout') }}">
                            @csrf
                            <button class="btn btn-sm btn-cz-outline">Log out</button>
                        </form>
                    @endif
                @else
                    <a class="btn btn-sm btn-cz-outline" href="{{ route('login') }}">Log in</a>
                    <a class="btn btn-sm btn-cz" href="{{ route('register') }}">Register</a>
                @endauth
            </div>
        </div>
    </div>
</nav>

<main class="container py-4">
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    @yield('content')
</main>

<footer class="cz-footer py-3">
    <div class="container small d-flex justify-content-between flex-wrap gap-2">
        <span>© {{ date('Y') }} CyberZone Gaming Center</span>
        <span>Open 24/7</span>
    </div>
</footer>

<script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
@stack('scripts')
</body>
</html>
