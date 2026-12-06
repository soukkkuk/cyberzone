<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * BOM (Bill of Materials) của combo ATO (Assemble-To-Order):
 * combo được ghép từ hàng có sẵn lúc khách đặt, nên không có tồn kho riêng.
 * Mọi kiểm tra / trừ kho đều quy đổi combo ra các thành phần.
 */
class BomService
{
    /** Thành phần của một combo. */
    public function components(int $comboId): Collection
    {
        return DB::table('product_components as bc')
            ->join('products as p', 'p.id', '=', 'bc.component_id')
            ->where('bc.combo_id', $comboId)
            ->orderBy('p.sku')
            ->get(['p.id', 'p.sku', 'p.name', 'p.unit', 'p.cost_price', 'p.sale_price', 'p.stock_qty', 'bc.quantity']);
    }

    /**
     * Quy đổi giỏ hàng ra nhu cầu hàng tồn kho thật.
     * Ví dụ [Gamer Combo => 2, Coca => 1]  ->  [mì => 2, Dasani => 2, snack => 2, Coca => 1]
     *
     * @param  array<int,int>  $quantities  [product_id => số lượng]
     * @return array<int,int>  [stock_product_id => số lượng cần]
     */
    public function expand(array $quantities): array
    {
        $kinds = DB::table('products')->whereIn('id', array_keys($quantities))->pluck('product_kind', 'id');
        $boms = DB::table('product_components')->whereIn('combo_id', array_keys($quantities))->get()->groupBy('combo_id');

        $need = [];
        foreach ($quantities as $productId => $qty) {
            if (($kinds[$productId] ?? 'Stock') === 'Combo') {
                foreach ($boms[$productId] ?? [] as $c) {
                    $need[$c->component_id] = ($need[$c->component_id] ?? 0) + $qty * $c->quantity;
                }
            } else {
                $need[$productId] = ($need[$productId] ?? 0) + $qty;
            }
        }

        return $need;
    }

    /** Mỗi combo còn ghép được bao nhiêu phần với tồn kho hiện tại. @return array<int,int> */
    public function makeable(): array
    {
        $result = [];
        $rows = DB::table('products as cb')
            ->leftJoin('product_components as bc', 'bc.combo_id', '=', 'cb.id')
            ->leftJoin('products as p', 'p.id', '=', 'bc.component_id')
            ->where('cb.product_kind', 'Combo')
            ->get(['cb.id', 'bc.quantity', 'p.stock_qty', 'p.status']);

        foreach ($rows->groupBy('id') as $comboId => $lines) {
            $result[$comboId] = $lines->contains(fn ($l) => $l->quantity === null || $l->status !== 'Active')
                ? 0
                : (int) $lines->min(fn ($l) => intdiv((int) $l->stock_qty, (int) $l->quantity));
        }

        return $result;
    }

    /** Giá vốn combo = tổng giá vốn thành phần. */
    public function refreshCost(int $comboId): void
    {
        $cost = (int) $this->components($comboId)->sum(fn ($c) => $c->cost_price * $c->quantity);
        DB::table('products')->where('id', $comboId)->update(['cost_price' => $cost, 'updated_at' => now()]);
    }
}
