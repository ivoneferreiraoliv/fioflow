<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Material extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'category', 'color', 'unit', 'purchased_quantity', 'paid_amount', 'presentation_name', 'package_count', 'quantity_per_package', 'price_per_package', 'notes'];

    public function referenceQuantity(): string
    {
        return (string) ($this->quantity_per_package ?? $this->purchased_quantity);
    }

    public function referencePrice(): string
    {
        return (string) ($this->price_per_package ?? $this->paid_amount);
    }

    protected function casts(): array
    {
        return ['purchased_quantity' => 'decimal:3', 'paid_amount' => 'decimal:2', 'quantity_per_package' => 'decimal:3', 'price_per_package' => 'decimal:2', 'package_count' => 'integer'];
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
