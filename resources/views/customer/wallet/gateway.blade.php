<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Demo payment gateway</title>
    <link href="{{ asset('vendor/bootstrap/css/bootstrap.min.css') }}" rel="stylesheet">
    <link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
</head>
{{-- Cố ý dùng giao diện sáng, khác website, để giống việc chuyển sang trang của một cổng thanh toán bên ngoài --}}
<body class="bg-light">
<div class="bg-warning text-dark text-center small fw-semibold py-2">
    <i class="bi bi-exclamation-triangle"></i> DEMO PAYMENT GATEWAY · Simulation for the CyberZone student project · No real money is charged
</div>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-5">
            <div class="card shadow-sm border-0">
                <div class="card-body p-4">
                    <div class="d-flex align-items-center gap-2 mb-4">
                        <span class="badge bg-primary fs-6"><i class="bi bi-shield-lock"></i> DemoPay</span>
                        <span class="text-muted small">Secure checkout (simulated)</span>
                    </div>

                    <dl class="row mb-4">
                        <dt class="col-5 text-muted fw-normal">Merchant</dt><dd class="col-7 fw-semibold">CyberZone Gaming Center</dd>
                        <dt class="col-5 text-muted fw-normal">Customer</dt><dd class="col-7">{{ $customer->full_name }} ({{ $customer->customer_code }})</dd>
                        <dt class="col-5 text-muted fw-normal">Description</dt><dd class="col-7">Wallet top-up</dd>
                        <dt class="col-5 text-muted fw-normal">Reference</dt><dd class="col-7 font-monospace">{{ $pending['ref'] }}</dd>
                    </dl>

                    <div class="text-center bg-body-tertiary rounded p-3 mb-4">
                        <div class="text-muted small">Amount to pay</div>
                        <div class="display-6 fw-bold">{{ number_format($pending['amount']) }} VND</div>
                    </div>

                    <form method="post" action="{{ route('my.wallet.gateway.pay', $pending['ref']) }}" class="mb-2">
                        @csrf
                        <button class="btn btn-primary btn-lg w-100" onclick="this.disabled=true; this.form.submit();">
                            <i class="bi bi-check-circle"></i> Pay {{ number_format($pending['amount']) }} VND
                        </button>
                    </form>
                    <form method="post" action="{{ route('my.wallet.gateway.cancel', $pending['ref']) }}">
                        @csrf
                        <button class="btn btn-link text-danger w-100">Cancel and return to CyberZone</button>
                    </form>
                </div>
            </div>
            <p class="text-center text-muted small mt-3">This link expires {{ \Illuminate\Support\Carbon::createFromTimestamp($pending['expires'])->diffForHumans() }}.</p>
        </div>
    </div>
</div>
</body>
</html>
