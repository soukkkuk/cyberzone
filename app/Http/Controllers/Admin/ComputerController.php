<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Danh sách máy (computer.view) và thêm / sửa / ngừng dùng máy (computer.manage).
 * Trạng thái Available / Reserved / InUse do phiên và yêu cầu tự đổi (trigger);
 * Maintenance đổi qua trang Bảo trì. Máy không bao giờ bị xóa (giữ lịch sử phiên).
 */
class ComputerController extends Controller
{
    public function index(Request $request)
    {
        $showInactive = $request->boolean('inactive');

        $computers = DB::table('computers as c')
            ->join('computer_types as t', 't.id', '=', 'c.computer_type_id')
            ->when(! $showInactive, fn ($q) => $q->where('c.is_active', 1))
            ->orderBy('t.id')->orderBy('c.code')
            ->get(['c.*', 't.name as zone']);

        return view('admin.computers.index', [
            'computers' => $computers,
            'showInactive' => $showInactive,
            'inactiveCount' => DB::table('computers')->where('is_active', 0)->count(),
        ]);
    }

    public function create()
    {
        return view('admin.computers.form', ['pc' => null, 'types' => DB::table('computer_types')->orderBy('id')->get()]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $id = DB::table('computers')->insertGetId($data + ['status' => 'Available', 'is_active' => 1]);
        Audit::log('computer.create', 'computer', $id, $data['code']);

        return redirect()->route('admin.computers')->with('success', $data['code'].' added. Customers can see it on the website now.');
    }

    public function edit(int $id)
    {
        $pc = DB::table('computers')->find($id);
        abort_unless($pc, 404);

        return view('admin.computers.form', ['pc' => $pc, 'types' => DB::table('computer_types')->orderBy('id')->get()]);
    }

    public function update(Request $request, int $id)
    {
        $pc = DB::table('computers')->find($id);
        abort_unless($pc, 404);
        $data = $this->validated($request, $id);

        if ((int) $data['computer_type_id'] !== (int) $pc->computer_type_id && $pc->status !== 'Available') {
            throw ValidationException::withMessages(['computer_type_id' => 'The zone can only be changed while the machine is Available.']);
        }

        DB::table('computers')->where('id', $id)->update($data + ['updated_at' => now()]);
        Audit::log('computer.update', 'computer', $id, $data['code']);

        return redirect()->route('admin.computers')->with('success', $data['code'].' updated.');
    }

    /** Ngừng dùng / dùng lại (không xóa). Chỉ ngừng được khi máy Available. */
    public function toggle(int $id)
    {
        $pc = DB::table('computers')->find($id);
        abort_unless($pc, 404);

        if ($pc->is_active && $pc->status !== 'Available') {
            return back()->with('error', $pc->code.' is '.$pc->status.'. It can be retired only when Available.');
        }

        DB::table('computers')->where('id', $id)->update(['is_active' => $pc->is_active ? 0 : 1, 'updated_at' => now()]);
        Audit::log($pc->is_active ? 'computer.retire' : 'computer.reactivate', 'computer', $id, $pc->code);

        return back()->with('success', $pc->code.($pc->is_active ? ' retired. It is hidden from customers.' : ' is back in service.'));
    }

    private function validated(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'code' => ['required', 'regex:/^PC\d{2,3}$/', Rule::unique('computers', 'code')->ignore($id)],
            'computer_type_id' => ['required', 'exists:computer_types,id'],
            'cpu' => ['required', 'string', 'max:60'],
            'ram_gb' => ['required', 'integer', 'min:1', 'max:255'],
            'vga' => ['required', 'string', 'max:60'],
            'monitor' => ['required', 'string', 'max:100'],
        ], ['code.regex' => 'The code must look like PC26.']) + ['name' => strtoupper($request->input('code'))];
    }
}
