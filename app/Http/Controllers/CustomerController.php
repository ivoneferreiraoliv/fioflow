<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Workspace/Customers', ['customers' => $request->user()->customers()->with(['orders:id,customer_id,title,status,due_at'])->withCount('orders')->whereNull('archived_at')->when($request->filled('q'), fn ($q) => $q->where('name', 'ilike', '%'.$request->string('q').'%'))->latest()->get(), 'search' => $request->string('q')->toString()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:255'], 'notes' => ['nullable', 'string']]);
        $request->user()->customers()->create($data);

        return to_route('customers.index')->with('success', 'Cliente cadastrado.');
    }

    public function update(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($customer->user_id === $request->user()->id, 404);
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:255'], 'notes' => ['nullable', 'string']]);
        $customer->update($data);

        return to_route('customers.index')->with('success', 'Cliente atualizado.');
    }

    public function destroy(Request $request, Customer $customer): RedirectResponse
    {
        abort_unless($customer->user_id === $request->user()->id, 404);
        $customer->update(['archived_at' => now()]);

        return to_route('customers.index')->with('success', 'Cliente arquivado.');
    }
}
