<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Asset;
use App\Models\CreditCardPayment;
use App\Models\Goal;
use App\Models\Income;
use App\Models\SupermarketPurchase;
use App\Models\VariableExpense;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Calcula el avance de un objetivo cruzando los datos ya cargados.
 *
 * Nada de esto se guarda: un objetivo se mide siempre contra el estado actual
 * de cuentas, gastos e ingresos, asi que el plan se mantiene al dia solo.
 */
class GoalProgressService
{
    public function __construct(private FinanceService $finance)
    {
    }

    /**
     * @return array{current: float, target: float, percent: float, remaining: float,
     *               currency: string, window: array, pace: array}
     */
    public function progressFor(Goal $goal, array $familyUserIds): array
    {
        [$from, $to] = $this->window($goal);

        $currentArs = match ($goal->metric) {
            'saldo_cuentas' => $this->accountsBalanceArs($goal),
            'ahorro_neto' => $this->netSavingsArs($familyUserIds, $from, $to),
            'gasto_innecesario' => $this->unnecessarySpendArs($familyUserIds, $from, $to),
            'gasto_categoria' => $this->categorySpendArs($familyUserIds, $goal->category, $from, $to),
            'ingresos' => $this->incomeArs($familyUserIds, $from, $to),
            'patrimonio' => $this->netWorthArs($familyUserIds),
            'manual' => $this->finance->arsOf($goal->manual_progress ?? 0, $goal->currency),
            default => 0.0,
        };

        $current = $goal->currency === 'USD'
            ? round($currentArs / $this->finance->usdRate(), 2)
            : round($currentArs, 2);

        $target = (float) $goal->target_amount;

        return [
            'current' => $current,
            'target' => $target,
            'currency' => $goal->currency,
            'percent' => $target > 0 ? round($current / $target * 100, 1) : 0.0,
            'remaining' => round($target - $current, 2),
            'window' => [
                'from' => $from?->toDateString(),
                'to' => $to->toDateString(),
                'label' => $goal->period === 'mensual' ? 'este mes' : 'acumulado',
            ],
            'pace' => $this->pace($goal, $current, $target),
        ];
    }

    /**
     * Si el objetivo llega a tiempo al ritmo actual, y cuanto habria que poner
     * por mes para llegar. Es lo que convierte un deseo en un plan.
     */
    private function pace(Goal $goal, float $current, float $target): array
    {
        $today = Carbon::today();
        $deadline = $goal->target_date;

        $pace = [
            'has_deadline' => (bool) $deadline,
            'days_left' => null,
            'months_left' => null,
            'needed_per_month' => null,
            'expected_by_now' => null,
            'on_track' => null,
            'verdict' => null,
        ];

        if ($goal->isCeiling()) {
            // Un techo no se "alcanza": se respeta o se rompe.
            $pace['on_track'] = $current <= $target;
            $pace['verdict'] = $current <= $target
                ? 'Dentro del limite: te quedan '.number_format(max(0, $target - $current), 2, ',', '.').' '.$goal->currency.'.'
                : 'Pasado de limite por '.number_format($current - $target, 2, ',', '.').' '.$goal->currency.'.';

            return $pace;
        }

        if (! $deadline) {
            $pace['verdict'] = $current >= $target
                ? 'Objetivo alcanzado.'
                : 'Sin fecha limite: falta '.number_format($target - $current, 2, ',', '.').' '.$goal->currency.'.';

            return $pace;
        }

        $daysLeft = $today->diffInDays($deadline, false);
        $monthsLeft = max(0.0, round($daysLeft / 30.44, 2));
        $remaining = max(0.0, $target - $current);

        $pace['days_left'] = $daysLeft;
        $pace['months_left'] = $monthsLeft;
        $pace['needed_per_month'] = $monthsLeft > 0 ? round($remaining / $monthsLeft, 2) : $remaining;

        // Cuanto deberia haber juntado a esta altura, repartido linealmente.
        $start = $goal->start_date ?? $goal->created_at?->toDate() ?? $today;
        $start = Carbon::parse($start);
        $totalDays = max(1, $start->diffInDays($deadline, false));
        $elapsed = max(0, $start->diffInDays($today, false));
        $expected = $target * min(1, $elapsed / $totalDays);

        $pace['expected_by_now'] = round($expected, 2);
        $pace['on_track'] = $current >= $expected;

        if ($current >= $target) {
            $pace['verdict'] = 'Objetivo alcanzado.';
        } elseif ($daysLeft < 0) {
            $pace['verdict'] = 'Vencio el '.$deadline->toDateString().' y falto '
                .number_format($remaining, 2, ',', '.').' '.$goal->currency.'.';
        } else {
            $pace['verdict'] = sprintf(
                '%s: faltan %s %s en %d dias, o sea %s %s por mes.',
                $pace['on_track'] ? 'Vas en tiempo' : 'Vas atrasado',
                number_format($remaining, 2, ',', '.'),
                $goal->currency,
                $daysLeft,
                number_format((float) $pace['needed_per_month'], 2, ',', '.'),
                $goal->currency
            );
        }

        return $pace;
    }

