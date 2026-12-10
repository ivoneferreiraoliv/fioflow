<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Material extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'category', 'color', 'unit', 'purchased_quantity', 'paid_amount', 'notes'];

    protected function casts(): array
    {
        return ['purchased_quantity' => 'decimal:3', 'paid_amount' => 'decimal:2'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function projectLinks(): HasMany
    {
        return $this->hasMany(ProjectMaterial::class);
    }
}
