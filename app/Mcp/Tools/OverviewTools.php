<?php

namespace App\Mcp\Tools;

use App\Mcp\ToolError;
use App\Models\Account;
use App\Models\Asset;
use App\Models\Budget;
use App\Models\CreditCard;
use App\Models\CreditCardPayment;
use App\Models\FixedExpense;
use App\Models\Income;
use App\Models\IncomeJob;
use App\Models\SupermarketPurchase;
use App\Models\VariableExpense;
use App\Services\UsdConversionService;
use Illuminate\Support\Facades\DB;

class OverviewTools extends Tools
{
    public function tools(): array
    {
        return [
            [
                'name' => 'finance_context',
                'title' => 'Contexto financiero',
                'description' => 'Panorama para orientarse antes de cargar datos: usuario activo, miembros de la familia, cotizacion del dolar, cuentas con saldo, tarjetas con limite disponible, presupuestos del mes, trabajos de ingreso y categorias ya usadas. Llamalo primero en cada conversacion.',
                'readOnly' => true,
                'schema' => $this->schema([]),
                'handler' => fn (array $a) => $this->context(),
            ],
            [
                'name' => 'finance_summary',
                'title' => 'Resumen del mes',
                'description' => 'Resumen financiero de un mes: ingresos, gastos fijos pagados y pendientes, gastos variables (necesarios vs innecesarios), supermercado, cuotas de tarjeta, pagos de resumen y resultado neto. Todo expresado en ARS.',
                'readOnly' => true,
                'schema' => $this->schema(array_merge($this->periodProps(), [
                    'person' => $this->str('Limitar a un miembro de la familia por nombre.'),
                    'user_id' => $this->int('Limitar a un miembro por id.'),
                ])),
                'handler' => fn (array $a) => $this->summary($a),
            ],
            [
                'name' => 'finance_query',
                'title' => 'Consulta SQL de lectura',
                'description' => 'Ejecuta un SELECT de solo lectura sobre la base de Bynad Finance para reportes puntuales que las otras herramientas no cubren (ej: cuanto gaste en un comercio en los ultimos 6 meses). Solo admite una sentencia SELECT; cualquier escritura se rechaza. Tablas: accounts, account_transfers, account_retentions, credit_cards, credit_card_expenses, credit_card_payments, fixed_expenses, fixed_expense_payments, variable_expenses, incomes, income_jobs, budgets, assets, supermarket_products, supermarket_purchases, supermarket_purchase_items, users, families, settings.',
                'readOnly' => true,
                'schema' => $this->schema([
                    'sql' => $this->str('Sentencia SELECT. Si no trae LIMIT se le agrega uno.'),
                    'limit' => $this->int('Tope de filas (default 100, max 500).'),
                ], ['sql']),
                'handler' => fn (array $a) => $this->query($a),
            ],
            [
                'name' => 'family_members',
                'title' => 'Miembros de la familia',
                'description' => 'Lista los miembros de la familia con su id, para usarlos como user_id en el resto de las herramientas.',
                'readOnly' => true,
                'schema' => $this->schema([]),
                'handler' => fn (array $a) => [
                    'family' => $this->ctx->family?->name,
                    'family_id' => $this->ctx->family?->id,
                    'acting_as' => ['id' => $this->ctx->user->id, 'name' => $this->ctx->user->name],
                    'members' => $this->ctx->members(),
                ],
            ],
            [
                'name' => 'usd_rate_set',
                'title' => 'Actualizar cotizacion del dolar',
                'description' => 'Cambia la cotizacion del dolar de la familia y reconvierte todos los valores guardados (saldos, gastos, ingresos, patrimonio) para que la app quede consistente. Es la misma operacion que el formulario de Configuracion.',
                'schema' => $this->schema([
                    'rate' => $this->num('Pesos por dolar. Debe ser mayor a 0.'),
                ], ['rate']),
                'handler' => fn (array $a) => $this->setUsdRate($a),
            ],
        ];
    }

