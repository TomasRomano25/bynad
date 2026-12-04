<?php

namespace App\Mcp\Tools;

use App\Mcp\ToolError;
use App\Models\Account;
use App\Models\AccountTransfer;

class TransferTools extends Tools
{
    public function tools(): array
    {
        return [
            [
                'name' => 'transfer_create',
                'title' => 'Transferir entre cuentas',
                'description' => 'Mueve plata de una cuenta a otra y ajusta los dos saldos. La comision se la queda el intermediario: la cuenta origen pierde el monto completo y la destino recibe monto menos comision. Si las cuentas tienen monedas distintas, la conversion usa la cotizacion de la familia.',
                'schema' => $this->schema([
                    'from_account_id' => $this->int('Cuenta de origen.'),
                    'to_account_id' => $this->int('Cuenta de destino.'),
                    'amount' => $this->num('Monto que sale de la cuenta origen, en la moneda de esa cuenta.'),
                    'commission' => $this->num('Comision retenida por el intermediario. 0 por defecto.'),
                    'notes' => $this->str('Nota de la transferencia.'),
                    'date' => $this->date('Fecha de la transferencia. Hoy por defecto.'),
                ], ['from_account_id', 'to_account_id', 'amount']),
                'handler' => fn (array $a) => $this->create($a),
            ],
            [
                'name' => 'transfers_list',
                'title' => 'Listar transferencias',
                'description' => 'Transferencias entre cuentas de la familia, de la mas reciente a la mas antigua.',
                'readOnly' => true,
                'schema' => $this->schema([
                    'account_id' => $this->int('Solo las que entran o salen de esta cuenta.'),
                    'from' => $this->date('Desde esta fecha.'),
                    'to' => $this->date('Hasta esta fecha.'),
                    'limit' => $this->int('Maximo de resultados (default 50).'),
                ]),
                'handler' => fn (array $a) => $this->list($a),
            ],
            [
                'name' => 'transfer_update',
                'title' => 'Modificar transferencia',
                'description' => 'Corrige el monto, la comision o la nota de una transferencia ya hecha. Revierte el efecto anterior sobre los saldos y aplica el nuevo.',
                'schema' => $this->schema([
                    'id' => $this->int('Id de la transferencia.'),
                    'amount' => $this->num('Nuevo monto.'),
                    'commission' => $this->num('Nueva comision.'),
                    'notes' => $this->str('Nueva nota.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->update($a),
            ],
            [
                'name' => 'transfer_delete',
                'title' => 'Eliminar transferencia',
                'description' => 'Borra una transferencia y devuelve los saldos de las dos cuentas al estado anterior.',
                'destructive' => true,
                'schema' => $this->schema([
                    'id' => $this->int('Id de la transferencia.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->delete($a),
            ],
        ];
    }

    private function create(array $args): array
    {
        $from = $this->ctx->account((int) $this->required($args, 'from_account_id'));
        $to = $this->ctx->account((int) $this->required($args, 'to_account_id'));

        if ($from->id === $to->id) {
            throw new ToolError('Las cuentas de origen y destino deben ser distintas.');
        }

        $amount = $this->amount($args);

        if ($amount <= 0) {
            throw new ToolError('El monto debe ser mayor a 0.');
        }

        $commission = isset($args['commission']) ? $this->amount($args, 'commission') : 0.0;

        if ($commission > $amount) {
            throw new ToolError('La comision no puede ser mayor que el monto transferido.');
        }

        $transfer = $this->finance->transfer(
            $from,
            $to,
            $amount,
            $commission,
            $args['notes'] ?? null,
            isset($args['date']) ? $this->dateArg($args) : null
        );

        return [
            'ok' => true,
            'transfer' => $transfer->toArray(),
            'from' => [
                'id' => $from->id,
                'name' => $from->name,
                'balance' => (float) $from->fresh()->balance,
                'currency' => $from->currency,
            ],
            'to' => [
                'id' => $to->id,
                'name' => $to->name,
                'balance' => (float) $to->fresh()->balance,
                'currency' => $to->currency,
            ],
            'message' => sprintf(
                'Transferiste %s %s de "%s" a "%s"; entraron %s %s%s.',
                $this->money($amount),
                $from->currency,
                $from->name,
                $to->name,
                $this->money((float) $transfer->amount_received),
                $to->currency,
                $commission > 0 ? ' (comision '.$this->money($commission).')' : ''
            ),
        ];
    }

    private function list(array $args): array
    {
        $accountIds = Account::whereIn('user_id', $this->ctx->familyUserIds)->pluck('id');

        $query = AccountTransfer::with(['fromAccount', 'toAccount'])
            ->where(function ($q) use ($accountIds) {
                $q->whereIn('from_account_id', $accountIds)
                    ->orWhereIn('to_account_id', $accountIds);
            });

        if (! empty($args['account_id'])) {
            $account = $this->ctx->account((int) $args['account_id']);
            $query->where(function ($q) use ($account) {
                $q->where('from_account_id', $account->id)
                    ->orWhere('to_account_id', $account->id);
            });
        }

        if (! empty($args['from'])) {
            $query->where('transferred_at', '>=', $this->dateArg($args, 'from').' 00:00:00');
        }

        if (! empty($args['to'])) {
            $query->where('transferred_at', '<=', $this->dateArg($args, 'to').' 23:59:59');
        }

        $transfers = $query->orderByDesc('transferred_at')
            ->limit($this->limit($args))
            ->get()
            ->map(fn (AccountTransfer $t) => [
                'id' => $t->id,
                'date' => $t->transferred_at?->toDateString(),
                'from' => $t->fromAccount?->name,
                'from_account_id' => $t->from_account_id,
                'to' => $t->toAccount?->name,
                'to_account_id' => $t->to_account_id,
                'amount' => (float) $t->amount,
                'amount_received' => (float) $t->amount_received,
                'commission' => (float) $t->commission,
                'notes' => $t->notes,
            ]);

        return ['count' => $transfers->count(), 'transfers' => $transfers];
    }

    private function update(array $args): array
    {
        $transfer = $this->find((int) $this->required($args, 'id'));

        $amount = array_key_exists('amount', $args)
            ? $this->amount($args)
            : (float) $transfer->amount;

        $commission = array_key_exists('commission', $args)
            ? $this->amount($args, 'commission')
            : (float) $transfer->commission;

        if ($amount <= 0) {
            throw new ToolError('El monto debe ser mayor a 0.');
        }

        if ($commission > $amount) {
            throw new ToolError('La comision no puede ser mayor que el monto transferido.');
        }

        $from = $this->ctx->account($transfer->from_account_id);
        $to = $this->ctx->account($transfer->to_account_id);

        $this->finance->reverseTransfer($transfer);

        $from->refresh();
        $to->refresh();

        $from->balance -= $amount;
        $this->finance->syncUsd($from);
        $from->save();

        $received = $this->finance->convert($amount - $commission, $from, $to);

        $to->balance += $received;
        $this->finance->syncUsd($to);
        $to->save();

        $transfer->update([
            'amount' => $amount,
            'amount_received' => $received,
            'commission' => $commission,
            'notes' => array_key_exists('notes', $args) ? $args['notes'] : $transfer->notes,
        ]);

        return [
            'ok' => true,
            'transfer' => $transfer->fresh()->toArray(),
            'message' => 'Transferencia actualizada; los saldos de las dos cuentas se recalcularon.',
        ];
    }

    private function delete(array $args): array
    {
        $transfer = $this->find((int) $this->required($args, 'id'));

        $this->ctx->account($transfer->from_account_id);
        $this->ctx->account($transfer->to_account_id);

        $this->finance->reverseTransfer($transfer);
        $transfer->delete();

        return [
            'ok' => true,
            'message' => 'Transferencia eliminada y saldos restaurados.',
        ];
    }

    private function find(int $id): AccountTransfer
    {
        $transfer = AccountTransfer::find($id);

        if (! $transfer) {
            throw new ToolError("No existe la transferencia {$id}.");
        }

        // Both ends must belong to the family.
        $this->ctx->account($transfer->from_account_id);
        $this->ctx->account($transfer->to_account_id);

        return $transfer;
    }
}
