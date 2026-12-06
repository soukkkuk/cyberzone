<?php

namespace App\Services;

use App\Models\User;
use App\Support\Code;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Đơn đồ ăn / nước: Pending -> Confirmed -> Completed, hoặc -> Cancelled.
 *
 *  - Giá bán được "chụp" vào order_details lúc đặt.
 *  - Kiểm tra đủ hàng khi Confirm và khi Complete.
 *  - Trừ kho khi Completed: mỗi dòng đơn thêm một dòng Export vào sổ cái inventory_transactions
 *    (trigger cập nhật products.stock_qty và chặn tồn âm - BR09).
 *  - Đơn Completed / Cancelled không sửa được (BR08, trigger).
 *  - Đơn gắn phiên chơi: tiền cộng vào hóa đơn của phiên khi phiên kết thúc.
 *  - Đơn mang đi tại quầy: có hóa đơn riêng và thanh toán ngay.
 */
class OrderService
{
    public const MAX_QTY_PER_LINE = 20;

    public function __construct(private PaymentService $payments, private WalletPinService $pins, private BomService $bom) {}

    /** Thực đơn: sản phẩm đang bán, nhóm theo danh mục. Combo: "tồn" = số phần còn ghép được. */
    public function menu(): Collection
    {
        $makeable = $this->bom->makeable();

        return DB::table('products as p')
            ->join('categories as c', 'c.id', '=', 'p.category_id')
            ->where('p.status', 'Active')
            ->orderBy('c.id')->orderBy('p.name')
            ->get(['p.id', 'p.sku', 'p.name', 'p.unit', 'p.sale_price', 'p.stock_qty', 'p.product_kind', 'c.name as category'])
            ->each(function ($p) use ($makeable) {
                if ($p->product_kind === 'Combo') {
                    $p->stock_qty = $makeable[$p->id] ?? 0;
                }
            });
    }

    /**
     * Tạo đơn Pending.
     *
     * @param  array<int|string,int|string|null>  $quantities  [product_id => số lượng]
     */
    public function create(array $quantities, string $channel, ?int $sessionId, ?int $customerId, int $userId, ?string $note = null): int
    {
        $lines = $this->priceLines($quantities);

        return DB::transaction(function () use ($lines, $channel, $sessionId, $customerId, $userId, $note) {
            $orderId = DB::table('orders')->insertGetId([
                'order_code' => Code::next('orders', 'order_code', 'ORD'),
                'customer_id' => $customerId,
                'session_id' => $sessionId,
                'channel' => $channel,
                'status' => 'Pending',
                'total_amount' => $lines->sum('line_total'),
                'note' => $note,
                'created_by' => $userId,
            ]);
            foreach ($lines as $line) {
                DB::table('order_details')->insert(['order_id' => $orderId] + $line);
            }

            return $orderId;
        });
    }

    public function confirm(int $orderId, User $by): void
    {
        DB::transaction(function () use ($orderId, $by) {
            $order = $this->lockOrder($orderId, ['Pending']);
            $this->checkStock($order->id);
            DB::table('orders')->where('id', $orderId)->update([
                'status' => 'Confirmed', 'confirmed_by' => $by->id, 'confirmed_at' => now(),
            ]);
        });
    }

    public function complete(int $orderId, User $by): void
    {
        try {
            DB::transaction(function () use ($orderId, $by) {
                $order = $this->lockOrder($orderId, ['Pending', 'Confirmed']);
                $this->checkStock($order->id);
                $this->deductStock($order, $by->id);
                DB::table('orders')->where('id', $orderId)->update([
                    'status' => 'Completed',
                    'confirmed_by' => $order->confirmed_by ?? $by->id,
                    'confirmed_at' => $order->confirmed_at ?? now(),
                    'completed_by' => $by->id,
                    'completed_at' => now(),
                ]);
            });
        } catch (QueryException $e) {
            throw ValidationException::withMessages(['order' => Code::dbMessage($e) ?? 'The order could not be completed.']);
        }
    }

    /** Hủy khi còn Pending / Confirmed (chưa trừ kho nên không cần hoàn kho). */
    public function cancel(int $orderId, string $reason, ?int $customerId = null): bool
    {
        return DB::transaction(function () use ($orderId, $reason, $customerId) {
            $query = DB::table('orders')->where('id', $orderId)->whereIn('status', ['Pending', 'Confirmed']);
            if ($customerId !== null) {
                // khách chỉ hủy đơn của mình khi còn Pending
                $query->where('customer_id', $customerId)->where('status', 'Pending');
            }

            return $query->update(['status' => 'Cancelled', 'cancel_reason' => $reason]) === 1;
        });
    }

    /**
     * Bán mang đi tại quầy: tạo đơn, giao ngay (trừ kho), lập hóa đơn và thu tiền ngay.
     *
     * @return int id hóa đơn
     */
    public function takeAway(array $quantities, ?int $customerId, string $method, ?string $pin, User $by): int
    {
        $lines = $this->priceLines($quantities);
        if ($method === 'Wallet') {
            if (! $customerId) {
                throw ValidationException::withMessages(['method' => 'Wallet payment needs a member.']);
            }
            $this->pins->verify($customerId, $pin);
        }

        try {
            return DB::transaction(function () use ($lines, $customerId, $method, $by) {
                $orderId = $this->create($lines->pluck('quantity', 'product_id')->all(), 'Counter', null, $customerId, $by->id, 'Take-away');
                $this->complete($orderId, $by);
                $total = (int) $lines->sum('line_total');

                $invoiceId = DB::table('invoices')->insertGetId([
                    'invoice_code' => Code::next('invoices', 'invoice_code', 'INV'),
                    'order_id' => $orderId,
                    'customer_id' => $customerId,
                    'product_amount' => $total,
                    'total_amount' => $total,
                    'status' => 'Unpaid',
                    'finalized_at' => now(),
                ]);
                // trigger chuyển hóa đơn sang Paid khi trả đủ
                $this->payments->record($invoiceId, $method, $total, 'InvoicePayment', $by->id, $method === 'Wallet');

                return $invoiceId;
            });
        } catch (QueryException $e) {
            throw ValidationException::withMessages(['order' => Code::dbMessage($e) ?? 'The sale could not be recorded.']);
        }
    }

