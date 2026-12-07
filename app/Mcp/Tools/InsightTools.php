<?php

namespace App\Mcp\Tools;

use App\Services\InsightService;

class InsightTools extends Tools
{
    public function tools(): array
    {
        return [
            [
                'name' => 'insights_report',
                'title' => 'Diagnostico economico',
                'description' => <<<'TXT'
                    Diagnostico de la situacion economica de la familia, calculado con los datos cargados: tasa de ahorro, meses en rojo, peso del gasto innecesario, categorias en alza, concentracion del gasto, gastos recurrentes que parecen suscripciones, presupuestos excedidos, cuantos meses cubre el colchon, exposicion a dolares, gastos atipicos, retenciones viejas y objetivos que no van a llegar.

                    Devuelve hallazgos con severidad (alerta, atencion, info, ok), los numeros con los que se concluyo cada uno y una sugerencia concreta. Los numeros son calculados, no estimados: se pueden discutir contra la base.

                    Usalo para responder en que estamos fallando, que costumbres conviene cambiar y donde hay margen de mejora. El mes en curso queda afuera del diagnostico porque esta incompleto, y se devuelve aparte como referencia.
                    TXT,
                'readOnly' => true,
                'schema' => $this->schema([
                    'months' => $this->int('Cuantos meses analizar, entre 2 y 24. 6 por defecto.'),
                    'person' => $this->str('Limitar a un miembro de la familia por nombre.'),
                    'user_id' => $this->int('Limitar a un miembro por id.'),
                    'only' => [
                        'type' => 'array',
                        'description' => 'Traer solo estos hallazgos por su clave (ej: tasa_ahorro, colchon, recurrentes).',
                        'items' => ['type' => 'string'],
                    ],
                    'min_severity' => $this->str('Traer solo hallazgos de esta severidad o mayor.', ['ok', 'info', 'atencion', 'alerta']),
                ]),
                'handler' => fn (array $a) => $this->report($a),
            ],
        ];
    }

    private function report(array $args): array
    {
        $userIds = isset($args['person']) || isset($args['user_id'])
            ? [$this->ctx->resolveUserId($args)]
            : $this->ctx->familyUserIds;

        $report = app(InsightService::class)->report(
            $userIds,
            isset($args['months']) ? (int) $args['months'] : 6
        );

        $report['scope'] = count($userIds) === 1 ? 'persona' : 'familia';
        $report['usd_rate'] = $this->ctx->usdRate;

        if (! empty($args['only']) && is_array($args['only'])) {
            $wanted = array_map('strval', $args['only']);
            $report['findings'] = array_values(array_filter(
                $report['findings'],
                fn ($f) => in_array($f['key'], $wanted, true)
            ));
        }

        if (! empty($args['min_severity'])) {
            $order = ['ok' => 0, 'info' => 1, 'atencion' => 2, 'alerta' => 3];
            $floor = $order[$args['min_severity']] ?? 0;

            $report['findings'] = array_values(array_filter(
                $report['findings'],
                fn ($f) => ($order[$f['severity']] ?? 0) >= $floor
            ));
        }

        $report['summary'] = [
            'alertas' => count(array_filter($report['findings'], fn ($f) => $f['severity'] === 'alerta')),
            'atencion' => count(array_filter($report['findings'], fn ($f) => $f['severity'] === 'atencion')),
            'info' => count(array_filter($report['findings'], fn ($f) => $f['severity'] === 'info')),
        ];

        return $report;
    }
}
