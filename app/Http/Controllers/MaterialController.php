<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Models\Project;
use App\Models\ProjectMaterial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class MaterialController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Workspace/Materials', ['materials' => $request->user()->materials()->with('projectLinks.project:id,name')->latest()->get(), 'projects' => $request->user()->projects()->whereNotIn('status', ['cancelled'])->get(['id', 'name'])]);
    }

    public function store(Request $request): JsonResponse
    {
        $material = $request->user()->materials()->create($this->validated($request));

        return response()->json(['material' => $material], 201);
    }

    public function update(Request $request, Material $material): JsonResponse
    {
        abort_unless($material->user_id === $request->user()->id, 404);
        $data = $this->validated($request);
        $material = DB::transaction(function () use ($request, $material, $data) {
            $locked = Material::query()->whereKey($material->id)->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            if ($locked->unit !== $data['unit'] && $locked->projectLinks()->exists()) {
                throw ValidationException::withMessages(['unit' => 'A unidade não pode mudar enquanto o material estiver associado a projetos.']);
            }
            $locked->update($data);

            return $locked;
        });

        return response()->json(['material' => $material]);
    }

    public function destroy(Request $request, Material $material): JsonResponse
    {
        abort_unless($material->user_id === $request->user()->id, 404);
        DB::transaction(function () use ($request, $material) {
            $locked = Material::query()->whereKey($material->id)->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->projectLinks()->exists(), 409, 'Remova as associações sem consumo antes de excluir este material.');
            $locked->delete();
        });

        return response()->json(['ok' => true]);
    }

    public function attach(Request $request, Project $project): JsonResponse
    {
        abort_unless($project->user_id === $request->user()->id, 404);
        $data = $request->validate(['material_id' => ['required', 'integer', Rule::exists('materials', 'id')->where('user_id', $request->user()->id)], 'planned_quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:100000'], 'used_quantity' => ['sometimes', 'numeric', 'decimal:0,3', 'min:0', 'max:100000'], 'available' => ['required', 'boolean'], 'notes' => ['nullable', 'string']]);
        $link = DB::transaction(function () use ($request, $project, $data) {
            Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $material = Material::query()->whereKey($data['material_id'])->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            $existing = ProjectMaterial::query()->where('project_id', $project->id)->where('material_id', $material->id)->lockForUpdate()->first();
            $cents = $this->toCents((string) $material->paid_amount);
            $purchase = $this->toMilli((string) $material->purchased_quantity);
            abort_if($purchase <= 0, 422, 'A quantidade comprada deve ser maior que zero.');
            $unitSnapshot = $existing?->unit_cost_snapshot ?? $this->unitRate($cents, $purchase);
            $used = $this->toMilli((string) ($data['used_quantity'] ?? 0));
            abort_if($used > $purchase, 422, 'A quantidade utilizada não pode superar a quantidade comprada.');
            $usedQuantity = intdiv($used, 1000).'.'.str_pad((string) ($used % 1000), 3, '0', STR_PAD_LEFT);
            $amount = DB::selectOne('select round(?::numeric * ?::numeric, 2) as amount', [$unitSnapshot, $usedQuantity])->amount;
            $costCents = $this->toCents((string) $amount);
            abort_if($costCents > 999_999_999_999, 422, 'O custo calculado excede o limite de armazenamento.');
            $link = $existing ?? new ProjectMaterial(['project_id' => $project->id, 'material_id' => $material->id, 'unit_cost_snapshot' => $unitSnapshot]);
            $link->fill(['planned_quantity' => $data['planned_quantity'], 'used_quantity' => $data['used_quantity'] ?? 0, 'available' => $data['available'], 'cost_snapshot' => $this->money($costCents), 'notes' => $data['notes'] ?? null])->save();

            return $link->load('material');
        });

        return response()->json(['material' => $link, 'blocked' => ! $link->available], 201);
    }

    public function detach(Request $request, Project $project, ProjectMaterial $link): JsonResponse
    {
        abort_unless($project->user_id === $request->user()->id, 404);
        abort_unless($link->project_id === $project->id, 404);
        DB::transaction(function () use ($request, $project, $link) {
            Project::query()->whereKey($project->id)->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            $material = Material::query()->whereKey($link->material_id)->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            $locked = ProjectMaterial::query()->whereKey($link->id)->where('project_id', $project->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->material_id === $material->id, 404);
            abort_if($this->toMilli((string) $locked->used_quantity) > 0, 409, 'Um material já utilizado não pode ser desvinculado para preservar o histórico de custo.');
            $locked->delete();
        });

        return response()->json(['ok' => true]);
    }

    private function validated(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:255'], 'category' => ['nullable', 'string', 'max:120'], 'color' => ['nullable', 'string', 'max:120'], 'unit' => ['required', Rule::in(['g', 'm', 'unit'])], 'purchased_quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:100000'], 'paid_amount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'], 'notes' => ['nullable', 'string']]);
    }

    private function toCents(string $value): int
    {
        abort_unless(preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $value, $m), 422, 'Use valores monetários com até duas casas decimais.');

        return ((int) $m[1]) * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    private function toMilli(string $value): int
    {
        abort_unless(preg_match('/^(\d+)(?:\.(\d{1,3}))?$/', $value, $m), 422, 'Use quantidades com até três casas decimais.');

        return ((int) $m[1]) * 1000 + (int) str_pad($m[2] ?? '', 3, '0');
    }

    private function unitRate(int $cents, int $quantityMilli): string
    {
        $rateMicros = intdiv($cents * 10_000_000 + intdiv($quantityMilli, 2), $quantityMilli);
        abort_if($rateMicros > 99_999_999_999_999_999, 422, 'O custo unitário excede o limite suportado.');

        return intdiv($rateMicros, 1_000_000).'.'.str_pad((string) ($rateMicros % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
