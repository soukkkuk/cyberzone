<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\CustomerService;
use App\Services\WalletService;
use App\Support\Audit;
use App\Support\Code;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * CRM tại quầy: tìm khách, xem ví, nạp tiền mặt, điều chỉnh ví (Manager), thêm / sửa khách.
 * Số dư ví chỉ hiện cho người có quyền wallet.view.
 */
class CustomerController extends Controller
{
    public function __construct(private WalletService $wallet) {}

    public function index(Request $request)
    {
        $term = trim((string) $request->query('q'));

        $customers = DB::table('customers as c')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->join('membership_tiers as t', 't.id', '=', 'c.tier_id')
            ->join('wallets as w', 'w.customer_id', '=', 'c.id')
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('c.full_name', 'like', "%{$term}%")
                ->orWhere('c.phone', 'like', "%{$term}%")->orWhere('c.customer_code', 'like', "%{$term}%")
                ->orWhere('u.email', 'like', "%{$term}%")))
            ->orderBy('c.customer_code')
            ->select('c.*', 'u.email', 'u.status as account_status', 't.name as tier_name', 'w.balance',
                DB::raw("(SELECT COUNT(*) FROM invoices i WHERE i.customer_id = c.id AND i.status = 'Unpaid') as unpaid"))
            ->paginate(20)
            ->withQueryString();

        return view('admin.customers.index', ['customers' => $customers, 'term' => $term]);
    }

    public function show(int $id)
    {
        $customer = $this->row($id);

        return view('admin.customers.show', [
            'c' => $customer,
            'nextTier' => $this->wallet->nextTier(Customer::findOrFail($id)),
            'transactions' => DB::table('wallet_transactions as t')->leftJoin('users as u', 'u.id', '=', 't.created_by')
                ->where('t.customer_id', $id)->orderByDesc('t.id')->limit(15)->get(['t.*', 'u.email as by_email']),
            'invoices' => DB::table('invoices')->where('customer_id', $id)->orderByDesc('id')->limit(10)->get(),
            'topupMin' => WalletService::TOPUP_MIN,
            'topupMax' => WalletService::TOPUP_MAX,
        ]);
    }

    public function create()
    {
        return view('admin.customers.create');
    }

    /** Đăng ký thành viên tại quầy (Câu 11): mật khẩu tạm hiện MỘT lần. */
    public function store(Request $request, CustomerService $customers)
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'regex:/^0[0-9]{9}$/', 'unique:customers,phone'],
            'email' => ['required', 'email', 'max:120', 'unique:users,email'],
        ], ['phone.regex' => 'The phone number must have 10 digits and start with 0.']);

        $tempPassword = Str::password(8, symbols: false);
        $customer = $customers->register($data['full_name'], $data['phone'], $data['email'], $tempPassword);
        Audit::log('customer.create', 'customer', $customer->id, 'Registered at the counter: '.$customer->customer_code);

        return redirect()->route('admin.customers.show', $customer->id)
            ->with('success', 'Member '.$customer->customer_code.' created.')
            ->with('temp_password', $tempPassword); // chỉ tồn tại cho lần hiển thị kế tiếp
    }

    public function update(Request $request, int $id)
    {
        $customer = Customer::findOrFail($id);
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:100'],
            'phone' => ['required', 'regex:/^0[0-9]{9}$/', Rule::unique('customers', 'phone')->ignore($id)],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['phone.regex' => 'The phone number must have 10 digits and start with 0.']);

        $customer->update($data);
        Audit::log('customer.update', 'customer', $id, 'Name/phone/note edited');

        return back()->with('success', 'Customer updated.');
    }

    /** Nạp tiền mặt tại quầy. */
    public function topup(Request $request, int $id)
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:'.WalletService::TOPUP_MIN, 'max:'.WalletService::TOPUP_MAX, 'multiple_of:'.WalletService::TOPUP_STEP],
        ], ['amount.multiple_of' => 'The amount must be a multiple of 1,000 VND.']);

        $customer = Customer::findOrFail($id);
        $result = $this->wallet->topUp($customer, 'TopUpCash', (int) $data['amount'], $request->user()->id, 'Cash top-up at the counter');
        Audit::log('wallet.topup_cash', 'customer', $id, 'Amount '.$data['amount']);

        $msg = 'Received '.number_format($data['amount']).' VND cash. New balance: '.number_format($result['balance']).' VND.';

        return back()->with('success', $result['new_tier'] ? $msg." Upgraded to {$result['new_tier']}." : $msg);
    }

    /** Điều chỉnh ví: chỉ Manager (wallet.adjust), bắt buộc lý do. */
    public function adjust(Request $request, int $id)
    {
        $data = $request->validate([
            'direction' => ['required', Rule::in(['In', 'Out'])],
            'amount' => ['required', 'integer', 'min:1', 'max:'.WalletService::ADJUST_MAX],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $customer = Customer::findOrFail($id);
        try {
            $balance = $this->wallet->adjust($customer, $data['direction'], (int) $data['amount'], $data['reason'], $request->user()->id);
        } catch (QueryException $e) {
            throw ValidationException::withMessages(['amount' => Code::dbMessage($e) ?? 'The adjustment could not be saved.']);
        }
        Audit::log('wallet.adjust', 'customer', $id, ($data['direction'] === 'In' ? '+' : '-').$data['amount'].' | '.$data['reason']);

        return back()->with('success', 'Wallet adjusted. New balance: '.number_format($balance).' VND.');
    }

    private function row(int $id): object
    {
        $row = DB::table('customers as c')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->join('membership_tiers as t', 't.id', '=', 'c.tier_id')
            ->join('wallets as w', 'w.customer_id', '=', 'c.id')
            ->where('c.id', $id)
            ->first(['c.*', 'u.email', 'u.status as account_status', 'u.last_login_at', 't.name as tier_name', 't.discount_percent',
                'w.balance', 'w.pin_hash', 'w.pin_locked_until']);
        abort_unless($row, 404);

        return $row;
    }
}
