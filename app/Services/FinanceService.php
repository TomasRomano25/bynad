<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountTransfer;
use App\Models\Budget;
use App\Models\CreditCard;
use App\Models\CreditCardExpense;
use App\Models\CreditCardPayment;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Balance arithmetic shared by every write operation.
 *
 * This mirrors the logic the Inertia controllers apply inline (each one carries
 * its own copy of adjustAccount); keeping it here means the MCP server and the
 * web app move money the same way.
 */
class FinanceService
{
    public function __construct(private ?float $usdRate = null)
    {
        $this->usdRate = $usdRate ?: Setting::getUsdRate();
    }

    public function usdRate(): float
    {
        return $this->usdRate;
    }

    /**
     * Apply a balance change, converting between the movement currency and the
     * account currency when they differ.
     *
     * @param  string  $direction  '+' adds to the account, '-' takes from it
     */
    public function adjustAccount(?int $accountId, float $amount, ?string $currency, string $direction): void
    {
        if (! $accountId) {
            return;
        }

        $account = Account::find($accountId);

        if (! $account) {
            return;
        }

        $delta = $this->inAccountCurrency($account, $amount, $currency);

        $account->balance = $direction === '+'
            ? $account->balance + $delta
            : $account->balance - $delta;

        $this->syncUsd($account);
        $account->save();
    }

    /** An amount expressed in an account's own currency. */
    public function inAccountCurrency(Account $account, float $amount, ?string $currency): float
    {
        $currency = $currency ?: 'ARS';

        if ($account->currency === 'USD' && $currency === 'ARS') {
            return round($amount / $this->usdRate, 2);
        }

        if ($account->currency === 'ARS' && $currency === 'USD') {
            return round($amount * $this->usdRate, 2);
        }

        return round($amount, 2);
    }

    /** Keep balance_usd in step with balance. */
    public function syncUsd(Account $account): void
    {
        $account->balance_usd = $account->currency === 'USD'
            ? round((float) $account->balance, 2)
            : round((float) $account->balance / $this->usdRate, 2);
    }

    /**
     * Convert an amount leaving $from into the currency of $to.
     */
    public function convert(float $amount, Account $from, Account $to): float
    {
        if ($from->currency === $to->currency) {
            return round($amount, 2);
        }

        return $from->currency === 'USD'
            ? round($amount * $this->usdRate, 2)
            : round($amount / $this->usdRate, 2);
    }

    /**
     * Move money between two accounts. The commission is kept by the
     * intermediary: the source loses `amount`, the destination receives
     * `amount - commission` converted to its own currency.
     */
    public function transfer(
        Account $from,
        Account $to,
        float $amount,
        float $commission = 0,
        ?string $notes = null,
        ?string $transferredAt = null
    ): AccountTransfer {
        return DB::transaction(function () use ($from, $to, $amount, $commission, $notes, $transferredAt) {
            $from->balance -= $amount;
            $this->syncUsd($from);
            $from->save();

            $received = $this->convert($amount - $commission, $from, $to);

            $to->balance += $received;
            $this->syncUsd($to);
            $to->save();

            return AccountTransfer::create([
                'from_account_id' => $from->id,
                'to_account_id' => $to->id,
                'amount' => $amount,
                'amount_received' => $received,
                'commission' => $commission,
                'notes' => $notes,
                'transferred_at' => $transferredAt ?: now(),
            ]);
        });
    }

    /** Undo a transfer's effect on both balances. */
    public function reverseTransfer(AccountTransfer $transfer): void
    {
        $from = Account::find($transfer->from_account_id);
        $to = Account::find($transfer->to_account_id);

        if ($from) {
            $from->balance += $transfer->amount;
            $this->syncUsd($from);
            $from->save();
        }

        if ($to) {
            $to->balance -= $transfer->amount_received;
            $this->syncUsd($to);
            $to->save();
        }
    }

    /** Any amount expressed in ARS. */
    public function arsOf($amount, ?string $currency): float
    {
        return ($currency ?? 'ARS') === 'USD'
            ? round((float) $amount * $this->usdRate, 2)
            : round((float) $amount, 2);
    }

    /** Any amount expressed in USD. */
    public function usdOf($amount, ?string $currency): float
    {
        return ($currency ?? 'ARS') === 'USD'
            ? round((float) $amount, 2)
            : round((float) $amount / $this->usdRate, 2);
    }

