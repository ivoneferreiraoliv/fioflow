<?php

namespace App\Http\Controllers;

use App\Models\WorkSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WorkSessionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        return response()->json(['sessions' => $request->user()->workSessions()->with('project:id,name')->latest()->limit(100)->get(), 'active' => $request->user()->workSessions()->whereIn('status', ['running', 'paused'])->with('project:id,name')->first()]);
    }

    public function start(Request $request): JsonResponse
    {
        $d = $request->validate(['project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', $request->user()->id)]]);
        $session = DB::transaction(function () use ($request, $d) {
            $request->user()->newQuery()->whereKey($request->user()->id)->lockForUpdate()->first();
            if ($request->user()->workSessions()->whereIn('status', ['running', 'paused'])->exists()) {
                abort(409, 'Finalize ou retome a sessão existente antes de iniciar outra.');
            }$now = now();

            return $request->user()->workSessions()->create(['project_id' => $d['project_id'] ?? null, 'status' => 'running', 'started_at' => $now, 'running_since' => $now, 'duration_seconds' => 0]);
        });

        return response()->json(['session' => $session], 201);
    }

    public function manual(Request $request): JsonResponse
    {
        $d = $request->validate(['project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', $request->user()->id)], 'started_at' => ['required', 'date', 'before_or_equal:now'], 'duration_seconds' => ['required', 'integer', 'min:1', 'max:315360000'], 'notes' => ['nullable', 'string']]);
        $s = $request->user()->workSessions()->create($d + ['status' => 'completed']);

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
        $seconds = $request->validate(['duration_seconds' => ['required', 'integer', 'min:0', 'max:315360000']])['duration_seconds'];
        $updated = DB::transaction(function () use ($request, $session, $seconds) {
            $request->user()->newQuery()->whereKey($request->user()->id)->lockForUpdate()->first();
            $s = WorkSession::whereKey($session->id)->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            abort_if(in_array($s->status, ['running', 'paused']), 409, 'Finalize a sessão antes de corrigir sua duração.');
            $s->update(['duration_seconds' => $seconds]);

            return $s;
        });

        return response()->json(['session' => $updated]);
    }
}
