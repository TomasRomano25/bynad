<?php

namespace App\Mcp\Tools;

use App\Mcp\ToolError;
use App\Models\Income;
use App\Models\IncomeJob;
use Illuminate\Support\Facades\DB;

class IncomeTools extends Tools
{
    public function tools(): array
    {
        return [
            [
                'name' => 'incomes_list',
                'title' => 'Listar ingresos',
                'description' => 'Ingresos de un mes con totales en ARS y desglose por trabajo o fuente.',
                'readOnly' => true,
                'schema' => $this->schema(array_merge($this->periodProps(), [
                    'person' => $this->str('Filtrar por titular (nombre).'),
                    'user_id' => $this->int('Filtrar por titular (id).'),
                    'job' => $this->str('Filtrar por trabajo.'),
                    'account_id' => $this->int('Filtrar por cuenta.'),
                    'all_months' => $this->bool('true para traer todo el historial.'),
                    'limit' => $this->int('Maximo de resultados (default 100).'),
                ])),
                'handler' => fn (array $a) => $this->list($a),
            ],
            [
                'name' => 'income_create',
                'title' => 'Registrar ingreso',
                'description' => 'Registra un ingreso (sueldo, factura cobrada, venta). Si se vincula a una cuenta, le suma el saldo automaticamente.',
                'schema' => $this->schema(array_merge($this->personProps(), $this->accountProps(), [
                    'description' => $this->str('Descripcion del ingreso.'),
                    'amount' => $this->num('Monto cobrado.'),
                    'currency' => $this->currencyProp(),
                    'date' => $this->date('Fecha de cobro. Hoy por defecto.'),
                    'source' => $this->str('Fuente o pagador (ej: cliente, empresa).'),
                    'job' => $this->str('Trabajo al que corresponde (debe coincidir con un trabajo de la familia para agruparse).'),
                    'is_recurring' => $this->bool('Si es un ingreso recurrente. false por defecto.'),
                    'notes' => $this->str('Notas.'),
                ]), ['description', 'amount']),
                'handler' => fn (array $a) => $this->create($a),
            ],
            [
                'name' => 'incomes_create_bulk',
                'title' => 'Registrar varios ingresos',
                'description' => 'Carga varios ingresos de una sola vez. Los campos del nivel superior sirven de valores por defecto para los items. Todo en una transaccion.',
                'schema' => $this->schema(array_merge($this->personProps(), $this->accountProps(), [
                    'items' => [
                        'type' => 'array',
                        'description' => 'Lista de ingresos.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'description' => $this->str('Descripcion.'),
                                'amount' => $this->num('Monto.'),
                                'currency' => $this->currencyProp(),
                                'date' => $this->date('Fecha.'),
                                'source' => $this->str('Fuente.'),
                                'job' => $this->str('Trabajo.'),
                                'account_id' => $this->int('Cuenta.'),
                                'account' => $this->str('Nombre de la cuenta.'),
                                'is_recurring' => $this->bool('Recurrente.'),
                                'notes' => $this->str('Notas.'),
                                'person' => $this->str('Titular.'),
                                'user_id' => $this->int('Titular (id).'),
                            ],
                            'required' => ['description', 'amount'],
                            'additionalProperties' => false,
                        ],
                    ],
                    'date' => $this->date('Fecha por defecto.'),
                    'currency' => $this->currencyProp(),
                    'job' => $this->str('Trabajo por defecto.'),
                    'source' => $this->str('Fuente por defecto.'),
                ]), ['items']),
                'handler' => fn (array $a) => $this->createBulk($a),
            ],
            [
                'name' => 'income_update',
                'title' => 'Modificar ingreso',
                'description' => 'Modifica un ingreso. Si cambia el monto, la moneda o la cuenta, revierte el efecto anterior sobre el saldo y aplica el nuevo.',
                'schema' => $this->schema(array_merge($this->accountProps(), [
                    'id' => $this->int('Id del ingreso.'),
                    'description' => $this->str('Nueva descripcion.'),
                    'amount' => $this->num('Nuevo monto.'),
                    'currency' => $this->currencyProp(),
                    'date' => $this->date('Nueva fecha.'),
                    'source' => $this->str('Nueva fuente.'),
                    'job' => $this->str('Nuevo trabajo.'),
                    'is_recurring' => $this->bool('Recurrente.'),
                    'notes' => $this->str('Notas.'),
                    'detach_account' => $this->bool('true para desvincular la cuenta.'),
                ]), ['id']),
                'handler' => fn (array $a) => $this->update($a),
            ],
            [
                'name' => 'income_delete',
                'title' => 'Eliminar ingreso',
                'description' => 'Borra un ingreso y le resta el monto a la cuenta vinculada.',
                'destructive' => true,
                'schema' => $this->schema([
                    'id' => $this->int('Id del ingreso.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->delete($a),
            ],
            [
                'name' => 'income_jobs_list',
                'title' => 'Listar trabajos',
                'description' => 'Trabajos o fuentes de ingreso definidos en la familia, con el total facturado por cada uno.',
                'readOnly' => true,
                'schema' => $this->schema([]),
                'handler' => fn (array $a) => $this->listJobs(),
            ],
            [
                'name' => 'income_job_create',
                'title' => 'Crear trabajo',
                'description' => 'Da de alta un trabajo o fuente de ingreso recurrente para agrupar ingresos (ej: un cliente, un empleo).',
                'schema' => $this->schema([
                    'name' => $this->str('Nombre del trabajo.'),
                    'color' => $this->str('Color hex para la UI.'),
                ], ['name']),
                'handler' => fn (array $a) => $this->createJob($a),
            ],
            [
                'name' => 'income_job_delete',
                'title' => 'Eliminar trabajo',
                'description' => 'Borra un trabajo. Los ingresos cargados con ese nombre no se borran, solo dejan de estar agrupados.',
                'destructive' => true,
                'schema' => $this->schema([
                    'id' => $this->int('Id del trabajo.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->deleteJob($a),
            ],
        ];
    }

    private function list(array $args): array
    {
        $query = Income::whereIn('user_id', $this->ctx->familyUserIds)->with(['user', 'account']);

        if (! $this->boolArg($args, 'all_months', false)) {
            $query->whereMonth('date', $this->month($args))
                ->whereYear('date', $this->year($args));
        }

        if (isset($args['person']) || isset($args['user_id'])) {
            $query->where('user_id', $this->ctx->resolveUserId($args));
        }

        if (! empty($args['job'])) {
            $query->where('job', $args['job']);
        }

        if (! empty($args['account_id'])) {
            $query->where('account_id', $this->ctx->account((int) $args['account_id'])->id);
        }

        $rows = $query->orderByDesc('date')->orderByDesc('id')
            ->limit($this->limit($args, 100))
            ->get()
            ->map(fn (Income $i) => [
                'id' => $i->id,
                'date' => $i->date?->toDateString(),
                'description' => $i->description,
                'amount' => (float) $i->amount,
                'currency' => $i->currency ?? 'ARS',
                'amount_ars' => $this->ctx->toArs((float) $i->amount, $i->currency),
                'source' => $i->source,
                'job' => $i->job,
                'account' => $i->account?->name,
                'account_id' => $i->account_id,
                'person' => $i->user?->name,
                'recurring' => (bool) $i->is_recurring,
            ]);

        return [
            'count' => $rows->count(),
            'total_ars' => round($rows->sum('amount_ars'), 2),
            'by_job' => $rows->groupBy(fn ($r) => $r['job'] ?: 'sin trabajo')
                ->map(fn ($g) => round($g->sum('amount_ars'), 2)),
            'incomes' => $rows,
        ];
    }

    private function create(array $args): array
    {
        $income = $this->persist($args);

        return [
            'ok' => true,
            'income' => $this->describe($income),
            'account_balance' => $this->accountBalance($income->account_id),
            'message' => sprintf(
                'Ingreso "%s" de %s %s registrado el %s%s.',
                $income->description,
                $this->money((float) $income->amount),
                $income->currency ?? 'ARS',
                $income->date?->toDateString(),
                $income->account_id ? ' y acreditado en "'.$income->account?->name.'"' : ''
            ),
        ];
    }

    private function createBulk(array $args): array
    {
        $items = $this->required($args, 'items');

        if (! is_array($items) || $items === []) {
            throw new ToolError('"items" debe ser una lista con al menos un ingreso.');
        }

        $defaults = $this->only($args, [
            'user_id', 'person', 'account_id', 'account', 'date', 'currency', 'job', 'source',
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
            fn (Income $i) => $this->ctx->toArs((float) $i->amount, $i->currency),
            $created
        ));

        return [
            'ok' => true,
            'created' => count($created),
            'total_ars' => round($totalArs, 2),
            'incomes' => array_map(fn ($i) => $this->describe($i), $created),
            'message' => sprintf(
                'Cargue %d ingreso%s por un total de %s ARS.',
                count($created),
                count($created) === 1 ? '' : 's',
                $this->money($totalArs)
            ),
        ];
    }

    private function persist(array $args): Income
    {
        $currency = $this->currency($args);
        $amount = $this->amount($args);
        $accountId = $this->resolveAccountId($args);

        $income = Income::create([
            'user_id' => $this->ctx->resolveUserId($args),
            'account_id' => $accountId,
            'description' => $this->required($args, 'description'),
            'amount' => $amount,
            'currency' => $currency,
            'amount_usd' => $this->ctx->toUsd($amount, $currency),
            'source' => $args['source'] ?? null,
            'job' => $args['job'] ?? null,
            'date' => $this->dateArg($args),
            'is_recurring' => $this->boolArg($args, 'is_recurring', false),
            'notes' => $args['notes'] ?? null,
        ]);

        $this->finance->adjustAccount($accountId, $amount, $currency, '+');

        return $income->fresh(['account', 'user']);
    }

    private function update(array $args): array
    {
        /** @var Income $income */
        $income = $this->ctx->assertOwned(
            Income::find((int) $this->required($args, 'id')),
            'ingreso'
        );

        $this->finance->adjustAccount(
            $income->account_id,
            (float) $income->amount,
            $income->currency,
            '-'
        );

        $fields = $this->only($args, ['description', 'source', 'job', 'notes']);

        $currency = array_key_exists('currency', $args)
            ? $this->currency($args)
            : ($income->currency ?? 'ARS');

        $amount = array_key_exists('amount', $args)
            ? $this->amount($args)
            : (float) $income->amount;

        $fields['currency'] = $currency;
        $fields['amount'] = $amount;
        $fields['amount_usd'] = $this->ctx->toUsd($amount, $currency);

        if (! empty($args['date'])) {
            $fields['date'] = $this->dateArg($args);
        }

        if (array_key_exists('is_recurring', $args) && $args['is_recurring'] !== null) {
            $fields['is_recurring'] = $this->boolArg($args, 'is_recurring');
        }

        if ($this->boolArg($args, 'detach_account', false)) {
            $fields['account_id'] = null;
        } elseif (! empty($args['account_id']) || ! empty($args['account'])) {
            $fields['account_id'] = $this->resolveAccountId($args);
        }

        $income->update($fields);

        $this->finance->adjustAccount($income->account_id, $amount, $currency, '+');

        return [
            'ok' => true,
            'income' => $this->describe($income->fresh(['account', 'user'])),
            'account_balance' => $this->accountBalance($income->account_id),
            'message' => "Ingreso \"{$income->description}\" actualizado.",
        ];
    }

    private function delete(array $args): array
    {
        /** @var Income $income */
        $income = $this->ctx->assertOwned(
            Income::find((int) $this->required($args, 'id')),
            'ingreso'
        );

        $description = $income->description;
        $accountId = $income->account_id;

        $this->finance->adjustAccount($accountId, (float) $income->amount, $income->currency, '-');
        $income->delete();

        return [
            'ok' => true,
            'account_balance' => $this->accountBalance($accountId),
            'message' => "Ingreso \"{$description}\" eliminado y descontado de la cuenta.",
        ];
    }

    private function listJobs(): array
    {
        if (! $this->ctx->family) {
            return ['jobs' => [], 'note' => 'El usuario no pertenece a ninguna familia.'];
        }

        $jobs = IncomeJob::where('family_id', $this->ctx->family->id)->orderBy('name')->get()
            ->map(function (IncomeJob $job) {
                $incomes = $job->incomesQuery()->get();

                return [
                    'id' => $job->id,
                    'name' => $job->name,
                    'color' => $job->color,
                    'incomes_count' => $incomes->count(),
                    'total_ars' => round($incomes->sum(
                        fn ($i) => $this->ctx->toArs((float) $i->amount, $i->currency)
                    ), 2),
                ];
            });

        return ['count' => $jobs->count(), 'jobs' => $jobs];
    }

    private function createJob(array $args): array
    {
        if (! $this->ctx->family) {
            throw new ToolError('El usuario no pertenece a ninguna familia.');
        }

        $name = $this->required($args, 'name');

        $existing = IncomeJob::where('family_id', $this->ctx->family->id)
            ->where('name', $name)->first();

        if ($existing) {
            return [
                'ok' => true,
                'job' => $existing->toArray(),
                'message' => "El trabajo \"{$name}\" ya existia.",
            ];
        }

        $job = IncomeJob::create([
            'family_id' => $this->ctx->family->id,
            'name' => $name,
            'color' => $args['color'] ?? null,
        ]);

        return ['ok' => true, 'job' => $job->toArray(), 'message' => "Trabajo \"{$name}\" creado."];
    }

    private function deleteJob(array $args): array
    {
        $job = IncomeJob::find((int) $this->required($args, 'id'));

        if (! $job || $job->family_id !== $this->ctx->family?->id) {
            throw new ToolError('No existe ese trabajo en tu familia.');
        }

        $name = $job->name;
        $job->delete();

        return ['ok' => true, 'message' => "Trabajo \"{$name}\" eliminado. Los ingresos cargados se mantienen."];
    }

    private function describe(Income $i): array
    {
        return [
            'id' => $i->id,
            'date' => $i->date?->toDateString(),
            'description' => $i->description,
            'amount' => (float) $i->amount,
            'currency' => $i->currency ?? 'ARS',
            'amount_ars' => $this->ctx->toArs((float) $i->amount, $i->currency),
            'source' => $i->source,
            'job' => $i->job,
            'account' => $i->account?->name,
            'account_id' => $i->account_id,
            'person' => $i->user?->name,
        ];
    }

    private function accountBalance(?int $accountId): ?array
    {
        if (! $accountId) {
            return null;
        }

        $account = \App\Models\Account::find($accountId);

        return $account ? [
            'id' => $account->id,
            'name' => $account->name,
            'balance' => (float) $account->balance,
            'currency' => $account->currency,
        ] : null;
    }
}