    /**
     * Whether one of a purchase's instalments falls due in the given month.
     *
     * Instalment 1 falls in the month of purchase and instalment k in the
     * month of purchase plus k-1, so a 6-cuotas purchase weighs on six
     * consecutive statements instead of only the one it was made in.
     */
    public function installmentFallsIn($expense, int $month, int $year): bool
    {
        $purchaseDate = $expense->purchase_date ?? null;

        if (! $purchaseDate) {
            return false;
        }

        $purchase = Carbon::parse($purchaseDate)->startOfMonth();
        $target = Carbon::create($year, $month, 1)->startOfMonth();

        $elapsed = $purchase->diffInMonths($target, false);
        $installments = max(1, (int) ($expense->total_installments ?? 1));

        return $elapsed >= 0 && $elapsed <= $installments - 1;
    }

    /**
     * Total owed on a card for one month's statement, in ARS: the instalments
     * of every purchase that weighs on that month.
     */
    public function creditCardStatementTotal(CreditCard $card, ?int $month = null, ?int $year = null): float
    {
        $month ??= (int) now()->month;
        $year ??= (int) now()->year;

        return round($card->expenses
            ->filter(fn ($e) => $this->installmentFallsIn($e, $month, $year))
            ->sum(fn ($e) => $this->arsOf($e->installment_amount, $e->currency)), 2);
    }

    /**
     * How much of a card's limit is taken by the instalments weighing on a
     * month. Purchases already paid off stop counting.
     */
    public function cardUsedArs(CreditCard $card, ?int $month = null, ?int $year = null): float
    {
        return $this->creditCardStatementTotal($card, $month, $year);
    }

    /**
     * Credit card instalments due in a month for a set of owners, in ARS.
     */
    public function cardInstallmentsArs(array $userIds, int $month, int $year): float
    {
        if ($userIds === []) {
            return 0.0;
        }

        $expenses = CreditCardExpense::whereIn('user_id', $userIds)->get();

        return round($expenses
            ->filter(fn ($e) => $this->installmentFallsIn($e, $month, $year))
            ->sum(fn ($e) => $this->arsOf($e->installment_amount, $e->currency)), 2);
    }

    /**
     * Fixed expenses actually paid in a month, in ARS.
     *
     * The amount is stored in the expense's own currency, so it has to be
     * converted per row instead of summed in SQL.
     */
    public function fixedPaidArs(array $userIds, int $month, int $year): float
    {
        if ($userIds === []) {
            return 0.0;
        }

        $rows = DB::table('fixed_expense_payments')
            ->join('fixed_expenses', 'fixed_expenses.id', '=', 'fixed_expense_payments.fixed_expense_id')
            ->whereIn('fixed_expenses.user_id', $userIds)
            ->where('fixed_expense_payments.month', $month)
            ->where('fixed_expense_payments.year', $year)
            ->where('fixed_expense_payments.paid', true)
            ->select('fixed_expense_payments.amount_paid', 'fixed_expenses.currency')
            ->get();

        return round($rows->sum(fn ($r) => $this->arsOf($r->amount_paid, $r->currency)), 2);
    }

    /**
     * What a budget has consumed in a month, in ARS (budgets are kept in ARS).
     */
    public function budgetSpentArs(Budget $budget, int $month, int $year): float
    {
        $rows = $budget->variableExpenses()
            ->whereMonth('date', $month)
            ->whereYear('date', $year)
            ->get(['amount', 'currency']);

        return round($rows->sum(fn ($e) => $this->arsOf($e->amount, $e->currency)), 2);
    }

    /**
     * Register the payment of a card statement from an account.
     */
    public function payCreditCardStatement(CreditCard $card, Account $account, int $month, int $year): CreditCardPayment
    {
        return DB::transaction(function () use ($card, $account, $month, $year) {
            $total = $this->creditCardStatementTotal($card, $month, $year);

            $deduct = $account->currency === 'USD'
                ? round($total / $this->usdRate, 2)
                : $total;

            $account->balance -= $deduct;
            $this->syncUsd($account);
            $account->save();

            return CreditCardPayment::create([
                'credit_card_id' => $card->id,
                'account_id' => $account->id,
                'month' => $month,
                'year' => $year,
                'amount' => $total,
                'currency' => 'ARS',
            ]);
        });
    }

    /** Undo a statement payment, restoring the account balance. */
    public function reverseCreditCardPayment(CreditCardPayment $payment): void
    {
        $account = Account::find($payment->account_id);

        if ($account) {
            $restore = $account->currency === 'USD'
                ? round($payment->amount / $this->usdRate, 2)
                : (float) $payment->amount;

            $account->balance += $restore;
            $this->syncUsd($account);
            $account->save();
        }

        $payment->delete();
    }
}
