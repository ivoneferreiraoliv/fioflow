<?php

namespace App\Http\Controllers;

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

    public function destroy(Request $request, Project $project): RedirectResponse
    {
        abort_unless($project->user_id === $request->user()->id, 404);
        $project->update(['status' => 'cancelled']);

        return to_route('projects.index')->with('success', 'Projeto cancelado e preservado no histórico.');
    }

    private function validated(Request $request): array
    {
        return $request->validate(['order_id' => ['nullable', 'integer', Rule::exists('orders', 'id')->where('user_id', $request->user()->id)], 'name' => ['required', 'string', 'max:255'], 'category' => ['nullable', 'string', 'max:120'], 'description' => ['nullable', 'string'], 'quantity' => ['required', 'integer', 'min:1', 'max:100000'], 'colors' => ['nullable', 'array'], 'colors.*' => ['string', 'max:80'], 'specifications' => ['nullable', 'string'], 'started_at' => ['nullable', 'date'], 'due_at' => ['nullable', 'date'], 'notes' => ['nullable', 'string'], 'status' => ['required', Rule::in(['planned', 'in_progress', 'paused', 'completed', 'cancelled'])]]);
    }
}
