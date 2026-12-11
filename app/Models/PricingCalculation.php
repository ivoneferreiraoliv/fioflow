<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PricingCalculation extends Model
{
    use HasFactory;

    protected $fillable = ['project_id', 'order_id', 'mode', 'quantity', 'items', 'metadata', 'name', 'materials_cost', 'work_seconds', 'hourly_rate', 'extra_costs', 'method', 'percentage', 'total_cost', 'suggested_price', 'final_price'];

    protected function casts(): array
    {
        return ['items' => 'array', 'metadata' => 'array', 'quantity' => 'integer', 'materials_cost' => 'decimal:2', 'hourly_rate' => 'decimal:2', 'extra_costs' => 'decimal:2', 'percentage' => 'decimal:3', 'total_cost' => 'decimal:2', 'suggested_price' => 'decimal:2', 'final_price' => 'decimal:2', 'work_seconds' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
