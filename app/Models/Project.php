<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use HasFactory;

    protected $fillable = ['order_id', 'name', 'category', 'description', 'quantity', 'colors', 'specifications', 'started_at', 'due_at', 'notes', 'status'];

    protected function casts(): array
    {
        return ['colors' => 'array', 'started_at' => 'date', 'due_at' => 'date', 'quantity' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function steps(): HasMany
    {
        return $this->hasMany(ProjectStep::class)->orderBy('position');
    }

    public function materialLinks(): HasMany
    {
        return $this->hasMany(ProjectMaterial::class);
    }

    public function countingProjects(): HasMany
    {
        return $this->hasMany(CountingProject::class);
    }

    public function workSessions(): HasMany
    {
        return $this->hasMany(WorkSession::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProjectImage::class);
    }
}
