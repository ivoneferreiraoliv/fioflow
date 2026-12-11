<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectMaterial extends Model
{
    use HasFactory;

    protected $fillable = ['project_id', 'material_id', 'planned_quantity', 'used_quantity', 'available', 'unit_cost_snapshot', 'planned_cost_snapshot', 'cost_snapshot', 'notes'];

    protected function casts(): array
    {
        return ['planned_quantity' => 'decimal:3', 'used_quantity' => 'decimal:3', 'available' => 'boolean', 'unit_cost_snapshot' => 'decimal:6', 'planned_cost_snapshot' => 'decimal:2', 'cost_snapshot' => 'decimal:2'];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }
}
