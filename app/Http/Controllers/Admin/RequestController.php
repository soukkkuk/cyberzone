<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PlayRequestService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Nhân viên xử lý yêu cầu máy từ website. Duyệt = mở phiên (xem SessionController). */
class RequestController extends Controller
{
    public function index(PlayRequestService $requests)
    {
        $requests->expireOverdue();

        $base = fn () => DB::table('play_requests as r')
            ->join('customers as cu', 'cu.id', '=', 'r.customer_id')
            ->join('computers as c', 'c.id', '=', 'r.computer_id')
            ->leftJoin('users as u', 'u.id', '=', 'r.handled_by')
            ->select('r.*', 'cu.full_name', 'cu.customer_code', 'cu.phone', 'c.code as computer_code', 'u.email as handled_by_email');

        return view('admin.requests.index', [
            'pending' => $base()->where('r.status', 'Pending')->orderBy('r.requested_at')->get(),
            'recent' => $base()->where('r.status', '<>', 'Pending')->orderByDesc('r.requested_at')->limit(15)->get(),
        ]);
    }

    public function reject(Request $request, int $id)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        $ok = DB::table('play_requests')->where('id', $id)->where('status', 'Pending')->update([
            'status' => 'Rejected',
            'reject_reason' => $data['reason'],
            'handled_by' => $request->user()->id,
            'handled_at' => now(),
        ]);

        return redirect()->route('admin.requests')->with($ok ? 'success' : 'error', $ok
            ? 'Request rejected. The machine is available again.'
            : 'This request is no longer pending.');
    }
}
