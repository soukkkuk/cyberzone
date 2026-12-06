<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Danh mục (category.manage) và nhà cung cấp (supplier.manage): thêm / sửa, không xóa. */
class CatalogController extends Controller
{
    public function categories()
    {
        return view('admin.catalog.categories', [
            'categories' => DB::table('categories as c')->leftJoin('products as p', 'p.category_id', '=', 'c.id')
                ->groupBy('c.id', 'c.name')->orderBy('c.id')->get(['c.id', 'c.name', DB::raw('COUNT(p.id) as products')]),
        ]);
    }

    public function saveCategory(Request $request, ?int $id = null)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('categories', 'name')->ignore($id)]]);
        $id ? DB::table('categories')->where('id', $id)->update($data) : DB::table('categories')->insert($data);
        Audit::log('category.save', 'category', $id, $data['name']);

        return back()->with('success', 'Category saved.');
    }

    public function suppliers()
    {
        return view('admin.catalog.suppliers', ['suppliers' => DB::table('suppliers')->orderBy('name')->get()]);
    }

    public function saveSupplier(Request $request, ?int $id = null)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('suppliers', 'name')->ignore($id)],
            'contact_person' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(['Active', 'Inactive'])],
        ]);
        $id ? DB::table('suppliers')->where('id', $id)->update($data + ['updated_at' => now()])
            : DB::table('suppliers')->insert($data + ['created_at' => now(), 'updated_at' => now()]);
        Audit::log('supplier.save', 'supplier', $id, $data['name']);

        return back()->with('success', 'Supplier saved.');
    }
}
