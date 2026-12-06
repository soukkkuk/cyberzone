<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InvoiceController extends Controller
{
    private const STATUSES = ['Unpaid', 'Open', 'Paid', 'Cancelled'];

    public function index(Request $request)
    {
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : 'Unpaid';

        $invoices = DB::table('invoices as i')
            ->leftJoin('play_sessions as s', 's.id', '=', 'i.session_id')
            ->leftJoin('computers as c', 'c.id', '=', 's.computer_id')
            ->leftJoin('customers as cu', 'cu.id', '=', 'i.customer_id')
            ->where('i.status', $status)
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->query('q').'%';
                $q->where(fn ($w) => $w->where('i.invoice_code', 'like', $term)->orWhere('cu.full_name', 'like', $term)
                    ->orWhere('cu.phone', 'like', $term)->orWhere('s.guest_name', 'like', $term)->orWhere('c.code', 'like', $term));
            })
            ->orderByDesc('i.id')
            ->select('i.*', 's.session_code', 's.guest_name', 'c.code as computer_code', 'cu.full_name', 'cu.customer_code')
            ->paginate(20)
            ->withQueryString();

        return view('admin.invoices.index', [
            'invoices' => $invoices,
            'status' => $status,
            'counts' => DB::table('invoices')->select('status', DB::raw('COUNT(*) as n'))->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function show(int $id)
    {
        $invoice = DB::table('invoices as i')
            ->leftJoin('play_sessions as s', 's.id', '=', 'i.session_id')
            ->leftJoin('computers as c', 'c.id', '=', 's.computer_id')
            ->leftJoin('customers as cu', 'cu.id', '=', 'i.customer_id')
            ->leftJoin('wallets as w', 'w.customer_id', '=', 'i.customer_id')
            ->leftJoin('promotions as pr', 'pr.id', '=', 'i.promotion_id')
            ->where('i.id', $id)
            ->first(['i.*', 'pr.code as promotion_code', 's.session_code', 's.guest_name', 's.plan_type', 's.started_at', 's.ended_at', 's.billed_minutes',
                's.hourly_rate', 's.combo_price', 's.discount_percent', 'c.code as computer_code',
                'cu.full_name', 'cu.customer_code', 'cu.phone', 'w.balance as wallet_balance']);
        abort_unless($invoice, 404);

        return view('admin.invoices.show', [
            'invoice' => $invoice,
            'payments' => DB::table('payments as p')->join('users as u', 'u.id', '=', 'p.received_by')
                ->where('p.invoice_id', $id)->orderBy('p.id')->get(['p.*', 'u.email as received_by_email']),
            'idempotencyKey' => (string) \Illuminate\Support\Str::uuid(),
        ]);
    }

    public function pay(Request $request, int $id, PaymentService $payments)
    {
        $data = $request->validate([
            'method' => ['required', Rule::in(['Cash', 'Wallet'])],
            'amount' => ['required', 'integer', 'min:1'],
            'pin' => ['nullable', 'digits:6'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        abort_unless($request->user()->hasPermission($data['method'] === 'Cash' ? 'payment.cash' : 'payment.wallet'), 403);

        $created = $payments->payAtCounter($id, $data['method'], (int) $data['amount'], $request->user(), $data['pin'] ?? null, $data['idempotency_key']);

        $status = DB::table('invoices')->where('id', $id)->value('status');

        return redirect()->route('admin.invoices.show', $id)->with('success', ! $created
            ? 'This payment was already recorded.'
            : ($status === 'Paid' ? 'Payment received. The invoice is fully paid.' : 'Partial payment received.'));
    }

    /**
     * Hủy hóa đơn (ví dụ khách vãng lai bỏ về không trả): chỉ Manager (quyền wallet.adjust = chỉnh sửa tài chính có lý do),
     * chỉ hóa đơn Unpaid CHƯA thu đồng nào, bắt buộc lý do (lưu ở audit_logs vì bảng invoices không có cột lý do).
     * Trigger trong database cũng chặn hủy hóa đơn đã có thanh toán. Hóa đơn không bao giờ bị xóa (BR14).
     */
    public function cancel(Request $request, int $id)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);

        $ok = DB::transaction(function () use ($id, $data) {
            $inv = DB::table('invoices')->where('id', $id)->lockForUpdate()->first();
            if (! $inv || $inv->status !== 'Unpaid' || (int) $inv->paid_amount > 0) {
                return false;
            }
            DB::table('invoices')->where('id', $id)->update(['status' => 'Cancelled']);
            \App\Support\Audit::log('invoice.cancel', 'invoice', $id, $inv->invoice_code.' ('.number_format($inv->total_amount).'): '.$data['reason']);

            return true;
        });

        return redirect()->route('admin.invoices.show', $id)->with($ok ? 'success' : 'error', $ok
            ? 'Invoice cancelled. It no longer counts as unpaid; the reason is in the audit log.'
            : 'Only an unpaid invoice with no payment at all can be cancelled.');
    }
}
