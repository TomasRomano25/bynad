<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountRetention;
use App\Models\Asset;
use App\Models\Budget;
use App\Models\CreditCardPayment;
use App\Models\Goal;
use App\Models\Income;
use App\Models\SupermarketPurchase;
use App\Models\VariableExpense;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Diagnostico economico a partir de los datos cargados.
 *
 * Cada hallazgo se calcula, no se opina: trae los numeros con los que se
 * concluyo, para que se pueda discutir. La narrativa y el consejo fino los pone
 * Claude leyendo esto por el MCP; aca vive lo que es verificable.
 */
class InsightService
{
    /** Severidades, de menor a mayor. */
    public const OK = 'ok';

    public const INFO = 'info';

    public const ATENCION = 'atencion';

    public const ALERTA = 'alerta';

    public function __construct(private FinanceService $finance)
    {
    }

    /**
     * @param  array<int,int>  $userIds
     * @return array{period: array, totals: array, findings: array}
     */
    public function report(array $userIds, ?int $months = 6): array
    {
        $months = max(2, min(24, $months ?? 6));

        // El mes en curso esta incompleto, asi que el diagnostico mira meses
        // cerrados y deja el actual como referencia aparte.
        $monthly = $this->monthlyTotals($userIds, $months);
        $closed = array_slice($monthly, 0, -1);
        $currentMonth = end($monthly);

        $findings = array_values(array_filter([
            $this->savingsRate($closed),
            $this->deficitMonths($closed),
            $this->unnecessarySpending($userIds, $closed),
            $this->risingCategory($userIds),
            $this->concentration($userIds),
            $this->recurringCharges($userIds, $months),
            $this->budgetStatus($userIds),
            $this->runway($userIds, $closed),
            $this->currencyExposure($userIds),
            $this->outliers($userIds),
            $this->staleRetentions($userIds),
            $this->goalsAtRisk($userIds),
        ]));

        usort($findings, fn ($a, $b) => $this->weight($b['severity']) <=> $this->weight($a['severity']));

        return [
            'period' => [
                'months_analysed' => count($closed),
                'from' => $closed[0]['month'] ?? null,
                'to' => $closed[count($closed) - 1]['month'] ?? null,
                'current_month' => $currentMonth['month'] ?? null,
                'note' => 'El mes en curso no entra en el diagnostico porque esta incompleto.',
            ],
            'monthly' => $monthly,
            'totals' => $this->headline($closed, $currentMonth),
            'findings' => $findings,
        ];
    }

    private function weight(string $severity): int
    {
        return match ($severity) {
            self::ALERTA => 3,
            self::ATENCION => 2,
            self::INFO => 1,
            default => 0,
        };
    }

    private function finding(string $key, string $severity, string $title, string $detail, array $numbers = [], ?string $suggestion = null): array
    {
        return [
            'key' => $key,
            'severity' => $severity,
            'title' => $title,
            'detail' => $detail,
            'numbers' => $numbers,
            'suggestion' => $suggestion,
        ];
    }

    // ------------------------------------------------------------- agregados

    /** Ingresos y gastos mes a mes, en ARS. */
    private function monthlyTotals(array $userIds, int $months): array
    {
        $rows = [];

        for ($i = $months - 1; $i >= 0; $i--) {
            $date = Carbon::today()->startOfMonth()->subMonths($i);
            $from = $date->copy()->startOfMonth();
            $to = $date->copy()->endOfMonth();

            $income = $this->sumIncome($userIds, $from, $to);
            $variable = $this->sumVariable($userIds, $from, $to);
            $fixed = $this->finance->fixedPaidArs($userIds, $from->month, $from->year);
            $super = (float) SupermarketPurchase::whereIn('user_id', $userIds)
                ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())->sum('total');
            $cards = (float) CreditCardPayment::whereIn(
                'credit_card_id',
                DB::table('credit_cards')->whereIn('user_id', $userIds)->pluck('id')
            )->where('month', $from->month)->where('year', $from->year)->sum('amount');

            $spend = round($variable['total'] + $fixed + $super + $cards, 2);

            $rows[] = [
                'month' => $from->format('Y-m'),
                'income' => round($income, 2),
                'spend' => $spend,
                'net' => round($income - $spend, 2),
                'variable' => $variable['total'],
                'unnecessary' => $variable['unnecessary'],
                'fixed' => $fixed,
                'supermarket' => round($super, 2),
                'cards' => round($cards, 2),
            ];
        }

