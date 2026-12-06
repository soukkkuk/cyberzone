<?php

namespace App\Services;

use App\Models\User;
use App\Support\Code;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ghi nhận thanh toán. Bảng payments không sửa/xóa được (trigger).
 * Trigger trên payments tự cộng invoices.paid_amount, chặn trả quá tổng (BR12)
 * và chuyển hóa đơn Unpaid -> Paid khi trả đủ.
 */
class PaymentService
{
    public function __construct(private WalletPinService $pins) {}

    /**
     * Ghi một khoản thanh toán (nội bộ, đã kiểm tra quyền và PIN trước đó).
     * Trả bằng ví: thêm dòng Payment (số âm) vào sổ cái ví trước, rồi ghi payments trỏ tới dòng đó.
     */
    public function record(int $invoiceId, string $method, int $amount, string $purpose, int $userId,
                           bool $pinVerified = false, ?string $idempotencyKey = null, ?string $note = null): int
    {
        return DB::transaction(function () use ($invoiceId, $method, $amount, $purpose, $userId, $pinVerified, $idempotencyKey, $note) {
            $invoice = DB::table('invoices')->where('id', $invoiceId)->lockForUpdate()->first();
            $walletTxnId = null;

            if ($method === 'Wallet') {
                if (! $invoice->customer_id) {
                    throw ValidationException::withMessages(['method' => 'Walk-in guests cannot pay by wallet.']);
                }
                $walletTxnId = DB::table('wallet_transactions')->insertGetId([
                    'customer_id' => $invoice->customer_id,
                    'txn_type' => 'Payment',
                    'amount' => -$amount,
                    'invoice_id' => $invoiceId,
                    'note' => ($purpose === 'ComboPrepaid' ? 'Combo prepayment ' : 'Payment for ').$invoice->invoice_code,
                    'created_by' => $userId,
                    'created_at' => now(),
                ]);
            }

            $paymentId = DB::table('payments')->insertGetId([
                'payment_code' => Code::next('payments', 'payment_code', 'PAY'),
                'invoice_id' => $invoiceId,
                'method' => $method,
                'purpose' => $purpose,
                'amount' => $amount,
                'wallet_txn_id' => $walletTxnId,
                'wallet_pin_verified' => $pinVerified ? 1 : 0,
                'received_by' => $userId,
                'idempotency_key' => $idempotencyKey,
                'paid_at' => now(),
                'note' => $note,
            ]);

            // trigger có thể vừa chuyển hóa đơn sang Paid -> cộng điểm (nếu là thành viên)
            app(LoyaltyService::class)->awardForInvoice($invoiceId);

            return $paymentId;
        });
    }

    /**
     * Nhân viên thu tiền một hóa đơn Unpaid tại quầy (tiền mặt, hoặc trừ ví có PIN).
     * Cho phép trả một phần (ví dụ một phần bằng ví, phần còn lại tiền mặt).
     *
     * @return bool false nếu khoản này đã được ghi trước đó (bấm nút hai lần)
     */
    public function payAtCounter(int $invoiceId, string $method, int $amount, User $by, ?string $pin, string $idempotencyKey): bool
    {
        $invoice = DB::table('invoices')->where('id', $invoiceId)->first();
        if (! $invoice || $invoice->status !== 'Unpaid') {
            // Có thể là lần bấm thứ hai sau khi hóa đơn đã Paid
            if ($invoice && DB::table('payments')->where('idempotency_key', $idempotencyKey)->exists()) {
                return false;
            }
            throw ValidationException::withMessages(['amount' => 'Only unpaid invoices can be paid.']);
        }

        $remaining = (int) $invoice->total_amount - (int) $invoice->paid_amount;
        if ($amount < 1 || $amount > $remaining) {
            throw ValidationException::withMessages(['amount' => 'The amount must be between 1 and '.number_format($remaining).' VND.']);
        }

        if ($method === 'Wallet') {
            if (! $invoice->customer_id) {
                throw ValidationException::withMessages(['method' => 'Walk-in guests cannot pay by wallet.']);
            }
            $this->pins->verify($invoice->customer_id, $pin);
        }

        try {
            $this->record($invoiceId, $method, $amount, 'InvoicePayment', $by->id, $method === 'Wallet', $idempotencyKey);

            return true;
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062 && str_contains($e->getMessage(), 'uq_payments_idem')) {
                return false;
            }
            throw ValidationException::withMessages(['amount' => Code::dbMessage($e) ?? 'The payment could not be recorded. Please try again.']);
        }
    }
}
