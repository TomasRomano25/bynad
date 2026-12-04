<?php

namespace App\Mcp\Tools;

use App\Mcp\ToolError;
use App\Models\VariableExpense;
use Illuminate\Support\Facades\DB;

class VariableExpenseTools extends Tools
{
    public function tools(): array
    {
        return [
            [
                'name' => 'variable_expenses_list',
                'title' => 'Listar gastos variables',
                'description' => 'Gastos variables de un mes, con totales de necesarios e innecesarios. Admite filtros por persona, cuenta, presupuesto, categoria y texto.',
                'readOnly' => true,
                'schema' => $this->schema(array_merge($this->periodProps(), [
                    'person' => $this->str('Filtrar por titular (nombre).'),
                    'user_id' => $this->int('Filtrar por titular (id).'),
                    'account_id' => $this->int('Filtrar por cuenta.'),
                    'budget_id' => $this->int('Filtrar por presupuesto.'),
                    'category' => $this->str('Filtrar por categoria.'),
                    'search' => $this->str('Buscar en la descripcion.'),
                    'necessary' => $this->bool('true solo necesarios, false solo innecesarios.'),
                    'all_months' => $this->bool('true para ignorar mes y anio y traer todo el historial.'),
                    'limit' => $this->int('Maximo de resultados (default 100).'),
                ])),
                'handler' => fn (array $a) => $this->list($a),
            ],
            [
                'name' => 'variable_expense_create',
                'title' => 'Registrar gasto variable',
                'description' => 'Registra un gasto variable. Si se vincula a una cuenta, le descuenta el saldo automaticamente (convirtiendo la moneda si hace falta). Para cargar varios gastos de una sola vez usa variable_expenses_create_bulk.',
                'schema' => $this->schema(array_merge($this->personProps(), $this->accountProps(), [
                    'description' => $this->str('Que se compro o pago.'),
                    'amount' => $this->num('Monto del gasto.'),
                    'currency' => $this->currencyProp(),
                    'date' => $this->date('Fecha del gasto. Hoy por defecto.'),
                    'category' => $this->str('Categoria (ej: Comida, Transporte, Salidas).'),
                    'budget_id' => $this->int('Presupuesto al que se imputa.'),
                    'budget' => $this->str('Nombre del presupuesto (alternativa a budget_id).'),
                    'is_necessary' => $this->bool('Si el gasto era necesario. true por defecto.'),
                    'notes' => $this->str('Notas.'),
                ]), ['description', 'amount']),
                'handler' => fn (array $a) => $this->create($a),
            ],
            [
                'name' => 'variable_expenses_create_bulk',
                'title' => 'Registrar varios gastos variables',
                'description' => 'Carga varios gastos variables en una sola operacion, pensado para dictar una lista por chat ("gaste 12 mil en el super, 3500 en nafta y 8000 en el cine"). Cada item acepta los mismos campos que variable_expense_create; los que falten se toman de los valores por defecto del nivel superior. Todo se guarda en una transaccion: si un item falla, no se guarda ninguno.',
                'schema' => $this->schema(array_merge($this->personProps(), $this->accountProps(), [
                    'items' => [
                        'type' => 'array',
                        'description' => 'Lista de gastos a registrar.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'description' => $this->str('Que se compro o pago.'),
                                'amount' => $this->num('Monto del gasto.'),
                                'currency' => $this->currencyProp(),
                                'date' => $this->date('Fecha del gasto.'),
                                'category' => $this->str('Categoria.'),
                                'account_id' => $this->int('Cuenta de este gasto en particular.'),
                                'account' => $this->str('Nombre de la cuenta de este gasto.'),
                                'budget_id' => $this->int('Presupuesto.'),
                                'budget' => $this->str('Nombre del presupuesto.'),
                                'is_necessary' => $this->bool('Si era necesario.'),
                                'notes' => $this->str('Notas.'),
                                'person' => $this->str('Titular de este gasto.'),
                                'user_id' => $this->int('Titular de este gasto (id).'),
                            ],
                            'required' => ['description', 'amount'],
                            'additionalProperties' => false,
                        ],
                    ],
                    'date' => $this->date('Fecha por defecto para los items que no traigan una.'),
                    'currency' => $this->currencyProp(),
                    'category' => $this->str('Categoria por defecto.'),
                    'is_necessary' => $this->bool('Valor por defecto de necesario.'),
                ]), ['items']),
                'handler' => fn (array $a) => $this->createBulk($a),
            ],
            [
                'name' => 'variable_expense_update',
                'title' => 'Modificar gasto variable',
                'description' => 'Modifica un gasto variable. Si cambia el monto, la moneda o la cuenta, revierte el efecto anterior sobre el saldo y aplica el nuevo.',
                'schema' => $this->schema(array_merge($this->accountProps(), [
                    'id' => $this->int('Id del gasto.'),
                    'description' => $this->str('Nueva descripcion.'),
                    'amount' => $this->num('Nuevo monto.'),
                    'currency' => $this->currencyProp(),
                    'date' => $this->date('Nueva fecha.'),
                    'category' => $this->str('Nueva categoria.'),
                    'budget_id' => $this->int('Nuevo presupuesto.'),
                    'budget' => $this->str('Nombre del nuevo presupuesto.'),
                    'is_necessary' => $this->bool('Si era necesario.'),
                    'notes' => $this->str('Notas.'),
                    'detach_account' => $this->bool('true para desvincular el gasto de su cuenta.'),
                ]), ['id']),
                'handler' => fn (array $a) => $this->update($a),
            ],
            [
                'name' => 'variable_expense_delete',
                'title' => 'Eliminar gasto variable',
                'description' => 'Borra un gasto variable y le devuelve el saldo a la cuenta vinculada.',
                'destructive' => true,
                'schema' => $this->schema([
                    'id' => $this->int('Id del gasto.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->delete($a),
            ],
        ];
    }

    private function list(array $args): array
    {
        $query = VariableExpense::whereIn('user_id', $this->ctx->familyUserIds)
            ->with(['user', 'account', 'budget']);

        if (! $this->boolArg($args, 'all_months', false)) {
            $query->whereMonth('date', $this->month($args))
                ->whereYear('date', $this->year($args));
        }

        if (isset($args['person']) || isset($args['user_id'])) {
            $query->where('user_id', $this->ctx->resolveUserId($args));
        }

        if (! empty($args['account_id'])) {
            $query->where('account_id', $this->ctx->account((int) $args['account_id'])->id);
        }

        if (! empty($args['budget_id'])) {
            $query->where('budget_id', (int) $args['budget_id']);
        }

        if (! empty($args['category'])) {
            $query->where('category', $args['category']);
        }

        if (! empty($args['search'])) {
            $query->where('description', 'like', '%'.$args['search'].'%');
        }

        if (array_key_exists('necessary', $args) && $args['necessary'] !== null) {
            $query->where('is_necessary', $this->boolArg($args, 'necessary'));
        }

        $expenses = $query->orderByDesc('date')->orderByDesc('id')
            ->limit($this->limit($args, 100))
            ->get();

        $rows = $expenses->map(fn (VariableExpense $e) => [
            'id' => $e->id,
            'date' => $e->date?->toDateString(),
            'description' => $e->description,
            'amount' => (float) $e->amount,
            'currency' => $e->currency ?? 'ARS',
            'amount_ars' => $this->ctx->toArs((float) $e->amount, $e->currency),
            'category' => $e->category,
            'necessary' => (bool) $e->is_necessary,
            'account' => $e->account?->name,
            'account_id' => $e->account_id,
            'budget' => $e->budget?->name,
            'person' => $e->user?->name,
            'notes' => $e->notes,
        ]);

        return [
            'count' => $rows->count(),
            'totals_ars' => [
                'necessary' => round($rows->where('necessary', true)->sum('amount_ars'), 2),
                'unnecessary' => round($rows->where('necessary', false)->sum('amount_ars'), 2),
                'total' => round($rows->sum('amount_ars'), 2),
            ],
            'expenses' => $rows,
        ];
    }

    private function create(array $args): array
    {
        $expense = $this->persist($args);

        return [
            'ok' => true,
            'expense' => $this->describe($expense),
            'account_balance' => $this->accountBalance($expense->account_id),
            'message' => sprintf(
                'Gasto "%s" de %s %s registrado el %s%s.',
                $expense->description,
                $this->money((float) $expense->amount),
                $expense->currency ?? 'ARS',
                $expense->date?->toDateString(),
                $expense->account_id ? ' y descontado de "'.$expense->account?->name.'"' : ''
            ),
        ];
    }

    private function createBulk(array $args): array
    {
        $items = $this->required($args, 'items');

        if (! is_array($items) || $items === []) {
            throw new ToolError('"items" debe ser una lista con al menos un gasto.');
        }

        $defaults = $this->only($args, [
            'user_id', 'person', 'account_id', 'account', 'date', 'currency', 'category', 'is_necessary',
        ]);

        $created = DB::transaction(function () use ($items, $defaults) {
            $created = [];

            foreach ($items as $index => $item) {
                if (! is_array($item)) {
                    throw new ToolError('Cada item debe ser un objeto con description y amount.');
                }

                try {
                    $created[] = $this->persist(array_merge($defaults, $item));
                } catch (ToolError $e) {
                    throw new ToolError('Item '.($index + 1).': '.$e->getMessage());
                }
            }

            return $created;
        });

        $totalArs = array_sum(array_map(
            fn (VariableExpense $e) => $this->ctx->toArs((float) $e->amount, $e->currency),
            $created
        ));

        $touched = [];

        foreach ($created as $expense) {
            if ($expense->account_id) {
                $touched[$expense->account_id] = $this->accountBalance($expense->account_id);
            }
        }

        return [
            'ok' => true,
            'created' => count($created),
            'total_ars' => round($totalArs, 2),
            'expenses' => array_map(fn ($e) => $this->describe($e), $created),
            'account_balances' => array_values($touched),
            'message' => sprintf(
                'Cargue %d gasto%s por un total de %s ARS.',
                count($created),
                count($created) === 1 ? '' : 's',
                $this->money($totalArs)
            ),
        ];
    }

    /** Create one expense and apply its effect on the linked account. */
    private function persist(array $args): VariableExpense
    {
        $currency = $this->currency($args);
        $amount = $this->amount($args);
        $accountId = $this->resolveAccountId($args);

        $expense = VariableExpense::create([
            'user_id' => $this->ctx->resolveUserId($args),
            'account_id' => $accountId,
            'budget_id' => $this->resolveBudgetId($args),
            'description' => $this->required($args, 'description'),
            'amount' => $amount,
            'currency' => $currency,
            'amount_usd' => $this->ctx->toUsd($amount, $currency),
            'date' => $this->dateArg($args),
            'category' => $args['category'] ?? null,
            'is_necessary' => $this->boolArg($args, 'is_necessary', true),
            'notes' => $args['notes'] ?? null,
        ]);

        $this->finance->adjustAccount($accountId, $amount, $currency, '-');

        return $expense->fresh(['account', 'budget', 'user']);
    }

    private function update(array $args): array
    {
        /** @var VariableExpense $expense */
        $expense = $this->ctx->assertOwned(
            VariableExpense::find((int) $this->required($args, 'id')),
            'gasto variable'
        );

        // Undo the old effect, then apply the new one.
        $this->finance->adjustAccount(
            $expense->account_id,
            (float) $expense->amount,
            $expense->currency,
            '+'
        );

        $fields = $this->only($args, ['description', 'category', 'notes']);

        $currency = array_key_exists('currency', $args)
            ? $this->currency($args)
            : ($expense->currency ?? 'ARS');

        $amount = array_key_exists('amount', $args)
            ? $this->amount($args)
            : (float) $expense->amount;

        $fields['currency'] = $currency;
        $fields['amount'] = $amount;
        $fields['amount_usd'] = $this->ctx->toUsd($amount, $currency);

        if (! empty($args['date'])) {
            $fields['date'] = $this->dateArg($args);
        }

        if (array_key_exists('is_necessary', $args) && $args['is_necessary'] !== null) {
            $fields['is_necessary'] = $this->boolArg($args, 'is_necessary');
        }

        if (! empty($args['budget_id']) || ! empty($args['budget'])) {
            $fields['budget_id'] = $this->resolveBudgetId($args);
        }

        if ($this->boolArg($args, 'detach_account', false)) {
            $fields['account_id'] = null;
        } elseif (! empty($args['account_id']) || ! empty($args['account'])) {
            $fields['account_id'] = $this->resolveAccountId($args);
        }

        $expense->update($fields);

        $this->finance->adjustAccount($expense->account_id, $amount, $currency, '-');

        return [
            'ok' => true,
            'expense' => $this->describe($expense->fresh(['account', 'budget', 'user'])),
            'account_balance' => $this->accountBalance($expense->account_id),
            'message' => "Gasto \"{$expense->description}\" actualizado.",
        ];
    }

    private function delete(array $args): array
    {
        /** @var VariableExpense $expense */
        $expense = $this->ctx->assertOwned(
            VariableExpense::find((int) $this->required($args, 'id')),
            'gasto variable'
        );

        $description = $expense->description;
        $accountId = $expense->account_id;

        $this->finance->adjustAccount(
            $accountId,
            (float) $expense->amount,
            $expense->currency,
            '+'
        );

        $expense->delete();

        return [
            'ok' => true,
            'account_balance' => $this->accountBalance($accountId),
            'message' => "Gasto \"{$description}\" eliminado y saldo devuelto a la cuenta.",
        ];
    }

    private function describe(VariableExpense $e): array
    {
        return [
            'id' => $e->id,
            'date' => $e->date?->toDateString(),
            'description' => $e->description,
            'amount' => (float) $e->amount,
            'currency' => $e->currency ?? 'ARS',
            'amount_ars' => $this->ctx->toArs((float) $e->amount, $e->currency),
            'category' => $e->category,
            'necessary' => (bool) $e->is_necessary,
            'account' => $e->account?->name,
            'account_id' => $e->account_id,
            'budget' => $e->budget?->name,
            'person' => $e->user?->name,
        ];
    }

    private function accountBalance(?int $accountId): ?array
    {
        if (! $accountId) {
            return null;
        }

        $account = \App\Models\Account::find($accountId);

        if (! $account) {
            return null;
        }

        return [
            'id' => $account->id,
            'name' => $account->name,
            'balance' => (float) $account->balance,
            'currency' => $account->currency,
        ];
    }
}
