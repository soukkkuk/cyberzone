<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PurchaseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseController extends Controller
{
    private const STATUSES = ['Draft', 'Ordered', 'Confirmed', 'Cancelled'];

    public function __construct(private PurchaseService $purchases) {}

    public function index(Request $request)
    {
        $status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : null;

        return view('admin.purchases.index', [
            'receipts' => DB::table('purchase_receipts as r')->join('suppliers as s', 's.id', '=', 'r.supplier_id')
                ->join('users as u', 'u.id', '=', 'r.created_by')
                ->when($status, fn ($q) => $q->where('r.status', $status))
                ->orderByRaw("FIELD(r.status, 'Ordered', 'Draft', 'Confirmed', 'Cancelled')")->orderByDesc('r.id')
                ->select('r.*', 's.name as supplier', 'u.email as created_email')
                ->paginate(20)->withQueryString(),
            'status' => $status,
            'counts' => DB::table('purchase_receipts')->select('status', DB::raw('COUNT(*) as n'))->groupBy('status')->pluck('n', 'status'),
            'suppliers' => DB::table('suppliers')->where('status', 'Active')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['supplier_id' => ['required', 'exists:suppliers,id'], 'note' => ['nullable', 'string', 'max:255']]);
        $id = $this->purchases->createDraft((int) $data['supplier_id'], $request->user(), $data['note'] ?? null);

        return redirect()->route('admin.purchases.show', $id)->with('success', 'Draft receipt created. Add the products.');
    }

    public function show(int $id)
    {
        $receipt = DB::table('purchase_receipts as r')->join('suppliers as s', 's.id', '=', 'r.supplier_id')
            ->leftJoin('users as o', 'o.id', '=', 'r.ordered_by')->leftJoin('users as c', 'c.id', '=', 'r.confirmed_by')
            ->where('r.id', $id)->first(['r.*', 's.name as supplier', 'o.email as ordered_email', 'c.email as confirmed_email']);
        abort_unless($receipt, 404);

        return view('admin.purchases.show', [
            'r' => $receipt,
            'lines' => DB::table('purchase_details as d')->join('products as p', 'p.id', '=', 'd.product_id')
                ->where('d.receipt_id', $id)->orderBy('p.sku')->get(['d.*', 'p.sku', 'p.name', 'p.unit', 'p.stock_qty']),
            // gợi ý sản phẩm của nhà cung cấp này trước
            'products' => DB::table('products')->where('status', 'Active')->where('product_kind', 'Stock')
                ->orderByRaw('supplier_id = ? DESC', [$receipt->supplier_id])->orderBy('sku')
                ->get(['id', 'sku', 'name', 'cost_price', 'supplier_id']),
        ]);
    }

    public function line(Request $request, int $id)
    {
        $data = $request->validate([
            'product_id' => ['required', \Illuminate\Validation\Rule::exists('products', 'id')->where('product_kind', 'Stock')],
            'quantity' => ['required', 'integer', 'min:0', 'max:100000'],
            'unit_cost' => ['required', 'integer', 'min:0', 'max:100000000'],
        ]);
        $this->purchases->setLine($id, (int) $data['product_id'], (int) $data['quantity'], (int) $data['unit_cost']);

        return back()->with('success', $data['quantity'] > 0 ? 'Line saved.' : 'Line removed.');
    }

    public function order(Request $request, int $id)
    {
        $data = $request->validate(['expected_date' => ['required', 'date', 'after_or_equal:today']]);
        $this->purchases->markOrdered($id, $data['expected_date'], $request->user());

        return back()->with('success', 'Marked as ordered. It now counts as incoming stock.');
    }

    public function confirm(Request $request, int $id)
    {
        $this->purchases->confirm($id, $request->user());

        return back()->with('success', 'Goods received. Stock has been increased.');
    }

    public function cancel(Request $request, int $id)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);
        $this->purchases->cancel($id, $data['reason']);

        return back()->with('success', 'Receipt cancelled. Stock was not changed.');
    }
}