    private function context(): array
    {
        $ids = $this->ctx->familyUserIds;

        $accounts = Account::whereIn('user_id', $ids)->with(['user', 'activeRetentions'])->get()
            ->map(function (Account $a) {
                $frozen = $a->frozenAmount();

                return [
                    'id' => $a->id,
                    'name' => $a->name,
                    'type' => $a->type,
                    'institution' => $a->institution,
                    'currency' => $a->currency,
                    'balance' => (float) $a->balance,
                    'frozen' => round($frozen, 2),
                    'available' => round((float) $a->balance - $frozen, 2),
                    'owner' => $a->user?->name,
                    'owner_id' => $a->user_id,
                ];
            });

        $cards = CreditCard::whereIn('user_id', $ids)->with('expenses')->get()
            ->map(fn (CreditCard $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'brand' => $c->brand,
                'last_four' => $c->last_four,
                'bank' => $c->bank,
                'limit' => (float) $c->limit_amount,
                'used' => round($c->used_amount, 2),
                'available' => round($c->available, 2),
                'closing_day' => $c->closing_day,
                'due_day' => $c->due_day,
                'pay_from_account_id' => $c->account_id,
                'owner_id' => $c->user_id,
            ]);

        $month = now()->month;
        $year = now()->year;

        $budgets = Budget::whereIn('user_id', $ids)->get()
            ->map(function (Budget $b) use ($month, $year) {
                // Budgets are kept in ARS; expenses can be in USD.
                $spent = $this->finance->budgetSpentArs($b, $month, $year);

                return [
                    'id' => $b->id,
                    'name' => $b->name,
                    'amount' => (float) $b->amount,
                    'period' => $b->period,
                    'spent_this_month' => round($spent, 2),
                    'remaining' => round((float) $b->amount - $spent, 2),
                ];
            });

        return [
            'acting_as' => [
                'id' => $this->ctx->user->id,
                'name' => $this->ctx->user->name,
                'email' => $this->ctx->user->email,
            ],
            'family' => $this->ctx->family?->name,
            'members' => $this->ctx->members(),
            'usd_rate' => $this->ctx->usdRate,
            'today' => now()->toDateString(),
            'accounts' => $accounts,
            'credit_cards' => $cards,
            'budgets' => $budgets,
            'income_jobs' => $this->ctx->family
                ? IncomeJob::where('family_id', $this->ctx->family->id)->pluck('name')
                : collect(),
            'categories_used' => $this->categoriesUsed(),
            'account_types' => ['banco', 'billetera_virtual', 'efectivo', 'otro'],
            'card_brands' => ['visa', 'mastercard', 'amex', 'naranja', 'cabal', 'otro'],
            'asset_types' => ['inmueble', 'vehiculo', 'inversion', 'crypto', 'ahorro', 'otro'],
        ];
    }

    /** Categories already in use, so new records reuse them instead of inventing synonyms. */
    private function categoriesUsed(): array
    {
        $ids = $this->ctx->familyUserIds;

        $variable = VariableExpense::whereIn('user_id', $ids)->whereNotNull('category')
            ->distinct()->pluck('category');
        $fixed = FixedExpense::whereIn('user_id', $ids)->whereNotNull('category')
            ->distinct()->pluck('category');
        $card = DB::table('credit_card_expenses')
            ->join('credit_cards', 'credit_cards.id', '=', 'credit_card_expenses.credit_card_id')
            ->whereIn('credit_cards.user_id', $ids)
            ->whereNotNull('credit_card_expenses.category')
            ->distinct()->pluck('credit_card_expenses.category');

        return [
            'variable_expenses' => $variable->values()->all(),
            'fixed_expenses' => $fixed->values()->all(),
            'credit_card_expenses' => $card->values()->all(),
        ];
    }

