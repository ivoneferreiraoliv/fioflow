<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use HasFactory;

    protected $fillable = ['customer_id', 'title', 'description', 'started_at', 'due_at', 'specifications', 'agreed_price', 'status', 'notes'];

    protected function casts(): array
    {
        return ['started_at' => 'date', 'due_at' => 'date', 'agreed_price' => 'decimal:2'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }
}
