<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Hồ sơ nhân viên (employee.view / employee.manage), phòng ban & chức vụ (department.manage),
 * hợp đồng (contract.manage). Tài khoản đăng nhập do Admin tạo; ở đây chỉ GẮN hồ sơ với tài khoản có sẵn.
 * Không xóa nhân viên: nghỉ việc thì đổi trạng thái Resigned (giữ lịch sử chấm công, lương).
 */
class EmployeeController extends Controller
{
    public function index(Request $request)
    {
        return view('admin.employees.index', [
            'employees' => DB::table('employees as e')
                ->join('departments as d', 'd.id', '=', 'e.department_id')
                ->join('positions as p', 'p.id', '=', 'e.position_id')
                ->leftJoin('users as u', 'u.id', '=', 'e.user_id')
                ->leftJoin('contracts as c', fn ($j) => $j->on('c.employee_id', '=', 'e.id')->where('c.status', 'Active'))
                ->when(! $request->boolean('all'), fn ($q) => $q->where('e.status', '<>', 'Resigned'))
                ->orderBy('e.employee_code')
                ->get(['e.*', 'd.name as department', 'p.name as position', 'u.email as login',
                    'c.contract_no', 'c.pay_type', 'c.monthly_salary', 'c.end_date as contract_end']),
            'departments' => DB::table('departments')->orderBy('id')->get(),
            'positions' => DB::table('positions')->orderBy('id')->get(),
        ]);
    }

    public function create()
    {
        return view('admin.employees.form', $this->formData(null));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['employee_code'] = DB::transaction(function () {
            $last = DB::table('employees')->lockForUpdate()->max(DB::raw('CAST(SUBSTRING(employee_code, 4) AS UNSIGNED)'));

            return 'EMP'.str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
        });
        $id = DB::table('employees')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
        Audit::log('employee.create', 'employee', $id, $data['employee_code']);

        return redirect()->route('admin.employees.show', $id)->with('success', $data['employee_code'].' created. Add a labour contract next.');
    }

    public function show(int $id)
    {
        $e = DB::table('employees as e')->join('departments as d', 'd.id', '=', 'e.department_id')
            ->join('positions as p', 'p.id', '=', 'e.position_id')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->where('e.id', $id)->first(['e.*', 'd.name as department', 'p.name as position', 'u.email as login']);
        abort_unless($e, 404);

        return view('admin.employees.show', [
            'e' => $e,
            'contracts' => DB::table('contracts')->where('employee_id', $id)->orderByDesc('start_date')->get(),
            'nextContractNo' => $this->nextContractNo(),
        ]);
    }

    public function edit(int $id)
    {
        $e = DB::table('employees')->find($id);
        abort_unless($e, 404);

        return view('admin.employees.form', $this->formData($e));
    }

    public function update(Request $request, int $id)
    {
        abort_unless(DB::table('employees')->where('id', $id)->exists(), 404);
        $data = $this->validated($request, $id);
        if ($data['status'] === 'Resigned' && DB::table('attendance')->where('employee_id', $id)->where('status', 'Open')->exists()) {
            throw ValidationException::withMessages(['status' => 'This employee is still checked in.']);
        }
        DB::table('employees')->where('id', $id)->update($data + ['updated_at' => now()]);
        Audit::log('employee.update', 'employee', $id, 'status '.$data['status']);

        return redirect()->route('admin.employees.show', $id)->with('success', 'Employee updated.');
    }

