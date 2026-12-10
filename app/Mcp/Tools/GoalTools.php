<?php

namespace App\Mcp\Tools;

use App\Mcp\ToolError;
use App\Models\Goal;
use App\Models\GoalMilestone;
use App\Services\GoalProgressService;
use Illuminate\Support\Facades\DB;

class GoalTools extends Tools
{
    public function tools(): array
    {
        return [
            [
                'name' => 'goals_list',
                'title' => 'Listar objetivos',
                'description' => 'Objetivos y desafios economicos de la familia con su avance real, calculado cruzando los datos cargados (saldos, gastos, ingresos, patrimonio). Incluye el diagnostico de si llega a tiempo y cuanto habria que aportar por mes.',
                'readOnly' => true,
                'schema' => $this->schema([
                    'status' => $this->str('Filtrar por estado. Por defecto trae los activos.', ['activo', 'pausado', 'cumplido', 'abandonado', 'todos']),
                    'type' => $this->str('Filtrar por tipo.', Goal::TYPES),
                    'with_milestones' => $this->bool('true para incluir el plan de ejecucion de cada objetivo.'),
                ]),
                'handler' => fn (array $a) => $this->list($a),
            ],
            [
                'name' => 'goal_show',
                'title' => 'Ver un objetivo',
                'description' => 'Un objetivo en detalle: avance, ritmo necesario, cuentas vinculadas y su plan de ejecucion completo paso por paso.',
                'readOnly' => true,
                'schema' => $this->schema(['id' => $this->int('Id del objetivo.')], ['id']),
                'handler' => fn (array $a) => $this->show($a),
            ],
            [
                'name' => 'goal_create',
                'title' => 'Crear objetivo',
                'description' => <<<'TXT'
                    Crea un objetivo o desafio economico. Lo importante es la metrica: define de donde sale el avance, que se calcula solo con los datos de la app.

                    - saldo_cuentas: suma el saldo de las cuentas vinculadas (para juntar plata; pasa tambien account_ids).
                    - ahorro_neto: ingresos menos gastos desde que arranco el objetivo.
                    - gasto_innecesario: lo gastado en variables marcados innecesarios (usar con direction=limitar).
                    - gasto_categoria: lo gastado en una categoria (pasa category; usar con direction=limitar).
                    - ingresos: ingresos del periodo.
                    - patrimonio: activos mas saldos de cuentas.
                    - manual: el avance lo cargas a mano con goal_update.

                    direction=acumular es llegar a un monto; direction=limitar es no pasarse de el.
                    period=mensual mide el mes en curso; period=total mide desde start_date.
                    TXT,
                'schema' => $this->schema([
                    'name' => $this->str('Nombre del objetivo (ej: Mudanza).'),
                    'description' => $this->str('Que es y por que importa.'),
                    'type' => $this->str('Tipo de objetivo. ahorro por defecto.', Goal::TYPES),
                    'metric' => $this->str('De donde sale el avance. saldo_cuentas por defecto.', Goal::METRICS),
                    'direction' => $this->str('acumular para llegar a un monto, limitar para no pasarse. acumular por defecto.', ['acumular', 'limitar']),
                    'period' => $this->str('mensual mide el mes en curso, total mide desde el inicio. total por defecto.', ['mensual', 'total']),
                    'target_amount' => $this->num('Monto meta (o techo, si direction=limitar).'),
                    'currency' => $this->currencyProp(),
                    'category' => $this->str('Categoria a seguir, solo para metric=gasto_categoria.'),
                    'start_date' => $this->date('Desde cuando se mide. Hoy por defecto.'),
                    'target_date' => $this->date('Fecha limite. Sin fecha no se puede calcular el ritmo necesario.'),
                    'priority' => $this->int('1 alta, 2 media, 3 baja. 2 por defecto.'),
                    'account_ids' => [
                        'type' => 'array',
                        'description' => 'Ids de las cuentas que cuentan para el objetivo (metric=saldo_cuentas).',
                        'items' => ['type' => 'integer'],
                    ],
                    'notes' => $this->str('Notas.'),
                    'milestones' => [
                        'type' => 'array',
                        'description' => 'Plan de ejecucion inicial: los pasos para llegar, en orden.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'title' => $this->str('Que hay que hacer.'),
                                'detail' => $this->str('Detalle del paso.'),
                                'target_amount' => $this->num('Monto asociado al paso, si tiene.'),
                                'due_date' => $this->date('Para cuando.'),
                            ],
                            'required' => ['title'],
                            'additionalProperties' => false,
                        ],
                    ],
                ], ['name']),
                'handler' => fn (array $a) => $this->create($a),
            ],
            [
                'name' => 'goal_update',
                'title' => 'Modificar objetivo',
                'description' => 'Ajusta un objetivo: la meta, la fecha, el estado o la metrica. Sirve para lo que pasa de verdad con un plan: correr la fecha, subir el aporte o bajar la meta.',
                'schema' => $this->schema([
                    'id' => $this->int('Id del objetivo.'),
                    'name' => $this->str('Nuevo nombre.'),
                    'description' => $this->str('Nueva descripcion.'),
                    'type' => $this->str('Nuevo tipo.', Goal::TYPES),
                    'metric' => $this->str('Nueva metrica.', Goal::METRICS),
                    'direction' => $this->str('Nueva direccion.', ['acumular', 'limitar']),
                    'period' => $this->str('Nuevo periodo.', ['mensual', 'total']),
                    'target_amount' => $this->num('Nueva meta.'),
                    'currency' => $this->currencyProp(),
                    'category' => $this->str('Nueva categoria a seguir.'),
                    'manual_progress' => $this->num('Avance cargado a mano (solo para metric=manual).'),
                    'start_date' => $this->date('Nueva fecha de inicio.'),
                    'target_date' => $this->date('Nueva fecha limite.'),
                    'status' => $this->str('Nuevo estado.', Goal::STATUSES),
                    'priority' => $this->int('1 alta, 2 media, 3 baja.'),
                    'notes' => $this->str('Notas.'),
                    'account_ids' => [
                        'type' => 'array',
                        'description' => 'Reemplaza las cuentas vinculadas por esta lista.',
                        'items' => ['type' => 'integer'],
                    ],
                ], ['id']),
                'handler' => fn (array $a) => $this->update($a),
            ],
            [
                'name' => 'goal_delete',
                'title' => 'Eliminar objetivo',
                'description' => 'Borra un objetivo con todo su plan de ejecucion. Si lo que queres es dejar constancia de que no se siguio, es mejor pasarlo a estado abandonado con goal_update.',
                'destructive' => true,
                'schema' => $this->schema(['id' => $this->int('Id del objetivo.')], ['id']),
                'handler' => fn (array $a) => $this->delete($a),
            ],
            [
                'name' => 'goal_milestones_set',
                'title' => 'Definir el plan de ejecucion',
                'description' => 'Reemplaza el plan de ejecucion completo de un objetivo por los pasos que le pases, en orden. Pensado para dictar un plan entero de una vez y despues irlo ajustando.',
                'schema' => $this->schema([
                    'goal_id' => $this->int('Id del objetivo.'),
                    'milestones' => [
                        'type' => 'array',
                        'description' => 'Los pasos del plan, en el orden en que van.',
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'title' => $this->str('Que hay que hacer.'),
                                'detail' => $this->str('Detalle del paso.'),
                                'target_amount' => $this->num('Monto asociado, si tiene.'),
                                'due_date' => $this->date('Para cuando.'),
                                'status' => $this->str('Estado del paso.', GoalMilestone::STATUSES),
                            ],
                            'required' => ['title'],
                            'additionalProperties' => false,
                        ],
                    ],
                ], ['goal_id', 'milestones']),
                'handler' => fn (array $a) => $this->setMilestones($a),
            ],
            [
                'name' => 'goal_milestone_add',
                'title' => 'Agregar un paso al plan',
                'description' => 'Suma un paso al final del plan de ejecucion de un objetivo, sin tocar los que ya estan.',
                'schema' => $this->schema([
                    'goal_id' => $this->int('Id del objetivo.'),
                    'title' => $this->str('Que hay que hacer.'),
                    'detail' => $this->str('Detalle.'),
                    'target_amount' => $this->num('Monto asociado.'),
                    'due_date' => $this->date('Para cuando.'),
                ], ['goal_id', 'title']),
                'handler' => fn (array $a) => $this->addMilestone($a),
            ],
            [
                'name' => 'goal_milestone_update',
                'title' => 'Actualizar un paso del plan',
                'description' => 'Cambia un paso del plan: marcarlo cumplido, correrle la fecha, reescribirlo o reordenarlo.',
                'schema' => $this->schema([
                    'id' => $this->int('Id del paso.'),
                    'title' => $this->str('Nuevo texto.'),
                    'detail' => $this->str('Nuevo detalle.'),
                    'target_amount' => $this->num('Nuevo monto.'),
                    'due_date' => $this->date('Nueva fecha.'),
                    'status' => $this->str('Nuevo estado.', GoalMilestone::STATUSES),
                    'position' => $this->int('Nueva posicion en el plan.'),
                ], ['id']),
                'handler' => fn (array $a) => $this->updateMilestone($a),
            ],
            [
                'name' => 'goal_milestone_delete',
                'title' => 'Eliminar un paso del plan',
                'description' => 'Borra un paso del plan de ejecucion.',
                'destructive' => true,
                'schema' => $this->schema(['id' => $this->int('Id del paso.')], ['id']),
                'handler' => fn (array $a) => $this->deleteMilestone($a),
            ],
        ];
    }

    private function progress(): GoalProgressService
    {
        return app(GoalProgressService::class);
    }

    private function family(): int
    {
        if (! $this->ctx->family) {
            throw new ToolError('El usuario no pertenece a ninguna familia, no se pueden tener objetivos.');
        }

        return $this->ctx->family->id;
    }

    private function goal(int $id): Goal
    {
        $goal = Goal::with(['accounts', 'milestones', 'creator'])->find($id);

        if (! $goal || $goal->family_id !== $this->ctx->family?->id) {
            throw new ToolError("No existe el objetivo {$id} en tu familia.");
        }

        return $goal;
    }

    private function list(array $args): array
    {
        $status = $args['status'] ?? 'activo';

        $query = Goal::where('family_id', $this->family())->with(['accounts', 'milestones', 'creator']);

        if ($status !== 'todos') {
            $query->where('status', $status);
        }

        if (! empty($args['type'])) {
            $query->where('type', $args['type']);
        }

        $withMilestones = $this->boolArg($args, 'with_milestones', false);

        $goals = $query->orderBy('priority')->orderBy('target_date')->get()
            ->map(fn (Goal $g) => $this->describe($g, $withMilestones));

        return [
            'count' => $goals->count(),
            'usd_rate' => $this->ctx->usdRate,
            'goals' => $goals,
        ];
    }

    private function show(array $args): array
    {
        $goal = $this->goal((int) $this->required($args, 'id'));

        return ['goal' => $this->describe($goal, true)];
    }

    private function create(array $args): array
    {
        $this->assertPlanAllows('goals');

        $currency = $this->currency($args);
        $metric = $args['metric'] ?? 'saldo_cuentas';

        if ($metric === 'gasto_categoria' && empty($args['category'])) {
            throw new ToolError('La metrica gasto_categoria necesita que indiques "category".');
        }

        $goal = DB::transaction(function () use ($args, $currency, $metric) {
            $goal = Goal::create([
                'family_id' => $this->family(),
                'created_by' => $this->ctx->resolveUserId($args),
                'name' => $this->required($args, 'name'),
                'description' => $args['description'] ?? null,
                'type' => $args['type'] ?? 'ahorro',
                'metric' => $metric,
                'direction' => $args['direction'] ?? 'acumular',
                'period' => $args['period'] ?? 'total',
                'target_amount' => isset($args['target_amount']) ? $this->amount($args, 'target_amount') : 0,
                'currency' => $currency,
                'category' => $args['category'] ?? null,
                'start_date' => $this->dateArg($args, 'start_date'),
                'target_date' => ! empty($args['target_date']) ? $this->dateArg($args, 'target_date') : null,
                'priority' => isset($args['priority']) ? (int) $args['priority'] : 2,
                'notes' => $args['notes'] ?? null,
            ]);

            $this->syncAccounts($goal, $args);
            $this->replaceMilestones($goal, $args['milestones'] ?? []);

            return $goal;
        });

        $goal = $this->goal($goal->id);
        $described = $this->describe($goal, true);

        return [
            'ok' => true,
            'goal' => $described,
            'message' => sprintf(
                'Objetivo "%s" creado. %s',
                $goal->name,
                $described['progress']['pace']['verdict'] ?? ''
            ),
        ];
    }

    private function update(array $args): array
    {
        $goal = $this->goal((int) $this->required($args, 'id'));

        $fields = $this->only($args, [
            'name', 'description', 'type', 'metric', 'direction', 'period',
            'category', 'status', 'notes',
        ]);

        if (isset($args['currency'])) {
            $fields['currency'] = $this->currency($args);
        }

        if (array_key_exists('target_amount', $args)) {
            $fields['target_amount'] = $this->amount($args, 'target_amount');
        }

        if (array_key_exists('manual_progress', $args)) {
            $fields['manual_progress'] = $this->amount($args, 'manual_progress');
        }

        if (isset($args['priority'])) {
            $fields['priority'] = (int) $args['priority'];
        }

        foreach (['start_date', 'target_date'] as $dateField) {
            if (array_key_exists($dateField, $args)) {
                $fields[$dateField] = $args[$dateField] ? $this->dateArg($args, $dateField) : null;
            }
        }

        if (($fields['metric'] ?? $goal->metric) === 'gasto_categoria'
            && empty($fields['category'] ?? $goal->category)) {
            throw new ToolError('La metrica gasto_categoria necesita una categoria.');
        }

        if (($fields['status'] ?? null) === 'cumplido' && ! $goal->isCeiling()) {
            // Dejar constancia de cuando se cumplio, sin inventar la fecha.
            $fields['notes'] = trim(($goal->notes ?? '')."\nCumplido el ".now()->toDateString());
        }

        $goal->update($fields);

        if (array_key_exists('account_ids', $args)) {
            $this->syncAccounts($goal, $args);
        }

        $goal = $this->goal($goal->id);
        $described = $this->describe($goal, true);

        return [
            'ok' => true,
            'goal' => $described,
            'message' => "Objetivo \"{$goal->name}\" actualizado. ".($described['progress']['pace']['verdict'] ?? ''),
        ];
    }

    private function delete(array $args): array
    {
        $goal = $this->goal((int) $this->required($args, 'id'));
        $name = $goal->name;
        $steps = $goal->milestones->count();
        $goal->delete();

        return [
            'ok' => true,
            'message' => "Objetivo \"{$name}\" eliminado junto con {$steps} paso(s) de su plan.",
        ];
    }

    private function setMilestones(array $args): array
    {
        $goal = $this->goal((int) $this->required($args, 'goal_id'));
        $milestones = $this->required($args, 'milestones');

        if (! is_array($milestones)) {
            throw new ToolError('"milestones" debe ser una lista de pasos.');
        }

        DB::transaction(fn () => $this->replaceMilestones($goal, $milestones));

        $goal = $this->goal($goal->id);

        return [
            'ok' => true,
            'goal' => $this->describe($goal, true),
            'message' => 'Plan de "'.$goal->name.'" definido con '.count($milestones).' paso(s).',
        ];
    }

    private function addMilestone(array $args): array
    {
        $goal = $this->goal((int) $this->required($args, 'goal_id'));

        $milestone = GoalMilestone::create([
            'goal_id' => $goal->id,
            'title' => $this->required($args, 'title'),
            'detail' => $args['detail'] ?? null,
            'target_amount' => isset($args['target_amount']) ? $this->amount($args, 'target_amount') : null,
            'due_date' => ! empty($args['due_date']) ? $this->dateArg($args, 'due_date') : null,
            'position' => GoalMilestone::where('goal_id', $goal->id)->count() === 0
                ? 0
                : (int) GoalMilestone::where('goal_id', $goal->id)->max('position') + 1,
        ]);

        return [
            'ok' => true,
            'milestone' => $milestone->fresh()->toArray(),
            'message' => "Paso agregado al plan de \"{$goal->name}\".",
        ];
    }

    private function updateMilestone(array $args): array
    {
        $milestone = GoalMilestone::with('goal')->find((int) $this->required($args, 'id'));

        if (! $milestone || $milestone->goal?->family_id !== $this->ctx->family?->id) {
            throw new ToolError('No existe ese paso en los objetivos de tu familia.');
        }

        $fields = $this->only($args, ['title', 'detail', 'status']);

        if (array_key_exists('target_amount', $args)) {
            $fields['target_amount'] = $args['target_amount'] === null
                ? null
                : $this->amount($args, 'target_amount');
        }

        if (array_key_exists('due_date', $args)) {
            $fields['due_date'] = $args['due_date'] ? $this->dateArg($args, 'due_date') : null;
        }

        if (isset($args['position'])) {
            $fields['position'] = (int) $args['position'];
        }

        if (($fields['status'] ?? null) === 'cumplido') {
            $fields['completed_at'] = now();
        } elseif (array_key_exists('status', $fields)) {
            $fields['completed_at'] = null;
        }

        $milestone->update($fields);

        return [
            'ok' => true,
            'milestone' => $milestone->fresh()->toArray(),
            'message' => "Paso \"{$milestone->title}\" actualizado.",
        ];
    }

    private function deleteMilestone(array $args): array
    {
        $milestone = GoalMilestone::with('goal')->find((int) $this->required($args, 'id'));

        if (! $milestone || $milestone->goal?->family_id !== $this->ctx->family?->id) {
            throw new ToolError('No existe ese paso en los objetivos de tu familia.');
        }

        $title = $milestone->title;
        $milestone->delete();

        return ['ok' => true, 'message' => "Paso \"{$title}\" eliminado del plan."];
    }

    private function replaceMilestones(Goal $goal, array $milestones): void
    {
        $goal->milestones()->delete();

        foreach (array_values($milestones) as $index => $step) {
            if (! is_array($step) || empty($step['title'])) {
                throw new ToolError('Paso '.($index + 1).': falta "title".');
            }

            GoalMilestone::create([
                'goal_id' => $goal->id,
                'title' => $step['title'],
                'detail' => $step['detail'] ?? null,
                'target_amount' => isset($step['target_amount']) ? round((float) $step['target_amount'], 2) : null,
                'due_date' => ! empty($step['due_date']) ? $this->dateArg($step, 'due_date') : null,
                'status' => $step['status'] ?? 'pendiente',
                'position' => $index,
            ]);
        }
    }

    private function syncAccounts(Goal $goal, array $args): void
    {
        $ids = $args['account_ids'] ?? null;

        if (! is_array($ids)) {
            return;
        }

        // Solo cuentas de la familia.
        $valid = array_map(fn ($id) => $this->ctx->account((int) $id)->id, $ids);

        $goal->accounts()->sync($valid);
        $goal->load('accounts');
    }

    private function describe(Goal $goal, bool $withMilestones = false): array
    {
        $progress = $this->progress()->progressFor($goal, $this->ctx->familyUserIds);

        $row = [
            'id' => $goal->id,
            'name' => $goal->name,
            'description' => $goal->description,
            'type' => $goal->type,
            'metric' => $goal->metric,
            'direction' => $goal->direction,
            'period' => $goal->period,
            'category' => $goal->category,
            'status' => $goal->status,
            'priority' => $goal->priority,
            'start_date' => $goal->start_date?->toDateString(),
            'target_date' => $goal->target_date?->toDateString(),
            'created_by' => $goal->creator?->name,
            'accounts' => $goal->accounts->map(fn ($a) => [
                'id' => $a->id,
                'name' => $a->name,
                'balance' => (float) $a->balance,
                'currency' => $a->currency,
            ])->values(),
            'progress' => $progress,
            'notes' => $goal->notes,
        ];

        if ($withMilestones) {
            $row['plan'] = $goal->milestones->map(fn (GoalMilestone $m) => [
                'id' => $m->id,
                'position' => $m->position,
                'title' => $m->title,
                'detail' => $m->detail,
                'target_amount' => $m->target_amount !== null ? (float) $m->target_amount : null,
                'due_date' => $m->due_date?->toDateString(),
                'status' => $m->status,
                'completed_at' => $m->completed_at?->toDateTimeString(),
            ])->values();

            $row['plan_summary'] = [
                'total' => $goal->milestones->count(),
                'cumplidos' => $goal->milestones->where('status', 'cumplido')->count(),
                'pendientes' => $goal->milestones->whereIn('status', ['pendiente', 'en_curso'])->count(),
            ];
        } else {
            $row['plan_steps'] = $goal->milestones->count();
        }

        return $row;
    }
}
