<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Code;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tồn kho và sổ cái (stock.view); phiếu xuất thủ công: hỏng, hết hạn, dùng nội bộ (stock.issue).
 * Tồn cuối = tồn đầu + nhập − xuất: mọi dòng đều nằm trong inventory_transactions (không sửa / xóa được).
 */
class StockController extends Controller
{
    public function index(Request $request)
    {
        $productId = $request->integer('product') ?: null;

        return view('admin.stock.index', [
            'products' => DB::table('products')->where('product_kind', 'Stock')->orderBy('sku')->get(['id', 'sku', 'name', 'unit', 'stock_qty', 'reorder_level', 'status']),
            'productId' => $productId,
            'ledger' => DB::table('inventory_transactions as t')->join('products as p', 'p.id', '=', 't.product_id')
                ->leftJoin('users as u', 'u.id', '=', 't.created_by')
                ->when($productId, fn ($q) => $q->where('t.product_id', $productId))
                ->orderByDesc('t.id')
                ->select('t.*', 'p.sku', 'p.name', 'u.email as by_email')
                ->paginate(25)->withQueryString(),
            'issues' => DB::table('stock_issues as i')->join('users as u', 'u.id', '=', 'i.created_by')
                ->orderByDesc('i.id')->limit(10)->get(['i.*', 'u.email as by_email']),
        ]);
    }

    /** Phiếu xuất: tạo và xác nhận luôn (trừ kho ngay). */
    public function issue(Request $request)
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(['Damaged', 'Expired', 'Internal', 'Other'])],
            'note' => ['required_if:reason,Other', 'nullable', 'string', 'max:255'],
            'qty' => ['required', 'array'],
            'qty.*' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ], ['note.required_if' => 'Please describe the reason.']);

        $lines = collect($data['qty'])->map(fn ($q) => (int) $q)->filter(fn ($q) => $q > 0);
        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['qty' => 'Enter a quantity for at least one product.']);
        }

        try {
            $code = DB::transaction(function () use ($data, $lines, $request) {
                $code = Code::next('stock_issues', 'issue_code', 'SI');
                $issueId = DB::table('stock_issues')->insertGetId([
                    'issue_code' => $code,
                    'reason' => $data['reason'],
                    'created_by' => $request->user()->id,
                    'confirmed_by' => $request->user()->id,
                    'status' => 'Confirmed',
                    'note' => $data['note'] ?? null,
                    'created_at' => now(),
                    'confirmed_at' => now(),
                ]);
                foreach ($lines as $productId => $qty) {
                    DB::table('stock_issue_details')->insert(['issue_id' => $issueId, 'product_id' => $productId, 'quantity' => $qty]);
                    DB::table('inventory_transactions')->insert([
                        'product_id' => $productId, 'txn_type' => 'Export', 'quantity_change' => -$qty,
                        'ref_type' => 'StockIssue', 'ref_id' => $issueId, 'note' => $data['reason'].' ('.$code.')',
                        'created_by' => $request->user()->id, 'created_at' => now(),
                    ]);
                }
                Audit::log('stock.issue', 'stock_issue', $issueId, $data['reason'].' '.$lines->count().' lines');

                return $code;
            });
        } catch (QueryException $e) {
            // trigger chặn tồn âm (BR09)
            throw ValidationException::withMessages(['qty' => Code::dbMessage($e) ?? 'The stock issue could not be saved.']);
        }

        return back()->with('success', "Stock issue {$code} saved. Stock has been reduced.");
    }
}
