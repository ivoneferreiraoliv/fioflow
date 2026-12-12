<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectStep;
use App\Models\WorkSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkSessionController extends Controller
{
    private function lockStep(?int $stepId, ?int $projectId): void
    {
        if ($projectId !== null && ! Project::whereKey($projectId)->lock('for key share')->first()) {
            throw ValidationException::withMessages(['project_id' => 'Escolha um projeto disponível.']);
        }
        if ($stepId === null) {
            return;
        }

        $step = ProjectStep::whereKey($stepId)->where('project_id', $projectId)->lockForUpdate()->first();
        if (! $step) {
            throw ValidationException::withMessages(['project_step_id' => 'Escolha uma etapa disponível neste projeto.']);
        }
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['sessions' => $request->user()->workSessions()->with(['project:id,name', 'step:id,name'])->latest()->limit(100)->get(), 'active' => $request->user()->workSessions()->whereIn('status', ['running', 'paused'])->with(['project:id,name', 'step:id,name'])->first()]);
    }

    public function start(Request $request): JsonResponse
    {
        $d = $request->validate(['project_step_id' => $this->stepRules($request->input('project_id')), 'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', $request->user()->id)]]);
        $session = DB::transaction(function () use ($request, $d) {
            $request->user()->newQuery()->whereKey($request->user()->id)->lockForUpdate()->first();
            if ($request->user()->workSessions()->whereIn('status', ['running', 'paused'])->exists()) {
                abort(409, 'Finalize ou retome a sessão existente antes de iniciar outra.');
            }$now = now();

            $this->lockStep($d['project_step_id'] ?? null, $d['project_id'] ?? null);

            return $request->user()->workSessions()->create(['project_id' => $d['project_id'] ?? null, 'project_step_id' => $d['project_step_id'] ?? null, 'status' => 'running', 'started_at' => $now, 'running_since' => $now, 'duration_seconds' => 0]);
        });

        return response()->json(['session' => $session], 201);
    }

    public function manual(Request $request): JsonResponse
    {
        $d = $request->validate(['project_step_id' => $this->stepRules($request->input('project_id')), 'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', $request->user()->id)], 'started_at' => ['required', 'date', 'before_or_equal:now'], 'duration_seconds' => ['required', 'integer', 'min:1', 'max:315360000'], 'notes' => ['nullable', 'string']]);
        $s = DB::transaction(function () use ($request, $d) {
            $this->lockStep($d['project_step_id'] ?? null, $d['project_id'] ?? null);

            return $request->user()->workSessions()->create($d + ['status' => 'completed']);
        });

        return response()->json(['session' => $s], 201);
    }

    public function transition(Request $request, WorkSession $session): JsonResponse
    {
        abort_unless($session->user_id === $request->user()->id, 404);
        $action = $request->validate(['action' => ['required', Rule::in(['pause', 'resume', 'finish'])]])['action'];
        $s = DB::transaction(function () use ($request, $session, $action) {
            $request->user()->newQuery()->whereKey($request->user()->id)->lockForUpdate()->first();
            $s = WorkSession::whereKey($session->id)->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            if ($action === 'pause') {
                abort_unless($s->status === 'running', 409);
                $s->duration_seconds += (int) max(0, now()->getTimestamp() - $s->running_since->getTimestamp());
                $s->status = 'paused';
                $s->paused_at = now();
                $s->running_since = null;
            } elseif ($action === 'resume') {
                abort_unless($s->status === 'paused', 409);
                $s->status = 'running';
                $s->running_since = now();
                $s->paused_at = null;
            } else {
                abort_unless(in_array($s->status, ['running', 'paused']), 409);
                if ($s->status === 'running') {
                    $s->duration_seconds += (int) max(0, now()->getTimestamp() - $s->running_since->getTimestamp());
                }$s->status = 'completed';
                $s->running_since = null;
                $s->paused_at = null;
            }$s->save();

            return $s;
        });

        return response()->json(['session' => $s]);
    }

    public function correct(Request $request, WorkSession $session): JsonResponse
    {
        abort_unless($session->user_id === $request->user()->id, 404);
        $data = $request->validate(['duration_seconds' => ['required', 'integer', 'min:0', 'max:315360000'], 'project_step_id' => $this->stepRules($session->project_id)]);
        $updated = DB::transaction(function () use ($request, $session, $data) {
            $request->user()->newQuery()->whereKey($request->user()->id)->lockForUpdate()->first();
            $s = WorkSession::whereKey($session->id)->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            abort_if(in_array($s->status, ['running', 'paused']), 409, 'Finalize a sessão antes de corrigir sua duração.');
            $this->lockStep($data['project_step_id'] ?? null, $s->project_id);
            $s->update($data);

            return $s;
        });

        return response()->json(['session' => $updated]);
    }

    private function stepRules(mixed $projectId): array
    {
        return ['nullable', 'integer', Rule::exists('project_steps', 'id')->where('project_id', filter_var($projectId, FILTER_VALIDATE_INT) ?: 0)];
    }
}
