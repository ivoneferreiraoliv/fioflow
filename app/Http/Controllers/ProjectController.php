<?php

namespace App\Http\Controllers;

use App\Models\PricingCalculation;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function index(Request $request): Response
    {
        $status = in_array($request->query('status'), ['planned', 'in_progress', 'paused', 'completed', 'cancelled'], true) ? $request->query('status') : null;
        $projects = $request->user()->projects()->with(['steps', 'order', 'materialLinks.material', 'images'])->when($request->filled('q'), fn ($q) => $q->where('name', 'ilike', '%'.$request->string('q').'%'))->when($status, fn ($q) => $q->where('status', $status))->latest()->get()->map(function ($p) {
            $p->progress = $p->steps->isEmpty() ? null : round($p->steps->sum('completed') / ($p->steps->count() * $p->quantity) * 100, 1);
            $p->blocked = $p->materialLinks->contains(fn ($m) => ! $m->available);
            $p->reference_images = $p->images->map(fn ($image) => ['id' => $image->id, 'url' => route('projects.images.show', [$p, $image])]);
            $p->unsetRelation('images');

            return $p;
        });

        return Inertia::render('Workspace/Projects', ['projects' => $projects, 'orders' => $request->user()->orders()->get(['id', 'title']), 'filters' => ['q' => $request->string('q')->toString(), 'status' => $status]]);
    }

    public function show(Request $request, Project $project): Response
    {
        abort_unless($project->user_id === $request->user()->id, 404);
        $project->load(['steps', 'order.customer', 'materialLinks.material', 'images', 'workSessions' => fn ($query) => $query->latest()->limit(10)]);
        $project->progress = $project->steps->isEmpty() ? null : round($project->steps->sum('completed') / ($project->steps->count() * $project->quantity) * 100, 1);
        $project->blocked = $project->status !== 'cancelled' && $project->materialLinks->contains(fn ($link) => ! $link->available);
        $project->can_delete = ! $this->hasHistory($project);
        $project->materials_planned_cost = $this->money($project->materialLinks->sum(fn ($link) => $this->toCents((string) $link->planned_cost_snapshot)));
        $project->materials_actual_cost = $this->money($project->materialLinks->sum(fn ($link) => $link->cost_snapshot === null ? 0 : $this->toCents((string) $link->cost_snapshot)));
        $project->unknown_material_consumption = $project->materialLinks->whereNull('used_quantity')->count();
        $project->work_seconds = $project->workSessions->where('status', 'completed')->sum('duration_seconds');
        $project->reference_images = $project->images->map(fn ($image) => ['id' => $image->id, 'url' => route('projects.images.show', [$project, $image])]);
        $project->unsetRelation('images');

        return Inertia::render('Workspace/ProjectDetail', ['project' => $project, 'materials' => $request->user()->materials()->get(['id', 'name', 'unit', 'color', 'purchased_quantity', 'paid_amount', 'presentation_name', 'quantity_per_package', 'price_per_package']), 'orders' => $request->user()->orders()->get(['id', 'title'])]);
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

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $request->user()->projects()->create($data);

        return to_route('projects.index')->with('success', 'Projeto criado.');
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        abort_unless($project->user_id === $request->user()->id, 404);
        $data = $this->validated($request);
        DB::transaction(function () use ($project, $data) {
            $locked = Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $steps = $locked->steps()->lockForUpdate()->get();
            if ($steps->contains(fn ($step) => $step->completed > $data['quantity'])) {
                throw ValidationException::withMessages(['quantity' => 'A quantidade não pode ficar abaixo do progresso registrado nas etapas.']);
            }
            $locked->update($data);
        });

        return to_route('projects.index')->with('success', 'Projeto atualizado.');
    }

    private function hasHistory(Project $project): bool
    {
        return $project->order_id !== null || $project->status === 'completed'
            || $project->steps()->exists() || $project->materialLinks()->exists()
            || $project->images()->exists() || $project->countingProjects()->exists()
            || $project->workSessions()->exists()
            || PricingCalculation::where('project_id', $project->id)->exists()
            || PricingCalculation::whereJsonContains('items', [['project_id' => $project->id]])->exists();
    }

    public function destroy(Request $request, Project $project): RedirectResponse
    {
        abort_unless($project->user_id === $request->user()->id, 404);
        if ($request->boolean('permanent')) {
            DB::transaction(function () use ($project) {
                $locked = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
                if ($this->hasHistory($locked)) {
                    throw ValidationException::withMessages(['project' => 'Este projeto tem histórico. Use a opção de cancelar para preservar os registros.']);
                }
                $locked->delete();
            });

            return to_route('projects.index')->with('success', 'Projeto excluído.');
        }
        $project->update(['status' => 'cancelled']);

        return to_route('projects.index')->with('success', 'Projeto cancelado e preservado no histórico.');
    }

    private function validated(Request $request): array
    {
        return $request->validate(['order_id' => ['nullable', 'integer', Rule::exists('orders', 'id')->where('user_id', $request->user()->id)], 'name' => ['required', 'string', 'max:255'], 'category' => ['nullable', 'string', 'max:120'], 'description' => ['nullable', 'string'], 'quantity' => ['required', 'integer', 'min:1', 'max:100000'], 'colors' => ['nullable', 'array'], 'colors.*' => ['string', 'max:80'], 'specifications' => ['nullable', 'string'], 'started_at' => ['nullable', 'date'], 'due_at' => ['nullable', 'date'], 'notes' => ['nullable', 'string'], 'status' => ['required', Rule::in(['planned', 'in_progress', 'paused', 'completed', 'cancelled'])]]);
    }
}
