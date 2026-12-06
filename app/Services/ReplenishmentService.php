<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Inventory Replenishment Planning (MRP / MPS bản nhỏ) - yêu cầu bổ sung (B), Câu 15.
 *
 *   Nhu cầu dự báo tuần tới = CEIL( lượng tiêu hao 28 ngày trước hôm nay / 4 )
 *       lượng tiêu hao lấy từ sổ cái kho (Export của đơn hàng), nên ĐÃ GỒM thành phần đi theo combo (BOM)
 *   Tồn khả dụng          = tồn hiện tại − phần đã hứa cho đơn Pending/Confirmed chưa giao (combo quy đổi qua BOM)
 *   Hàng sắp về           = số lượng trên phiếu nhập đang Ordered
 *   Cần nhập              = MAX(0, Nhu cầu dự báo + Tồn tối thiểu − Tồn khả dụng − Hàng sắp về)
 */
class ReplenishmentService
{
    public const WINDOW_DAYS = 28;

    public function __construct(private BomService $bom) {}

    /** @return array{from: CarbonInterface, to: CarbonInterface} 28 ngày trọn trước hôm nay */
    public function window(): array
    {
        return ['from' => today()->subDays(self::WINDOW_DAYS), 'to' => today()];
    }

    public function plan(): Collection
    {
        ['from' => $from, 'to' => $to] = $this->window();

        // 1) Tổng tiêu hao do bán hàng (sổ cái kho) trong 28 ngày
        $used = DB::table('inventory_transactions')
            ->where('ref_type', 'Order')->where('txn_type', 'Export')
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->groupBy('product_id')
            ->selectRaw('product_id, -SUM(quantity_change) AS qty')
            ->pluck('qty', 'product_id');

        // 2) Trong đó bán lẻ trực tiếp (phần còn lại là đi theo combo)
        $direct = DB::table('order_details as d')->join('orders as o', 'o.id', '=', 'd.order_id')
            ->join('products as p', 'p.id', '=', 'd.product_id')
            ->where('o.status', 'Completed')->where('p.product_kind', 'Stock')
            ->where('o.completed_at', '>=', $from)->where('o.completed_at', '<', $to)
            ->groupBy('d.product_id')
            ->selectRaw('d.product_id, SUM(d.quantity) AS qty')
            ->pluck('qty', 'product_id');

        // 3) Đã hứa cho đơn chưa giao
        $openLines = DB::table('order_details as d')->join('orders as o', 'o.id', '=', 'd.order_id')
            ->whereIn('o.status', ['Pending', 'Confirmed'])
            ->get(['d.product_id', 'd.quantity']);
        $committed = [];
        foreach ($openLines as $l) {
            foreach ($this->bom->expand([$l->product_id => $l->quantity]) as $pid => $q) {
                $committed[$pid] = ($committed[$pid] ?? 0) + $q;
            }
        }

        // 4) Hàng sắp về
        $incoming = DB::table('purchase_details as d')->join('purchase_receipts as r', 'r.id', '=', 'd.receipt_id')
            ->where('r.status', 'Ordered')
            ->groupBy('d.product_id')
            ->selectRaw('d.product_id, SUM(d.quantity) AS qty')
            ->pluck('qty', 'product_id');

        return DB::table('products as p')
            ->leftJoin('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->where('p.product_kind', 'Stock')->where('p.status', 'Active')
            ->orderBy('p.sku')
            ->get(['p.id', 'p.sku', 'p.name', 'p.unit', 'p.stock_qty', 'p.reorder_level', 'p.cost_price', 'p.supplier_id', 's.name as supplier'])
            ->map(function ($p) use ($used, $direct, $committed, $incoming) {
                $p->used_28 = (int) ($used[$p->id] ?? 0);
                $p->direct_28 = min($p->used_28, (int) ($direct[$p->id] ?? 0));
                $p->via_combo_28 = $p->used_28 - $p->direct_28;
                $p->forecast = (int) ceil($p->used_28 / 4);
                $p->committed = (int) ($committed[$p->id] ?? 0);
                $p->available = (int) $p->stock_qty - $p->committed;
                $p->incoming = (int) ($incoming[$p->id] ?? 0);
                $p->suggested = max(0, $p->forecast + (int) $p->reorder_level - $p->available - $p->incoming);

                return $p;
            });
    }
}
