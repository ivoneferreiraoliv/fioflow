<?php

namespace App\Http\Controllers;

use App\Models\Counter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CounterController extends Controller
{
    private function owned(Request $request, Counter $counter): void
    {
        abort_unless($counter->countingProject()->where('user_id', $request->user()->id)->exists(), 404);
    }

    public function store(Request $request, int $group): JsonResponse
    {
        $owned = $request->user()->countingProjects()->findOrFail($group);
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'value' => ['sometimes', 'integer', 'min:0']]);

        return response()->json(['counter' => $owned->counters()->create($d + ['value' => 0])], 201);
    }

    public function update(Request $request, Counter $counter): JsonResponse
    {
        $this->owned($request, $counter);
        $d = $request->validate(['name' => ['sometimes', 'required', 'string', 'max:120'], 'value' => ['sometimes', 'required', 'integer', 'min:0', 'max:9000000000000000']]);
        $updated = DB::transaction(function () use ($counter, $d) {
            $c = Counter::whereKey($counter->id)->lockForUpdate()->firstOrFail();
            if (array_key_exists('value', $d)) {
                $this->record($c, (int) $d['value']);
            }$c->fill($d)->save();

            return $c;
        });

        return response()->json(['counter' => $updated]);
    }

    public function adjust(Request $request, Counter $counter): JsonResponse
    {
        $this->owned($request, $counter);
        $delta = $request->validate(['delta' => ['required', 'integer', 'in:-1,1']])['delta'];
        $updated = DB::transaction(function () use ($counter, $delta) {
            $c = Counter::whereKey($counter->id)->lockForUpdate()->firstOrFail();
            $value = $c->value + $delta;
            abort_if($value < 0, 422, 'O contador não pode ficar negativo.');
            $this->record($c, $value);
            $c->value = $value;
            $c->save();

            return $c;
        });

        return response()->json(['counter' => $updated]);
    }

    public function reset(Request $request, Counter $counter): JsonResponse
    {
        $this->owned($request, $counter);
        $updated = DB::transaction(function () use ($counter) {
            $c = Counter::whereKey($counter->id)->lockForUpdate()->firstOrFail();
            $this->record($c, 0);
            $c->value = 0;
            $c->save();

            return $c;
        });

        return response()->json(['counter' => $updated]);
    }

    public function undo(Request $request, Counter $counter): JsonResponse
    {
        $this->owned($request, $counter);
        $updated = DB::transaction(function () use ($counter) {
            $c = Counter::whereKey($counter->id)->lockForUpdate()->firstOrFail();
            $change = DB::table('counter_changes')->where('counter_id', $c->id)->orderByDesc('id')->lockForUpdate()->first();
            abort_if(! $change, 409, 'Não há alteração para desfazer.');
            $c->value = $change->previous_value;
            $c->save();
            DB::table('counter_changes')->where('id', $change->id)->delete();

            return $c;
        });

        return response()->json(['counter' => $updated]);
    }

    public function destroy(Request $request, Counter $counter): JsonResponse
    {
        $this->owned($request, $counter);
        $counter->delete();

        return response()->json(['ok' => true]);
    }

    private function record(Counter $counter, int $next): void
    {
        DB::table('counter_changes')->insert(['counter_id' => $counter->id, 'previous_value' => $counter->value, 'new_value' => $next, 'created_at' => now()]);
    }
}
