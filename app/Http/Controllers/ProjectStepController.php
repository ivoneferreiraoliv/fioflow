<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectStep;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectStepController extends Controller
{
    private function owned(Request $request, Project $project): void
    {
        abort_unless($project->user_id === $request->user()->id, 404);
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        $this->owned($request, $project);
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $project->steps()->create($data + ['position' => (int) $project->steps()->max('position') + 1]);

        return back()->with('success', 'Etapa adicionada.');
    }

    public function update(Request $request, Project $project, ProjectStep $step): RedirectResponse
    {
        $this->owned($request, $project);
        abort_unless($step->project_id === $project->id, 404);
        $data = $request->validate(['name' => ['sometimes', 'required', 'string', 'max:120'], 'completed' => ['sometimes', 'required', 'integer', 'min:0', 'max:'.$project->quantity], 'position' => ['sometimes', 'required', 'integer', 'min:0']]);
        $step->update($data);

        return back()->with('success', 'Etapa atualizada.');
    }

    public function adjust(Request $request, Project $project, ProjectStep $step): RedirectResponse
    {
        $this->owned($request, $project);
        abort_unless($step->project_id === $project->id, 404);
        $data = $request->validate(['delta' => ['required', 'integer', 'in:-1,1']]);
        DB::transaction(function () use ($step, $project, $data) {
            $locked = ProjectStep::query()->whereKey($step->id)->lockForUpdate()->firstOrFail();
            $next = $locked->completed + $data['delta'];
            abort_if($next < 0 || $next > $project->quantity, 422, 'Etapa fora dos limites do projeto.');
            $locked->update(['completed' => $next]);
        });

        return back();
    }

    public function reorder(Request $request, Project $project): RedirectResponse
    {
        $this->owned($request, $project);
        $ids = $request->validate(['step_ids' => ['required', 'array'], 'step_ids.*' => ['required', 'integer', 'distinct']])['step_ids'];
        DB::transaction(function () use ($project, $ids) {
            Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $steps = $project->steps()->lockForUpdate()->get();
            $expected = $steps->pluck('id')->sort()->values()->all();
            $provided = collect($ids)->sort()->values()->all();
            if ($expected !== $provided) {
                throw ValidationException::withMessages(['step_ids' => 'A lista de etapas mudou. Atualize a página e tente novamente.']);
            }foreach ($ids as $position => $id) {
                $steps->firstWhere('id', $id)->update(['position' => $position]);
            }
        });

        return back()->with('success', 'Ordem das etapas atualizada.');
    }

    public function destroy(Request $request, Project $project, ProjectStep $step): RedirectResponse
    {
        $this->owned($request, $project);
        abort_unless($step->project_id === $project->id, 404);
        $step->delete();

        return back()->with('success','Etapa removida.');
    }
}
