<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Báo cáo. Quy tắc (BR07, đã chốt):
 *  - DOANH THU ghi nhận khi hóa đơn Paid, theo ngày paid_at.
 *  - TIỀN THU (dòng tiền) khác doanh thu: tiền nạp ví và tiền combo trả trước là TIỀN NHẬN TRƯỚC,
 *    chỉ thành doanh thu khi hóa đơn được trả xong.
 */
class ReportService
{
    /** Doanh thu theo ngày hoặc tháng. */
    public function revenue(CarbonInterface $from, CarbonInterface $to, string $group = 'day'): Collection
    {
        $fmt = $group === 'month' ? '%Y-%m' : '%Y-%m-%d';

        return DB::table('invoices')->where('status', 'Paid')
            ->where('paid_at', '>=', $from)->where('paid_at', '<', $to)
            ->groupBy('period')->orderBy('period')
            ->selectRaw("DATE_FORMAT(paid_at, '$fmt') AS period, COUNT(*) AS invoices,
                SUM(play_amount) AS play, SUM(product_amount) AS product, SUM(discount_amount) AS discount, SUM(total_amount) AS total")
            ->get();
    }

    /** Tiền thực thu và tiền nhận trước trong kỳ. */
    public function cashFlow(CarbonInterface $from, CarbonInterface $to): array
    {
        $payments = DB::table('payments')->where('paid_at', '>=', $from)->where('paid_at', '<', $to);

        return [
            'cash_payments' => (int) (clone $payments)->where('method', 'Cash')->sum('amount'),
            'wallet_payments' => (int) (clone $payments)->where('method', 'Wallet')->sum('amount'),
            'combo_prepaid' => (int) (clone $payments)->where('purpose', 'ComboPrepaid')->sum('amount'),
            'topup_online' => (int) DB::table('wallet_transactions')->where('txn_type', 'TopUpOnline')->whereBetween('created_at', [$from, $to])->sum('amount'),
            'topup_cash' => (int) DB::table('wallet_transactions')->where('txn_type', 'TopUpCash')->whereBetween('created_at', [$from, $to])->sum('amount'),
            'wallet_liability' => (int) DB::table('wallets')->sum('balance'), // tiền khách còn trong ví = nợ phải phục vụ
        ];
    }

    /** Doanh thu theo hạng thành viên (khách vãng lai riêng). */
    public function revenueByTier(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return DB::table('invoices as i')
            ->leftJoin('customers as c', 'c.id', '=', 'i.customer_id')
            ->leftJoin('membership_tiers as t', 't.id', '=', 'c.tier_id')
            ->where('i.status', 'Paid')->where('i.paid_at', '>=', $from)->where('i.paid_at', '<', $to)
            ->groupBy('tier')->orderByDesc('total')
            ->selectRaw("COALESCE(t.name, 'Walk-in guest') AS tier, COUNT(*) AS invoices, SUM(i.total_amount) AS total, SUM(i.discount_amount) AS discount")
            ->get();
    }

    /** Sản phẩm bán chạy (đơn Completed). */
    public function topProducts(CarbonInterface $from, CarbonInterface $to, int $limit = 10): Collection
    {
        return DB::table('order_details as d')->join('orders as o', 'o.id', '=', 'd.order_id')->join('products as p', 'p.id', '=', 'd.product_id')
            ->where('o.status', 'Completed')->where('o.completed_at', '>=', $from)->where('o.completed_at', '<', $to)
            ->groupBy('p.id', 'p.sku', 'p.name', 'p.product_kind')
            ->orderByDesc('revenue')->limit($limit)
            ->get(['p.sku', 'p.name', 'p.product_kind', DB::raw('SUM(d.quantity) AS qty'), DB::raw('SUM(d.line_total) AS revenue')]);
    }

    /** Phiên chơi: theo ngày, theo khu, theo gói; công suất sử dụng máy. */
    public function sessions(CarbonInterface $from, CarbonInterface $to): array
    {
        $base = fn () => DB::table('play_sessions as s')->join('computers as c', 'c.id', '=', 's.computer_id')
            ->join('computer_types as t', 't.id', '=', 'c.computer_type_id')
            ->where('s.status', 'Ended')->where('s.started_at', '>=', $from)->where('s.started_at', '<', $to);

        $minutes = (int) $base()->sum(DB::raw('TIMESTAMPDIFF(MINUTE, s.started_at, s.ended_at)'));
        $machines = (int) DB::table('computers')->where('is_active', 1)->count();
        $capacity = max(1, $machines * $from->diffInMinutes($to));

        return [
            'count' => $base()->count(),
            'members' => $base()->whereNotNull('s.customer_id')->count(),
            'avg_minutes' => (int) round((float) $base()->avg(DB::raw('TIMESTAMPDIFF(MINUTE, s.started_at, s.ended_at)'))),
            'utilization' => round($minutes * 100 / $capacity, 1),
            'by_zone' => $base()->groupBy('t.name')->selectRaw('t.name AS zone, COUNT(*) AS sessions, SUM(TIMESTAMPDIFF(MINUTE, s.started_at, s.ended_at)) AS minutes')->get(),
            'by_plan' => $base()->groupBy('s.plan_type')->selectRaw('s.plan_type, COUNT(*) AS sessions')->get(),
            'by_day' => $base()->groupBy('d')->orderBy('d')->selectRaw('DATE(s.started_at) AS d, COUNT(*) AS sessions')->get(),
            'by_hour' => $base()->groupBy('h')->orderBy('h')->selectRaw('HOUR(s.started_at) AS h, COUNT(*) AS sessions')->pluck('sessions', 'h'),
            'top_members' => $base()->join('customers as cu', 'cu.id', '=', 's.customer_id')
                ->groupBy('cu.id', 'cu.customer_code', 'cu.full_name')->orderByDesc('minutes')->limit(5)
                ->get(['cu.customer_code', 'cu.full_name', DB::raw('COUNT(*) AS sessions'), DB::raw('SUM(TIMESTAMPDIFF(MINUTE, s.started_at, s.ended_at)) AS minutes')]),
        ];
    }

    /** Tồn kho: giá trị tồn, hàng thấp, nhập / xuất trong kỳ. */
    public function inventory(CarbonInterface $from, CarbonInterface $to): array
    {
        $moves = DB::table('inventory_transactions')->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->groupBy('product_id')
            ->selectRaw("product_id, SUM(CASE WHEN quantity_change > 0 THEN quantity_change ELSE 0 END) AS qty_in,
                         -SUM(CASE WHEN quantity_change < 0 THEN quantity_change ELSE 0 END) AS qty_out")
            ->get()->keyBy('product_id');

        $products = DB::table('products')->where('product_kind', 'Stock')->orderBy('sku')
            ->get(['id', 'sku', 'name', 'stock_qty', 'reorder_level', 'cost_price'])
            ->each(function ($p) use ($moves) {
                $p->qty_in = (int) ($moves[$p->id]->qty_in ?? 0);
                $p->qty_out = (int) ($moves[$p->id]->qty_out ?? 0);
                $p->value = $p->stock_qty * $p->cost_price;
            });

        return ['products' => $products, 'value' => (int) $products->sum('value'), 'low' => $products->filter(fn ($p) => $p->stock_qty < $p->reorder_level)];
    }

    /** Chi phí lương theo tháng (mọi bảng lương, ghi rõ đã chốt hay chưa). */
    public function payrollCost(int $year): Collection
    {
        return DB::table('payrolls')->where('pay_year', $year)->groupBy('pay_month')->orderBy('pay_month')
            ->selectRaw("pay_month, COUNT(*) AS employees, SUM(net_pay) AS total, SUM(status = 'Confirmed') AS confirmed")
            ->get();
    }

    /**
     * S&OP (Sales & Operations Planning) bản nhỏ: đặt nhu cầu (bán) cạnh nguồn cung (nhập hàng, công suất máy)
     * theo từng tuần trong 4 tuần qua, và kế hoạch tuần tới.
     */
    public function sop(ReplenishmentService $planning): array
    {
        $weeks = collect();
        for ($w = 4; $w >= 1; $w--) {
            $from = today()->subDays($w * 7);
            $to = today()->subDays(($w - 1) * 7);
            $weeks->push([
                'label' => $from->format('d/m').'–'.$to->copy()->subDay()->format('d/m'),
                'revenue' => (int) DB::table('invoices')->where('status', 'Paid')->where('paid_at', '>=', $from)->where('paid_at', '<', $to)->sum('total_amount'),
                'units_sold' => (int) -DB::table('inventory_transactions')->where('ref_type', 'Order')->where('created_at', '>=', $from)->where('created_at', '<', $to)->sum('quantity_change'),
                'units_received' => (int) DB::table('inventory_transactions')->where('ref_type', 'PurchaseReceipt')->where('created_at', '>=', $from)->where('created_at', '<', $to)->sum('quantity_change'),
                'play_hours' => (int) round(DB::table('play_sessions')->where('status', 'Ended')->where('started_at', '>=', $from)->where('started_at', '<', $to)
                    ->sum(DB::raw('TIMESTAMPDIFF(MINUTE, started_at, ended_at)')) / 60),
            ]);
        }

        $plan = $planning->plan();
        $machines = (int) DB::table('computers')->where('is_active', 1)->count();

        return [
            'weeks' => $weeks,
            'forecast_units' => (int) $plan->sum('forecast'),
            'suggested_units' => (int) $plan->sum('suggested'),
            'planned_supply' => (int) DB::table('purchase_details as d')->join('purchase_receipts as r', 'r.id', '=', 'd.receipt_id')
                ->whereIn('r.status', ['Draft', 'Ordered'])->sum('d.quantity'),
            'capacity_hours' => $machines * 24 * 7,
            'forecast_play_hours' => (int) round($weeks->avg('play_hours')),
        ];
    }
}
