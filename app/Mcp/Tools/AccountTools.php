<?php

namespace App\Mcp\Tools;

use App\Mcp\ToolError;
use App\Models\Account;
use App\Models\AccountRetention;
use App\Models\AccountTransfer;
use App\Models\CreditCardPayment;
use App\Models\Income;
use App\Models\SupermarketPurchase;
use App\Models\VariableExpense;
use Illuminate\Support\Facades\DB;

class AccountTools extends Tools
{
    public function tools(): array
    {
        return [
            [
                'name' => 'accounts_list',
                'title' => 'Listar cuentas',
                'description' => 'Cuentas de la familia (bancos, billeteras virtuales, efectivo) con saldo, monto retenido y saldo disponible.',
                'readOnly' => true,
                'schema' => $this->schema([
                    'person' => $this->str('Filtrar por titular (nombre).'),
                    'user_id' => $this->int('Filtrar por titular (id).'),
                    'type' => $this->str('Filtrar por tipo.', ['banco', 'billetera_virtual', 'efectivo', 'otro']),
                ]),
                'handler' => fn (array $a) => $this->list($a),
            ],
            [
                'name' => 'account_create',
                'title' => 'Crear cuenta',
                'description' => 'Crea una cuenta: banco, billetera virtual (Mercado Pago, DolarApp/ARQ, Deel), efectivo u otra. El saldo inicial se guarda tal cual y su equivalente en la otra moneda se calcula con la cotizacion de la familia.',
                'schema' => $this->schema(array_merge($this->personProps(), [
                    'name' => $this->str('Nombre de la cuenta (ej: Galicia Caja de Ahorro).'),
                    'type' => $this->str('Tipo de cuenta.', ['banco', 'billetera_virtual', 'efectivo', 'otro']),
                    'institution' => $this->str('Banco o entidad (ej: Banco Galicia, Mercado Pago).'),
                    'currency' => $this->currencyProp(),
                    'balance' => $this->num('Saldo inicial. 0 por defecto.'),
                    'color' => $this->str('Color hex para la UI (ej: #6366f1).'),
                    'icon' => $this->str('Nombre del icono.'),
                ]), ['name', 'type']),
                'handler' => fn (array $a) => $this->create($a),
            ],
            [
                'name' => 'account_update',
                'title' => 'Modificar cuenta',
                'description' => 'Modifica los datos de una cuenta. Solo cambia los campos que le pases. Si mandas "balance", el saldo se fija a ese valor (ajuste manual para conciliar); si no, el saldo lo siguen manejando los movimientos.',
                'schema' => $this->schema(array_merge($this->personProps(), [
                    'id' => $this->int('Id de la cuenta.'),
                    'name' => $this->str('Nuevo nombre.'),
                    'type' => $this->str('Nuevo tipo.', ['banco', 'billetera_virtual', 'efectivo', 'otro']),
                    'institution' => $this->str('Nueva entidad.'),
                    'currency' => $this->currencyProp(),
                    'balance' => $this->num('Fijar el saldo a este valor (ajuste manual).'),
                    'color' => $this->str('Color hex.'),
                    'icon' => $this->str('Icono.'),
                ]), ['id']),
                'handler' => fn (array $a) => $this->update($a),
            ],
            [
                'name' => 'account_delete',
                'title' => 'Eliminar cuenta',
                'description' => 'Elimina una cuenta. Los gastos e ingresos vinculados quedan sin cuenta (no se borran), pero las transferencias y retenciones de esa cuenta SI se borran. Operacion irreversible.',
                'destructive' => true,
                'schema' => $this->schema([
                    'id' => $this->int('Id de la cuenta a eliminar.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->delete($a),
            ],
            [
                'name' => 'account_recalculate',
                'title' => 'Recalcular saldo de una cuenta',
                'description' => 'Reconstruye el saldo de una cuenta desde su saldo inicial mas todos sus movimientos (ingresos, gastos, supermercado, pagos de resumen y transferencias). Sirve para corregir una cuenta que quedo desfasada. Devuelve el saldo anterior, el nuevo y la diferencia.',
                'idempotent' => true,
                'schema' => $this->schema([
                    'id' => $this->int('Id de la cuenta.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->recalculate($a),
            ],
            [
                'name' => 'account_movements',
                'title' => 'Movimientos de una cuenta',
                'description' => 'Extracto unificado de una cuenta: ingresos, gastos variables, gastos fijos pagados, compras de supermercado, pagos de resumen de tarjeta y transferencias entrantes y salientes, ordenado por fecha descendente.',
                'readOnly' => true,
                'schema' => $this->schema([
                    'id' => $this->int('Id de la cuenta.'),
                    'from' => $this->date('Desde esta fecha.'),
                    'to' => $this->date('Hasta esta fecha.'),
                    'limit' => $this->int('Maximo de movimientos (default 50).'),
                ], ['id']),
                'handler' => fn (array $a) => $this->movements($a),
            ],
            [
                'name' => 'retention_create',
                'title' => 'Registrar retencion',
                'description' => 'Registra plata retenida o congelada en una cuenta (ej: un cobro de PayPal en revision). No cambia el saldo, pero se descuenta del saldo disponible hasta que se libere.',
                'schema' => $this->schema([
                    'account_id' => $this->int('Cuenta donde esta retenida la plata.'),
                    'amount' => $this->num('Monto retenido.'),
                    'currency' => $this->currencyProp(),
                    'description' => $this->str('Motivo (ej: PayPal en revision).'),
                    'date' => $this->date('Fecha de la retencion. Hoy por defecto.'),
                    'notes' => $this->str('Notas.'),
                ], ['account_id', 'amount', 'description']),
                'handler' => fn (array $a) => $this->createRetention($a),
            ],
            [
                'name' => 'retention_release',
                'title' => 'Liberar retencion',
                'description' => 'Marca una retencion como liberada: deja de descontarse del saldo disponible.',
                'idempotent' => true,
                'schema' => $this->schema([
                    'id' => $this->int('Id de la retencion.'),
                    'date' => $this->date('Fecha de liberacion. Hoy por defecto.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->releaseRetention($a),
            ],
            [
                'name' => 'retention_delete',
                'title' => 'Eliminar retencion',
                'description' => 'Borra una retencion registrada por error.',
                'destructive' => true,
                'schema' => $this->schema([
                    'id' => $this->int('Id de la retencion.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->deleteRetention($a),
            ],
        ];
    }

    private function list(array $args): array
    {
        $query = Account::whereIn('user_id', $this->ctx->familyUserIds)->with(['user', 'activeRetentions']);

        if (isset($args['person']) || isset($args['user_id'])) {
            $query->where('user_id', $this->ctx->resolveUserId($args));
        }

        if (! empty($args['type'])) {
            $query->where('type', $args['type']);
        }

        $accounts = $query->orderBy('name')->get()->map(function (Account $a) {
            $frozen = $a->frozenAmount();

            return [
                'id' => $a->id,
                'name' => $a->name,
                'type' => $a->type,
                'institution' => $a->institution,
                'currency' => $a->currency,
                'balance' => (float) $a->balance,
                'balance_usd' => (float) $a->balance_usd,
                'frozen' => round($frozen, 2),
                'available' => round((float) $a->balance - $frozen, 2),
                'owner' => $a->user?->name,
                'owner_id' => $a->user_id,
                'active_retentions' => $a->activeRetentions->count(),
            ];
        });

        return [
            'usd_rate' => $this->ctx->usdRate,
            'count' => $accounts->count(),
            'accounts' => $accounts,
        ];
    }

    private function create(array $args): array
    {
        $this->assertPlanAllows('accounts');

        $currency = $this->currency($args);
        $balance = isset($args['balance']) ? $this->amount($args, 'balance') : 0.0;

        $account = Account::create([
            'user_id' => $this->ctx->resolveUserId($args),
            'name' => $this->required($args, 'name'),
            'type' => $this->required($args, 'type'),
            'institution' => $args['institution'] ?? null,
            'currency' => $currency,
            'balance' => $balance,
            'balance_usd' => $currency === 'USD' ? $balance : round($balance / $this->ctx->usdRate, 2),
            'opening_balance' => $balance,
            'color' => $args['color'] ?? '#6366f1',
            'icon' => $args['icon'] ?? null,
        ]);

        return [
            'ok' => true,
            'account' => $account->fresh()->toArray(),
            'message' => "Cuenta \"{$account->name}\" creada con saldo {$this->money((float) $account->balance)} {$account->currency}.",
        ];
    }

    private function update(array $args): array
    {
        $account = $this->ctx->account((int) $this->required($args, 'id'));

        $fields = $this->only($args, ['name', 'type', 'institution', 'color', 'icon']);

        if (isset($args['currency'])) {
            $fields['currency'] = $this->currency($args);
        }

        if (isset($args['user_id']) || isset($args['person'])) {
            $fields['user_id'] = $this->ctx->resolveUserId($args);
        }

        $account->fill($fields);

        // Balances are normally derived from movements; an explicit value here is
        // a manual reconciliation, same as the account form in the web app.
        if (array_key_exists('balance', $args) && $args['balance'] !== null) {
            $account->balance = $this->amount($args, 'balance');
            $this->finance->syncUsd($account);
            $account->anchorOpeningBalance();
        } elseif (isset($fields['currency'])) {
            $this->finance->syncUsd($account);
        }

        $account->save();

        return [
            'ok' => true,
            'account' => $account->fresh()->toArray(),
            'message' => "Cuenta \"{$account->name}\" actualizada.",
        ];
    }

    private function delete(array $args): array
    {
        $account = $this->ctx->account((int) $this->required($args, 'id'));
        $name = $account->name;

        $linked = [
            'incomes' => Income::where('account_id', $account->id)->count(),
            'variable_expenses' => VariableExpense::where('account_id', $account->id)->count(),
            'transfers' => AccountTransfer::where('from_account_id', $account->id)
                ->orWhere('to_account_id', $account->id)->count(),
        ];

        $account->delete();

        return [
            'ok' => true,
            'message' => "Cuenta \"{$name}\" eliminada.",
            'detached_or_deleted' => $linked,
        ];
    }

    private function recalculate(array $args): array
    {
        $account = $this->ctx->account((int) $this->required($args, 'id'));

        $before = (float) $account->balance;
        $account->recalculateBalance();
        $after = (float) $account->fresh()->balance;

        return [
            'ok' => true,
            'account' => ['id' => $account->id, 'name' => $account->name, 'currency' => $account->currency],
            'opening_balance' => (float) $account->opening_balance,
            'movements_total' => $account->movementsTotal(),
            'previous_balance' => $before,
            'new_balance' => $after,
            'difference' => round($after - $before, 2),
            'message' => $after === $before
                ? "El saldo de \"{$account->name}\" ya estaba correcto: {$this->money($after)} {$account->currency}."
                : sprintf(
                    'Saldo de "%s" corregido de %s a %s %s (diferencia %s).',
                    $account->name,
                    $this->money($before),
                    $this->money($after),
                    $account->currency,
                    $this->money(round($after - $before, 2))
                ),
        ];
    }

    private function movements(array $args): array
    {
        $account = $this->ctx->account((int) $this->required($args, 'id'));
        $movements = collect();

        Income::where('account_id', $account->id)->with('user')->get()
            ->each(fn ($i) => $movements->push([
                'id' => 'income-'.$i->id,
                'record_id' => $i->id,
                'date' => $i->date?->toDateString(),
                'description' => $i->description ?: $i->source,
                'type' => 'income',
                'direction' => '+',
                'amount' => (float) $i->amount,
                'currency' => $i->currency ?? 'ARS',
                'amount_ars' => $this->ctx->toArs((float) $i->amount, $i->currency),
                'person' => $i->user?->name,
            ]));

        VariableExpense::where('account_id', $account->id)->with('user')->get()
            ->each(fn ($e) => $movements->push([
                'id' => 'var-'.$e->id,
                'record_id' => $e->id,
                'date' => $e->date?->toDateString(),
                'description' => $e->description,
                'type' => 'variable_expense',
                'direction' => '-',
                'amount' => (float) $e->amount,
                'currency' => $e->currency ?? 'ARS',
                'amount_ars' => $this->ctx->toArs((float) $e->amount, $e->currency),
                'category' => $e->category,
                'necessary' => (bool) $e->is_necessary,
                'person' => $e->user?->name,
            ]));

        DB::table('fixed_expense_payments')
            ->join('fixed_expenses', 'fixed_expenses.id', '=', 'fixed_expense_payments.fixed_expense_id')
            ->where('fixed_expense_payments.account_id', $account->id)
            ->where('fixed_expense_payments.paid', true)
            ->select(
                'fixed_expense_payments.*',
                'fixed_expenses.name as expense_name',
                'fixed_expenses.category',
                'fixed_expenses.currency'
            )
            ->get()
            ->each(fn ($p) => $movements->push([
                'id' => 'fixed-'.$p->id,
                'record_id' => $p->fixed_expense_id,
                'date' => $p->paid_date ?: sprintf('%04d-%02d-01', $p->year, $p->month),
                'description' => $p->expense_name,
                'type' => 'fixed_expense',
                'direction' => '-',
                'amount' => (float) $p->amount_paid,
                'currency' => $p->currency ?? 'ARS',
                'amount_ars' => $this->ctx->toArs((float) $p->amount_paid, $p->currency),
                'category' => $p->category,
            ]));

        SupermarketPurchase::where('account_id', $account->id)->get()
            ->each(fn ($s) => $movements->push([
                'id' => 'super-'.$s->id,
                'record_id' => $s->id,
                'date' => $s->date?->toDateString(),
                'description' => $s->store ?: 'Compra supermercado',
                'type' => 'supermarket',
                'direction' => '-',
                'amount' => (float) $s->total,
                'currency' => 'ARS',
                'amount_ars' => (float) $s->total,
            ]));

        AccountTransfer::where('from_account_id', $account->id)->with('toAccount')->get()
            ->each(fn ($t) => $movements->push([
                'id' => 'transfer-out-'.$t->id,
                'record_id' => $t->id,
                'date' => $t->transferred_at?->toDateString(),
                'description' => 'Transferencia a '.($t->toAccount?->name ?? '?'),
                'type' => 'transfer_out',
                'direction' => '-',
                'amount' => (float) $t->amount,
                'commission' => (float) $t->commission,
                'currency' => $account->currency,
                'amount_ars' => $this->ctx->toArs((float) $t->amount, $account->currency),
            ]));

        AccountTransfer::where('to_account_id', $account->id)->with('fromAccount')->get()
            ->each(fn ($t) => $movements->push([
                'id' => 'transfer-in-'.$t->id,
                'record_id' => $t->id,
                'date' => $t->transferred_at?->toDateString(),
                'description' => 'Transferencia desde '.($t->fromAccount?->name ?? '?'),
                'type' => 'transfer_in',
                'direction' => '+',
                'amount' => (float) $t->amount_received,
                'currency' => $account->currency,
                'amount_ars' => $this->ctx->toArs((float) $t->amount_received, $account->currency),
            ]));

        CreditCardPayment::where('account_id', $account->id)->with('creditCard')->get()
            ->each(fn ($p) => $movements->push([
                'id' => 'cc-payment-'.$p->id,
                'record_id' => $p->id,
                'date' => $p->paid_at?->toDateString()
                    ?? sprintf('%04d-%02d-01', $p->year, $p->month),
                'description' => 'Pago resumen '.($p->creditCard?->name ?? 'tarjeta')
                    .sprintf(' (%02d/%04d)', $p->month, $p->year),
                'type' => 'credit_card_payment',
                'direction' => '-',
                'amount' => $this->finance->inAccountCurrency($account, (float) $p->amount, $p->currency ?? 'ARS'),
                'currency' => $account->currency,
                'amount_ars' => $this->ctx->toArs((float) $p->amount, $p->currency ?? 'ARS'),
                'category' => 'Tarjeta de credito',
            ]));

        if (! empty($args['from'])) {
            $from = $this->dateArg($args, 'from');
            $movements = $movements->filter(fn ($m) => $m['date'] && $m['date'] >= $from);
        }

        if (! empty($args['to'])) {
            $to = $this->dateArg($args, 'to');
            $movements = $movements->filter(fn ($m) => $m['date'] && $m['date'] <= $to);
        }

        $all = $movements->sortByDesc('date')->values();
        $limit = $this->limit($args, 50);
        $frozen = $account->frozenAmount();

        return [
            'account' => [
                'id' => $account->id,
                'name' => $account->name,
                'currency' => $account->currency,
                'balance' => (float) $account->balance,
                'frozen' => round($frozen, 2),
                'available' => round((float) $account->balance - $frozen, 2),
            ],
            'totals' => [
                'in' => round($all->where('direction', '+')->sum('amount_ars'), 2),
                'out' => round($all->where('direction', '-')->sum('amount_ars'), 2),
            ],
            'count' => $all->count(),
            'showing' => min($limit, $all->count()),
            'movements' => $all->take($limit)->values(),
        ];
    }

    private function createRetention(array $args): array
    {
        $account = $this->ctx->account((int) $this->required($args, 'account_id'));

        $retention = AccountRetention::create([
            'account_id' => $account->id,
            'amount' => $this->amount($args),
            'currency' => $this->currency($args),
            'description' => $this->required($args, 'description'),
            'date' => $this->dateArg($args),
            'notes' => $args['notes'] ?? null,
        ]);

        return [
            'ok' => true,
            'retention' => $retention->toArray(),
            'account_available' => round((float) $account->balance - $account->fresh()->frozenAmount(), 2),
            'message' => "Retencion de {$this->money((float) $retention->amount)} {$retention->currency} registrada en \"{$account->name}\".",
        ];
    }

    private function releaseRetention(array $args): array
    {
        $retention = AccountRetention::find((int) $this->required($args, 'id'));

        if (! $retention) {
            throw new ToolError('No existe esa retencion.');
        }

        $this->ctx->account($retention->account_id);

        if ($retention->released_at) {
            return [
                'ok' => true,
                'message' => 'Esa retencion ya estaba liberada el '.$retention->released_at->toDateString().'.',
            ];
        }

        $retention->update(['released_at' => $this->dateArg($args)]);

        return [
            'ok' => true,
            'retention' => $retention->fresh()->toArray(),
            'message' => "Retencion \"{$retention->description}\" liberada.",
        ];
    }

    private function deleteRetention(array $args): array
    {
        $retention = AccountRetention::find((int) $this->required($args, 'id'));

        if (! $retention) {
            throw new ToolError('No existe esa retencion.');
        }

        $this->ctx->account($retention->account_id);
        $description = $retention->description;
        $retention->delete();

        return ['ok' => true, 'message' => "Retencion \"{$description}\" eliminada."];
    }
}
