<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Services\PlayRequestService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MachineController extends Controller
{
    /** Trang danh sách máy (công khai). */
    public function index(Request $request)
    {
        $machines = $this->machines($request);
        $user = $request->user();

        return view('customer.machines', [
            'zones' => $machines->groupBy('zone'),
            'counts' => $machines->countBy('status'),
            // Nút "Request" chỉ hiện cho khách có quyền gửi yêu cầu và chưa có yêu cầu đang chờ
            'canRequest' => $user?->customer
                && $user->hasPermission('self.request_pc')
                && ! $machines->contains('mine', true),
        ]);
    }

    /** JSON cho JavaScript: trang máy tự cập nhật mỗi 10 giây. */
    public function status(Request $request)
    {
        return response()->json([
            'machines' => $this->machines($request)->map(fn ($m) => [
                'code' => $m->code,
                'status' => $m->status,
                'mine' => $m->mine,
            ])->values(),
            'updated_at' => now()->format('H:i:s'),
        ]);
    }

    private function machines(Request $request): Collection
    {
        // Trả máy của các yêu cầu đã quá 10 phút trước khi đọc trạng thái
        app(PlayRequestService::class)->expireOverdue();

        // Máy đang được giữ cho yêu cầu Pending của chính khách này -> hiện "Your request".
        // Không lộ thông tin yêu cầu của khách khác.
        $myComputerId = null;
        if ($customerId = $request->user()?->customer?->id) {
            $myComputerId = DB::table('play_requests')
                ->where('customer_id', $customerId)
                ->where('status', 'Pending')
                ->value('computer_id');
        }

        return DB::table('computers as c')
            ->join('computer_types as t', 't.id', '=', 'c.computer_type_id')
            ->where('c.is_active', 1)
            ->orderBy('t.id')
            ->orderBy('c.code')
            ->get(['c.id', 'c.code', 'c.status', 'c.cpu', 'c.ram_gb', 'c.vga', 'c.monitor', 't.name as zone'])
            ->each(function ($m) use ($myComputerId) {
                $m->mine = $m->id === $myComputerId;
            });
    }
}
