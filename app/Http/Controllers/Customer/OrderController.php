<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Khách đặt đồ ăn trên web: chỉ khi đang có phiên chơi Active; giao tới máy đang ngồi. */
class OrderController extends Controller
{
    public function __construct(private OrderService $orders) {}

    public function index(Request $request)
    {
        $customer = $request->user()->customer;
        $session = $this->activeSession($customer->id);

        return view('customer.orders.index', [
            'session' => $session,
            'menu' => $this->orders->menu()->groupBy('category'),
            'myOrders' => $session ? $this->ordersOfSession($session->id) : collect(),
            'maxQty' => OrderService::MAX_QTY_PER_LINE,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'qty' => ['required', 'array'],
            'qty.*' => ['nullable', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $customer = $request->user()->customer;
        $session = $this->activeSession($customer->id)
            ?? throw ValidationException::withMessages(['items' => 'You can order only while you are playing.']);

        $this->orders->create($data['qty'], 'Website', $session->id, $customer->id, $request->user()->id, $data['note'] ?? null);

        return redirect()->route('my.orders')->with('success', 'Order sent. We will bring it to '.$session->computer_code.'.');
    }

    public function cancel(Request $request, int $id)
    {
        $ok = $this->orders->cancel($id, 'Cancelled by customer', $request->user()->customer->id);

        return redirect()->route('my.orders')->with($ok ? 'success' : 'error', $ok
            ? 'Order cancelled.'
            : 'This order is already being prepared and can no longer be cancelled.');
    }

    private function activeSession(int $customerId): ?object
    {
        return DB::table('play_sessions as s')->join('computers as c', 'c.id', '=', 's.computer_id')
            ->where('s.customer_id', $customerId)->where('s.status', 'Active')
            ->first(['s.id', 's.session_code', 'c.code as computer_code']);
    }

    private function ordersOfSession(int $sessionId)
    {
        $orders = DB::table('orders')->where('session_id', $sessionId)->orderByDesc('id')->get();
        $lines = DB::table('order_details as d')->join('products as p', 'p.id', '=', 'd.product_id')
            ->whereIn('d.order_id', $orders->pluck('id'))->get(['d.order_id', 'd.quantity', 'p.name'])->groupBy('order_id');

        return $orders->each(function ($o) use ($lines) {
            $o->lines = $lines[$o->id] ?? collect();
        });
    }
}
