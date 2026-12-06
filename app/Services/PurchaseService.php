<?php

namespace App\Services;

use App\Models\User;
use App\Support\Audit;
use App\Support\Code;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Phiếu nhập hàng (Câu 12):  Draft -> Ordered -> Confirmed ; Draft/Ordered -> Cancelled.
 *  - Draft: đang soạn, sửa dòng hàng thoải mái.
 *  - Ordered: đã gửi nhà cung cấp (có ngày dự kiến). Đây là "hàng sắp về" của trang kế hoạch nhập hàng.
 *  - Confirmed: đã nhận hàng -> mỗi dòng thêm một Import vào sổ cái kho (trigger tăng tồn),
 *    giá vốn sản phẩm cập nhật theo giá nhập mới nhất.
 *  Phiếu nháp / đã đặt KHÔNG làm tăng tồn.
 */
class PurchaseService
{
    public function createDraft(int $supplierId, User $by, ?string $note = null): int
    {
        return DB::transaction(fn () => DB::table('purchase_receipts')->insertGetId([
            'receipt_code' => Code::next('purchase_receipts', 'receipt_code', 'PR'),
            'supplier_id' => $supplierId,
            'created_by' => $by->id,
            'status' => 'Draft',
            'note' => $note,
            'created_at' => now(),
            'updated_at' => now(),
        ]));
    }

    /** Thêm hoặc sửa một dòng (chỉ khi Draft). Số lượng 0 = xóa dòng. */
    public function setLine(int $receiptId, int $productId, int $quantity, int $unitCost): void
    {
        DB::transaction(function () use ($receiptId, $productId, $quantity, $unitCost) {
            $this->lock($receiptId, ['Draft']);
            if ($quantity <= 0) {
                DB::table('purchase_details')->where('receipt_id', $receiptId)->where('product_id', $productId)->delete();
            } else {
                DB::table('purchase_details')->updateOrInsert(
                    ['receipt_id' => $receiptId, 'product_id' => $productId],
                    ['quantity' => $quantity, 'unit_cost' => $unitCost],
                );
            }
            $this->refreshTotal($receiptId);
        });
    }

    public function markOrdered(int $receiptId, string $expectedDate, User $by): void
    {
        DB::transaction(function () use ($receiptId, $expectedDate, $by) {
            $this->lock($receiptId, ['Draft']);
            $this->requireLines($receiptId);
            DB::table('purchase_receipts')->where('id', $receiptId)->update([
                'status' => 'Ordered', 'ordered_by' => $by->id, 'ordered_at' => now(), 'expected_date' => $expectedDate, 'updated_at' => now(),
            ]);
            Audit::log('purchase.order', 'purchase_receipt', $receiptId, 'Expected '.$expectedDate);
        });
    }

    /** Nhận hàng: tăng tồn qua sổ cái. Nhận thẳng từ Draft cũng được (mua tại chỗ). */
    public function confirm(int $receiptId, User $by): void
    {
        try {
            DB::transaction(function () use ($receiptId, $by) {
                $receipt = $this->lock($receiptId, ['Draft', 'Ordered']);
                $lines = $this->requireLines($receiptId);

                foreach ($lines as $line) {
                    DB::table('inventory_transactions')->insert([
                        'product_id' => $line->product_id,
                        'txn_type' => 'Import',
                        'quantity_change' => $line->quantity,
                        'ref_type' => 'PurchaseReceipt',
                        'ref_id' => $receiptId,
                        'note' => 'Received '.$receipt->receipt_code,
                        'created_by' => $by->id,
                        'created_at' => now(),
                    ]);
                    DB::table('products')->where('id', $line->product_id)->update(['cost_price' => $line->unit_cost, 'updated_at' => now()]);
                }

                DB::table('purchase_receipts')->where('id', $receiptId)->update([
                    'status' => 'Confirmed',
                    'ordered_by' => $receipt->ordered_by ?? $by->id,
                    'ordered_at' => $receipt->ordered_at ?? now(),
                    'confirmed_by' => $by->id,
                    'confirmed_at' => now(),
                    'total_cost' => $lines->sum(fn ($l) => $l->quantity * $l->unit_cost),
                    'updated_at' => now(),
                ]);
                Audit::log('purchase.confirm', 'purchase_receipt', $receiptId, $lines->count().' lines received');
            });
        } catch (QueryException $e) {
            throw ValidationException::withMessages(['receipt' => Code::dbMessage($e) ?? 'The receipt could not be confirmed.']);
        }
    }

    public function cancel(int $receiptId, string $reason): void
    {
        DB::transaction(function () use ($receiptId, $reason) {
            $this->lock($receiptId, ['Draft', 'Ordered']);
            DB::table('purchase_receipts')->where('id', $receiptId)
                ->update(['status' => 'Cancelled', 'note' => mb_substr('Cancelled: '.$reason, 0, 255), 'updated_at' => now()]);
            Audit::log('purchase.cancel', 'purchase_receipt', $receiptId, $reason);
        });
    }

    private function lock(int $receiptId, array $allowed): object
    {
        $r = DB::table('purchase_receipts')->where('id', $receiptId)->lockForUpdate()->first();
        if (! $r || ! in_array($r->status, $allowed, true)) {
            throw ValidationException::withMessages(['receipt' => 'This receipt is '.strtolower($r->status ?? 'missing').' and cannot be changed this way.']);
        }

        return $r;
    }

    private function requireLines(int $receiptId)
    {
        $lines = DB::table('purchase_details')->where('receipt_id', $receiptId)->get();
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['receipt' => 'Add at least one product first.']);
        }

        return $lines;
    }

    private function refreshTotal(int $receiptId): void
    {
        $total = (int) DB::table('purchase_details')->where('receipt_id', $receiptId)->sum(DB::raw('quantity * unit_cost'));
        DB::table('purchase_receipts')->where('id', $receiptId)->update(['total_cost' => $total, 'updated_at' => now()]);
    }
}
