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
        $data = $this->validated($request, $material);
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
        $data = $request->validate(['material_id' => ['required', 'integer', Rule::exists('materials', 'id')->where('user_id', $request->user()->id)], 'planned_quantity' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:100000'], 'used_quantity' => ['sometimes', 'nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:100000'], 'available' => ['required', 'boolean'], 'notes' => ['nullable', 'string']]);
        $link = DB::transaction(function () use ($request, $project, $data) {
            Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $material = Material::query()->whereKey($data['material_id'])->where('user_id', $request->user()->id)->lockForUpdate()->firstOrFail();
            $existing = ProjectMaterial::query()->where('project_id', $project->id)->where('material_id', $material->id)->lockForUpdate()->first();
            $cents = $this->toCents((string) $material->referencePrice());
            $purchase = $this->toMilli((string) $material->referenceQuantity());
            abort_if($purchase <= 0, 422, 'A quantidade comprada deve ser maior que zero.');
            $unitSnapshot = $existing?->unit_cost_snapshot ?? $this->unitRate($cents, $purchase);
            $plannedQuantity = $this->plannedQuantity($request, $material, (string) $data['planned_quantity']);
            $planned = $this->toMilli($plannedQuantity);
            $plannedDecimal = intdiv($planned, 1000).'.'.str_pad((string) ($planned % 1000), 3, '0', STR_PAD_LEFT);
            $plannedAmount = DB::selectOne('select round(?::numeric * ?::numeric, 2) as amount', [$unitSnapshot, $plannedDecimal])->amount;
            $plannedCents = $this->toCents((string) $plannedAmount);
            abort_if($plannedCents > 999_999_999_999, 422, 'O custo planejado excede o limite de armazenamento.');
            $usedQuantity = $data['used_quantity'] ?? null;
            $costCents = null;
            if ($usedQuantity !== null) {
                $used = $this->toMilli((string) $usedQuantity);
                $usedDecimal = intdiv($used, 1000).'.'.str_pad((string) ($used % 1000), 3, '0', STR_PAD_LEFT);
                $amount = DB::selectOne('select round(?::numeric * ?::numeric, 2) as amount', [$unitSnapshot, $usedDecimal])->amount;
                $costCents = $this->toCents((string) $amount);
                abort_if($costCents > 999_999_999_999, 422, 'O custo real excede o limite de armazenamento.');
            }
            $link = $existing ?? new ProjectMaterial(['project_id' => $project->id, 'material_id' => $material->id, 'unit_cost_snapshot' => $unitSnapshot]);
            $link->fill(['planned_quantity' => $plannedQuantity, 'used_quantity' => $usedQuantity, 'available' => $data['available'], 'planned_cost_snapshot' => $this->money($plannedCents), 'cost_snapshot' => $costCents === null ? null : $this->money($costCents), 'notes' => $data['notes'] ?? null])->save();

            return $link->load('material');
        });

        return response()->json(['material' => $link, 'blocked' => ! $link->available], 201);
    }

    private function plannedQuantity(Request $request, Material $material, string $quantity): string
    {
        if (! $request->boolean('by_package')) {
            return $quantity;
        }
        if (! $material->quantity_per_package) {
            throw ValidationException::withMessages(['material_id' => 'Selecione um material com conteúdo por embalagem cadastrado.']);
        }

        $baseQuantity = DB::selectOne('select round(?::numeric * ?::numeric, 3) as amount', [$quantity, $material->quantity_per_package])->amount;
        $milli = $this->toMilli((string) $baseQuantity);
        if ($milli < 1 || $milli > 100_000_000) {
            throw ValidationException::withMessages(['planned_quantity' => 'A quantidade convertida precisa ficar entre 0,001 e 100.000 na unidade do material.']);
        }

        return (string) $baseQuantity;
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
            abort_if($locked->used_quantity !== null, 409, 'Uma associação com consumo informado não pode ser removida para preservar o histórico.');
            $locked->delete();
        });

        return response()->json(['ok' => true]);
    }

    private function validated(Request $request, ?Material $existing = null): array
    {
        $data = $request->validate([
            'reference' => ['sometimes', 'boolean'],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:120'],
            'color' => ['nullable', 'string', 'max:120'],
            'unit' => ['required', Rule::in(['g', 'm', 'unit'])],
            'purchased_quantity' => [Rule::requiredIf(! $request->boolean('reference')), 'nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:100000'],
            'paid_amount' => [Rule::requiredIf(! $request->boolean('reference')), 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
            'presentation_name' => ['nullable', 'string', 'max:60'],
            'package_count' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'quantity_per_package' => ['nullable', 'numeric', 'decimal:0,3', 'gt:0', 'max:100000'],
            'price_per_package' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
            'notes' => ['nullable', 'string'],
        ]);
        $reference = $request->boolean('reference');
        unset($data['reference']);
        if ($reference) {
            $request->validate([
                'presentation_name' => ['required'],
                'quantity_per_package' => ['required'],
                'price_per_package' => ['required'],
            ]);
            $data['package_count'] = $existing?->package_count;
            $data['purchased_quantity'] = $existing?->purchased_quantity ?? $data['quantity_per_package'];
            $data['paid_amount'] = $existing?->paid_amount ?? $data['price_per_package'];

            return $data;
        }
        $packageFields = ['presentation_name', 'package_count', 'quantity_per_package', 'price_per_package'];
        $present = collect($packageFields)->filter(fn ($field) => ($data[$field] ?? null) !== null && $data[$field] !== '')->count();
        if ($present !== 0 && $present !== count($packageFields)) {
            throw ValidationException::withMessages(['presentation_name' => 'Informe o tipo de embalagem, quantas comprou, o conteúdo de cada uma e o preço por embalagem.']);
        }
        if ($present === count($packageFields)) {
            $count = (int) $data['package_count'];
            $quantityPerPackage = $this->toMilli((string) $data['quantity_per_package']);
            $pricePerPackage = $this->toCents((string) $data['price_per_package']);
            $purchased = $count * $quantityPerPackage;
            $paid = $count * $pricePerPackage;
            abort_if($purchased > 100_000_000_000, 422, 'A quantidade total excede o limite suportado.');
            abort_if($paid > 9_999_999_999, 422, 'O valor total excede o limite suportado.');
            $data['purchased_quantity'] = intdiv($purchased, 1000).'.'.str_pad((string) ($purchased % 1000), 3, '0', STR_PAD_LEFT);
            $data['paid_amount'] = $this->money($paid);
        } else {
            foreach ($packageFields as $field) {
                $data[$field] = null;
            }
        }

        return $data;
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