        return $rows;
    }

    private function sumIncome(array $userIds, Carbon $from, Carbon $to): float
    {
        return round(Income::whereIn('user_id', $userIds)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->get(['amount', 'currency'])
            ->sum(fn ($i) => $this->finance->arsOf($i->amount, $i->currency)), 2);
    }

    /** @return array{total: float, unnecessary: float} */
    private function sumVariable(array $userIds, Carbon $from, Carbon $to): array
    {
        $rows = VariableExpense::whereIn('user_id', $userIds)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->get(['amount', 'currency', 'is_necessary']);

        return [
            'total' => round($rows->sum(fn ($e) => $this->finance->arsOf($e->amount, $e->currency)), 2),
            'unnecessary' => round($rows->where('is_necessary', false)
                ->sum(fn ($e) => $this->finance->arsOf($e->amount, $e->currency)), 2),
        ];
    }

    /**
     * Los meses que tienen algun movimiento.
     *
     * Promediar sobre meses vacios (porque la app es nueva, o porque no se
     * cargo nada) subestima el gasto real y hace que el diagnostico mienta a
     * favor.
     */
    private function activeMonths(array $closed): array
    {
        $active = array_values(array_filter(
            $closed,
            fn ($m) => $m['income'] > 0 || $m['spend'] > 0
        ));

        return $active !== [] ? $active : $closed;
    }

    private function headline(array $closed, ?array $current): array
    {
        $active = $this->activeMonths($closed);
        $income = array_sum(array_column($active, 'income'));
        $spend = array_sum(array_column($active, 'spend'));
        $n = max(1, count($active));

        return [
            'currency' => 'ARS',
            'avg_monthly_income' => round($income / $n, 2),
            'avg_monthly_spend' => round($spend / $n, 2),
            'avg_monthly_net' => round(($income - $spend) / $n, 2),
            'savings_rate' => $income > 0 ? round(($income - $spend) / $income * 100, 1) : null,
            'months_with_activity' => count($active),
            'current_month' => $current,
        ];
    }

    // -------------------------------------------------------------- hallazgos

    private function savingsRate(array $closed): ?array
    {
        if ($closed === []) {
            return null;
        }

        $active = $this->activeMonths($closed);
        $income = array_sum(array_column($active, 'income'));
        $spend = array_sum(array_column($active, 'spend'));

        if ($income <= 0) {
            return $this->finding(
                'tasa_ahorro',
                self::INFO,
                'No hay ingresos cargados en el periodo',
                'Sin ingresos registrados no se puede calcular cuanto estas ahorrando. Cargalos y el diagnostico se vuelve util.',
            );
        }

        $rate = ($income - $spend) / $income * 100;

        $severity = match (true) {
            $rate < 0 => self::ALERTA,
            $rate < 10 => self::ATENCION,
            $rate < 20 => self::INFO,
            default => self::OK,
        };

        $detail = match (true) {
            $rate < 0 => 'Estas gastando mas de lo que entra: el ahorro es negativo en el promedio del periodo.',
            $rate < 10 => 'Estas ahorrando muy poco. Un imprevisto te obliga a endeudarte o a tocar el capital.',
            $rate < 20 => 'La tasa de ahorro es razonable pero deja poco margen para objetivos grandes.',
            default => 'Buena tasa de ahorro: hay margen para destinar a objetivos.',
        };

        return $this->finding(
            'tasa_ahorro',
            $severity,
            'Tasa de ahorro: '.round($rate, 1).'%',
            $detail,
            [
                'ingresos_periodo' => round($income, 2),
                'gastos_periodo' => round($spend, 2),
                'ahorro_periodo' => round($income - $spend, 2),
                'promedio_mensual' => round(($income - $spend) / max(1, count($active)), 2),
            ],
            $rate < 20
                ? 'Fijate un objetivo de tipo ahorro con metrica ahorro_neto y una meta mensual concreta: lo que no se mide no se corrige.'
                : null
        );
    }

    private function deficitMonths(array $closed): ?array
    {
        $deficit = array_values(array_filter($closed, fn ($m) => $m['net'] < 0));

        if ($deficit === []) {
            return null;
        }

        $worst = $deficit[0];

        foreach ($deficit as $m) {
            if ($m['net'] < $worst['net']) {
                $worst = $m;
            }
        }

        return $this->finding(
            'meses_deficit',
            count($deficit) > 1 ? self::ALERTA : self::ATENCION,
            count($deficit).' de '.count($closed).' meses cerraron en rojo',
            'En esos meses salio mas plata de la que entro. Si se repite, el patron se come el ahorro acumulado.',
            [
                'meses' => array_map(fn ($m) => ['mes' => $m['month'], 'deficit' => $m['net']], $deficit),
                'peor_mes' => $worst['month'],
                'peor_deficit' => $worst['net'],
            ],
            'Mira que paso en '.$worst['month'].': si fue un gasto puntual, conviene tener un fondo para eso en vez de que impacte el mes.'
        );
    }

    private function unnecessarySpending(array $userIds, array $closed): ?array
    {
        if (count($closed) < 2) {
            return null;
        }

        $variable = array_sum(array_column($closed, 'variable'));
        $unnecessary = array_sum(array_column($closed, 'unnecessary'));

        if ($variable <= 0) {
            return null;
        }

        if ($unnecessary <= 0) {
            // Cero innecesarios no es un logro: es que la marca no se esta
            // usando, y con eso esa senal no sirve para nada.
            return $this->finding(
                'gasto_innecesario',
                self::INFO,
                'No estas marcando ningun gasto como innecesario',
                'Por eso no se puede distinguir lo que no se puede evitar de lo que si. Es la unica parte del gasto sobre la que tenes control inmediato, y hoy es invisible.',
                [
                    'variable_periodo' => round($variable, 2),
                    'innecesario_periodo' => 0.0,
                ],
                'Al cargar un gasto, destildalo cuando sea evitable. Con dos meses marcados ya se puede ver cuanto margen real tenes.'
            );
        }

        $share = $unnecessary / $variable * 100;

        $last = $closed[count($closed) - 1];
        $earlier = array_slice($closed, 0, -1);
        $earlierAvg = count($earlier) > 0
            ? array_sum(array_column($earlier, 'unnecessary')) / count($earlier)
            : 0.0;

        $trend = $earlierAvg > 0
            ? round(($last['unnecessary'] - $earlierAvg) / $earlierAvg * 100, 1)
            : null;

        $severity = match (true) {
            $share >= 40 => self::ALERTA,
            $share >= 25 => self::ATENCION,
            $share > 0 => self::INFO,
            default => self::OK,
        };

        return $this->finding(
            'gasto_innecesario',
            $severity,
            'El '.round($share, 1).'% de tus gastos variables estan marcados como innecesarios',
            $trend !== null && $trend > 15
                ? 'Y vienen en alza: el ultimo mes cerrado quedo '.$trend.'% arriba del promedio de los meses anteriores.'
                : 'Es la parte del gasto sobre la que tenes control directo e inmediato.',
            [
                'innecesario_periodo' => round($unnecessary, 2),
                'variable_periodo' => round($variable, 2),
                'porcentaje' => round($share, 1),
                'ultimo_mes' => $last['unnecessary'],
                'promedio_meses_anteriores' => round($earlierAvg, 2),
                'variacion_porcentual' => $trend,
            ],
            $share >= 25
                ? 'Arma un objetivo de tipo habito con metrica gasto_innecesario, periodo mensual y un techo. Es lo mas facil de mover sin resignar calidad de vida.'
                : null
        );
    }

    private function risingCategory(array $userIds): ?array
    {
        $thisMonth = Carbon::today()->startOfMonth();
        $current = $this->categoryTotals($userIds, $thisMonth, Carbon::today());

        if ($current === []) {
            return null;
        }

        $baseline = [];

        for ($i = 3; $i >= 1; $i--) {
            $month = $thisMonth->copy()->subMonths($i);

            foreach ($this->categoryTotals($userIds, $month->copy()->startOfMonth(), $month->copy()->endOfMonth()) as $cat => $total) {
                $baseline[$cat][] = $total;
            }
        }

        $worst = null;

        foreach ($current as $cat => $total) {
            $history = $baseline[$cat] ?? [];

            if (count($history) < 2) {
                continue;
            }

            $avg = array_sum($history) / count($history);

            if ($avg <= 0) {
                continue;
            }

            $growth = ($total - $avg) / $avg * 100;

            if ($growth > 25 && ($worst === null || $growth > $worst['growth'])) {
                $worst = ['category' => $cat, 'total' => $total, 'avg' => $avg, 'growth' => $growth];
            }
        }

        if (! $worst) {
            return null;
        }

        return $this->finding(
            'categoria_en_alza',
            $worst['growth'] >= 60 ? self::ATENCION : self::INFO,
            '"'.$worst['category'].'" esta '.round($worst['growth']).'% arriba de lo habitual',
            'Este mes lleva '.number_format($worst['total'], 2, ',', '.').' ARS contra un promedio de '
                .number_format($worst['avg'], 2, ',', '.').' en los tres meses anteriores.',
            [
                'categoria' => $worst['category'],
                'este_mes' => round($worst['total'], 2),
                'promedio_3_meses' => round($worst['avg'], 2),
                'variacion_porcentual' => round($worst['growth'], 1),
            ],
            'Si el aumento es por un cambio de precios, conviene actualizar el presupuesto; si es por volumen, ahi hay margen para recortar.'
        );
    }

    /** @return array<string,float> */
    private function categoryTotals(array $userIds, Carbon $from, Carbon $to): array
    {
        $totals = [];

        $rows = VariableExpense::whereIn('user_id', $userIds)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->get(['category', 'amount', 'currency']);

        foreach ($rows as $row) {
            $cat = $row->category ?: 'Sin categoria';
            $totals[$cat] = ($totals[$cat] ?? 0) + $this->finance->arsOf($row->amount, $row->currency);
        }

        arsort($totals);

        return $totals;
    }

    private function concentration(array $userIds): ?array
    {
        $from = Carbon::today()->startOfMonth()->subMonths(3);
        $totals = $this->categoryTotals($userIds, $from, Carbon::today());

        if (count($totals) < 3) {
            return null;
        }

        $all = array_sum($totals);
        $top = array_slice($totals, 0, 3, true);
        $share = $all > 0 ? array_sum($top) / $all * 100 : 0;

        return $this->finding(
            'concentracion',
            $share >= 80 ? self::INFO : self::OK,
            'Tres categorias explican el '.round($share).'% de tu gasto variable',
            'Saber donde se concentra el gasto dice donde conviene poner el esfuerzo: mover un 10% de la categoria mas grande rinde mas que recortar cinco chicas.',
            [
                'top' => array_map(
                    fn ($cat, $total) => ['categoria' => $cat, 'total' => round($total, 2)],
                    array_keys($top),
                    array_values($top)
                ),
                'total_variable' => round($all, 2),
                'porcentaje' => round($share, 1),
            ],
        );
    }

    /**
     * Gastos que reaparecen mes a mes con monto parecido: suscripciones y
     * servicios que suelen pasar desapercibidos.
     */
    private function recurringCharges(array $userIds, int $months): ?array
    {
        $from = Carbon::today()->startOfMonth()->subMonths($months);

        $rows = VariableExpense::whereIn('user_id', $userIds)
            ->whereDate('date', '>=', $from->toDateString())
            ->get(['description', 'amount', 'currency', 'date']);

        $groups = [];

        foreach ($rows as $row) {
            $key = $this->normalise($row->description);

            if ($key === '') {
                continue;
            }

            $groups[$key]['months'][$row->date->format('Y-m')] = true;
            $groups[$key]['amounts'][] = $this->finance->arsOf($row->amount, $row->currency);
            $groups[$key]['label'] = $row->description;
        }

        $recurring = [];

        foreach ($groups as $key => $group) {
            $monthCount = count($group['months']);

            if ($monthCount < 3) {
                continue;
            }

            $amounts = $group['amounts'];
            $avg = array_sum($amounts) / count($amounts);

            $recurring[] = [
                'descripcion' => $group['label'],
                'meses_con_cargo' => $monthCount,
                'promedio' => round($avg, 2),
                'anual_estimado' => round($avg * 12, 2),
            ];
        }

        if ($recurring === []) {
            return null;
        }

        usort($recurring, fn ($a, $b) => $b['anual_estimado'] <=> $a['anual_estimado']);
        $recurring = array_slice($recurring, 0, 8);

        $yearly = array_sum(array_column($recurring, 'anual_estimado'));

        return $this->finding(
            'recurrentes',
            self::INFO,
            count($recurring).' gastos se repiten casi todos los meses',
            'Al ritmo actual suman '.number_format($yearly, 2, ',', '.').' ARS por ano. Los cargos chicos y repetidos son los que menos se notan y mas se acumulan.',
            ['gastos' => $recurring, 'total_anual_estimado' => round($yearly, 2)],
            'Revisa uno por uno si lo seguis usando. Dar de baja algo que se repite rinde todos los meses, no una sola vez.'
        );
    }

    /** Reduce una descripcion a su nucleo para poder agrupar variantes. */
    private function normalise(?string $description): string
    {
        $text = mb_strtolower(trim((string) $description));
        $text = strtr($text, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']);
        $text = preg_replace('/[^a-z ]/', ' ', $text);
        $words = array_values(array_filter(explode(' ', (string) $text), fn ($w) => mb_strlen($w) > 2));

        return implode(' ', array_slice($words, 0, 3));
    }

    private function budgetStatus(array $userIds): ?array
    {
        $month = Carbon::today();
        $budgets = Budget::whereIn('user_id', $userIds)->get();

        if ($budgets->isEmpty()) {
            return $this->finding(
                'presupuestos',
                self::INFO,
                'No tenes presupuestos definidos',
                'Sin un tope por categoria no hay forma de saber si un mes se fue de linea hasta que ya paso.',
                [],
                'Arranca con uno solo, el de la categoria mas grande. Es la forma mas rapida de ponerle freno a un gasto.'
            );
        }

        $over = [];

        foreach ($budgets as $budget) {
            $spent = $this->finance->budgetSpentArs($budget, $month->month, $month->year);
            $limit = (float) $budget->amount;

            if ($limit <= 0) {
                continue;
            }

            $percent = $spent / $limit * 100;

            // Proyeccion lineal a fin de mes segun los dias transcurridos.
            $elapsed = max(1, $month->day);
            $projected = $spent / $elapsed * $month->daysInMonth;

            if ($percent >= 100 || $projected > $limit) {
                $over[] = [
                    'presupuesto' => $budget->name,
                    'tope' => round($limit, 2),
                    'gastado' => round($spent, 2),
                    'porcentaje' => round($percent, 1),
                    'proyectado_fin_de_mes' => round($projected, 2),
                ];
            }
        }

        if ($over === []) {
            return null;
        }

        $exceeded = array_filter($over, fn ($b) => $b['porcentaje'] >= 100);

        return $this->finding(
            'presupuestos',
            $exceeded ? self::ATENCION : self::INFO,
            count($over).' presupuesto(s) en problemas este mes',
            $exceeded
                ? 'Alguno ya se paso del tope.'
                : 'Ninguno se paso todavia, pero al ritmo actual van a terminar el mes por encima.',
            ['presupuestos' => $over],
            'Si el tope quedo viejo frente a la inflacion, actualizalo; si no, el gasto es el que hay que ajustar.'
        );
    }

    private function runway(array $userIds, array $closed): ?array
    {
        if ($closed === []) {
            return null;
        }

        $active = $this->activeMonths($closed);
        $avgSpend = array_sum(array_column($active, 'spend')) / max(1, count($active));

        if ($avgSpend <= 0) {
            return null;
        }

        $accounts = Account::whereIn('user_id', $userIds)->with('activeRetentions')->get();

        $liquid = $accounts->sum(function (Account $a) {
            $available = (float) $a->balance - $a->frozenAmount();

            return $this->finance->arsOf($available, $a->currency);
        });

        $monthsCovered = $liquid / $avgSpend;

        $severity = match (true) {
            $monthsCovered < 1 => self::ALERTA,
            $monthsCovered < 3 => self::ATENCION,
            $monthsCovered < 6 => self::INFO,
            default => self::OK,
        };

        return $this->finding(
            'colchon',
            $severity,
            'Tu colchon cubre '.round($monthsCovered, 1).' meses de gastos',
            match (true) {
                $monthsCovered < 1 => 'Menos de un mes de margen: cualquier imprevisto obliga a endeudarse.',
                $monthsCovered < 3 => 'El margen es corto. Lo habitual es apuntar a tres o seis meses de gastos.',
                default => 'Hay margen para absorber un imprevisto sin tocar deuda.',
            },
            [
                'disponible_liquido' => round($liquid, 2),
                'gasto_mensual_promedio' => round($avgSpend, 2),
                'meses_con_movimiento' => count($active),
                'meses_cubiertos' => round($monthsCovered, 2),
                'objetivo_3_meses' => round($avgSpend * 3, 2),
                'objetivo_6_meses' => round($avgSpend * 6, 2),
            ],
            $monthsCovered < 3
                ? 'Antes de cualquier otro objetivo conviene llegar a tres meses de gastos en una cuenta liquida.'
                : null
        );
    }

    private function currencyExposure(array $userIds): ?array
    {
        $accounts = Account::whereIn('user_id', $userIds)->get(['balance', 'currency']);
        $assets = Asset::whereIn('user_id', $userIds)->get(['value_ars', 'value_usd', 'currency_input']);

        $usd = $accounts->where('currency', 'USD')->sum(fn ($a) => $this->finance->arsOf($a->balance, 'USD'))
            + $assets->where('currency_input', 'USD')->sum(fn ($a) => (float) $a->value_ars);

        $ars = $accounts->where('currency', '!=', 'USD')->sum(fn ($a) => (float) $a->balance)
            + $assets->where('currency_input', '!=', 'USD')->sum(fn ($a) => (float) $a->value_ars);

        $total = $usd + $ars;

        if ($total <= 0) {
            return null;
        }

        $share = $usd / $total * 100;

        return $this->finding(
            'exposicion_usd',
            $share < 20 ? self::ATENCION : self::INFO,
            'El '.round($share).'% de tu patrimonio esta en dolares',
            $share < 20
                ? 'La mayor parte esta en pesos, que es la moneda que pierde poder de compra mas rapido.'
                : 'La exposicion a dolares amortigua la perdida de poder de compra del peso.',
            [
                'en_dolares_ars' => round($usd, 2),
                'en_pesos_ars' => round($ars, 2),
                'total_ars' => round($total, 2),
                'porcentaje_usd' => round($share, 1),
            ],
            $share < 20
                ? 'Definir que porcentaje queres en dolares y sostenerlo es una decision, no una corazonada. Se puede seguir como objetivo.'
                : null
        );
    }

    private function outliers(array $userIds): ?array
    {
        $from = Carbon::today()->startOfMonth();

        $rows = VariableExpense::whereIn('user_id', $userIds)
            ->whereDate('date', '>=', $from->toDateString())
            ->get(['id', 'description', 'amount', 'currency', 'date', 'is_necessary']);

        if ($rows->count() < 5) {
            return null;
        }

        $amounts = $rows->map(fn ($e) => $this->finance->arsOf($e->amount, $e->currency))->sort()->values();
        $median = $amounts[intdiv($amounts->count(), 2)];

        if ($median <= 0) {
            return null;
        }

        $outliers = $rows
            ->map(fn ($e) => [
                'id' => $e->id,
                'descripcion' => $e->description,
                'fecha' => $e->date?->toDateString(),
                'monto_ars' => $this->finance->arsOf($e->amount, $e->currency),
                'necesario' => (bool) $e->is_necessary,
            ])
            ->filter(fn ($e) => $e['monto_ars'] > $median * 3)
            ->sortByDesc('monto_ars')
            ->take(5)
            ->values();

        if ($outliers->isEmpty()) {
            return null;
        }

        return $this->finding(
            'gastos_atipicos',
            self::INFO,
            $outliers->count().' gasto(s) muy por encima de lo habitual este mes',
            'La mediana de tus gastos de este mes es '.number_format($median, 2, ',', '.')
                .' ARS, y estos la superan por mas del triple.',
            ['mediana_ars' => round($median, 2), 'gastos' => $outliers->all()],
            'Los gastos grandes y aislados son los que mas mueven el mes: vale la pena decidirlos con anticipacion en vez de que aparezcan.'
        );
    }

    private function staleRetentions(array $userIds): ?array
    {
        $accountIds = Account::whereIn('user_id', $userIds)->pluck('id');

        $stale = AccountRetention::whereIn('account_id', $accountIds)
            ->whereNull('released_at')
            ->whereDate('date', '<=', Carbon::today()->subDays(30)->toDateString())
            ->with('account')
            ->get();

        if ($stale->isEmpty()) {
            return null;
        }

        return $this->finding(
            'retenciones_viejas',
            self::ATENCION,
            $stale->count().' retencion(es) llevan mas de 30 dias sin liberarse',
            'Esa plata figura como tuya pero no la podes usar, y arrastra el saldo disponible hacia abajo.',
            [
                'retenciones' => $stale->map(fn ($r) => [
                    'id' => $r->id,
                    'cuenta' => $r->account?->name,
                    'descripcion' => $r->description,
                    'monto' => (float) $r->amount,
                    'moneda' => $r->currency,
                    'desde' => $r->date?->toDateString(),
                    'dias' => $r->date ? $r->date->diffInDays(Carbon::today()) : null,
                ])->all(),
            ],
            'Si ya se liberaron en la realidad, marcalas como liberadas; si no, vale reclamarlas.'
        );
    }

    private function goalsAtRisk(array $userIds): ?array
    {
        $familyIds = DB::table('family_user')->whereIn('user_id', $userIds)->pluck('family_id')->unique();

        $goals = Goal::whereIn('family_id', $familyIds)
            ->where('status', 'activo')
            ->with(['accounts', 'milestones'])
            ->get();

        if ($goals->isEmpty()) {
            return null;
        }

        $progress = app(GoalProgressService::class);
        $behind = [];
        $overLimit = [];

        foreach ($goals as $goal) {
            $data = $progress->progressFor($goal, $userIds);

            if ($data['pace']['on_track'] !== false) {
                continue;
            }

            $row = [
                'id' => $goal->id,
                'objetivo' => $goal->name,
                'avance' => $data['current'],
                'meta' => $data['target'],
                'moneda' => $data['currency'],
                'porcentaje' => $data['percent'],
                'diagnostico' => $data['pace']['verdict'],
            ];

            if ($goal->isCeiling()) {
                // Un techo no se "atrasa": se rompe.
                $overLimit[] = $row;

                continue;
            }

            // Una meta ya alcanzada no esta en riesgo, aunque el ritmo
            // teorico diga que iba lenta.
            if ($data['current'] >= $data['target']) {
                continue;
            }

            $row['necesario_por_mes'] = $data['pace']['needed_per_month'];
            $behind[] = $row;
        }

        if ($behind === [] && $overLimit === []) {
            return null;
        }

        $parts = [];

        if ($behind !== []) {
            $parts[] = count($behind).' no va'.(count($behind) === 1 ? '' : 'n').' a llegar al ritmo actual';
        }

        if ($overLimit !== []) {
            $parts[] = count($overLimit).' se pas'.(count($overLimit) === 1 ? 'o' : 'aron').' del limite que te pusiste';
        }

        $detail = [];

        if ($behind !== []) {
            $detail[] = 'En los objetivos atrasados el avance real va por debajo de lo que haria falta para cumplir en la fecha propuesta.';
        }

        if ($overLimit !== []) {
            $detail[] = 'En los techos de gasto ya se gasto mas de lo permitido en el periodo.';
        }

        $suggestion = $behind !== []
            ? 'Para los atrasados hay tres salidas honestas: subir el aporte mensual, correr la fecha, o bajar la meta. Dejarlo como esta no es una de ellas.'
            : 'Si el techo quedo irreal frente a los precios de hoy, conviene ajustarlo; si no, el gasto es el que hay que frenar.';

        return $this->finding(
            'objetivos_en_riesgo',
            self::ATENCION,
            'Objetivos fuera de curso: '.implode(' y ', $parts),
            implode(' ', $detail),
            array_filter([
                'atrasados' => $behind ?: null,
                'pasados_de_limite' => $overLimit ?: null,
            ]),
            $suggestion
        );
    }

}
