<?php

namespace App\Mcp\Tools;

use App\Mcp\ToolError;
use App\Models\CreditCard;
use App\Models\CreditCardExpense;
use App\Models\CreditCardPayment;
use Illuminate\Support\Facades\DB;

class CreditCardTools extends Tools
{
    public function tools(): array
    {
        return [
            [
                'name' => 'credit_cards_list',
                'title' => 'Listar tarjetas',
                'description' => 'Tarjetas de credito de la familia con limite, consumo en cuotas del periodo, disponible, dia de cierre y de vencimiento.',
                'readOnly' => true,
                'schema' => $this->schema([
                    'person' => $this->str('Filtrar por titular (nombre).'),
                    'user_id' => $this->int('Filtrar por titular (id).'),
                ]),
                'handler' => fn (array $a) => $this->list($a),
            ],
            [
                'name' => 'credit_card_create',
                'title' => 'Crear tarjeta',
                'description' => 'Da de alta una tarjeta de credito. El limite se guarda en ARS.',
                'schema' => $this->schema(array_merge($this->personProps(), [
                    'name' => $this->str('Nombre de la tarjeta (ej: Visa Galicia).'),
                    'brand' => $this->str('Marca.', ['visa', 'mastercard', 'amex', 'naranja', 'cabal', 'otro']),
                    'last_four' => $this->str('Ultimos 4 digitos.'),
                    'bank' => $this->str('Banco emisor.'),
                    'limit_amount' => $this->num('Limite de compra en ARS.'),
                    'closing_day' => $this->int('Dia de cierre del resumen (1-31).'),
                    'due_day' => $this->int('Dia de vencimiento del pago (1-31).'),
                    'account_id' => $this->int('Cuenta desde la que se paga el resumen.'),
                    'account' => $this->str('Nombre de la cuenta de pago.'),
                    'color' => $this->str('Color hex para la UI.'),
                ]), ['name', 'brand']),
                'handler' => fn (array $a) => $this->create($a),
            ],
            [
                'name' => 'credit_card_update',
                'title' => 'Modificar tarjeta',
                'description' => 'Cambia datos de una tarjeta: limite, dias de cierre y vencimiento, cuenta de pago, etc.',
                'schema' => $this->schema(array_merge($this->personProps(), [
                    'id' => $this->int('Id de la tarjeta.'),
                    'name' => $this->str('Nuevo nombre.'),
                    'brand' => $this->str('Nueva marca.', ['visa', 'mastercard', 'amex', 'naranja', 'cabal', 'otro']),
                    'last_four' => $this->str('Ultimos 4 digitos.'),
                    'bank' => $this->str('Banco emisor.'),
                    'limit_amount' => $this->num('Nuevo limite en ARS.'),
                    'closing_day' => $this->int('Dia de cierre.'),
                    'due_day' => $this->int('Dia de vencimiento.'),
                    'account_id' => $this->int('Cuenta de pago.'),
                    'account' => $this->str('Nombre de la cuenta de pago.'),
                    'color' => $this->str('Color hex.'),
                ]), ['id']),
                'handler' => fn (array $a) => $this->update($a),
            ],
            [
                'name' => 'credit_card_delete',
                'title' => 'Eliminar tarjeta',
                'description' => 'Borra una tarjeta junto con todos sus consumos y pagos de resumen registrados. Irreversible.',
                'destructive' => true,
                'schema' => $this->schema([
                    'id' => $this->int('Id de la tarjeta.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->delete($a),
            ],
            [
                'name' => 'credit_card_statement',
                'title' => 'Resumen de tarjeta',
                'description' => 'Estado de una tarjeta: consumos con su progreso de cuotas, total de las cuotas que vencen en el mes consultado, limite disponible e historial de pagos de resumen.',
                'readOnly' => true,
                'schema' => $this->schema(array_merge($this->periodProps(), [
                    'id' => $this->int('Id de la tarjeta.'),
                ]), ['id']),
                'handler' => fn (array $a) => $this->statement($a),
            ],
            [
                'name' => 'credit_card_expense_create',
                'title' => 'Registrar consumo de tarjeta',
                'description' => 'Registra una compra con tarjeta. El monto es el total de la compra; la cuota se calcula como monto dividido cantidad de cuotas. No toca el saldo de ninguna cuenta: eso pasa cuando se paga el resumen con credit_card_pay_statement.',
                'schema' => $this->schema([
                    'credit_card_id' => $this->int('Id de la tarjeta.'),
                    'description' => $this->str('Que se compro.'),
                    'amount' => $this->num('Monto total de la compra (no el de la cuota).'),
                    'currency' => $this->currencyProp(),
                    'total_installments' => $this->int('Cantidad de cuotas. 1 por defecto.'),
                    'current_installment' => $this->int('Cuota que se esta pagando. 1 por defecto.'),
                    'purchase_date' => $this->date('Fecha de la compra. Hoy por defecto.'),
                    'category' => $this->str('Categoria.'),
                ], ['credit_card_id', 'description', 'amount']),
                'handler' => fn (array $a) => $this->createExpense($a),
            ],
            [
                'name' => 'credit_card_expenses_create_bulk',
                'title' => 'Registrar varios consumos de tarjeta',
                'description' => 'Carga varios consumos en una tarjeta de una sola vez, por ejemplo al pasar un resumen completo. Todo en una transaccion.',
                'schema' => $this->schema([
                    'credit_card_id' => $this->int('Tarjeta donde se cargan los consumos.'),
                    'items' => [
                        'type' => 'array',
                        'description' => 'Lista de consumos.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'description' => $this->str('Que se compro.'),
                                'amount' => $this->num('Monto total de la compra.'),
                                'currency' => $this->currencyProp(),
                                'total_installments' => $this->int('Cantidad de cuotas.'),
                                'current_installment' => $this->int('Cuota actual.'),
                                'purchase_date' => $this->date('Fecha de compra.'),
                                'category' => $this->str('Categoria.'),
                            ],
                            'required' => ['description', 'amount'],
                            'additionalProperties' => false,
                        ],
                    ],
                    'purchase_date' => $this->date('Fecha por defecto.'),
                    'currency' => $this->currencyProp(),
                    'category' => $this->str('Categoria por defecto.'),
                ], ['credit_card_id', 'items']),
                'handler' => fn (array $a) => $this->createExpensesBulk($a),
            ],
            [
                'name' => 'credit_card_expenses_list',
                'title' => 'Listar consumos de tarjeta',
                'description' => 'Consumos cargados en las tarjetas de la familia, con cuotas pagadas y restantes.',
                'readOnly' => true,
                'schema' => $this->schema([
                    'credit_card_id' => $this->int('Filtrar por tarjeta.'),
                    'from' => $this->date('Compras desde esta fecha.'),
                    'to' => $this->date('Compras hasta esta fecha.'),
                    'search' => $this->str('Buscar en la descripcion.'),
                    'only_active' => $this->bool('true para traer solo los que todavia tienen cuotas pendientes.'),
                    'limit' => $this->int('Maximo de resultados (default 100).'),
                ]),
                'handler' => fn (array $a) => $this->listExpenses($a),
            ],
            [
                'name' => 'credit_card_expense_update',
                'title' => 'Modificar consumo de tarjeta',
                'description' => 'Corrige un consumo de tarjeta. La cuota se recalcula sola a partir del monto y la cantidad de cuotas. Tambien sirve para avanzar la cuota actual.',
                'schema' => $this->schema([
                    'id' => $this->int('Id del consumo.'),
                    'description' => $this->str('Nueva descripcion.'),
                    'amount' => $this->num('Nuevo monto total.'),
                    'currency' => $this->currencyProp(),
                    'total_installments' => $this->int('Nueva cantidad de cuotas.'),
                    'current_installment' => $this->int('Nueva cuota actual.'),
                    'purchase_date' => $this->date('Nueva fecha de compra.'),
                    'category' => $this->str('Nueva categoria.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->updateExpense($a),
            ],
            [
                'name' => 'credit_card_expense_delete',
                'title' => 'Eliminar consumo de tarjeta',
                'description' => 'Borra un consumo de tarjeta.',
                'destructive' => true,
                'schema' => $this->schema([
                    'id' => $this->int('Id del consumo.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->deleteExpense($a),
            ],
            [
                'name' => 'credit_card_pay_statement',
                'title' => 'Pagar resumen de tarjeta',
                'description' => 'Registra el pago del resumen de un mes: suma las cuotas que vencen en ese mes y descuenta ese total de la cuenta elegida. Si ese mes ya estaba pagado, devuelve error en lugar de duplicar; para revertirlo usa credit_card_unpay_statement.',
                'schema' => $this->schema(array_merge($this->periodProps(), [
                    'credit_card_id' => $this->int('Id de la tarjeta.'),
                    'account_id' => $this->int('Cuenta desde la que se paga. Si se omite, la cuenta de pago de la tarjeta.'),
                    'account' => $this->str('Nombre de la cuenta de pago.'),
                ]), ['credit_card_id']),
                'handler' => fn (array $a) => $this->payStatement($a),
            ],
            [
                'name' => 'credit_card_unpay_statement',
                'title' => 'Revertir pago de resumen',
                'description' => 'Borra el pago de resumen de un mes y le devuelve el saldo a la cuenta de la que habia salido.',
                'destructive' => true,
                'schema' => $this->schema(array_merge($this->periodProps(), [
                    'credit_card_id' => $this->int('Id de la tarjeta.'),
                ]), ['credit_card_id']),
                'handler' => fn (array $a) => $this->unpayStatement($a),
            ],
        ];
    }

    private function card(int $id): CreditCard
    {
        $card = CreditCard::with('expenses')->find($id);

        if (! $card || ! in_array((int) $card->user_id, $this->ctx->familyUserIds, true)) {
            throw new ToolError("No existe la tarjeta {$id} en tu familia.");
        }

        return $card;
    }

    private function list(array $args): array
    {
        $query = CreditCard::whereIn('user_id', $this->ctx->familyUserIds)
            ->with(['expenses', 'user', 'account']);

        if (isset($args['person']) || isset($args['user_id'])) {
            $query->where('user_id', $this->ctx->resolveUserId($args));
        }

        $cards = $query->orderBy('name')->get()->map(function (CreditCard $c) {
            $used = $this->finance->cardUsedArs($c);

            return [
                'id' => $c->id,
                'name' => $c->name,
                'brand' => $c->brand,
                'last_four' => $c->last_four,
                'bank' => $c->bank,
                'limit_ars' => (float) $c->limit_amount,
                'installments_due_ars' => $used,
                'available_ars' => round((float) $c->limit_amount - $used, 2),
                'closing_day' => $c->closing_day,
                'due_day' => $c->due_day,
                'pay_from_account' => $c->account?->name,
                'pay_from_account_id' => $c->account_id,
                'expenses_count' => $c->expenses->count(),
                'owner' => $c->user?->name,
            ];
        });

        return ['count' => $cards->count(), 'credit_cards' => $cards];
    }

    private function create(array $args): array
    {
        $this->assertPlanAllows('credit_cards');

        $limit = isset($args['limit_amount']) ? $this->amount($args, 'limit_amount') : 0.0;

        $card = CreditCard::create([
            'user_id' => $this->ctx->resolveUserId($args),
            'account_id' => $this->resolveAccountId($args),
            'name' => $this->required($args, 'name'),
            'brand' => $this->required($args, 'brand'),
            'last_four' => $args['last_four'] ?? null,
            'bank' => $args['bank'] ?? null,
            'limit_amount' => $limit,
            'limit_amount_usd' => round($limit / $this->ctx->usdRate, 2),
            'closing_day' => isset($args['closing_day']) ? (int) $args['closing_day'] : null,
            'due_day' => isset($args['due_day']) ? (int) $args['due_day'] : null,
            'color' => $args['color'] ?? '#8b5cf6',
        ]);

        return [
            'ok' => true,
            'credit_card' => $card->fresh()->toArray(),
            'message' => "Tarjeta \"{$card->name}\" creada con limite {$this->money($limit)} ARS.",
        ];
    }

    private function update(array $args): array
    {
        $card = $this->card((int) $this->required($args, 'id'));

        $fields = $this->only($args, ['name', 'brand', 'last_four', 'bank', 'color']);

        if (isset($args['closing_day'])) {
            $fields['closing_day'] = (int) $args['closing_day'];
        }

        if (isset($args['due_day'])) {
            $fields['due_day'] = (int) $args['due_day'];
        }

        if (array_key_exists('limit_amount', $args)) {
            $limit = $this->amount($args, 'limit_amount');
            $fields['limit_amount'] = $limit;
            $fields['limit_amount_usd'] = round($limit / $this->ctx->usdRate, 2);
        }

        if (! empty($args['account_id']) || ! empty($args['account'])) {
            $fields['account_id'] = $this->resolveAccountId($args);
        }

        if (isset($args['user_id']) || isset($args['person'])) {
            $fields['user_id'] = $this->ctx->resolveUserId($args);
        }

        $card->update($fields);

        return [
            'ok' => true,
            'credit_card' => $card->fresh()->toArray(),
            'message' => "Tarjeta \"{$card->name}\" actualizada.",
        ];
    }

    private function delete(array $args): array
    {
        $card = $this->card((int) $this->required($args, 'id'));
        $name = $card->name;
        $expenses = $card->expenses->count();
        $payments = $card->payments()->count();

        $card->delete();

        return [
            'ok' => true,
            'message' => "Tarjeta \"{$name}\" eliminada con {$expenses} consumo(s) y {$payments} pago(s) de resumen.",
            'warning' => 'Los saldos de cuentas ya afectados por pagos de resumen no se revirtieron.',
        ];
    }

    private function statement(array $args): array
    {
        $card = $this->card((int) $this->required($args, 'id'));

        $expenses = $card->expenses->sortByDesc('purchase_date')->values()
            ->map(fn (CreditCardExpense $e) => $this->describeExpense($e));

        $month = $this->month($args);
        $year = $this->year($args);
        $installments = $this->finance->creditCardStatementTotal($card, $month, $year);

        $payments = $card->payments()->orderByDesc('year')->orderByDesc('month')->get()
            ->map(fn (CreditCardPayment $p) => [
                'id' => $p->id,
                'period' => sprintf('%04d-%02d', $p->year, $p->month),
                'amount' => (float) $p->amount,
                'currency' => $p->currency,
                'account_id' => $p->account_id,
                'paid_at' => $p->paid_at?->toDateTimeString(),
            ]);

        return [
            'card' => [
                'id' => $card->id,
                'name' => $card->name,
                'brand' => $card->brand,
                'last_four' => $card->last_four,
                'limit_ars' => (float) $card->limit_amount,
                'closing_day' => $card->closing_day,
                'due_day' => $card->due_day,
                'pay_from_account_id' => $card->account_id,
            ],
            'period' => sprintf('%04d-%02d', $year, $month),
            'installments_due_ars' => $installments,
            'available_ars' => round((float) $card->limit_amount - $installments, 2),
            'remaining_debt_ars' => round($expenses->sum('amount_remaining_ars'), 2),
            'expenses' => $expenses,
            'payments' => $payments,
        ];
    }

    private function createExpense(array $args): array
    {
        $card = $this->card((int) $this->required($args, 'credit_card_id'));
        $expense = $this->persistExpense($card, $args);

        return [
            'ok' => true,
            'expense' => $this->describeExpense($expense),
            'card_installments_due_ars' => $this->finance->cardUsedArs($card->fresh('expenses')),
            'message' => sprintf(
                'Consumo "%s" de %s %s en %d cuota(s) de %s cargado en "%s".',
                $expense->description,
                $this->money((float) $expense->amount),
                $expense->currency ?? 'ARS',
                $expense->total_installments,
                $this->money((float) $expense->installment_amount),
                $card->name
            ),
        ];
    }

    private function createExpensesBulk(array $args): array
    {
        $card = $this->card((int) $this->required($args, 'credit_card_id'));
        $items = $this->required($args, 'items');

        if (! is_array($items) || $items === []) {
            throw new ToolError('"items" debe ser una lista con al menos un consumo.');
        }

        $defaults = $this->only($args, ['purchase_date', 'currency', 'category']);

        $created = DB::transaction(function () use ($card, $items, $defaults) {
            $created = [];

            foreach ($items as $index => $item) {
                if (! is_array($item)) {
                    throw new ToolError('Cada item debe ser un objeto con description y amount.');
                }

                try {
                    $created[] = $this->persistExpense($card, array_merge($defaults, $item));
                } catch (ToolError $e) {
                    throw new ToolError('Item '.($index + 1).': '.$e->getMessage());
                }
            }

            return $created;
        });

        $totalArs = array_sum(array_map(
            fn (CreditCardExpense $e) => $this->ctx->toArs((float) $e->amount, $e->currency),
            $created
        ));

        return [
            'ok' => true,
            'created' => count($created),
            'total_ars' => round($totalArs, 2),
            'expenses' => array_map(fn ($e) => $this->describeExpense($e), $created),
            'card_installments_due_ars' => $this->finance->cardUsedArs($card->fresh('expenses')),
            'message' => sprintf(
                'Cargue %d consumo%s en "%s" por %s ARS.',
                count($created),
                count($created) === 1 ? '' : 's',
                $card->name,
                $this->money($totalArs)
            ),
        ];
    }

    private function persistExpense(CreditCard $card, array $args): CreditCardExpense
    {
        $currency = $this->currency($args);
        $amount = $this->amount($args);
        $total = max(1, (int) ($args['total_installments'] ?? 1));
        $current = max(1, (int) ($args['current_installment'] ?? 1));

        if ($current > $total) {
            throw new ToolError("La cuota actual ({$current}) no puede ser mayor que el total de cuotas ({$total}).");
        }

        return CreditCardExpense::create([
            'credit_card_id' => $card->id,
            'user_id' => $card->user_id,
            'description' => $this->required($args, 'description'),
            'amount' => $amount,
            'currency' => $currency,
            'amount_usd' => $this->ctx->toUsd($amount, $currency),
            'total_installments' => $total,
            'current_installment' => $current,
            'installment_amount' => round($amount / $total, 2),
            'purchase_date' => $this->dateArg($args, 'purchase_date'),
            'category' => $args['category'] ?? null,
        ])->fresh();
    }

    private function listExpenses(array $args): array
    {
        $cardIds = CreditCard::whereIn('user_id', $this->ctx->familyUserIds)->pluck('id');

        $query = CreditCardExpense::whereIn('credit_card_id', $cardIds)->with('creditCard');

        if (! empty($args['credit_card_id'])) {
            $query->where('credit_card_id', $this->card((int) $args['credit_card_id'])->id);
        }

        if (! empty($args['from'])) {
            $query->where('purchase_date', '>=', $this->dateArg($args, 'from'));
        }

        if (! empty($args['to'])) {
            $query->where('purchase_date', '<=', $this->dateArg($args, 'to'));
        }

        if (! empty($args['search'])) {
            $query->where('description', 'like', '%'.$args['search'].'%');
        }

        if ($this->boolArg($args, 'only_active', false)) {
            $query->whereColumn('current_installment', '<=', 'total_installments');
        }

        $rows = $query->orderByDesc('purchase_date')->orderByDesc('id')
            ->limit($this->limit($args, 100))
            ->get()
            ->map(fn (CreditCardExpense $e) => $this->describeExpense($e));

        return [
            'count' => $rows->count(),
            'totals_ars' => [
                'purchased' => round($rows->sum('amount_ars'), 2),
                'installment_total' => round($rows->sum('installment_ars'), 2),
                'remaining_debt' => round($rows->sum('amount_remaining_ars'), 2),
            ],
            'expenses' => $rows,
        ];
    }

    private function updateExpense(array $args): array
    {
        $expense = CreditCardExpense::find((int) $this->required($args, 'id'));

        if (! $expense) {
            throw new ToolError('No existe ese consumo.');
        }

        $this->card($expense->credit_card_id);

        $fields = $this->only($args, ['description', 'category']);

        $currency = array_key_exists('currency', $args)
            ? $this->currency($args)
            : ($expense->currency ?? 'ARS');

        $amount = array_key_exists('amount', $args)
            ? $this->amount($args)
            : (float) $expense->amount;

        $total = isset($args['total_installments'])
            ? max(1, (int) $args['total_installments'])
            : (int) $expense->total_installments;

        $current = isset($args['current_installment'])
            ? max(1, (int) $args['current_installment'])
            : (int) $expense->current_installment;

        if ($current > $total) {
            throw new ToolError("La cuota actual ({$current}) no puede ser mayor que el total de cuotas ({$total}).");
        }

        $fields['currency'] = $currency;
        $fields['amount'] = $amount;
        $fields['amount_usd'] = $this->ctx->toUsd($amount, $currency);
        $fields['total_installments'] = $total;
        $fields['current_installment'] = $current;
        $fields['installment_amount'] = round($amount / $total, 2);

        if (! empty($args['purchase_date'])) {
            $fields['purchase_date'] = $this->dateArg($args, 'purchase_date');
        }

        $expense->update($fields);

        return [
            'ok' => true,
            'expense' => $this->describeExpense($expense->fresh()),
            'message' => "Consumo \"{$expense->description}\" actualizado.",
        ];
    }

    private function deleteExpense(array $args): array
    {
        $expense = CreditCardExpense::find((int) $this->required($args, 'id'));

        if (! $expense) {
            throw new ToolError('No existe ese consumo.');
        }

        $this->card($expense->credit_card_id);
        $description = $expense->description;
        $expense->delete();

        return ['ok' => true, 'message' => "Consumo \"{$description}\" eliminado."];
    }

    private function payStatement(array $args): array
    {
        $card = $this->card((int) $this->required($args, 'credit_card_id'));
        $month = $this->month($args);
        $year = $this->year($args);

        $existing = CreditCardPayment::where('credit_card_id', $card->id)
            ->where('month', $month)->where('year', $year)->first();

        if ($existing) {
            throw new ToolError(sprintf(
                'El resumen de %04d-%02d ya estaba pagado (%s ARS). Usa credit_card_unpay_statement si lo querés revertir.',
                $year,
                $month,
                $this->money((float) $existing->amount)
            ));
        }

        $accountId = $this->resolveAccountId($args) ?? $card->account_id;

        if (! $accountId) {
            throw new ToolError('Indica desde que cuenta se paga (account_id o account), o asignale una cuenta de pago a la tarjeta.');
        }

        $account = $this->ctx->account($accountId);
        $total = $this->finance->creditCardStatementTotal($card, $month, $year);

        if ($total <= 0) {
            throw new ToolError(sprintf(
                'La tarjeta no tiene cuotas que venzan en %04d-%02d.',
                $year,
                $month
            ));
        }

        $payment = $this->finance->payCreditCardStatement($card, $account, $month, $year);

        return [
            'ok' => true,
            'payment' => $payment->toArray(),
            'account' => [
                'id' => $account->id,
                'name' => $account->name,
                'balance' => (float) $account->fresh()->balance,
                'currency' => $account->currency,
            ],
            'message' => sprintf(
                'Pagaste el resumen de "%s" de %04d-%02d por %s ARS desde "%s".',
                $card->name,
                $year,
                $month,
                $this->money((float) $payment->amount),
                $account->name
            ),
        ];
    }

    private function unpayStatement(array $args): array
    {
        $card = $this->card((int) $this->required($args, 'credit_card_id'));
        $month = $this->month($args);
        $year = $this->year($args);

        $payment = CreditCardPayment::where('credit_card_id', $card->id)
            ->where('month', $month)->where('year', $year)->first();

        if (! $payment) {
            throw new ToolError(sprintf('No hay un pago registrado para %04d-%02d en esa tarjeta.', $year, $month));
        }

        $amount = (float) $payment->amount;
        $this->finance->reverseCreditCardPayment($payment);

        return [
            'ok' => true,
            'message' => sprintf(
                'Revertí el pago del resumen de "%s" de %04d-%02d (%s ARS); el saldo volvió a la cuenta.',
                $card->name,
                $year,
                $month,
                $this->money($amount)
            ),
        ];
    }

    private function describeExpense(CreditCardExpense $e): array
    {
        $paid = max(0, (int) $e->current_installment - 1);
        $remaining = (int) $e->total_installments - $paid;
        $currency = $e->currency ?? 'ARS';

        return [
            'id' => $e->id,
            'credit_card_id' => $e->credit_card_id,
            'card' => $e->creditCard?->name,
            'purchase_date' => $e->purchase_date?->toDateString(),
            'description' => $e->description,
            'amount' => (float) $e->amount,
            'currency' => $currency,
            'amount_ars' => $this->ctx->toArs((float) $e->amount, $currency),
            'installments' => "{$e->current_installment}/{$e->total_installments}",
            'installment_amount' => (float) $e->installment_amount,
            'installment_ars' => $this->ctx->toArs((float) $e->installment_amount, $currency),
            'paid_installments' => $paid,
            'remaining_installments' => $remaining,
            'amount_remaining_ars' => round(
                $this->ctx->toArs((float) $e->installment_amount, $currency) * $remaining,
                2
            ),
            'category' => $e->category,
        ];
    }
}
