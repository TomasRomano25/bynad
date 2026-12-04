<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    protected $fillable = [
        'user_id', 'name', 'type', 'institution', 'currency', 'balance', 'balance_usd',
        'opening_balance', 'color', 'icon',
    ];

    protected $casts = [
        'balance' => 'decimal:2',
        'balance_usd' => 'decimal:2',
        'opening_balance' => 'decimal:2',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function fixedExpenses(): HasMany
    {
        return $this->hasMany(FixedExpense::class);
    }

    public function variableExpenses(): HasMany
    {
        return $this->hasMany(VariableExpense::class);
    }

    public function incomes(): HasMany
    {
        return $this->hasMany(Income::class);
    }

    public function retentions(): HasMany
    {
        return $this->hasMany(AccountRetention::class);
    }

    public function activeRetentions(): HasMany
    {
        return $this->hasMany(AccountRetention::class)->whereNull('released_at');
    }

    public function frozenAmount(): float
    {
        $usdRate = Setting::getUsdRate();
        return (float) $this->activeRetentions()->get()->reduce(function ($sum, $r) use ($usdRate) {
            if ($r->currency === $this->currency) {
                return $sum + (float) $r->amount;
            }
            if ($this->currency === 'USD' && $r->currency === 'ARS') {
                return $sum + (float) $r->amount / $usdRate;
            }
            return $sum + (float) $r->amount * $usdRate;
        }, 0);
    }

    /** The conversion rate that applies to this account's owner. */
    private function ownerFinance(): \App\Services\FinanceService
    {
        return new \App\Services\FinanceService(
            $this->user?->usdRate() ?? Setting::getDefaultUsdRate()
        );
    }

    /**
     * The net effect of every movement that touches this account, in its own
     * currency.
     *
     * Amounts are stored in the currency they were entered in, so they are
     * converted one by one instead of summed raw. Transfers already carry each
     * side's own currency, so those need no conversion.
     */
    public function movementsTotal(): float
    {
        $finance = $this->ownerFinance();
        $toOwn = fn ($amount, $currency) => $finance->inAccountCurrency($this, (float) $amount, $currency);

        $total = 0.0;

        foreach ($this->incomes()->get(['amount', 'currency']) as $income) {
            $total += $toOwn($income->amount, $income->currency);
        }

        foreach ($this->variableExpenses()->get(['amount', 'currency']) as $expense) {
            $total -= $toOwn($expense->amount, $expense->currency);
        }

        // Fixed expenses are charged to whichever account actually paid them.
        $fixedPayments = \Illuminate\Support\Facades\DB::table('fixed_expense_payments')
            ->join('fixed_expenses', 'fixed_expenses.id', '=', 'fixed_expense_payments.fixed_expense_id')
            ->where('fixed_expense_payments.account_id', $this->id)
            ->where('fixed_expense_payments.paid', true)
            ->select('fixed_expense_payments.amount_paid', 'fixed_expenses.currency')
            ->get();

        foreach ($fixedPayments as $payment) {
            $total -= $toOwn($payment->amount_paid, $payment->currency);
        }

        // Supermarket totals are kept in ARS.
        foreach (SupermarketPurchase::where('account_id', $this->id)->get(['total']) as $purchase) {
            $total -= $toOwn($purchase->total, 'ARS');
        }

        // Credit card statements are settled in ARS.
        foreach (CreditCardPayment::where('account_id', $this->id)->get(['amount', 'currency']) as $payment) {
            $total -= $toOwn($payment->amount, $payment->currency ?? 'ARS');
        }

        $total += (float) AccountTransfer::where('to_account_id', $this->id)->sum('amount_received');
        $total -= (float) AccountTransfer::where('from_account_id', $this->id)->sum('amount');

        return round($total, 2);
    }

    /**
     * Rebuild the balance from the opening balance plus every movement.
     *
     * Without the opening balance stored separately this could never reproduce
     * the balance of an account that started with money in it.
     */
    public function recalculateBalance(): void
    {
        $this->balance = round((float) $this->opening_balance + $this->movementsTotal(), 2);
        $this->ownerFinance()->syncUsd($this);
        $this->save();
    }

    /**
     * Pin the opening balance so that opening + movements equals this balance.
     * Used when the balance is set by hand to reconcile with the real account.
     */
    public function anchorOpeningBalance(): void
    {
        $this->opening_balance = round((float) $this->balance - $this->movementsTotal(), 2);
    }
}
