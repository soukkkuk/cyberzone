<?php

use App\Http\Controllers\Admin\ComputerController;
use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\AttendanceController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\ReservationController as AdminReservationController;
use App\Http\Controllers\Admin\StaffPermissionController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\CatalogController;
use App\Http\Controllers\Admin\PayrollController;
use App\Http\Controllers\Admin\ScheduleController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\PlanningController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\PurchaseController;
use App\Http\Controllers\Admin\StockController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\EmployeeController;
use App\Http\Controllers\Admin\PromotionController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\MaintenanceController;
use App\Http\Controllers\Admin\PricingController as AdminPricingController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\RequestController;
use App\Http\Controllers\Admin\SessionController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Customer\HistoryController;
use App\Http\Controllers\Customer\HomeController;
use App\Http\Controllers\Customer\ProfileController;
use App\Http\Controllers\Customer\ReservationController as CustomerReservationController;
use App\Http\Controllers\Customer\MachineController;
use App\Http\Controllers\Customer\OrderController as CustomerOrderController;
use App\Http\Controllers\Customer\PlayRequestController;
use App\Http\Controllers\Customer\PricingController;
use App\Http\Controllers\Customer\WalletController;
use Illuminate\Support\Facades\Route;

// ---------- Customer Website (trang công khai) ----------
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/pricing', [PricingController::class, 'index'])->name('pricing');
Route::get('/machines', [MachineController::class, 'index'])->name('machines');

