<?php

namespace App\Mcp\Tools;

use App\Models\FixedExpense;
use App\Models\FixedExpensePayment;
use Illuminate\Support\Facades\DB;

class FixedExpenseTools extends Tools
{
    public function tools(): array
    {
        return [
            [
                'name' => 'fixed_expenses_list',
                'title' => 'Listar gastos fijos',
                'description' => 'Gastos fijos mensuales (alquiler, servicios, suscripciones) con el estado de pago del mes consultado y el total pagado y pendiente.',
                'readOnly' => true,
                'schema' => $this->schema(array_merge($this->periodProps(), [
                    'person' => $this->str('Filtrar por titular (nombre).'),
                    'user_id' => $this->int('Filtrar por titular (id).'),
                    'only_pending' => $this->bool('true para traer solo los impagos del mes.'),
                ])),
                'handler' => fn (array $a) => $this->list($a),
            ],
            [
                'name' => 'fixed_expense_create',
                'title' => 'Crear gasto fijo',
                'description' => 'Da de alta un gasto fijo mensual. Crear el gasto no descuenta plata: el saldo se afecta recien cuando se marca el pago de un mes con fixed_expense_set_payment.',
                'schema' => $this->schema(array_merge($this->personProps(), $this->accountProps(), [
                    'name' => $this->str('Nombre del gasto (ej: Alquiler, Netflix, Luz).'),
                    'amount' => $this->num('Importe mensual.'),
                    'currency' => $this->currencyProp(),
                    'due_day' => $this->int('Dia del mes en que vence (1-31).'),
                    'category' => $this->str('Categoria (ej: Vivienda, Servicios).'),
                    'notes' => $this->str('Notas.'),
                ]), ['name', 'amount']),
                'handler' => fn (array $a) => $this->create($a),
            ],
            [
                'name' => 'fixed_expense_update',
                'title' => 'Modificar gasto fijo',
                'description' => 'Cambia el importe, la fecha de vencimiento, la cuenta u otros datos de un gasto fijo. No altera los pagos ya registrados.',
                'schema' => $this->schema(array_merge($this->accountProps(), [
                    'id' => $this->int('Id del gasto fijo.'),
                    'name' => $this->str('Nuevo nombre.'),
                    'amount' => $this->num('Nuevo importe mensual.'),
                    'currency' => $this->currencyProp(),
                    'due_day' => $this->int('Nuevo dia de vencimiento.'),
                    'category' => $this->str('Nueva categoria.'),
                    'notes' => $this->str('Notas.'),
                    'detach_account' => $this->bool('true para desvincular la cuenta.'),
                ]), ['id']),
                'handler' => fn (array $a) => $this->update($a),
            ],
            [
                'name' => 'fixed_expense_delete',
                'title' => 'Eliminar gasto fijo',
                'description' => 'Borra un gasto fijo y todo su historial de pagos. No devuelve el saldo de los pagos ya aplicados a las cuentas.',
                'destructive' => true,
                'schema' => $this->schema([
                    'id' => $this->int('Id del gasto fijo.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->delete($a),
            ],
            [
                'name' => 'fixed_expense_set_payment',
                'title' => 'Marcar gasto fijo como pagado',
                'description' => 'Marca un gasto fijo como pagado o impago para un mes. Al marcarlo pagado descuenta el importe de la cuenta indicada; al marcarlo impago lo devuelve. Es idempotente: volver a marcar lo mismo no duplica el movimiento.',
                'idempotent' => true,
                'schema' => $this->schema(array_merge($this->periodProps(), $this->accountProps(), [
                    'id' => $this->int('Id del gasto fijo.'),
                    'paid' => $this->bool('true para pagado, false para volver a impago. true por defecto.'),
                ]), ['id']),
                'handler' => fn (array $a) => $this->setPayment($a),
            ],
        ];
    }

    private function list(array $args): array
    {
        $month = $this->month($args);
        $year = $this->year($args);

        $query = FixedExpense::whereIn('user_id', $this->ctx->familyUserIds)
            ->with(['user', 'account', 'payments' => fn ($q) => $q->where('month', $month)->where('year', $year)]);

        if (isset($args['person']) || isset($args['user_id'])) {
            $query->where('user_id', $this->ctx->resolveUserId($args));
        }

        $expenses = $query->orderBy('due_day')->orderBy('name')->get()
            ->map(function (FixedExpense $e) {
                $payment = $e->payments->first();

                return [
                    'id' => $e->id,
                    'name' => $e->name,
                    'amount' => (float) $e->amount,
                    'currency' => $e->currency ?? 'ARS',
                    'amount_ars' => $this->ctx->toArs((float) $e->amount, $e->currency),
                    'due_day' => $e->due_day,
                    'category' => $e->category,
                    'account' => $e->account?->name,
                    'account_id' => $e->account_id,
                    'person' => $e->user?->name,
                    'paid' => (bool) ($payment?->paid),
                    'paid_date' => $payment?->paid_date?->toDateString(),
                    'notes' => $e->notes,
                ];
            });

        if ($this->boolArg($args, 'only_pending', false)) {
            $expenses = $expenses->where('paid', false)->values();
        }

        return [
            'period' => sprintf('%04d-%02d', $year, $month),
            'count' => $expenses->count(),
            'totals_ars' => [
                'paid' => round($expenses->where('paid', true)->sum('amount_ars'), 2),
                'pending' => round($expenses->where('paid', false)->sum('amount_ars'), 2),
                'total' => round($expenses->sum('amount_ars'), 2),
            ],
            'fixed_expenses' => $expenses->values(),
        ];
    }

    private function create(array $args): array
    {
        $currency = $this->currency($args);
        $amount = $this->amount($args);

        $expense = FixedExpense::create([
            'user_id' => $this->ctx->resolveUserId($args),
            'account_id' => $this->resolveAccountId($args),
            'name' => $this->required($args, 'name'),
            'amount' => $amount,
            'currency' => $currency,
            'amount_usd' => $this->ctx->toUsd($amount, $currency),
            'due_day' => isset($args['due_day']) ? (int) $args['due_day'] : null,
            'category' => $args['category'] ?? null,
            'notes' => $args['notes'] ?? null,
        ]);

        return [
            'ok' => true,
            'fixed_expense' => $expense->fresh()->toArray(),
            'message' => "Gasto fijo \"{$expense->name}\" creado por {$this->money($amount)} {$currency} al mes.",
        ];
    }

    private function update(array $args): array
    {
        /** @var FixedExpense $expense */
        $expense = $this->ctx->assertOwned(
            FixedExpense::find((int) $this->required($args, 'id')),
            'gasto fijo'
        );

        $fields = $this->only($args, ['name', 'category', 'notes']);

        if (isset($args['due_day'])) {
            $fields['due_day'] = (int) $args['due_day'];
        }

        $currency = array_key_exists('currency', $args)
            ? $this->currency($args)
            : ($expense->currency ?? 'ARS');

        $amount = array_key_exists('amount', $args)
            ? $this->amount($args)
            : (float) $expense->amount;

        $fields['currency'] = $currency;
        $fields['amount'] = $amount;
        $fields['amount_usd'] = $this->ctx->toUsd($amount, $currency);

        if ($this->boolArg($args, 'detach_account', false)) {
            $fields['account_id'] = null;
        } elseif (! empty($args['account_id']) || ! empty($args['account'])) {
            $fields['account_id'] = $this->resolveAccountId($args);
        }

        $expense->update($fields);

        return [
            'ok' => true,
            'fixed_expense' => $expense->fresh()->toArray(),
            'message' => "Gasto fijo \"{$expense->name}\" actualizado.",
            'warning' => 'Los pagos ya registrados conservan el importe con el que se pagaron.',
        ];
    }

    private function delete(array $args): array
    {
        /** @var FixedExpense $expense */
        $expense = $this->ctx->assertOwned(
            FixedExpense::find((int) $this->required($args, 'id')),
            'gasto fijo'
        );

        $name = $expense->name;
        $payments = $expense->payments()->count();
        $expense->delete();

        return [
            'ok' => true,
            'message' => "Gasto fijo \"{$name}\" eliminado junto con {$payments} pago(s) registrados.",
        ];
    }

    private function setPayment(array $args): array
    {
        /** @var FixedExpense $expense */
        $expense = $this->ctx->assertOwned(
            FixedExpense::find((int) $this->required($args, 'id')),
            'gasto fijo'
        );

        $month = $this->month($args);
        $year = $this->year($args);
        $wantPaid = $this->boolArg($args, 'paid', true);
        $currency = $expense->currency ?? 'ARS';

        $result = DB::transaction(function () use ($args, $expense, $month, $year, $wantPaid, $currency) {
            $payment = FixedExpensePayment::firstOrNew([
                'fixed_expense_id' => $expense->id,
                'month' => $month,
                'year' => $year,
            ]);

            $wasPaid = (bool) $payment->paid;

            if ($wasPaid === $wantPaid) {
                return ['changed' => false, 'payment' => $payment];
            }

            // Reverse the previous deduction, using the expense's current amount
            // so a stale stored figure can't restore a bogus balance.
            if ($wasPaid && $payment->account_id) {
                $this->finance->adjustAccount(
                    $payment->account_id,
                    (float) $expense->amount,
                    $currency,
                    '+'
                );
            }

            if ($wantPaid) {
                $accountId = $this->resolveAccountId($args) ?? $expense->account_id;
                $amount = (float) $expense->amount;

                $payment->paid = true;
                $payment->paid_date = now();
                $payment->amount_paid = $amount;
                $payment->amount_paid_usd = $this->ctx->toUsd($amount, $currency);
                $payment->account_id = $accountId;

                $this->finance->adjustAccount($accountId, $amount, $currency, '-');
            } else {
                $payment->paid = false;
                $payment->paid_date = null;
                $payment->amount_paid = null;
                $payment->amount_paid_usd = null;
            }

            $payment->save();

            return ['changed' => true, 'payment' => $payment];
        });

        $payment = $result['payment'];
        $period = sprintf('%04d-%02d', $year, $month);

        if (! $result['changed']) {
            return [
                'ok' => true,
                'changed' => false,
                'message' => "\"{$expense->name}\" ya figuraba como ".($wantPaid ? 'pagado' : 'impago')." en {$period}.",
            ];
        }

        $account = $payment->account_id ? \App\Models\Account::find($payment->account_id) : null;

        return [
            'ok' => true,
            'changed' => true,
            'period' => $period,
            'paid' => $wantPaid,
            'account' => $account ? [
                'id' => $account->id,
                'name' => $account->name,
                'balance' => (float) $account->balance,
                'currency' => $account->currency,
            ] : null,
            'message' => $wantPaid
                ? "\"{$expense->name}\" marcado como pagado en {$period}".($account ? " y descontado de \"{$account->name}\"" : '').'.'
                : "\"{$expense->name}\" vuelto a impago en {$period}".($account ? " y devuelto a \"{$account->name}\"" : '').'.',
        ];
    }
}
