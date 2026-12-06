<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PurchaseService;
use App\Services\ReplenishmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Trang kế hoạch nhập hàng: Manager xem đề xuất, sửa số lượng, chọn nhà cung cấp,
 * rồi tạo phiếu nhập NHÁP (mỗi nhà cung cấp một phiếu). Phiếu nháp không làm tăng tồn.
 */
class PlanningController extends Controller
{
    public function index(ReplenishmentService $planning)
    {
        $plan = $planning->plan();

        return view('admin.planning.index', [
            'plan' => $plan,
            'window' => $planning->window(),
            'suppliers' => DB::table('suppliers')->where('status', 'Active')->orderBy('name')->get(['id', 'name']),
            'drafts' => DB::table('purchase_receipts as r')->join('suppliers as s', 's.id', '=', 'r.supplier_id')
                ->whereIn('r.status', ['Draft', 'Ordered'])->orderByDesc('r.id')->limit(10)
                ->get(['r.id', 'r.receipt_code', 'r.status', 'r.expected_date', 'r.total_cost', 's.name as supplier']),
            'totals' => [
                'lines' => $plan->where('suggested', '>', 0)->count(),
                'cost' => $plan->sum(fn ($p) => $p->suggested * $p->cost_price),
            ],
        ]);
    }

    public function createDrafts(Request $request, PurchaseService $purchases)
    {
        $data = $request->validate([
            'lines' => ['required', 'array'],
            'lines.*.include' => ['nullable'],
            'lines.*.qty' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'lines.*.supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
        ]);

        $chosen = collect($data['lines'])
            ->filter(fn ($l) => ! empty($l['include']) && (int) ($l['qty'] ?? 0) > 0);
        if ($chosen->isEmpty()) {
            throw ValidationException::withMessages(['lines' => 'Tick at least one product with a quantity above 0.']);
        }
        if ($chosen->contains(fn ($l) => empty($l['supplier_id']))) {
            throw ValidationException::withMessages(['lines' => 'Choose a supplier for every ticked product.']);
        }

        $products = DB::table('products')->whereIn('id', $chosen->keys())->where('product_kind', 'Stock')->get(['id', 'cost_price'])->keyBy('id');
        $created = DB::transaction(function () use ($chosen, $products, $purchases, $request) {
            $codes = [];
            foreach ($chosen->groupBy('supplier_id', true) as $supplierId => $lines) {
                $rid = $purchases->createDraft((int) $supplierId, $request->user(), 'Created from replenishment planning');
                foreach ($lines as $productId => $l) {
                    abort_unless(isset($products[$productId]), 422);
                    $purchases->setLine($rid, (int) $productId, (int) $l['qty'], (int) $products[$productId]->cost_price);
                }
                $codes[] = DB::table('purchase_receipts')->where('id', $rid)->value('receipt_code');
            }

            return $codes;
        });

        return redirect()->route('admin.planning')->with('success', 'Draft purchase receipts created: '.implode(', ', $created)
            .'. Stock does not change until the goods are received and confirmed.');
    }
}
