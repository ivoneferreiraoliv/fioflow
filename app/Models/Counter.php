<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Counter extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'value'];

    protected function casts(): array
    {
        return ['value' => 'integer'];
    }

    public function countingProject(): BelongsTo
    {
        return $this->belongsTo(CountingProject::class);
    }
}