    /** Đơn chưa xong của một phiên (dùng để chặn kết thúc phiên - Câu 9). */
    public function openOrdersOfSession(int $sessionId): Collection
    {
        return DB::table('orders')->where('session_id', $sessionId)
            ->whereIn('status', ['Pending', 'Confirmed'])->orderBy('id')->get(['id', 'order_code', 'status', 'total_amount']);
    }

    /** Chuẩn hóa giỏ hàng và chụp giá bán hiện tại. */
    private function priceLines(array $quantities): Collection
    {
        $wanted = collect($quantities)
            ->map(fn ($q) => (int) $q)
            ->filter(fn ($q) => $q > 0);

        if ($wanted->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Choose at least one item.']);
        }
        if ($wanted->contains(fn ($q) => $q > self::MAX_QTY_PER_LINE)) {
            throw ValidationException::withMessages(['items' => 'At most '.self::MAX_QTY_PER_LINE.' of each item per order.']);
        }

        $products = DB::table('products')->whereIn('id', $wanted->keys())->where('status', 'Active')->get()->keyBy('id');
        if ($products->count() !== $wanted->count()) {
            throw ValidationException::withMessages(['items' => 'Some items are no longer on the menu.']);
        }

        // Combo không có thành phần thì không bán được
        $emptyCombo = $wanted->keys()->first(fn ($id) => $products[$id]->product_kind === 'Combo' && $this->bom->components($id)->isEmpty());
        if ($emptyCombo) {
            throw ValidationException::withMessages(['items' => $products[$emptyCombo]->name.' has no recipe yet.']);
        }

        // Kiểm tra theo nhu cầu hàng thật (combo quy đổi ra thành phần)
        $this->assertEnough($this->bom->expand($wanted->all()), 'items', false);

        return $wanted->map(fn ($q, $id) => [
            'product_id' => (int) $id,
            'quantity' => $q,
            'unit_price' => (int) $products[$id]->sale_price,
            'line_total' => $q * (int) $products[$id]->sale_price,
        ])->values();
    }

    private function lockOrder(int $orderId, array $allowed): object
    {
        $order = DB::table('orders')->where('id', $orderId)->lockForUpdate()->first();
        if (! $order || ! in_array($order->status, $allowed, true)) {
            throw ValidationException::withMessages(['order' => 'This order is already '.strtolower($order->status ?? 'missing').'.']);
        }

        return $order;
    }

    /** Khóa các sản phẩm cần dùng và kiểm tra đủ hàng cho cả đơn (combo quy đổi ra thành phần). */
    private function checkStock(int $orderId): void
    {
        $lines = DB::table('order_details')->where('order_id', $orderId)->pluck('quantity', 'product_id')->all();
        $this->assertEnough($this->bom->expand($lines), 'order', true);
    }

    /**
     * @param  array<int,int>  $need  [stock_product_id => số lượng cần]
     */
    private function assertEnough(array $need, string $field, bool $lock): void
    {
        $query = DB::table('products')->whereIn('id', array_keys($need));
        if ($lock) {
            $query->lockForUpdate();
        }
        $stock = $query->get(['id', 'name', 'stock_qty'])->keyBy('id');

        $short = collect($need)->filter(fn ($qty, $id) => ($stock[$id]->stock_qty ?? 0) < $qty);
        if ($short->isNotEmpty()) {
            throw ValidationException::withMessages([$field => 'Not enough stock: '.$short
                ->map(fn ($qty, $id) => $stock[$id]->name.' (have '.$stock[$id]->stock_qty.', need '.$qty.')')->implode(', ').'.']);
        }
    }

    /** Trừ kho khi giao: hàng thường trừ chính nó; combo trừ từng thành phần theo BOM. */
    private function deductStock(object $order, int $userId): void
    {
        $lines = DB::table('order_details as d')->join('products as p', 'p.id', '=', 'd.product_id')
            ->where('d.order_id', $order->id)->get(['d.product_id', 'd.quantity', 'p.product_kind', 'p.name']);

        foreach ($lines as $line) {
            $moves = $line->product_kind === 'Combo'
                ? $this->bom->components($line->product_id)->map(fn ($c) => [$c->id, $line->quantity * $c->quantity, $line->name.' x'.$line->quantity.' in '.$order->order_code])
                : collect([[$line->product_id, $line->quantity, 'Sold in order '.$order->order_code]]);

            foreach ($moves as [$productId, $qty, $note]) {
                DB::table('inventory_transactions')->insert([
                    'product_id' => $productId,
                    'txn_type' => 'Export',
                    'quantity_change' => -$qty,
                    'ref_type' => 'Order',
                    'ref_id' => $order->id,
                    'note' => mb_substr($note, 0, 255),
                    'created_by' => $userId,
                    'created_at' => now(),
                ]);
            }
        }
    }
}
