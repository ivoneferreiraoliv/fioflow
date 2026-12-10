<?php

namespace App\Http\Controllers;

use App\Models\PricingCalculation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PricingController extends Controller
{
    public function page(Request $request): Response
    {
        $projects = $request->user()->projects()->with(['materialLinks', 'workSessions'])->get()->map(function ($p) {
            $seconds = (int) $p->workSessions->sum('duration_seconds');
            foreach ($p->workSessions->where('status', 'running') as $s) {
                if ($s->running_since) {
                    $seconds += max(0, now()->getTimestamp() - $s->running_since->getTimestamp());
                }
            }$cents = $p->materialLinks->sum(fn ($m) => $this->scaledInt($m->cost_snapshot, 2));

            return ['id' => $p->id, 'name' => $p->name, 'materials_cost' => $this->money($cents), 'work_seconds' => $seconds];
        });

        return Inertia::render('Workspace/Pricing', ['projects' => $projects, 'orders' => $request->user()->orders()->get(['id', 'title']), 'calculations' => $request->user()->pricingCalculations()->latest()->get()->map(fn ($calculation) => $this->present($calculation))]);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json(['calculations' => $request->user()->pricingCalculations()->with(['project:id,name', 'order:id,title'])->latest()->get()->map(fn ($calculation) => $this->present($calculation))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->calculate($request);
        $calc = $request->user()->pricingCalculations()->create($data);

        return response()->json(['calculation' => $this->present($calc)], 201);
    }

    public function update(Request $request, PricingCalculation $calculation): JsonResponse
    {
        abort_unless($calculation->user_id === $request->user()->id, 404);
        $calculation->update($this->calculate($request));

        return response()->json(['calculation' => $this->present($calculation)]);
    }

    private function calculate(Request $request): array
    {
        $u = $request->user()->id;
        $d = $request->validate(['name' => ['required', 'string', 'max:255'], 'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', $u)], 'order_id' => ['nullable', 'integer', Rule::exists('orders', 'id')->where('user_id', $u)], 'materials_cost' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'], 'work_seconds' => ['required', 'integer', 'min:0', 'max:315360000'], 'hourly_rate' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'], 'extra_costs' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999'], 'method' => ['required', Rule::in(['markup', 'margin'])], 'percentage' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999.99'], 'final_price' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999']]);
        if ($d['method'] === 'margin' && $this->scaledInt($d['percentage'], 2) >= 10_000) {
            throw ValidationException::withMessages(['percentage' => 'A margem sobre a venda deve ser inferior a 100%.']);
        }
        $materials = $this->scaledInt($d['materials_cost'], 2);
        $rate = $this->scaledInt($d['hourly_rate'], 2);
        $extra = $this->scaledInt($d['extra_costs'], 2);
        $labor = intdiv($rate * (int) $d['work_seconds'] + 1800, 3600);
        $total = $materials + $labor + $extra;
        abort_if($total > 999_999_999_999, 422, 'O custo total excede o limite suportado.');
        $basis = $this->scaledInt($d['percentage'], 2);
        $suggested = $d['method'] === 'markup' ? intdiv($total * (10000 + $basis) + 5000, 10000) : intdiv($total * 10000 + intdiv(10000 - $basis, 2), 10000 - $basis);
        abort_if($suggested > 999_999_999_999, 422, 'O preço sugerido excede o limite suportado.');
        $final = array_key_exists('final_price', $d) && $d['final_price'] !== null ? $this->scaledInt($d['final_price'], 2) : $suggested;

        return ['name' => $d['name'], 'project_id' => $d['project_id'] ?? null, 'order_id' => $d['order_id'] ?? null, 'materials_cost' => $this->money($materials), 'work_seconds' => $d['work_seconds'], 'hourly_rate' => $this->money($rate), 'extra_costs' => $this->money($extra), 'method' => $d['method'], 'percentage' => $this->money($basis), 'total_cost' => $this->money($total), 'suggested_price' => $this->money($suggested), 'final_price' => $this->money($final)];
    }

    private function scaledInt(string|int|float $value, int $scale): int
    {
        $raw = (string) $value;
        abort_unless(preg_match('/^(\d+)(?:\.(\d+))?$/', $raw, $m), 422, 'Use valores decimais sem notação exponencial.');
        $fraction = substr(str_pad($m[2] ?? '', $scale, '0'), 0, $scale);

        return ((int) $m[1]) * (10 ** $scale) + (int) $fraction;
    }

    private function money(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function present(PricingCalculation $calculation): array
    {
        $attributes = $calculation->toArray();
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
