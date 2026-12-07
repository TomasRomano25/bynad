<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoalMilestone extends Model
{
    protected $fillable = [
        'goal_id', 'title', 'detail', 'target_amount', 'due_date',
        'position', 'status', 'completed_at',
    ];

    protected $casts = [
        'target_amount' => 'decimal:2',
        'due_date' => 'date',
        'completed_at' => 'datetime',
        'position' => 'integer',
    ];

    public const STATUSES = ['pendiente', 'en_curso', 'cumplido', 'descartado'];

    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }
}
