<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectImage extends Model
{
    use HasFactory;

    protected $fillable = ['path', 'original_name', 'mime_type', 'byte_size'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
