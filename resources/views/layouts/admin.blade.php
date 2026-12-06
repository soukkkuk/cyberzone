<!doctype html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Dashboard') · CyberZone Admin</title>
    <link href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
    <link href="{{ asset('css/admin.css') }}" rel="stylesheet">
</head>
<body class="cz-admin">
@php
    // Menu: [route, label, icon, permission (null = everyone in /admin)].
    // Mục chỉ hiện khi có quyền; Backend vẫn chặn riêng ở từng route.
    $menu = [
        'Overview' => [
            ['admin.dashboard', 'Dashboard', 'bi-speedometer2', null],
            ['admin.attendance.mine', 'My attendance', 'bi-person-check', 'attendance.self'],
            ['admin.reports', 'Reports & S&OP', 'bi-bar-chart-line', 'report.*'],
        ],
        'Game room' => [
            ['admin.sessions', 'Sessions', 'bi-joystick', 'session.view'],
            ['admin.requests', 'Machine requests', 'bi-hourglass-split', 'request.handle'],
            ['admin.reservations', 'Bookings', 'bi-calendar-event', 'request.handle'],
            ['admin.computers', 'Computers', 'bi-pc-display', 'computer.view'],
            ['admin.maintenance', 'Maintenance', 'bi-tools', 'maintenance.manage'],
            ['admin.pricing', 'Pricing', 'bi-tags', 'pricing.manage'],
        ],
        'Inventory' => [
            ['admin.products', 'Products', 'bi-box', 'product.view'],
            ['admin.purchases', 'Purchase receipts', 'bi-truck', 'purchase.create'],
            ['admin.stock', 'Stock & ledger', 'bi-journal-text', 'stock.view'],
            ['admin.planning', 'Replenishment planning', 'bi-graph-up-arrow', 'stock.view'],
        ],
        'People' => [
            ['admin.employees', 'Employees', 'bi-person-vcard', 'employee.view'],
            ['admin.schedules', 'Work schedule', 'bi-calendar-week', 'schedule.manage'],
            ['admin.attendance', 'Attendance', 'bi-clock-history', 'attendance.manage'],
            ['admin.payroll', 'Payroll', 'bi-cash-stack', 'payroll.view'],
            ['admin.staff-permissions', 'Staff permissions', 'bi-shield-plus', 'staff.permission.assign'],
        ],
        'System' => [
            ['admin.accounts', 'Accounts', 'bi-person-lock', 'account.view'],
            ['admin.roles', 'Roles & permissions', 'bi-shield-lock', 'role.manage'],
            ['admin.settings', 'System settings', 'bi-gear', 'system.config'],
            ['admin.audit', 'Audit log', 'bi-list-check', 'audit.view'],
        ],
        'Customers' => [
            ['admin.customers', 'Members & wallets', 'bi-people', 'customer.view'],
            ['admin.promotions', 'Promotions & campaigns', 'bi-megaphone', 'promotion.manage'],
        ],
        'Sales' => [
            ['admin.orders', 'Food orders', 'bi-cup-hot', 'order.manage'],
            ['admin.invoices', 'Invoices', 'bi-receipt', 'invoice.view'],
        ],
    ];
    $user = auth()->user();
@endphp

<aside class="adm-sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="admSidebar">
    <div class="p-3 d-flex justify-content-between align-items-center">
        <a class="adm-brand text-white text-decoration-none d-flex align-items-center gap-2" href="{{ route('admin.dashboard') }}">
            <span class="adm-logo">CZ</span> CyberZone Admin
        </a>
        <button class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#admSidebar" aria-label="Close"></button>
    </div>
    <nav class="adm-menu pb-3">
        @foreach ($menu as $group => $items)
            @php
                // 'report.*' = có ít nhất một quyền báo cáo (không tính dashboard) hoặc xem lương
                $can = fn ($perm) => $perm === null
                    || ($perm === 'report.*' ? collect(['report.revenue', 'report.sessions', 'report.inventory', 'payroll.view'])->contains(fn ($p) => $user->hasPermission($p))
                                             : $user->hasPermission($perm));
                $visible = array_filter($items, fn ($i) => $can($i[3]));
            @endphp
            @if ($visible)
                <div class="adm-menu-title">{{ $group }}</div>
                @foreach ($visible as [$route, $label, $icon])
                    <a href="{{ route($route) }}" class="@if (request()->routeIs($route, $route.'.*')) active @endif"><i class="bi {{ $icon }}"></i> {{ $label }}</a>
                @endforeach
            @endif
        @endforeach
        <div class="adm-menu-title">Website</div>
        <a href="{{ route('home') }}"><i class="bi bi-globe"></i> Customer website</a>
    </nav>
</aside>

<div class="adm-main">
    <header class="adm-topbar px-3 py-2 d-flex align-items-center gap-2 sticky-top">
        <button class="btn btn-sm btn-outline-secondary d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#admSidebar" aria-label="Menu"><i class="bi bi-list"></i></button>
        <h1 class="h6 mb-0 me-auto">@yield('title', 'Dashboard')</h1>
        <span class="small text-muted d-none d-sm-inline"><i class="bi bi-person-badge"></i> {{ $user->displayName() }}</span>
        <span class="badge text-bg-primary">{{ $user->role->name }}</span>
        <form method="post" action="{{ route('logout') }}">
            @csrf
            <button class="btn btn-sm btn-outline-secondary"><i class="bi bi-box-arrow-right"></i> Log out</button>
        </form>
    </header>

    <main class="p-3 p-lg-4">
        @if (session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        @yield('content')
    </main>
</div>

<script src="{{ asset('vendor/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
@stack('scripts')
</body>
</html>
