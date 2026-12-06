<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Services\PaymentService;
use App\Services\WalletPinService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lịch sử của khách: phiên chơi, hóa đơn, thanh toán; và tự trả hóa đơn Unpaid bằng ví (có PIN - Câu 10).
 * Mọi truy vấn đều lọc theo customer_id của người đang đăng nhập (BR11).
 */
class HistoryController extends Controller
{
    public function index(Request $request)
    {
        $customerId = $request->user()->customer->id;

        return view('customer.history.index', [
            'unpaid' => DB::table('invoices')->where('customer_id', $customerId)->where('status', 'Unpaid')->orderBy('id')->get(),
            'invoices' => DB::table('invoices as i')
                ->leftJoin('play_sessions as s', 's.id', '=', 'i.session_id')
                ->leftJoin('computers as c', 'c.id', '=', 's.computer_id')
                ->where('i.customer_id', $customerId)
                ->orderByDesc('i.id')
                ->select('i.*', 's.started_at', 's.ended_at', 's.plan_type', 'c.code as computer_code')
                ->paginate(10, ['*'], 'page'),
            'payments' => DB::table('payments as p')->join('invoices as i', 'i.id', '=', 'p.invoice_id')
                ->where('i.customer_id', $customerId)
                ->orderByDesc('p.id')->limit(10)
                ->get(['p.*', 'i.invoice_code']),
        ]);
    }

    public function show(Request $request, int $id)
    {
        $invoice = $this->ownInvoice($request, $id);

        $orders = DB::table('orders')
            ->where(fn ($q) => $q->where('session_id', $invoice->session_id ?? 0)->orWhere('id', $invoice->order_id ?? 0))
            ->where('status', 'Completed')->orderBy('id')->get(['id', 'order_code', 'total_amount']);
        $lines = DB::table('order_details as d')->join('products as p', 'p.id', '=', 'd.product_id')
            ->whereIn('d.order_id', $orders->pluck('id'))->get(['d.order_id', 'd.quantity', 'd.line_total', 'p.name'])->groupBy('order_id');

        return view('customer.history.show', [
            'invoice' => $invoice,
            'orders' => $orders->each(fn ($o) => $o->lines = $lines[$o->id] ?? collect()),
            'payments' => DB::table('payments')->where('invoice_id', $id)->orderBy('id')->get(),
            'wallet' => DB::table('wallets')->where('customer_id', $invoice->customer_id)->first(['balance', 'pin_hash']),
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    /** Khách tự trả phần còn lại của hóa đơn Unpaid bằng ví. */
    public function pay(Request $request, int $id, PaymentService $payments, WalletPinService $pins)
    {
        $data = $request->validate([
            'pin' => ['required', 'digits:6'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        $invoice = $this->ownInvoice($request, $id);

        if ($invoice->status !== 'Unpaid') {
            return redirect()->route('my.history.show', $id)->with('success', 'This invoice is already '.strtolower($invoice->status).'.');
        }
        $remaining = (int) $invoice->total_amount - (int) $invoice->paid_amount;
        $balance = (int) DB::table('wallets')->where('customer_id', $invoice->customer_id)->value('balance');
        if ($balance < $remaining) {
            throw ValidationException::withMessages(['pin' => 'Your wallet balance ('.number_format($balance).' VND) is not enough. Please top up first.']);
        }

        $pins->verify($invoice->customer_id, $data['pin']);

        try {
            $payments->record($id, 'Wallet', $remaining, 'InvoicePayment', $request->user()->id, true, $data['idempotency_key'], 'Paid by customer on the website');
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) !== 1062) {
                throw ValidationException::withMessages(['pin' => \App\Support\Code::dbMessage($e) ?? 'The payment could not be recorded.']);
            }
        }

        return redirect()->route('my.history.show', $id)->with('success', 'Invoice paid: '.number_format($remaining).' VND from your wallet.');
    }

    /** Khách tự nhập mã khuyến mãi cho hóa đơn Unpaid của mình (Câu 17b = C). */
    public function promo(Request $request, int $id, \App\Services\PromotionService $promotions)
    {
        $d = $request->validate(['promo_code' => ['required', 'string', 'max:30']]);
        $discount = $promotions->apply($id, $d['promo_code'], $request->user()->customer->id);

        return redirect()->route('my.history.show', $id)->with('success', 'Code applied: −'.number_format($discount).' VND.');
    }

    private function ownInvoice(Request $request, int $id): object
    {
        $invoice = DB::table('invoices as i')
            ->leftJoin('play_sessions as s', 's.id', '=', 'i.session_id')
            ->leftJoin('computers as c', 'c.id', '=', 's.computer_id')
            ->leftJoin('promotions as pr', 'pr.id', '=', 'i.promotion_id')
            ->where('i.id', $id)
            ->where('i.customer_id', $request->user()->customer->id) // khách khác -> 404
            ->first(['i.*', 'pr.code as promotion_code', 's.started_at', 's.ended_at', 's.plan_type', 's.billed_minutes', 's.discount_percent', 'c.code as computer_code']);
        abort_unless($invoice, 404);

        return $invoice;
    }
}
