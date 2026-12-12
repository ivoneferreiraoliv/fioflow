<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    public function index(Request $request): Response
    {
        $status = in_array($request->query('status'), ['planned', 'in_progress', 'completed', 'delivered', 'cancelled'], true) ? $request->query('status') : null;
        $orders = $request->user()->orders()->with(['customer', 'projects.steps', 'projects.materialLinks', 'projects.workSessions'])->withCount('projects')->when($request->filled('q'), fn ($q) => $q->where('title', 'ilike', '%'.$request->string('q').'%'))->when($status, fn ($q) => $q->where('status', $status))->latest()->get()->map(function ($order) {
            $projects = $order->projects->whereNotIn('status', ['cancelled']);
            $total = $projects->sum(fn ($p) => $p->steps->count() * $p->quantity);
            $done = $projects->sum(fn ($p) => $p->steps->sum('completed'));
            $order->progress = $total ? round($done / $total * 100, 1) : null;
            $order->blocked = $projects->contains(fn ($p) => $p->materialLinks->contains(fn ($m) => ! $m->available));
            $order->materials_cost = $this->money($projects->sum(fn ($p) => $p->materialLinks->sum(fn ($link) => $link->cost_snapshot === null ? 0 : $this->toCents((string) $link->cost_snapshot))));
            $order->work_seconds = $projects->sum(fn ($p) => $p->workSessions->sum(fn ($session) => $session->duration_seconds + ($session->status === 'running' && $session->running_since ? max(0, now()->getTimestamp() - $session->running_since->getTimestamp()) : 0)));
            $order->pieces_count = $projects->sum('quantity');

            return $order;
        });

        return Inertia::render('Workspace/Orders', ['orders' => $orders, 'customers' => $request->user()->customers()->whereNull('archived_at')->get(['id', 'name']), 'filters' => ['q' => $request->string('q')->toString(), 'status' => $status]]);
    }

    public function show(Request $request, Order $order): Response
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        $order->load(['customer', 'projects.steps', 'projects.materialLinks.material', 'projects.workSessions', 'projects.images']);
        $projects = $order->projects->map(function (Project $project) {
            $project->progress = $project->steps->isEmpty() ? null : round($project->steps->sum('completed') / ($project->steps->count() * $project->quantity) * 100, 1);
            $project->blocked = $project->status !== 'cancelled' && $project->materialLinks->contains(fn ($link) => ! $link->available);
            $project->materials_planned_cost = $this->money($project->materialLinks->sum(fn ($link) => $this->toCents((string) $link->planned_cost_snapshot)));
            $project->materials_actual_cost = $this->money($project->materialLinks->sum(fn ($link) => $link->cost_snapshot === null ? 0 : $this->toCents((string) $link->cost_snapshot)));
            $project->work_seconds = $project->workSessions->where('status', 'completed')->sum('duration_seconds');
            $project->reference_images = $project->images->map(fn ($image) => ['id' => $image->id, 'url' => route('projects.images.show', [$project, $image])]);
            $project->unsetRelation('images');

            return $project;
        });
        $order->pieces_count = $projects->where('status', '!=', 'cancelled')->sum('quantity');
        $order->progress = $this->aggregateProgress($projects->where('status', '!=', 'cancelled'));
        $order->blocked = $projects->where('status', '!=', 'cancelled')->contains(fn ($project) => $project->blocked);
        $order->materials_planned_cost = $this->money($projects->where('status', '!=', 'cancelled')->sum(fn ($project) => $this->toCents($project->materials_planned_cost)));
        $order->materials_actual_cost = $this->money($projects->where('status', '!=', 'cancelled')->sum(fn ($project) => $this->toCents($project->materials_actual_cost)));
        $order->work_seconds = $projects->where('status', '!=', 'cancelled')->sum('work_seconds');

        return Inertia::render('Workspace/OrderDetail', ['order' => $order, 'projects' => $projects, 'availableProjects' => $request->user()->projects()->whereNull('order_id')->whereNotIn('status', ['cancelled'])->get(['id', 'name', 'quantity'])]);
    }

    public function updateProjectQuantity(Request $request, Order $order, Project $project): JsonResponse
    {
        abort_unless($order->user_id === $request->user()->id && $project->user_id === $request->user()->id && $project->order_id === $order->id, 404);
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:100000']]);
        $updated = DB::transaction(function () use ($request, $order, $project, $data) {
            Order::query()->whereKey($order->id)->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            $locked = Project::query()->whereKey($project->id)->where('order_id', $order->id)->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            $step = $locked->steps()->lockForUpdate()->where('completed', '>', $data['quantity'])->first();
            if ($step) {
                throw ValidationException::withMessages(['quantity' => "A etapa “{$step->name}” já tem {$step->completed} peça(s) concluída(s). Reduza o progresso dessa etapa no projeto antes de diminuir a quantidade."]);
            }
            $locked->update(['quantity' => $data['quantity']]);

            return $locked->only(['id', 'quantity']);
        });

        return response()->json(['project' => $updated]);
    }

    public function attachProject(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 404);
        if (! $request->filled('project_id')) {
            $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'quantity' => ['required', 'integer', 'min:1', 'max:100000'], 'category' => ['nullable', 'string', 'max:120'], 'status' => ['required', Rule::in(['planned', 'in_progress', 'paused'])]]);
            $request->user()->projects()->create($data + ['order_id' => $order->id]);

            return to_route('orders.show', $order)->with('success', 'Projeto criado nesta encomenda.');
        }
        $data = $request->validate(['project_id' => ['required', 'integer', Rule::exists('projects', 'id')->where('user_id', $request->user()->id)]]);
        DB::transaction(function () use ($request, $order, $data) {
            Order::query()->whereKey($order->id)->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            $project = Project::query()->whereKey($data['project_id'])->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            if ($project->order_id !== null && $project->order_id !== $order->id) {
                throw ValidationException::withMessages(['project_id' => 'Este projeto já pertence a outra encomenda. Remova o vínculo atual antes de associá-lo aqui.']);
            }
            $project->update(['order_id' => $order->id]);
        });

        return to_route('orders.show', $order)->with('success', 'Projeto associado à encomenda.');
    }

    public function detachProject(Request $request, Order $order, Project $project): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id && $project->user_id === $request->user()->id, 404);
        DB::transaction(function () use ($order, $project) {
            $locked = Project::whereKey($project->id)->where('order_id', $order->id)->lockForUpdate()->firstOrFail();
            $locked->update(['order_id' => null]);
        });

        return to_route('orders.show', $order)->with('success', 'Projeto desvinculado. Seus registros foram preservados.');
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

    private function toCents(string $value): int
    {
        preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $value, $parts);

        return ((int) $parts[1]) * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function aggregateProgress($projects): ?float
    {
        $total = $projects->sum(fn ($project) => $project->steps->count() * $project->quantity);
        if ($total === 0) {
            return null;
        }

        return round($projects->sum(fn ($project) => $project->steps->sum('completed')) / $total * 100, 1);
    }
}
