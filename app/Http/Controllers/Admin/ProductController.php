<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\BomService;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Sản phẩm (product.view / product.manage). Không có ô sửa tồn kho:
 * tồn chỉ đổi qua phiếu nhập, phiếu xuất và đơn hàng (sổ cái inventory_transactions).
 * Đổi giá bán không ảnh hưởng đơn cũ vì đơn đã "chụp" giá.
 */
class ProductController extends Controller
{
    public function index(Request $request, BomService $bom)
    {
        $products = DB::table('products as p')
            ->join('categories as c', 'c.id', '=', 'p.category_id')
            ->leftJoin('suppliers as s', 's.id', '=', 'p.supplier_id')
            ->when($request->filled('category'), fn ($q) => $q->where('p.category_id', $request->integer('category')))
            ->when($request->boolean('low'), fn ($q) => $q->where('p.product_kind', 'Stock')->whereColumn('p.stock_qty', '<', 'p.reorder_level'))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('p.name', 'like', '%'.$request->query('q').'%')
                ->orWhere('p.sku', 'like', '%'.$request->query('q').'%')))
            ->orderBy('c.id')->orderBy('p.sku')
            ->get(['p.*', 'c.name as category', 's.name as supplier']);

        return view('admin.products.index', [
            'products' => $products,
            'makeable' => $bom->makeable(),
            'categories' => DB::table('categories')->orderBy('id')->get(),
            'lowCount' => DB::table('products')->where('status', 'Active')->where('product_kind', 'Stock')->whereColumn('stock_qty', '<', 'reorder_level')->count(),
        ]);
    }

    public function create()
    {
        return view('admin.products.form', $this->formData(null));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        // Loại sản phẩm chỉ chọn lúc tạo (combo không có tồn kho; hàng thường có sổ cái kho)
        $kind = $request->validate(['product_kind' => ['nullable', Rule::in(['Stock', 'Combo'])]])['product_kind'] ?? 'Stock';
        $id = DB::table('products')->insertGetId($data + ['product_kind' => $kind, 'stock_qty' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('product.create', 'product', $id, $data['sku'].' '.$kind);

        if ($kind === 'Combo') {
            return redirect()->route('admin.products.edit', $id)->with('success', 'Combo created. Now add its components (BOM).');
        }

        return redirect()->route('admin.products')->with('success', $data['name'].' added with 0 in stock. Receive it with a purchase receipt.');
    }

    /** Thêm / sửa / bỏ một thành phần trong BOM của combo (số lượng 0 = bỏ). */
    public function component(Request $request, int $id, BomService $bom)
    {
        $combo = DB::table('products')->where('id', $id)->where('product_kind', 'Combo')->first();
        abort_unless($combo, 404);
        $data = $request->validate([
            'component_id' => ['required', Rule::exists('products', 'id')->where('product_kind', 'Stock')],
            'quantity' => ['required', 'integer', 'min:0', 'max:20'],
        ], ['component_id.exists' => 'Only normal stock items can be combo components.']);

        if ((int) $data['quantity'] === 0) {
            DB::table('product_components')->where('combo_id', $id)->where('component_id', $data['component_id'])->delete();
        } else {
            DB::table('product_components')->updateOrInsert(
                ['combo_id' => $id, 'component_id' => $data['component_id']], ['quantity' => $data['quantity']]);
        }
        $bom->refreshCost($id);
        Audit::log('bom.update', 'product', $id, 'component '.$data['component_id'].' qty '.$data['quantity']);

        return back()->with('success', 'Recipe updated.');
    }

    public function edit(int $id)
    {
        $product = DB::table('products')->find($id);
        abort_unless($product, 404);

        return view('admin.products.form', $this->formData($product));
    }

    public function update(Request $request, int $id)
    {
        abort_unless(DB::table('products')->where('id', $id)->exists(), 404);
        $data = $this->validated($request, $id);
        DB::table('products')->where('id', $id)->update($data + ['updated_at' => now()]);
        Audit::log('product.update', 'product', $id, $data['sku'].' price '.$data['sale_price']);

        return redirect()->route('admin.products')->with('success', $data['name'].' updated.');
    }

    private function formData(?object $product): array
    {
        $isCombo = ($product->product_kind ?? null) === 'Combo';
        $bom = app(BomService::class);

        return [
            'product' => $product,
            'components' => $isCombo ? $bom->components($product->id) : collect(),
            'makeable' => $isCombo ? ($bom->makeable()[$product->id] ?? 0) : null,
            'stockItems' => $isCombo ? DB::table('products')->where('product_kind', 'Stock')->where('status', 'Active')->orderBy('sku')->get(['id', 'sku', 'name']) : collect(),
            'categories' => DB::table('categories')->orderBy('name')->get(),
            'suppliers' => DB::table('suppliers')->where('status', 'Active')->orWhere('id', $product->supplier_id ?? 0)->orderBy('name')->get(),
        ];
    }

    private function validated(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'sku' => ['required', 'alpha_num', 'max:20', Rule::unique('products', 'sku')->ignore($id)],
            'name' => ['required', 'string', 'max:100'],
            'category_id' => ['required', 'exists:categories,id'],
            'unit' => ['required', 'string', 'max:20'],
            'cost_price' => ['required', 'integer', 'min:0'],
            'sale_price' => ['required', 'integer', 'min:0'],
            'reorder_level' => ['required', 'integer', 'min:0', 'max:10000'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'status' => ['required', Rule::in(['Active', 'Inactive'])],
        ]);
    }
}