    /** @return array{0: ?Carbon, 1: Carbon} */
    private function window(Goal $goal): array
    {
        $to = Carbon::today()->endOfDay();

        if ($goal->period === 'mensual') {
            return [Carbon::today()->startOfMonth(), $to];
        }

        $from = $goal->start_date
            ? Carbon::parse($goal->start_date)
            : Carbon::parse($goal->created_at ?? Carbon::today());

        return [$from->startOfDay(), $to];
    }

    private function accountsBalanceArs(Goal $goal): float
    {
        return round($goal->accounts->sum(
            fn (Account $a) => $this->finance->arsOf($a->balance, $a->currency)
        ), 2);
    }

    private function netSavingsArs(array $userIds, ?Carbon $from, Carbon $to): float
    {
        $income = $this->incomeArs($userIds, $from, $to);
        $spend = $this->totalSpendArs($userIds, $from, $to);

        return round($income - $spend, 2);
    }

    private function incomeArs(array $userIds, ?Carbon $from, Carbon $to): float
    {
        $rows = Income::whereIn('user_id', $userIds)
            ->when($from, fn ($q) => $q->whereDate('date', '>=', $from->toDateString()))
            ->whereDate('date', '<=', $to->toDateString())
            ->get(['amount', 'currency']);

        return round($rows->sum(fn ($i) => $this->finance->arsOf($i->amount, $i->currency)), 2);
    }

    private function totalSpendArs(array $userIds, ?Carbon $from, Carbon $to): float
    {
        $variable = VariableExpense::whereIn('user_id', $userIds)
            ->when($from, fn ($q) => $q->whereDate('date', '>=', $from->toDateString()))
            ->whereDate('date', '<=', $to->toDateString())
            ->get(['amount', 'currency'])
            ->sum(fn ($e) => $this->finance->arsOf($e->amount, $e->currency));

        $fixed = DB::table('fixed_expense_payments')
            ->join('fixed_expenses', 'fixed_expenses.id', '=', 'fixed_expense_payments.fixed_expense_id')
            ->whereIn('fixed_expenses.user_id', $userIds)
            ->where('fixed_expense_payments.paid', true)
            ->when($from, fn ($q) => $q->whereDate('fixed_expense_payments.paid_date', '>=', $from->toDateString()))
            ->whereDate('fixed_expense_payments.paid_date', '<=', $to->toDateString())
            ->select('fixed_expense_payments.amount_paid', 'fixed_expenses.currency')
            ->get()
            ->sum(fn ($p) => $this->finance->arsOf($p->amount_paid, $p->currency));

        $supermarket = (float) SupermarketPurchase::whereIn('user_id', $userIds)
            ->when($from, fn ($q) => $q->whereDate('date', '>=', $from->toDateString()))
            ->whereDate('date', '<=', $to->toDateString())
            ->sum('total');

        $cards = (float) CreditCardPayment::whereIn(
            'credit_card_id',
            DB::table('credit_cards')->whereIn('user_id', $userIds)->pluck('id')
        )
            ->when($from, fn ($q) => $q->where('paid_at', '>=', $from->toDateTimeString()))
            ->where('paid_at', '<=', $to->toDateTimeString())
            ->sum('amount');

        return round($variable + $fixed + $supermarket + $cards, 2);
    }

    private function unnecessarySpendArs(array $userIds, ?Carbon $from, Carbon $to): float
    {
        $rows = VariableExpense::whereIn('user_id', $userIds)
            ->where('is_necessary', false)
            ->when($from, fn ($q) => $q->whereDate('date', '>=', $from->toDateString()))
            ->whereDate('date', '<=', $to->toDateString())
            ->get(['amount', 'currency']);

        return round($rows->sum(fn ($e) => $this->finance->arsOf($e->amount, $e->currency)), 2);
    }

    private function categorySpendArs(array $userIds, ?string $category, ?Carbon $from, Carbon $to): float
    {
        if (! $category) {
            return 0.0;
        }

        $rows = VariableExpense::whereIn('user_id', $userIds)
            ->where('category', $category)
            ->when($from, fn ($q) => $q->whereDate('date', '>=', $from->toDateString()))
            ->whereDate('date', '<=', $to->toDateString())
            ->get(['amount', 'currency']);

        return round($rows->sum(fn ($e) => $this->finance->arsOf($e->amount, $e->currency)), 2);
    }

    private function netWorthArs(array $userIds): float
    {
        $assets = (float) Asset::whereIn('user_id', $userIds)->sum('value_ars');

        $accounts = Account::whereIn('user_id', $userIds)->get(['balance', 'currency'])
            ->sum(fn (Account $a) => $this->finance->arsOf($a->balance, $a->currency));

        return round($assets + $accounts, 2);
    }
}
