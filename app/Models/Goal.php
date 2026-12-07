<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Goal extends Model
{
    protected $fillable = [
        'family_id', 'created_by', 'name', 'description', 'type', 'metric',
        'direction', 'period', 'target_amount', 'currency', 'manual_progress',
        'category', 'start_date', 'target_date', 'status', 'priority', 'notes',
    ];

    protected $casts = [
        'target_amount' => 'decimal:2',
        'manual_progress' => 'decimal:2',
        'start_date' => 'date',
        'target_date' => 'date',
        'priority' => 'integer',
    ];

    public const TYPES = ['ahorro', 'compra', 'mudanza', 'deuda', 'ingreso', 'habito', 'otro'];

    public const METRICS = [
        'saldo_cuentas', 'ahorro_neto', 'gasto_innecesario',
        'gasto_categoria', 'ingresos', 'patrimonio', 'manual',
    ];

    public const STATUSES = ['activo', 'pausado', 'cumplido', 'abandonado'];

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(GoalMilestone::class)->orderBy('position')->orderBy('id');
    }

    public function accounts(): BelongsToMany
    {
        return $this->belongsToMany(Account::class, 'goal_account');
    }

    public function isActive(): bool
    {
        return $this->status === 'activo';
    }

    /** A ceiling goal is one you try to stay under, not reach. */
    public function isCeiling(): bool
    {
        return $this->direction === 'limitar';
    }
}