// ---------- Đăng nhập / đăng ký (chỉ khi chưa đăng nhập) ----------
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// ---------- Khu của khách (My account) ----------
Route::prefix('my')->name('my.')->middleware(['auth', 'customer'])->group(function () {
    Route::middleware('permission:self.request_pc')->group(function () {
        Route::get('/requests', [PlayRequestController::class, 'index'])->name('requests');
        Route::get('/requests/new/{code}', [PlayRequestController::class, 'create'])->name('requests.create');
        // throttle: tối đa 10 lần gửi / phút, chống dò mã check-in
        Route::post('/requests', [PlayRequestController::class, 'store'])->middleware('throttle:10,1')->name('requests.store');
        Route::post('/requests/{id}/cancel', [PlayRequestController::class, 'cancel'])->whereNumber('id')->name('requests.cancel');

        // Đặt trước máy (dùng chung quyền gửi yêu cầu máy)
        Route::get('/reservations', [CustomerReservationController::class, 'index'])->name('reservations');
        Route::post('/reservations', [CustomerReservationController::class, 'store'])->middleware('throttle:10,1')->name('reservations.store');
        Route::post('/reservations/{id}/cancel', [CustomerReservationController::class, 'cancel'])->whereNumber('id')->name('reservations.cancel');
    });

    Route::middleware('permission:self.order')->group(function () {
        Route::get('/orders', [CustomerOrderController::class, 'index'])->name('orders');
        Route::post('/orders', [CustomerOrderController::class, 'store'])->middleware('throttle:20,1')->name('orders.store');
        Route::post('/orders/{id}/cancel', [CustomerOrderController::class, 'cancel'])->whereNumber('id')->name('orders.cancel');
    });

    Route::middleware('permission:self.history')->group(function () {
        Route::get('/history', [HistoryController::class, 'index'])->name('history');
        Route::get('/history/{id}', [HistoryController::class, 'show'])->whereNumber('id')->name('history.show');
    });
    Route::post('/history/{id}/promo', [HistoryController::class, 'promo'])->whereNumber('id')
        ->middleware(['permission:self.history', 'throttle:10,1'])->name('history.promo');
    Route::post('/history/{id}/pay', [HistoryController::class, 'pay'])->whereNumber('id')
        ->middleware(['permission:self.pay_wallet', 'throttle:10,1'])->name('history.pay');

    Route::middleware('permission:self.profile')->group(function () {
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile');
        Route::post('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::post('/profile/password', [ProfileController::class, 'password'])->name('profile.password');
        Route::post('/profile/pin', [ProfileController::class, 'pin'])->middleware('throttle:10,1')->name('profile.pin');
    });

    Route::get('/wallet', [WalletController::class, 'index'])->middleware('permission:self.history')->name('wallet');
    Route::middleware('permission:self.topup')->group(function () {
        Route::get('/wallet/topup', [WalletController::class, 'create'])->name('wallet.topup');
        Route::post('/wallet/topup', [WalletController::class, 'store'])->name('wallet.topup.store');
        Route::get('/wallet/gateway/{ref}', [WalletController::class, 'gateway'])->name('wallet.gateway');
        Route::post('/wallet/gateway/{ref}/pay', [WalletController::class, 'pay'])->name('wallet.gateway.pay');
        Route::post('/wallet/gateway/{ref}/cancel', [WalletController::class, 'cancel'])->name('wallet.gateway.cancel');
    });
});

// ---------- Management Dashboard ----------
Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    // Máy, bảo trì, bảng giá
    Route::get('/computers', [ComputerController::class, 'index'])
        ->middleware('permission:computer.view')->name('computers');
    Route::middleware('permission:computer.manage')->group(function () {
        Route::get('/computers/new', [ComputerController::class, 'create'])->name('computers.create');
        Route::post('/computers', [ComputerController::class, 'store'])->name('computers.store');
        Route::get('/computers/{id}/edit', [ComputerController::class, 'edit'])->whereNumber('id')->name('computers.edit');
        Route::post('/computers/{id}', [ComputerController::class, 'update'])->whereNumber('id')->name('computers.update');
        Route::post('/computers/{id}/toggle', [ComputerController::class, 'toggle'])->whereNumber('id')->name('computers.toggle');
    });
    Route::middleware('permission:maintenance.manage')->group(function () {
        Route::get('/maintenance', [MaintenanceController::class, 'index'])->name('maintenance');
        Route::post('/maintenance', [MaintenanceController::class, 'store'])->name('maintenance.store');
        Route::post('/maintenance/{id}/finish', [MaintenanceController::class, 'finish'])->whereNumber('id')->name('maintenance.finish');
    });
    Route::middleware('permission:pricing.manage')->group(function () {
        Route::get('/pricing', [AdminPricingController::class, 'index'])->name('pricing');
        Route::post('/pricing', [AdminPricingController::class, 'store'])->name('pricing.store');
    });

    // Yêu cầu máy từ website
    Route::get('/requests', [RequestController::class, 'index'])->middleware('permission:request.handle')->name('requests');
    Route::post('/requests/{id}/reject', [RequestController::class, 'reject'])->whereNumber('id')
        ->middleware('permission:request.handle')->name('requests.reject');

    // Đặt trước máy
    Route::middleware('permission:request.handle')->group(function () {
        Route::get('/reservations', [AdminReservationController::class, 'index'])->name('reservations');
        Route::post('/reservations/{id}/cancel', [AdminReservationController::class, 'cancel'])->whereNumber('id')->name('reservations.cancel');
    });

    // Phiên chơi
    Route::get('/sessions', [SessionController::class, 'index'])->middleware('permission:session.view')->name('sessions');
    Route::middleware('permission:session.open')->group(function () {
        Route::get('/sessions/open', [SessionController::class, 'create'])->name('sessions.create');
        Route::post('/sessions', [SessionController::class, 'store'])->name('sessions.store');
    });
    Route::middleware('permission:session.close')->group(function () {
        Route::get('/sessions/{id}/end', [SessionController::class, 'confirmEnd'])->whereNumber('id')->name('sessions.end');
        Route::post('/sessions/{id}/end', [SessionController::class, 'end'])->whereNumber('id');
    });

    // Đơn đồ ăn / nước
    Route::get('/orders', [AdminOrderController::class, 'index'])->middleware('permission:order.manage')->name('orders');
    Route::middleware('permission:order.create')->group(function () {
        Route::get('/orders/new', [AdminOrderController::class, 'create'])->name('orders.create');
        Route::post('/orders', [AdminOrderController::class, 'store'])->name('orders.store');
    });
    Route::middleware('permission:order.manage')->group(function () {
        Route::post('/orders/{id}/confirm', [AdminOrderController::class, 'confirm'])->whereNumber('id')->name('orders.confirm');
        Route::post('/orders/{id}/complete', [AdminOrderController::class, 'complete'])->whereNumber('id')->name('orders.complete');
        Route::post('/orders/{id}/cancel', [AdminOrderController::class, 'cancel'])->whereNumber('id')->name('orders.cancel');
    });

    // Kho (SCM)
    Route::get('/products', [ProductController::class, 'index'])->middleware('permission:product.view')->name('products');
    Route::middleware('permission:product.manage')->group(function () {
        Route::get('/products/new', [ProductController::class, 'create'])->name('products.create');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{id}/edit', [ProductController::class, 'edit'])->whereNumber('id')->name('products.edit');
        Route::post('/products/{id}', [ProductController::class, 'update'])->whereNumber('id')->name('products.update');
        Route::post('/products/{id}/components', [ProductController::class, 'component'])->whereNumber('id')->name('products.component');
    });
    Route::middleware('permission:category.manage')->group(function () {
        Route::get('/categories', [CatalogController::class, 'categories'])->name('categories');
        Route::post('/categories', [CatalogController::class, 'saveCategory'])->name('categories.store');
        Route::post('/categories/{id}', [CatalogController::class, 'saveCategory'])->whereNumber('id')->name('categories.update');
    });
    Route::middleware('permission:supplier.manage')->group(function () {
        Route::get('/suppliers', [CatalogController::class, 'suppliers'])->name('suppliers');
        Route::post('/suppliers', [CatalogController::class, 'saveSupplier'])->name('suppliers.store');
        Route::post('/suppliers/{id}', [CatalogController::class, 'saveSupplier'])->whereNumber('id')->name('suppliers.update');
    });
    Route::middleware('permission:purchase.create')->group(function () {
        Route::get('/purchases', [PurchaseController::class, 'index'])->name('purchases');
        Route::post('/purchases', [PurchaseController::class, 'store'])->name('purchases.store');
        Route::get('/purchases/{id}', [PurchaseController::class, 'show'])->whereNumber('id')->name('purchases.show');
        Route::post('/purchases/{id}/line', [PurchaseController::class, 'line'])->whereNumber('id')->name('purchases.line');
        Route::post('/purchases/{id}/order', [PurchaseController::class, 'order'])->whereNumber('id')->name('purchases.order');
        Route::post('/purchases/{id}/cancel', [PurchaseController::class, 'cancel'])->whereNumber('id')->name('purchases.cancel');
    });
    Route::post('/purchases/{id}/confirm', [PurchaseController::class, 'confirm'])->whereNumber('id')
        ->middleware('permission:purchase.confirm')->name('purchases.confirm');
    Route::get('/planning', [PlanningController::class, 'index'])->middleware('permission:stock.view')->name('planning');
    Route::post('/planning/drafts', [PlanningController::class, 'createDrafts'])->middleware('permission:purchase.create')->name('planning.drafts');
    Route::get('/stock', [StockController::class, 'index'])->middleware('permission:stock.view')->name('stock');
    Route::post('/stock/issue', [StockController::class, 'issue'])->middleware('permission:stock.issue')->name('stock.issue');

    // Nhân sự (HRM): hồ sơ, hợp đồng
    Route::middleware('permission:employee.manage')->group(function () {
        Route::get('/employees/new', [EmployeeController::class, 'create'])->name('employees.create');
        Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
        Route::get('/employees/{id}/edit', [EmployeeController::class, 'edit'])->whereNumber('id')->name('employees.edit');
        Route::post('/employees/{id}', [EmployeeController::class, 'update'])->whereNumber('id')->name('employees.update');
    });
    Route::middleware('permission:employee.view')->group(function () {
        Route::get('/employees', [EmployeeController::class, 'index'])->name('employees');
        Route::get('/employees/{id}', [EmployeeController::class, 'show'])->whereNumber('id')->name('employees.show');
    });
    Route::middleware('permission:contract.manage')->group(function () {
        Route::post('/employees/{id}/contracts', [EmployeeController::class, 'storeContract'])->whereNumber('id')->name('contracts.store');
        Route::post('/contracts/{id}/end', [EmployeeController::class, 'endContract'])->whereNumber('id')->name('contracts.end');
    });
    Route::post('/lookups/{table}', [EmployeeController::class, 'storeLookup'])->whereIn('table', ['departments', 'positions'])
        ->middleware('permission:department.manage')->name('lookups.store');

    // Nhân sự (HRM): chấm công, phân ca, lương
    Route::middleware('permission:attendance.self')->group(function () {
        Route::get('/my-attendance', [AttendanceController::class, 'mine'])->name('attendance.mine');
        Route::post('/my-attendance/check-in', [AttendanceController::class, 'checkIn'])->name('attendance.checkin');
        Route::post('/my-attendance/check-out', [AttendanceController::class, 'checkOut'])->name('attendance.checkout');
    });
    Route::middleware('permission:attendance.manage')->group(function () {
        Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance');
        Route::post('/attendance/manual', [AttendanceController::class, 'manual'])->name('attendance.manual');
        Route::post('/attendance/{id}/adjust', [AttendanceController::class, 'adjust'])->whereNumber('id')->name('attendance.adjust');
    });
    Route::middleware('permission:schedule.manage')->group(function () {
        Route::get('/schedules', [ScheduleController::class, 'index'])->name('schedules');
        Route::post('/schedules', [ScheduleController::class, 'assign'])->name('schedules.assign');
        Route::post('/schedules/{id}/cancel', [ScheduleController::class, 'cancel'])->whereNumber('id')->name('schedules.cancel');
    });
    Route::post('/shifts/{id}', [ScheduleController::class, 'updateShift'])->whereNumber('id')->middleware('permission:shift.manage')->name('shifts.update');
    Route::middleware('permission:payroll.view')->group(function () {
        Route::get('/payroll', [PayrollController::class, 'index'])->name('payroll');
        Route::get('/payroll/{id}', [PayrollController::class, 'show'])->whereNumber('id')->name('payroll.show');
    });
    Route::middleware('permission:payroll.manage')->group(function () {
        Route::post('/payroll/calculate', [PayrollController::class, 'calculate'])->name('payroll.calculate');
        Route::post('/payroll/{id}/adjust', [PayrollController::class, 'adjust'])->whereNumber('id')->name('payroll.adjust');
        Route::post('/payroll/{id}/confirm', [PayrollController::class, 'confirm'])->whereNumber('id')->name('payroll.confirm');
    });

    // Khách hàng (CRM)
    Route::middleware('permission:customer.manage')->group(function () {
        Route::get('/customers/new', [CustomerController::class, 'create'])->name('customers.create');
        Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::post('/customers/{id}', [CustomerController::class, 'update'])->whereNumber('id')->name('customers.update');
    });
    Route::middleware('permission:customer.view')->group(function () {
        Route::get('/customers', [CustomerController::class, 'index'])->name('customers');
        Route::get('/customers/{id}', [CustomerController::class, 'show'])->whereNumber('id')->name('customers.show');
    });
    Route::post('/customers/{id}/topup', [CustomerController::class, 'topup'])->whereNumber('id')
        ->middleware('permission:wallet.topup_cash')->name('customers.topup');
    Route::post('/customers/{id}/adjust', [CustomerController::class, 'adjust'])->whereNumber('id')
        ->middleware('permission:wallet.adjust')->name('customers.adjust');

    // Báo cáo (quyền của từng tab kiểm tra trong controller)
    Route::get('/reports', [ReportController::class, 'index'])->name('reports');

    // Hệ thống (Admin) và cấp quyền Staff (Manager)
    Route::get('/accounts', [AccountController::class, 'index'])->middleware('permission:account.view')->name('accounts');
    Route::post('/accounts', [AccountController::class, 'store'])->middleware('permission:account.create')->name('accounts.store');
    Route::post('/accounts/{id}/reset', [AccountController::class, 'resetPassword'])->whereNumber('id')->middleware('permission:account.update')->name('accounts.reset');
    Route::post('/accounts/{id}/lock', [AccountController::class, 'toggleLock'])->whereNumber('id')->middleware('permission:account.lock')->name('accounts.lock');
    Route::get('/roles', [AccountController::class, 'roles'])->middleware('permission:role.manage')->name('roles');
    Route::middleware('permission:system.config')->group(function () {
        Route::get('/settings', [SystemController::class, 'settings'])->name('settings');
        Route::post('/settings/{key}', [SystemController::class, 'updateSetting'])->name('settings.update');
    });
    Route::get('/audit', [SystemController::class, 'audit'])->middleware('permission:audit.view')->name('audit');
    Route::middleware('permission:staff.permission.assign')->group(function () {
        Route::get('/staff-permissions', [StaffPermissionController::class, 'index'])->name('staff-permissions');
        Route::post('/staff-permissions/{id}', [StaffPermissionController::class, 'update'])->whereNumber('id')->name('staff-permissions.update');
    });

    // Khuyến mãi / Marketing
    Route::middleware('permission:promotion.manage')->group(function () {
        Route::get('/promotions', [PromotionController::class, 'index'])->name('promotions');
        Route::post('/promotions', [PromotionController::class, 'store'])->name('promotions.store');
        Route::post('/promotions/{id}', [PromotionController::class, 'update'])->whereNumber('id')->name('promotions.update');
    });
    Route::post('/invoices/{id}/promo', [PromotionController::class, 'applyToInvoice'])->whereNumber('id')
        ->middleware('permission:invoice.view')->name('invoices.promo');

    // Hóa đơn và thu tiền (quyền Cash / Wallet kiểm tra thêm trong controller)
    Route::middleware('permission:invoice.view')->group(function () {
        Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices');
        Route::get('/invoices/{id}', [InvoiceController::class, 'show'])->whereNumber('id')->name('invoices.show');
        Route::post('/invoices/{id}/pay', [InvoiceController::class, 'pay'])->whereNumber('id')->name('invoices.pay');
        Route::post('/invoices/{id}/cancel', [InvoiceController::class, 'cancel'])->whereNumber('id')
            ->middleware('permission:wallet.adjust')->name('invoices.cancel');
    });
});
