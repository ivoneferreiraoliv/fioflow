<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkSession extends Model
{
    use HasFactory;

    protected $fillable = ['project_id', 'project_step_id', 'status', 'started_at', 'running_since', 'paused_at', 'duration_seconds', 'notes'];

    protected function casts(): array
    {
        return ['started_at' => 'immutable_datetime', 'running_since' => 'immutable_datetime', 'paused_at' => 'immutable_datetime', 'duration_seconds' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function step(): BelongsTo
    {
        return $this->belongsTo(ProjectStep::class, 'project_step_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
