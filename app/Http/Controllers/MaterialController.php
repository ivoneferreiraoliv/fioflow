<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Models\Project;
use App\Models\ProjectMaterial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
        $material->update($this->validated($request));

        return response()->json(['material' => $material]);
    }

    public function destroy(Request $request, Material $material): JsonResponse
    {
        abort_unless($material->user_id === $request->user()->id, 404);
        abort_if($material->projectLinks()->exists(), 409, 'Remova as associações a projetos antes de excluir este material.');
        $material->delete();

        return response()->json(['ok' => true]);
    }

    public function attach(Request $request, Project $project): JsonResponse
    {
        abort_unless($project->user_id === $request->user()->id, 404);
        $data = $request->validate(['material_id' => ['required', 'integer', Rule::exists('materials', 'id')->where('user_id', $request->user()->id)], 'planned_quantity' => ['required', 'numeric', 'gt:0', 'max:100000'], 'used_quantity' => ['sometimes', 'numeric', 'min:0', 'max:100000'], 'available' => ['required', 'boolean'], 'notes' => ['nullable', 'string']]);
        $material = $request->user()->materials()->findOrFail($data['material_id']);
        $cents = $this->toCents((string) $material->paid_amount);
        $purchase = $this->toMilli((string) $material->purchased_quantity);
        abort_if($purchase <= 0, 422, 'A quantidade comprada deve ser maior que zero.');
        $unit = $cents * 10 / $purchase;
        $used = $this->toMilli((string) ($data['used_quantity'] ?? 0));
        $costCents = intdiv($cents * $used + intdiv($purchase, 2), $purchase);
        $link = ProjectMaterial::updateOrCreate(['project_id' => $project->id, 'material_id' => $material->id], ['planned_quantity' => $data['planned_quantity'], 'used_quantity' => $data['used_quantity'] ?? 0, 'available' => $data['available'], 'unit_cost_snapshot' => number_format($unit, 6, '.', ''), 'cost_snapshot' => $this->money($costCents), 'notes' => $data['notes'] ?? null]);

        return response()->json(['material' => $link->load('material'), 'blocked' => ! $link->available], 201);
    }

    public function detach(Request $request, Project $project, ProjectMaterial $link): JsonResponse
    {
        abort_unless($project->user_id === $request->user()->id, 404);
        abort_unless($link->project_id === $project->id, 404);
        $link->delete();

        return response()->json(['ok' => true]);
    }

    private function validated(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:255'], 'category' => ['nullable', 'string', 'max:120'], 'color' => ['nullable', 'string', 'max:120'], 'unit' => ['required', Rule::in(['g', 'm', 'unit'])], 'purchased_quantity' => ['required', 'numeric', 'gt:0', 'max:100000'], 'paid_amount' => ['required', 'numeric', 'min:0', 'max:99999999'], 'notes' => ['nullable', 'string']]);
    }

    private function toCents(string $value): int
    {
        abort_unless(preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $value, $m), 422, 'Use valores monetários com até duas casas decimais.');

        return ((int) $m[1]) * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    private function toMilli(string $value): int
    {
        return (int) round((float) $value * 1000);
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
