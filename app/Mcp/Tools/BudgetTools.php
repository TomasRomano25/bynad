<?php

namespace App\Mcp\Tools;

use App\Models\Budget;

class BudgetTools extends Tools
{
    public function tools(): array
    {
        return [
            [
                'name' => 'budgets_list',
                'title' => 'Listar presupuestos',
                'description' => 'Presupuestos de la familia con lo gastado y lo que queda en el mes consultado. Los presupuestos se cargan en ARS.',
                'readOnly' => true,
                'schema' => $this->schema($this->periodProps()),
                'handler' => fn (array $a) => $this->list($a),
            ],
            [
                'name' => 'budget_create',
                'title' => 'Crear presupuesto',
                'description' => 'Crea un presupuesto (ej: Comida 300000 por mes) para imputarle gastos variables y seguir cuanto queda.',
                'schema' => $this->schema(array_merge($this->personProps(), [
                    'name' => $this->str('Nombre del presupuesto.'),
                    'amount' => $this->num('Monto tope en ARS.'),
                    'period' => $this->str('Periodo del presupuesto. mensual por defecto.', ['mensual', 'semanal', 'anual']),
                    'color' => $this->str('Color hex para la UI.'),
                    'icon' => $this->str('Icono.'),
                ]), ['name', 'amount']),
                'handler' => fn (array $a) => $this->create($a),
            ],
            [
                'name' => 'budget_update',
                'title' => 'Modificar presupuesto',
                'description' => 'Cambia el nombre, el monto o el periodo de un presupuesto.',
                'schema' => $this->schema([
                    'id' => $this->int('Id del presupuesto.'),
                    'name' => $this->str('Nuevo nombre.'),
                    'amount' => $this->num('Nuevo monto en ARS.'),
                    'period' => $this->str('Nuevo periodo.', ['mensual', 'semanal', 'anual']),
                    'color' => $this->str('Color hex.'),
                    'icon' => $this->str('Icono.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->update($a),
            ],
            [
                'name' => 'budget_delete',
                'title' => 'Eliminar presupuesto',
                'description' => 'Borra un presupuesto. Los gastos imputados a el quedan sin presupuesto, no se borran.',
                'destructive' => true,
                'schema' => $this->schema([
                    'id' => $this->int('Id del presupuesto.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->delete($a),
            ],
        ];
    }

    private function list(array $args): array
    {
        $month = $this->month($args);
        $year = $this->year($args);

        $budgets = Budget::whereIn('user_id', $this->ctx->familyUserIds)
            ->orderBy('name')->get()
            ->map(function (Budget $b) use ($month, $year) {
                // Budgets are kept in ARS; expenses can be in USD.
                $spent = $this->finance->budgetSpentArs($b, $month, $year);

                return [
                    'id' => $b->id,
                    'name' => $b->name,
                    'amount' => (float) $b->amount,
                    'period' => $b->period,
                    'spent' => round($spent, 2),
                    'remaining' => round((float) $b->amount - $spent, 2),
                    'percent_used' => (float) $b->amount > 0
                        ? round($spent / (float) $b->amount * 100, 1)
                        : 0,
                    'owner_id' => $b->user_id,
                ];
            });

        return [
            'period' => sprintf('%04d-%02d', $year, $month),
            'count' => $budgets->count(),
            'totals' => [
                'budgeted' => round($budgets->sum('amount'), 2),
                'spent' => round($budgets->sum('spent'), 2),
                'remaining' => round($budgets->sum('remaining'), 2),
            ],
            'budgets' => $budgets,
        ];
    }

    private function create(array $args): array
    {
        $this->assertPlanAllows('budgets');

        $amount = $this->amount($args);

        $budget = Budget::create([
            'user_id' => $this->ctx->resolveUserId($args),
            'name' => $this->required($args, 'name'),
            'amount' => $amount,
            'amount_usd' => round($amount / $this->ctx->usdRate, 2),
            'period' => $args['period'] ?? 'mensual',
            'color' => $args['color'] ?? '#10b981',
            'icon' => $args['icon'] ?? null,
        ]);

        return [
            'ok' => true,
            'budget' => $budget->fresh()->toArray(),
            'message' => "Presupuesto \"{$budget->name}\" creado por {$this->money($amount)} ARS ({$budget->period}).",
        ];
    }

    private function update(array $args): array
    {
        /** @var Budget $budget */
        $budget = $this->ctx->assertOwned(
            Budget::find((int) $this->required($args, 'id')),
            'presupuesto'
        );

        $fields = $this->only($args, ['name', 'period', 'color', 'icon']);

        if (array_key_exists('amount', $args)) {
            $amount = $this->amount($args);
            $fields['amount'] = $amount;
            $fields['amount_usd'] = round($amount / $this->ctx->usdRate, 2);
        }

        $budget->update($fields);

        return [
            'ok' => true,
            'budget' => $budget->fresh()->toArray(),
            'message' => "Presupuesto \"{$budget->name}\" actualizado.",
        ];
    }

    private function delete(array $args): array
    {
        /** @var Budget $budget */
        $budget = $this->ctx->assertOwned(
            Budget::find((int) $this->required($args, 'id')),
            'presupuesto'
        );

        $name = $budget->name;
        $linked = $budget->variableExpenses()->count();
        $budget->delete();

        return [
            'ok' => true,
            'message' => "Presupuesto \"{$name}\" eliminado. {$linked} gasto(s) quedaron sin presupuesto.",
        ];
    }
}