    /** Hợp đồng mới. Nếu là Active thì hợp đồng Active cũ tự chuyển Expired (mỗi người 1 hợp đồng Active). */
    public function storeContract(Request $request, int $id)
    {
        abort_unless(DB::table('employees')->where('id', $id)->exists(), 404);
        $d = $request->validate([
            'contract_type' => ['required', Rule::in(['Probation', 'Fixed-term', 'Indefinite'])],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date', 'required_unless:contract_type,Indefinite'],
            'pay_type' => ['required', Rule::in(['Hourly', 'Monthly'])],
            'monthly_salary' => ['nullable', 'integer', 'min:1', 'required_if:pay_type,Monthly'],
            'monthly_allowance' => ['required', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['end_date.required_unless' => 'A probation or fixed-term contract needs an end date.']);
        if ($d['pay_type'] === 'Hourly') {
            $d['monthly_salary'] = null; // lương giờ lấy theo ca
        }
        if ($d['contract_type'] === 'Indefinite') {
            $d['end_date'] = null;
        }

        try {
            DB::transaction(function () use ($d, $id) {
                DB::table('contracts')->where('employee_id', $id)->where('status', 'Active')
                    ->update(['status' => 'Expired', 'updated_at' => now()]);
                $no = $this->nextContractNo();
                DB::table('contracts')->insert($d + ['employee_id' => $id, 'contract_no' => $no, 'status' => 'Active', 'created_at' => now(), 'updated_at' => now()]);
                Audit::log('contract.create', 'employee', $id, $no);
            });
        } catch (QueryException $e) {
            throw ValidationException::withMessages(['contract_type' => \App\Support\Code::dbMessage($e) ?? 'The contract could not be saved: '.$e->errorInfo[2]]);
        }

        return back()->with('success', 'New active contract saved. The previous one (if any) is now Expired.');
    }

    public function endContract(Request $request, int $contractId)
    {
        $d = $request->validate(['status' => ['required', Rule::in(['Expired', 'Terminated'])]]);
        $ok = DB::table('contracts')->where('id', $contractId)->where('status', 'Active')->update(['status' => $d['status'], 'updated_at' => now()]);
        Audit::log('contract.end', 'contract', $contractId, $d['status']);

        return back()->with($ok ? 'success' : 'error', $ok ? 'Contract ended.' : 'This contract is not active.');
    }

    /** Thêm phòng ban / chức vụ. */
    public function storeLookup(Request $request, string $table)
    {
        abort_unless(in_array($table, ['departments', 'positions'], true), 404);
        $d = $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique($table, 'name')], 'description' => ['nullable', 'string', 'max:255']]);
        DB::table($table)->insert($d);

        return back()->with('success', ucfirst(rtrim($table, 's')).' added.');
    }

    private function nextContractNo(): string
    {
        $prefix = 'CT-'.now()->year.'-';
        $last = DB::table('contracts')->where('contract_no', 'like', $prefix.'%')->max(DB::raw('CAST(SUBSTRING(contract_no, 9) AS UNSIGNED)'));

        return $prefix.str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
    }

    private function formData(?object $e): array
    {
        return [
            'e' => $e,
            'departments' => DB::table('departments')->orderBy('id')->get(),
            'positions' => DB::table('positions')->orderBy('id')->get(),
            // tài khoản nội bộ (Manager / Staff) chưa gắn với hồ sơ nào, hoặc đang gắn với chính hồ sơ này
            'users' => DB::table('users as u')->join('roles as r', 'r.id', '=', 'u.role_id')
                ->whereIn('r.code', ['MANAGER', 'STAFF'])
                ->where(fn ($q) => $q->whereNotIn('u.id', DB::table('employees')->whereNotNull('user_id')->select('user_id'))
                    ->orWhere('u.id', $e->user_id ?? 0))
                ->orderBy('u.email')->get(['u.id', 'u.email', 'r.name as role']),
        ];
    }

    private function validated(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'full_name' => ['required', 'string', 'max:100'],
            'gender' => ['required', Rule::in(['Male', 'Female', 'Other'])],
            'birth_date' => ['required', 'date', 'before:-16 years'],
            'phone' => ['required', 'regex:/^0[0-9]{9}$/'],
            'email' => ['nullable', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'department_id' => ['required', 'exists:departments,id'],
            'position_id' => ['required', 'exists:positions,id'],
            'start_date' => ['required', 'date'],
            'status' => ['required', Rule::in(['Working', 'OnLeave', 'Resigned'])],
            'user_id' => ['nullable', 'exists:users,id', Rule::unique('employees', 'user_id')->ignore($id)],
        ], ['birth_date.before' => 'The employee must be at least 16 years old.', 'phone.regex' => 'The phone number must have 10 digits and start with 0.']);
    }
}
