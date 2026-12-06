<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    private const TABS = ['Active', 'Completed', 'Cancelled'];

    public function __construct(private OrderService $orders) {}

    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'Active';

        $orders = DB::table('orders as o')
            ->leftJoin('play_sessions as s', 's.id', '=', 'o.session_id')
            ->leftJoin('computers as c', 'c.id', '=', 's.computer_id')
            ->leftJoin('customers as cu', 'cu.id', '=', 'o.customer_id')
            ->when($tab === 'Active', fn ($q) => $q->whereIn('o.status', ['Pending', 'Confirmed'])->orderBy('o.id'))
            ->when($tab !== 'Active', fn ($q) => $q->where('o.status', $tab)->orderByDesc('o.id'))
            ->limit(60)
            ->get(['o.*', 'c.code as computer_code', 's.guest_name', 'cu.full_name']);

        $lines = DB::table('order_details as d')->join('products as p', 'p.id', '=', 'd.product_id')
            ->whereIn('d.order_id', $orders->pluck('id'))
            ->get(['d.order_id', 'd.quantity', 'd.line_total', 'p.name', 'p.stock_qty'])->groupBy('order_id');
        $orders->each(fn ($o) => $o->lines = $lines[$o->id] ?? collect());

        return view('admin.orders.index', [
            'orders' => $orders,
            'tab' => $tab,
            'activeCount' => DB::table('orders')->whereIn('status', ['Pending', 'Confirmed'])->count(),
        ]);
    }

    /** Nhân viên tạo đơn: cho một máy đang chơi, hoặc bán mang đi. */
    public function create()
    {
        return view('admin.orders.create', [
            'menu' => $this->orders->menu()->groupBy('category'),
            'sessions' => DB::table('play_sessions as s')->join('computers as c', 'c.id', '=', 's.computer_id')
                ->leftJoin('customers as cu', 'cu.id', '=', 's.customer_id')
                ->where('s.status', 'Active')->orderBy('c.code')
                ->get(['s.id', 'c.code', 'cu.full_name', 's.guest_name']),
            'maxQty' => OrderService::MAX_QTY_PER_LINE,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'target' => ['required', 'string'], // "takeaway" hoặc id phiên
            'qty' => ['required', 'array'],
            'qty.*' => ['nullable', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:255'],
            'member' => ['nullable', 'string', 'max:120'],
            'method' => ['nullable', Rule::in(['Cash', 'Wallet'])],
            'pin' => ['nullable', 'digits:6'],
        ]);
        $user = $request->user();

        if ($data['target'] === 'takeaway') {
            $method = $data['method'] ?? 'Cash';
            abort_unless($user->hasPermission($method === 'Cash' ? 'payment.cash' : 'payment.wallet'), 403);
            $customerId = null;
            if (filled($data['member'] ?? null)) {
                $customerId = $this->findMember($data['member'])?->id
                    ?? throw ValidationException::withMessages(['member' => 'No member found with this phone, code or email.']);
            }
            $invoiceId = $this->orders->takeAway($data['qty'], $customerId, $method, $data['pin'] ?? null, $user);

            return redirect()->route('admin.invoices.show', $invoiceId)->with('success', 'Take-away sale completed and paid.');
        }

        $session = DB::table('play_sessions')->where('id', (int) $data['target'])->where('status', 'Active')->first()
            ?? throw ValidationException::withMessages(['target' => 'This session is no longer active.']);
        $this->orders->create($data['qty'], 'Counter', $session->id, $session->customer_id, $user->id, $data['note'] ?? null);

        return redirect()->route('admin.orders')->with('success', 'Order created.');
    }

    public function confirm(Request $request, int $id)
    {
        $this->orders->confirm($id, $request->user());

        return back()->with('success', 'Order confirmed. Stock is enough.');
    }

    public function complete(Request $request, int $id)
    {
        $this->orders->complete($id, $request->user());

        return back()->with('success', 'Order delivered. Stock has been deducted.');
    }

    public function cancel(Request $request, int $id)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $ok = $this->orders->cancel($id, $data['reason']);

        return back()->with($ok ? 'success' : 'error', $ok ? 'Order cancelled.' : 'This order can no longer be cancelled.');
    }

    private function findMember(string $term): ?Customer
    {
        $term = trim($term);

        return Customer::where('phone', $term)
            ->orWhere('customer_code', strtoupper($term))
            ->orWhereIn('user_id', DB::table('users')->where('email', $term)->select('id'))
            ->first();
    }
}
