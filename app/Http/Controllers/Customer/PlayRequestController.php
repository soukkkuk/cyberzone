<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\Computer;
use App\Models\PlayRequest;
use App\Services\PlayRequestService;
use App\Services\PricingService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlayRequestController extends Controller
{
    public function __construct(private PlayRequestService $requests) {}

    /** Trang "My request": yêu cầu đang chờ + lịch sử. */
    public function index(Request $request)
    {
        $customer = $request->user()->customer;
        $this->requests->expireOverdue();

        return view('customer.requests.index', [
            'pending' => $this->requests->pendingFor($customer),
            'history' => PlayRequest::with('computer')
                ->where('customer_id', $customer->id)
                ->orderByDesc('requested_at')
                ->limit(10)
                ->get(),
            'blockReason' => $this->requests->blockReason($customer),
        ]);
    }

    /** Form gửi yêu cầu cho một máy, ví dụ /my/requests/new/PC05 */
    public function create(Request $request, string $code, PricingService $pricing)
    {
        $customer = $request->user()->customer;
        $this->requests->expireOverdue();

        if ($this->requests->pendingFor($customer)) {
            return redirect()->route('my.requests')->with('success', 'You already have a pending request.');
        }

        $computer = Computer::with('type')->where('code', $code)->where('is_active', 1)->firstOrFail();

        return view('customer.requests.create', [
            'computer' => $computer,
            'plans' => $pricing->plansForType($computer->computer_type_id),
            'blockReason' => $this->requests->blockReason($customer),
            'holdMinutes' => $this->requests->holdMinutes(),
            'comboHours' => $pricing->comboMinutes() / 60,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'computer' => ['required', 'string'],
            'plan_type' => ['required', Rule::in(['Hourly', 'MorningCombo', 'NightCombo'])],
            'checkin_code' => ['required', 'digits:6'],
        ], [
            'checkin_code.digits' => 'The check-in code has 6 digits.',
        ]);

        $computer = Computer::where('code', $data['computer'])->where('is_active', 1)->firstOrFail();
        $this->requests->create($request->user()->customer, $computer, $data['plan_type'], $data['checkin_code']);

        return redirect()->route('my.requests')
            ->with('success', "Request sent. {$computer->code} is held for you. Please go to the counter.");
    }

    public function cancel(Request $request, int $id)
    {
        $ok = $this->requests->cancel($request->user()->customer, $id);

        return redirect()->route('my.requests')->with('success', $ok
            ? 'Your request was cancelled.'
            : 'This request can no longer be cancelled.');
    }

    /** JSON cho JavaScript: trang "My request" hỏi trạng thái mỗi 5 giây. */
    public function status(Request $request)
    {
        $this->requests->expireOverdue();
        $latest = PlayRequest::where('customer_id', $request->user()->customer->id)
            ->orderByDesc('requested_at')->orderByDesc('id')
            ->first(['id', 'status']);

        return response()->json(['id' => $latest?->id, 'status' => $latest?->status]);
    }
}
