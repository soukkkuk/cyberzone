<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ví của khách: xem số dư, lịch sử, và nạp tiền qua cổng thanh toán GIẢ LẬP.
 *
 * Luồng nạp: chọn số tiền -> tạo "phiếu nạp chờ" (lưu trong session, có mã tham chiếu)
 * -> trang Demo payment gateway -> Pay (ghi sổ cái) hoặc Cancel (không ghi gì).
 */
class WalletController extends Controller
{
    private const PENDING_KEY = 'pending_topup';
    private const PENDING_TTL_MINUTES = 15;

    public function __construct(private WalletService $wallet) {}

    public function index(Request $request)
    {
        // Luôn đọc mới từ database (số dư vừa đổi sau khi nạp)
        $customer = $request->user()->customer()->with(['tier', 'wallet'])->firstOrFail();

        return view('customer.wallet.index', [
            'customer' => $customer,
            'nextTier' => $this->wallet->nextTier($customer),
            'transactions' => DB::table('wallet_transactions')
                ->where('customer_id', $customer->id)
                ->orderByDesc('id')
                ->paginate(15),
            'points' => DB::table('point_transactions')->where('customer_id', $customer->id)->orderByDesc('id')->limit(10)->get(),
        ]);
    }

    public function create()
    {
        return view('customer.wallet.topup', [
            'quickAmounts' => [50000, 100000, 200000],
            'min' => WalletService::TOPUP_MIN,
            'max' => WalletService::TOPUP_MAX,
            'step' => WalletService::TOPUP_STEP,
        ]);
    }

    /** Bước 1: tạo phiếu nạp chờ rồi chuyển sang cổng thanh toán giả. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:'.WalletService::TOPUP_MIN, 'max:'.WalletService::TOPUP_MAX, 'multiple_of:'.WalletService::TOPUP_STEP],
        ], [
            'amount.multiple_of' => 'The amount must be a multiple of 1,000 VND.',
        ]);

        $ref = 'TOP'.now()->format('ymdHis').strtoupper(Str::random(4));
        $request->session()->put(self::PENDING_KEY, [
            'ref' => $ref,
            'amount' => (int) $data['amount'],
            'expires' => now()->addMinutes(self::PENDING_TTL_MINUTES)->timestamp,
        ]);

        return redirect()->route('my.wallet.gateway', $ref);
    }

    /** Bước 2: trang Demo payment gateway. */
    public function gateway(Request $request, string $ref)
    {
        $pending = $this->pending($request, $ref);
        if (! $pending) {
            return redirect()->route('my.wallet')->with('error', 'This payment link has expired. Please start a new top-up.');
        }

        return view('customer.wallet.gateway', ['pending' => $pending, 'customer' => $request->user()->customer]);
    }

    /** Bước 3a: khách bấm Pay -> ghi sổ cái TopUpOnline. */
    public function pay(Request $request, string $ref)
    {
        // pull = lấy ra và XÓA khỏi session: bấm Pay hai lần cũng chỉ cộng tiền một lần
        $pending = $this->pending($request, $ref, pull: true);
        if (! $pending) {
            return redirect()->route('my.wallet')->with('error', 'This payment was already processed or has expired.');
        }

        $result = $this->wallet->topUp(
            $request->user()->customer,
            'TopUpOnline',
            $pending['amount'],
            $request->user()->id,
            'Online top-up (demo gateway) ref '.$pending['ref'],
        );

        $message = 'Top-up successful: +'.number_format($pending['amount']).' VND. New balance: '.number_format($result['balance']).' VND.';
        if ($result['new_tier']) {
            $message .= " Congratulations, you are now a {$result['new_tier']} member!";
        }

        return redirect()->route('my.wallet')->with('success', $message);
    }

    /** Bước 3b: khách bấm Cancel -> không ghi gì. */
    public function cancel(Request $request, string $ref)
    {
        $this->pending($request, $ref, pull: true);

        return redirect()->route('my.wallet')->with('error', 'Top-up cancelled. No money was added.');
    }

    private function pending(Request $request, string $ref, bool $pull = false): ?array
    {
        $pending = $request->session()->get(self::PENDING_KEY);
        if (! $pending || ! hash_equals($pending['ref'], $ref)) {
            return null;
        }
        if ($pull) {
            $request->session()->forget(self::PENDING_KEY);
        }

        return $pending['expires'] >= now()->timestamp ? $pending : null;
    }
}