    private function summary(array $args): array
    {
        $month = $this->month($args);
        $year = $this->year($args);

        $ids = isset($args['person']) || isset($args['user_id'])
            ? [$this->ctx->resolveUserId($args)]
            : $this->ctx->familyUserIds;

        $toArs = fn ($amount, $currency) => $this->ctx->toArs((float) $amount, $currency);

        // Incomes
        $incomes = Income::whereIn('user_id', $ids)
            ->whereMonth('date', $month)->whereYear('date', $year)->get();
        $incomeTotal = $incomes->sum(fn ($i) => $toArs($i->amount, $i->currency));

        // Fixed expenses with this month's payment state
        $fixed = FixedExpense::whereIn('user_id', $ids)
            ->with(['payments' => fn ($q) => $q->where('month', $month)->where('year', $year)])
            ->get();

        $fixedPaid = 0.0;
        $fixedPending = 0.0;
        $pendingList = [];

        foreach ($fixed as $expense) {
            $payment = $expense->payments->first();
            $amountArs = $toArs($expense->amount, $expense->currency);

            if ($payment && $payment->paid) {
                $fixedPaid += $toArs($payment->amount_paid ?? $expense->amount, $expense->currency);
            } else {
                $fixedPending += $amountArs;
                $pendingList[] = [
                    'id' => $expense->id,
                    'name' => $expense->name,
                    'amount' => (float) $expense->amount,
                    'currency' => $expense->currency ?? 'ARS',
                    'due_day' => $expense->due_day,
                ];
            }
        }

        // Variable expenses
        $variable = VariableExpense::whereIn('user_id', $ids)
            ->whereMonth('date', $month)->whereYear('date', $year)->get();
        $necessary = $variable->where('is_necessary', true)
            ->sum(fn ($e) => $toArs($e->amount, $e->currency));
        $unnecessary = $variable->where('is_necessary', false)
            ->sum(fn ($e) => $toArs($e->amount, $e->currency));

        // Supermarket
        $supermarket = (float) SupermarketPurchase::whereIn('user_id', $ids)
            ->whereMonth('date', $month)->whereYear('date', $year)->sum('total');

        // Credit cards: the instalments that fall due in this month, plus the
        // statements actually paid in it.
        $cards = CreditCard::whereIn('user_id', $ids)->with('expenses')->get();
        $installments = $this->finance->cardInstallmentsArs($ids, $month, $year);

        $cardPayments = (float) CreditCardPayment::whereIn(
            'credit_card_id',
            $cards->pluck('id')
        )->where('month', $month)->where('year', $year)->sum('amount');

        $assets = Asset::whereIn('user_id', $ids)->sum('value_ars');

        $spent = $fixedPaid + $necessary + $unnecessary + $supermarket + $cardPayments;

        return [
            'period' => sprintf('%04d-%02d', $year, $month),
            'scope' => count($ids) === 1 ? 'persona' : 'familia',
            'usd_rate' => $this->ctx->usdRate,
            'currency' => 'ARS',
            'incomes' => [
                'total' => round($incomeTotal, 2),
                'count' => $incomes->count(),
                'by_job' => $incomes->groupBy(fn ($i) => $i->job ?: 'sin trabajo')
                    ->map(fn ($g) => round($g->sum(fn ($i) => $this->ctx->toArs((float) $i->amount, $i->currency)), 2)),
            ],
            'fixed_expenses' => [
                'paid' => round($fixedPaid, 2),
                'pending' => round($fixedPending, 2),
                'pending_items' => $pendingList,
            ],
            'variable_expenses' => [
                'necessary' => round($necessary, 2),
                'unnecessary' => round($unnecessary, 2),
                'total' => round($necessary + $unnecessary, 2),
                'count' => $variable->count(),
            ],
            'supermarket' => round($supermarket, 2),
            'credit_cards' => [
                'installments_due' => round($installments, 2),
                'statements_paid_this_month' => round($cardPayments, 2),
            ],
            'totals' => [
                'spent' => round($spent, 2),
                'net' => round($incomeTotal - $spent, 2),
            ],
            'net_worth_assets' => round((float) $assets, 2),
        ];
    }

    private function query(array $args): array
    {
        $sql = trim((string) $this->required($args, 'sql'));
        $sql = rtrim($sql, "; \t\n\r");

        if (! preg_match('/^(select|with)\s/i', $sql)) {
            throw new ToolError('Solo se admiten consultas SELECT.');
        }

        if (str_contains($sql, ';')) {
            throw new ToolError('Una sola sentencia por consulta: sacale el ";" del medio.');
        }

        $forbidden = [
            'insert', 'update', 'delete', 'drop', 'alter', 'truncate', 'create',
            'replace', 'grant', 'revoke', 'rename', 'lock', 'call', 'load_file',
            'outfile', 'dumpfile', 'set ', 'into ',
        ];

        foreach ($forbidden as $word) {
            if (preg_match('/\b'.preg_quote(trim($word), '/').'\b/i', $sql)) {
                throw new ToolError("La consulta contiene \"{$word}\", que no esta permitido en modo lectura.");
            }
        }

        $limit = $this->limit($args, 100, 500);

        if (! preg_match('/\blimit\b/i', $sql)) {
            $sql .= " LIMIT {$limit}";
        }

        $rows = DB::select($sql);

        return [
            'sql' => $sql,
            'row_count' => count($rows),
            'rows' => $rows,
        ];
    }

    private function setUsdRate(array $args): array
    {
        $rate = $this->amount($args, 'rate');

        if ($rate <= 0) {
            throw new ToolError('La cotizacion debe ser mayor a 0.');
        }

        $family = $this->ctx->family;

        if (! $family) {
            throw new ToolError('El usuario no pertenece a ninguna familia, no hay cotizacion que actualizar.');
        }

        $previous = (float) $family->usd_rate;
        $family->usd_rate = $rate;
        $family->save();

        app(UsdConversionService::class)->recalculateForFamily($family);

        $this->ctx->usdRate = $rate;

        return [
            'ok' => true,
            'previous_rate' => $previous,
            'new_rate' => $rate,
            'message' => "Cotizacion actualizada de {$this->money($previous)} a {$this->money($rate)} ARS/USD. Se reconvirtieron todos los valores de la familia.",
        ];
    }
}
