<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Budget extends Model
{
    protected $fillable = [
        'user_id', 'name', 'amount', 'amount_usd', 'period', 'color', 'icon',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'amount_usd' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function variableExpenses(): HasMany
    {
        return $this->hasMany(VariableExpense::class);
    }

    /** Spent this month, in ARS: budgets are kept in ARS, expenses may be in USD. */
    public function getSpentAttribute(): float
    {
        return app(\App\Services\FinanceService::class)
            ->budgetSpentArs($this, (int) now()->month, (int) now()->year);
    }

    public function getRemainingAttribute(): float
    {
        return round((float) $this->amount - $this->spent, 2);
    }
}
