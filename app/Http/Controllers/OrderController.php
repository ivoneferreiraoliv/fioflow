<?php

namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function index(Request $request): Response
    {
        $status = in_array($request->query('status'), ['planned', 'in_progress', 'completed', 'delivered', 'cancelled'], true) ? $request->query('status') : null;
        $orders = $request->user()->orders()->with(['customer', 'projects.steps', 'projects.materialLinks'])->when($request->filled('q'), fn ($q) => $q->where('title', 'ilike', '%'.$request->string('q').'%'))->when($status, fn ($q) => $q->where('status', $status))->latest()->get()->map(function ($order) {
            $projects = $order->projects->whereNotIn('status', ['cancelled']);
            $total = $projects->sum(fn ($p) => $p->steps->count() * $p->quantity);
            $done = $projects->sum(fn ($p) => $p->steps->sum('completed'));
            $order->progress = $total ? round($done / $total * 100, 1) : null;
            $order->blocked = $projects->contains(fn ($p) => $p->materialLinks->contains(fn ($m) => ! $m->available));

            return $order;
        });

        return Inertia::render('Workspace/Orders', ['orders' => $orders, 'customers' => $request->user()->customers()->whereNull('archived_at')->get(['id', 'name']), 'filters' => ['q' => $request->string('q')->toString(), 'status' => $status]]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->user()->orders()->create($this->validated($request));

        return to_route('orders.index')->with('success', 'Encomenda criada.');
    }

    public function update(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        $order->update($this->validated($request));

        return to_route('orders.index')->with('success', 'Encomenda atualizada.');
    }

    public function destroy(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        $order->update(['status' => 'cancelled']);

        return to_route('orders.index')->with('success', 'Encomenda cancelada e preservada no histórico.');
    }

    private function validated(Request $request): array
    {
        return $request->validate(['customer_id' => ['required', 'integer', Rule::exists('customers', 'id')->where('user_id', $request->user()->id)], 'title' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string'], 'started_at' => ['nullable', 'date'], 'due_at' => ['nullable', 'date'], 'specifications' => ['nullable', 'string'], 'agreed_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'], 'status' => ['required', Rule::in(['planned', 'in_progress', 'completed', 'delivered', 'cancelled'])], 'notes' => ['nullable', 'string']]);
    }
}
