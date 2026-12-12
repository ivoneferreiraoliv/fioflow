<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\PricingCalculation;
use App\Models\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PricingController extends Controller
{
    public function page(Request $request): Response
    {
        $user = $request->user();
        $projects = $user->projects()->whereNotIn('status', ['cancelled'])->get(['id', 'name', 'quantity', 'status', 'order_id']);
        $orders = $user->orders()->where('status', '!=', 'cancelled')->get(['id', 'title', 'due_at']);
        $materials = $user->materials()->get(['id', 'name', 'category', 'color', 'unit', 'purchased_quantity', 'paid_amount', 'presentation_name', 'quantity_per_package', 'price_per_package'])->map(fn ($material) => [
            'id' => $material->id,
            'name' => $material->name,
            'category' => $material->category,
            'color' => $material->color,
            'unit' => $material->unit,
            'purchased_quantity' => $material->purchased_quantity,
            'paid_amount' => $material->paid_amount,
            'presentation_name' => $material->presentation_name,
            'quantity_per_package' => $material->quantity_per_package,
            'price_per_package' => $material->price_per_package,
            'unit_price' => $this->unitRate($this->scaledInt($material->referencePrice(), 2), $this->scaledInt($material->referenceQuantity(), 3)),
        ]);
        $calculations = $user->pricingCalculations()->latest()->get()->map(fn ($calculation) => $this->present($calculation));
        $initialMode = in_array($request->query('mode'), ['independent', 'project', 'order'], true) ? $request->query('mode') : 'independent';
        $projectId = filter_var($request->query('project_id'), FILTER_VALIDATE_INT);
        $orderId = filter_var($request->query('order_id'), FILTER_VALIDATE_INT);
        $initialProjectId = $projectId && $initialMode === 'project' && $user->projects()->whereNotIn('status', ['cancelled'])->whereKey($projectId)->value('id') ? $projectId : null;
        $initialOrderId = $orderId && $initialMode === 'order' && $user->orders()->where('status', '!=', 'cancelled')->whereKey($orderId)->value('id') ? $orderId : null;

        return Inertia::render('Workspace/Pricing', compact('projects', 'orders', 'materials', 'calculations', 'initialMode', 'initialProjectId', 'initialOrderId'));
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['calculations' => $request->user()->pricingCalculations()->latest()->get()->map(fn ($calculation) => $this->present($calculation))]);
    }

    public function import(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'mode' => ['required', Rule::in(['project', 'order'])],
            'source_id' => ['required', 'integer'],
            'basis' => ['required', Rule::in(['planned', 'actual'])],
        ]);

        if ($data['mode'] === 'project') {
            $project = $user->projects()->whereNotIn('status', ['cancelled'])->findOrFail($data['source_id']);
            $source = $this->projectSource($project, $data['basis']);
            $source['project_id'] = $project->id;
            $source['order_id'] = null;
        } else {
            $order = $user->orders()->where('status', '!=', 'cancelled')->findOrFail($data['source_id']);
            $source = $this->orderSource($order, $data['basis']);
            $source['project_id'] = null;
            $source['order_id'] = $order->id;
        }

        $source['mode'] = $data['mode'];
        $source['basis'] = $data['basis'];

        return response()->json(['source' => $source]);
    }

    public function store(Request $request): JsonResponse
    {
        $calculation = $request->user()->pricingCalculations()->create($this->calculate($request));

        return response()->json(['calculation' => $this->present($calculation)], 201);
    }

    public function update(Request $request, PricingCalculation $calculation): JsonResponse
    {
        abort_unless($calculation->user_id === $request->user()->id, 404);
        $calculation->update($this->calculate($request, $calculation));

        return response()->json(['calculation' => $this->present($calculation->fresh())]);
    }

    private function projectSource(Project $project, string $basis, string $mode = 'project'): array
    {
        $project->loadMissing(['materialLinks.material', 'workSessions']);
        $items = [];
        $unknown = 0;
        foreach ($project->materialLinks as $link) {
            $quantity = $basis === 'planned' ? (string) $link->planned_quantity : $link->used_quantity;
            if ($quantity === null) {
                $unknown++;
            }
            $items[] = $this->sourceItem($link, $project, $basis, $quantity, $mode);
        }

        return [
            'source_name' => $project->name,
            'pieces_count' => $project->quantity,
            'items' => $items,
            'work_seconds' => (int) $project->workSessions->where('status', 'completed')->sum('duration_seconds'),
            'unknown_materials' => $unknown,
            'open_sessions' => $project->workSessions->whereIn('status', ['running', 'paused'])->count(),
            'cancelled_projects' => 0,
            'projects' => [['id' => $project->id, 'name' => $project->name, 'quantity' => $project->quantity]],
        ];
    }

    private function orderSource(Order $order, string $basis): array
    {
        $projects = $order->projects()->whereNotIn('status', ['cancelled'])->with(['materialLinks.material', 'workSessions'])->get();
        $items = [];
        $unknown = 0;
        $seconds = 0;
        foreach ($projects as $project) {
            $source = $this->projectSource($project, $basis, 'order');
            $items = [...$items, ...$source['items']];
            $unknown += $source['unknown_materials'];
            $seconds += $source['work_seconds'];
        }

        return [
            'source_name' => $order->title,
            'pieces_count' => (int) $projects->sum('quantity'),
            'items' => $items,
            'work_seconds' => $seconds,
            'unknown_materials' => $unknown,
            'open_sessions' => $projects->sum(fn (Project $project) => $project->workSessions->whereIn('status', ['running', 'paused'])->count()),
            'cancelled_projects' => $order->projects()->where('status', 'cancelled')->count(),
            'projects' => $projects->map(fn (Project $project) => [
                'id' => $project->id,
                'name' => $project->name,
                'quantity' => $project->quantity,
                'work_seconds' => (int) $project->workSessions->where('status', 'completed')->sum('duration_seconds'),
            ])->values(),
        ];
    }

    private function sourceItem($link, Project $project, string $basis, ?string $quantity, string $mode): array
    {
        return [
            'material_id' => $link->material_id,
            'project_id' => $project->id,
            'name' => $link->material->name,
            'color' => $link->material->color,
            'unit' => $link->material->unit,
            'quantity' => $quantity,
            'unit_price' => (string) $link->unit_cost_snapshot,
            'origin' => $mode.'-'.$basis,
            'is_estimate' => $basis === 'planned',
        ];
    }

    private function calculate(Request $request, ?PricingCalculation $saved = null): array
    {
        $userId = $request->user()->id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'mode' => ['required', Rule::in(['independent', 'project', 'order'])],
            'project_id' => ['nullable', 'required_if:mode,project', 'integer', Rule::exists('projects', 'id')->where('user_id', $userId)],
            'order_id' => ['nullable', 'required_if:mode,order', 'integer', Rule::exists('orders', 'id')->where('user_id', $userId)],
            'basis' => ['nullable', Rule::in(['planned', 'actual'])],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'items' => ['present', 'array', 'max:100'],
            'items.*.name' => ['required', 'string', 'max:255'],
            'items.*.material_id' => ['nullable', 'integer', Rule::exists('materials', 'id')->where('user_id', $userId)],
            'items.*.project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', $userId)],
            'items.*.color' => ['nullable', 'string', 'max:120'],
            'items.*.unit' => ['nullable', Rule::in(['g', 'm', 'unit', 'cost'])],
            'items.*.quantity' => ['present', 'nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:100000'],
            'items.*.unit_price' => ['required', 'numeric', 'decimal:0,6', 'min:0', 'max:9999999999.999999'],
            'items.*.origin' => ['required', Rule::in(['manual', 'catalog', 'project-planned', 'project-actual', 'order-planned', 'order-actual', 'legacy'])],
            'items.*.is_estimate' => ['required', 'boolean'],
            'work_seconds' => ['required', 'integer', 'min:0', 'max:315360000'],
            'hourly_rate' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
            'extra_costs' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
            'method' => ['required', Rule::in(['markup', 'margin'])],
            'percentage' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999.99'],
            'final_price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'],
        ]);

        if ($data['mode'] !== 'project' && ! empty($data['project_id'])) {
            throw ValidationException::withMessages(['project_id' => 'Uma simulação independente ou de encomenda não deve manter um projeto selecionado.']);
        }
        if ($data['mode'] !== 'order' && ! empty($data['order_id'])) {
            throw ValidationException::withMessages(['order_id' => 'Uma simulação independente ou de projeto não deve manter uma encomenda selecionada.']);
        }
        if ($data['mode'] !== 'independent' && empty($data['basis'])) {
            throw ValidationException::withMessages(['basis' => 'Escolha se deseja usar consumo planejado ou real informado.']);
        }
        $sameSource = $saved && $saved->mode === $data['mode']
            && (int) $saved->project_id === (int) ($data['project_id'] ?? 0)
            && (int) $saved->order_id === (int) ($data['order_id'] ?? 0);
        $this->validateItemOwnership($data, $userId, $sameSource ? $saved : null);
        $items = [];
        $materialCents = 0;
        foreach ($data['items'] as $item) {
            $amountCents = null;
            if ($item['quantity'] !== null) {
                $amount = DB::selectOne('select round(?::numeric * ?::numeric, 2) as amount', [(string) $item['unit_price'], (string) $item['quantity']])->amount;
                $amountCents = $this->scaledInt((string) $amount, 2);
                $materialCents += $amountCents;
                abort_if($materialCents > 999_999_999_999, 422, 'O custo dos materiais excede o limite suportado.');
            }
            $items[] = [
                'material_id' => $item['material_id'] ?? null,
                'project_id' => $item['project_id'] ?? null,
                'name' => $item['name'],
                'color' => $item['color'] ?? null,
                'unit' => $item['unit'] ?? null,
                'quantity' => $item['quantity'],
                'unit_price' => $item['unit_price'],
                'amount' => $amountCents === null ? null : $this->money($amountCents),
                'origin' => $item['origin'],
                'is_estimate' => (bool) $item['is_estimate'],
            ];
        }

        $rate = $this->scaledInt((string) $data['hourly_rate'], 2);
        $extra = $this->scaledInt((string) $data['extra_costs'], 2);
        $labor = intdiv($rate * (int) $data['work_seconds'] + 1800, 3600);
        $total = $materialCents + $labor + $extra;
        abort_if($total > 999_999_999_999, 422, 'O custo total excede o limite suportado.');
        $basis = $this->scaledInt((string) $data['percentage'], 2);
        if ($data['method'] === 'margin' && $basis >= 10_000) {
            throw ValidationException::withMessages(['percentage' => 'A margem sobre a venda deve ser inferior a 100%.']);
        }
        $suggested = $data['method'] === 'markup' ? intdiv($total * (10_000 + $basis) + 5_000, 10_000) : intdiv($total * 10_000 + intdiv(10_000 - $basis, 2), 10_000 - $basis);
        abort_if($suggested > 999_999_999_999, 422, 'O preço sugerido excede o limite suportado.');
        $final = isset($data['final_price']) && $data['final_price'] !== '' ? $this->scaledInt((string) $data['final_price'], 2) : $suggested;

        $quantity = (int) $data['quantity'];
        $metadata = ['excluded_cancelled_projects' => 0, 'unknown_materials' => 0, 'open_sessions' => 0, 'basis' => $data['basis'] ?? null];
        if ($sameSource && $data['mode'] !== 'independent') {
            $quantity = $saved->quantity;
            $metadata = $saved->metadata ?: $metadata;
        } elseif ($data['mode'] === 'project') {
            $project = $request->user()->projects()->whereNotIn('status', ['cancelled'])->findOrFail($data['project_id']);
            $quantity = $project->quantity;
            $source = $this->projectSource($project, (string) $data['basis']);
            $metadata['open_sessions'] = $source['open_sessions'];
        } elseif ($data['mode'] === 'order') {
            $order = $request->user()->orders()->where('status', '!=', 'cancelled')->findOrFail($data['order_id']);
            $source = $this->orderSource($order, (string) $data['basis']);
            $quantity = $source['pieces_count'];
            $metadata['open_sessions'] = $source['open_sessions'];
            $metadata['excluded_cancelled_projects'] = $source['cancelled_projects'];
            if ($quantity === 0) {
                throw ValidationException::withMessages(['order_id' => 'Esta encomenda não tem projetos ativos para precificar.']);
            }
        }

        $metadata['unknown_materials'] = count(array_filter($items, fn (array $item) => $item['quantity'] === null));

        return [
            'name' => $data['name'],
            'mode' => $data['mode'],
            'project_id' => $data['mode'] === 'project' ? $data['project_id'] : null,
            'order_id' => $data['mode'] === 'order' ? $data['order_id'] : null,
            'quantity' => max(1, $quantity),
            'items' => $items,
            'metadata' => $metadata,
            'materials_cost' => $this->money($materialCents),
            'work_seconds' => (int) $data['work_seconds'],
            'hourly_rate' => $this->money($rate),
            'extra_costs' => $this->money($extra),
            'method' => $data['method'],
            'percentage' => $this->money($basis),
            'total_cost' => $this->money($total),
            'suggested_price' => $this->money($suggested),
            'final_price' => $this->money($final),
        ];
    }

    private function validateItemOwnership(array $data, int $userId, ?PricingCalculation $saved): void
    {
        $snapshotProjects = collect($saved?->items ?? [])->pluck('project_id')->filter()->map(fn ($id) => (int) $id);
        $seen = [];
        foreach ($data['items'] as $index => $item) {
            if ($item['quantity'] === null && (
                ! in_array($data['mode'], ['project', 'order'], true)
                || ($data['basis'] ?? null) !== 'actual'
                || $item['origin'] !== $data['mode'].'-actual'
                || ! isset($item['project_id'], $item['material_id'])
            )) {
                throw ValidationException::withMessages(["items.$index.quantity" => 'Informe a quantidade deste material.']);
            }
            if (isset($item['project_id'])) {
                if ($data['mode'] === 'project' && (int) $item['project_id'] !== (int) $data['project_id']) {
                    throw ValidationException::withMessages(["items.$index.project_id" => 'Os materiais desta simulação precisam pertencer ao projeto selecionado.']);
                }
                if ($data['mode'] === 'order' && ! $snapshotProjects->containsStrict((int) $item['project_id']) && ! Project::query()->where('id', $item['project_id'])->where('user_id', $userId)->where('order_id', $data['order_id'])->exists()) {
                    throw ValidationException::withMessages(["items.$index.project_id" => 'Este projeto não faz parte da encomenda selecionada.']);
                }
                if ($data['mode'] === 'independent') {
                    throw ValidationException::withMessages(["items.$index.project_id" => 'Uma simulação independente não deve importar projeto.']);
                }
            }
            if (isset($item['material_id'])) {
                $key = ($item['project_id'] ?? 'manual').':'.$item['material_id'];
                if (isset($seen[$key])) {
                    throw ValidationException::withMessages(["items.$index.material_id" => 'Este material já aparece nesta composição. Edite a linha existente para evitar dupla contagem.']);
                }
                $seen[$key] = true;
            }
        }
    }

    private function unitRate(int $cents, int $quantityMilli): string
    {
        if ($quantityMilli <= 0) {
            return '0.000000';
        }
        $rateMicros = intdiv($cents * 10_000_000 + intdiv($quantityMilli, 2), $quantityMilli);

        return intdiv($rateMicros, 1_000_000).'.'.str_pad((string) ($rateMicros % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    private function scaledInt(string $value, int $scale): int
    {
        preg_match('/^(\d+)(?:\.(\d+))?$/', $value, $parts);
        $fraction = substr(str_pad($parts[2] ?? '', $scale, '0'), 0, $scale);

        return ((int) $parts[1]) * (10 ** $scale) + (int) $fraction;
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function present(PricingCalculation $calculation): array
    {
        $attributes = $calculation->toArray();
        $attributes['percentage'] = $this->money($this->scaledInt((string) $calculation->percentage, 2));
        $cost = $this->scaledInt((string) $calculation->total_cost, 2);
        $price = $this->scaledInt((string) $calculation->final_price, 2);
        $materials = $this->scaledInt((string) $calculation->materials_cost, 2);
        $extras = $this->scaledInt((string) $calculation->extra_costs, 2);
        $profit = $price - $cost;
        $attributes['labor_cost'] = $this->money($cost - $materials - $extras);
        $attributes['estimated_profit'] = ($profit < 0 ? '-' : '').$this->money(abs($profit));
        $margin = $price === 0 ? 0 : $this->roundDivide($profit * 10_000, $price);
        $attributes['effective_margin'] = ($margin < 0 ? '-' : '').$this->formatScaled(abs($margin), 2);

        return $attributes;
    }

    private function roundDivide(int $numerator, int $denominator): int
    {
        $sign = $numerator < 0 ? -1 : 1;

        return $sign * intdiv(abs($numerator) + intdiv($denominator, 2), $denominator);
    }

    private function formatScaled(int $value, int $scale): string
    {
        $unit = 10 ** $scale;

        return intdiv($value, $unit).'.'.str_pad((string) ($value % $unit), $scale, '0', STR_PAD_LEFT);
    }
}
