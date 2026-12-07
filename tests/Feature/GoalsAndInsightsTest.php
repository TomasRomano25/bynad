<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Budget;
use App\Models\Family;
use App\Models\Goal;
use App\Models\Income;
use App\Models\User;
use App\Models\VariableExpense;
use App\Services\GoalProgressService;
use App\Services\InsightService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Objetivos y reportes: lo que importa es que el avance y el diagnostico salgan
 * de los datos reales, no de un numero guardado aparte.
 */
class GoalsAndInsightsTest extends TestCase
{
    use RefreshDatabase;

    private const RATE = 1000.0;

    private User $user;

    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();

        $this->family = Family::create(['name' => 'Test', 'usd_rate' => self::RATE]);

        $this->user = User::create([
            'name' => 'Tomas',
            'email' => 'test@bynad.test',
            'password' => 'secret',
            'email_verified_at' => now(),
        ]);

        $this->family->users()->attach($this->user->id, ['role' => 'admin']);
        $this->actingAs($this->user);
    }

    private function account(string $name, string $currency, float $balance): Account
    {
        return Account::create([
            'user_id' => $this->user->id,
            'name' => $name,
            'type' => 'banco',
            'currency' => $currency,
            'balance' => $balance,
            'balance_usd' => $currency === 'USD' ? $balance : $balance / self::RATE,
            'opening_balance' => $balance,
        ]);
    }

    private function goal(array $attributes = []): Goal
    {
        return Goal::create(array_merge([
            'family_id' => $this->family->id,
            'created_by' => $this->user->id,
            'name' => 'Mudanza',
            'type' => 'mudanza',
            'metric' => 'saldo_cuentas',
            'direction' => 'acumular',
            'period' => 'total',
            'target_amount' => 1_000_000,
            'currency' => 'ARS',
            'start_date' => Carbon::today()->subMonths(2)->toDateString(),
            'status' => 'activo',
            'priority' => 1,
        ], $attributes));
    }

    private function progressFor(Goal $goal): array
    {
        return app(GoalProgressService::class)->progressFor(
            $goal->fresh(['accounts', 'milestones']),
            [$this->user->id]
        );
    }

    private function expense(float $amount, string $category, bool $necessary, ?string $date = null, string $currency = 'ARS'): VariableExpense
    {
        return VariableExpense::create([
            'user_id' => $this->user->id,
            'description' => $category,
            'amount' => $amount,
            'currency' => $currency,
            'amount_usd' => $currency === 'USD' ? $amount : $amount / self::RATE,
            'date' => $date ?? Carbon::today()->toDateString(),
            'category' => $category,
            'is_necessary' => $necessary,
        ]);
    }

    private function income(float $amount, ?string $date = null, string $currency = 'ARS'): Income
    {
        return Income::create([
            'user_id' => $this->user->id,
            'description' => 'Factura',
            'amount' => $amount,
            'currency' => $currency,
            'amount_usd' => $currency === 'USD' ? $amount : $amount / self::RATE,
            'date' => $date ?? Carbon::today()->toDateString(),
        ]);
    }

    // ------------------------------------------------------------- objetivos

    public function test_a_savings_goal_reads_the_balance_of_its_linked_accounts(): void
    {
        $ars = $this->account('Ahorro ARS', 'ARS', 300_000);
        $usd = $this->account('Ahorro USD', 'USD', 200);
        $this->account('No vinculada', 'ARS', 999_999);

        $goal = $this->goal(['target_amount' => 1_000_000]);
        $goal->accounts()->sync([$ars->id, $usd->id]);

        // 300.000 + 200 USD a 1000 = 500.000, la mitad de la meta.
        $progress = $this->progressFor($goal);

        $this->assertSame(500_000.0, $progress['current']);
        $this->assertSame(50.0, $progress['percent']);
        $this->assertSame(500_000.0, $progress['remaining']);
    }

    public function test_a_goal_in_usd_converts_the_balances(): void
    {
        $ars = $this->account('Ahorro ARS', 'ARS', 400_000);

        $goal = $this->goal(['target_amount' => 1_000, 'currency' => 'USD']);
        $goal->accounts()->sync([$ars->id]);

        // 400.000 ARS a 1000 = 400 USD de una meta de 1.000.
        $progress = $this->progressFor($goal);

        $this->assertSame(400.0, $progress['current']);
        $this->assertSame('USD', $progress['currency']);
        $this->assertSame(40.0, $progress['percent']);
    }

    public function test_it_says_how_much_is_needed_per_month_to_make_the_deadline(): void
    {
        $account = $this->account('Ahorro', 'ARS', 200_000);

        // Faltan 800.000 y quedan unos 4 meses: hacen falta ~200.000 por mes.
        $goal = $this->goal([
            'target_amount' => 1_000_000,
            'target_date' => Carbon::today()->addMonths(4)->toDateString(),
        ]);
        $goal->accounts()->sync([$account->id]);

        $pace = $this->progressFor($goal)['pace'];

        $this->assertTrue($pace['has_deadline']);
        $this->assertGreaterThan(180_000, $pace['needed_per_month']);
        $this->assertLessThan(220_000, $pace['needed_per_month']);
        $this->assertStringContainsString('por mes', $pace['verdict']);
    }

    public function test_it_flags_a_goal_that_is_behind_schedule(): void
    {
        $account = $this->account('Ahorro', 'ARS', 10_000);

        // Arranco hace 6 meses, vence en 2: deberia estar al 75% y esta al 1%.
        $goal = $this->goal([
            'target_amount' => 1_000_000,
            'start_date' => Carbon::today()->subMonths(6)->toDateString(),
            'target_date' => Carbon::today()->addMonths(2)->toDateString(),
        ]);
        $goal->accounts()->sync([$account->id]);

        $pace = $this->progressFor($goal)['pace'];

        $this->assertFalse($pace['on_track']);
        $this->assertStringContainsString('atrasado', $pace['verdict']);
    }

    public function test_a_ceiling_goal_is_about_not_going_over(): void
    {
        $this->expense(30_000, 'Restaurantes / Salidas', false);
        $this->expense(15_000, 'Entretenimiento', false);

        $goal = $this->goal([
            'name' => 'Bajar lo innecesario',
            'type' => 'habito',
            'metric' => 'gasto_innecesario',
            'direction' => 'limitar',
            'period' => 'mensual',
            'target_amount' => 40_000,
        ]);

        $progress = $this->progressFor($goal);

        $this->assertSame(45_000.0, $progress['current']);
        $this->assertFalse($progress['pace']['on_track']);
        $this->assertStringContainsString('Pasado de limite', $progress['pace']['verdict']);
    }

    public function test_a_category_goal_only_counts_that_category(): void
    {
        $this->expense(20_000, 'Restaurantes / Salidas', false);
        $this->expense(50_000, 'Supermercado', true);

        $goal = $this->goal([
            'metric' => 'gasto_categoria',
            'category' => 'Restaurantes / Salidas',
            'direction' => 'limitar',
            'period' => 'mensual',
            'target_amount' => 25_000,
        ]);

        $this->assertSame(20_000.0, $this->progressFor($goal)['current']);
        $this->assertTrue($this->progressFor($goal)['pace']['on_track']);
    }

    public function test_a_net_savings_goal_is_income_minus_spending(): void
    {
        $this->income(500_000, Carbon::today()->subMonth()->toDateString());
        $this->expense(200_000, 'Supermercado', true, Carbon::today()->subMonth()->toDateString());

        $goal = $this->goal([
            'metric' => 'ahorro_neto',
            'period' => 'total',
            'target_amount' => 600_000,
            'start_date' => Carbon::today()->subMonths(2)->toDateString(),
        ]);

        $this->assertSame(300_000.0, $this->progressFor($goal)['current']);
    }

    public function test_a_manual_goal_uses_what_was_loaded_by_hand(): void
    {
        $goal = $this->goal(['metric' => 'manual', 'manual_progress' => 125_000, 'target_amount' => 500_000]);

        $this->assertSame(125_000.0, $this->progressFor($goal)['current']);
        $this->assertSame(25.0, $this->progressFor($goal)['percent']);
    }

    public function test_the_goals_page_loads_with_its_progress(): void
    {
        $account = $this->account('Ahorro', 'ARS', 250_000);
        $goal = $this->goal(['target_amount' => 1_000_000]);
        $goal->accounts()->sync([$account->id]);

        $props = $this->get(route('goals.index'))->assertOk()->viewData('page')['props'];

        $this->assertCount(1, $props['goals']);
        $this->assertSame(250_000.0, $props['goals'][0]['progress']['current']);
        $this->assertSame(25.0, $props['goals'][0]['progress']['percent']);
    }

    public function test_a_plan_can_be_built_and_its_steps_ticked_off(): void
    {
        $goal = $this->goal();

        $this->post(route('goals.milestones.store', $goal), ['title' => 'Juntar el deposito'])->assertRedirect();
        $this->post(route('goals.milestones.store', $goal), ['title' => 'Buscar depto'])->assertRedirect();

        $goal->refresh()->load('milestones');
        $this->assertCount(2, $goal->milestones);

        // Los pasos conservan el orden en que se cargaron.
        $this->assertSame([0, 1], $goal->milestones->pluck('position')->all());

        $first = $goal->milestones->first();
        $this->put(route('goals.milestones.update', $first), ['status' => 'cumplido'])->assertRedirect();

        $this->assertSame('cumplido', $first->fresh()->status);
        $this->assertNotNull($first->fresh()->completed_at);
    }

    public function test_a_goal_from_another_family_cannot_be_touched(): void
    {
        $otherFamily = Family::create(['name' => 'Otra', 'usd_rate' => self::RATE]);
        $stranger = $this->goal(['family_id' => $otherFamily->id]);

        $this->put(route('goals.update', $stranger), [
            'name' => 'Hackeado', 'type' => 'ahorro', 'metric' => 'manual',
            'direction' => 'acumular', 'period' => 'total', 'target_amount' => 1,
            'currency' => 'ARS', 'status' => 'activo', 'priority' => 2,
        ])->assertForbidden();

        $this->delete(route('goals.destroy', $stranger))->assertForbidden();
    }

    // -------------------------------------------------------------- reportes

    public function test_the_report_computes_the_savings_rate_from_closed_months(): void
    {
        foreach ([1, 2, 3] as $monthsAgo) {
            $date = Carbon::today()->subMonths($monthsAgo)->startOfMonth()->addDays(5);
            $this->income(1_000_000, $date->toDateString());
            $this->expense(800_000, 'Supermercado', true, $date->toDateString());
        }

        $report = app(InsightService::class)->report([$this->user->id], 6);

        // 20% de tasa de ahorro sobre los meses cerrados.
        $this->assertSame(20.0, $report['totals']['savings_rate']);

        $rate = collect($report['findings'])->firstWhere('key', 'tasa_ahorro');
        $this->assertNotNull($rate);
        $this->assertStringContainsString('20', $rate['title']);
    }

    public function test_the_report_flags_months_that_closed_in_the_red(): void
    {
        $date = Carbon::today()->subMonth()->startOfMonth()->addDays(5);
        $this->income(100_000, $date->toDateString());
        $this->expense(400_000, 'Supermercado', true, $date->toDateString());

        $report = app(InsightService::class)->report([$this->user->id], 6);

        $deficit = collect($report['findings'])->firstWhere('key', 'meses_deficit');

        $this->assertNotNull($deficit);
        $this->assertSame(-300_000.0, $deficit['numbers']['peor_deficit']);
    }

    public function test_the_report_spots_charges_that_repeat_every_month(): void
    {
        // Mismo cargo en cuatro meses: deberia aparecer como recurrente.
        foreach ([1, 2, 3, 4] as $monthsAgo) {
            $date = Carbon::today()->subMonths($monthsAgo)->startOfMonth()->addDays(3);

            VariableExpense::create([
                'user_id' => $this->user->id,
                'description' => 'Netflix suscripcion mensual',
                'amount' => 12_000,
                'currency' => 'ARS',
                'amount_usd' => 12,
                'date' => $date->toDateString(),
                'category' => 'Entretenimiento',
                'is_necessary' => false,
            ]);
        }

        $report = app(InsightService::class)->report([$this->user->id], 6);
        $recurring = collect($report['findings'])->firstWhere('key', 'recurrentes');

        $this->assertNotNull($recurring, 'No detecto el cargo recurrente');
        $this->assertSame(144_000.0, $recurring['numbers']['gastos'][0]['anual_estimado']);
        $this->assertSame(4, $recurring['numbers']['gastos'][0]['meses_con_cargo']);
    }

    public function test_the_report_says_how_many_months_the_cushion_covers(): void
    {
        $this->account('Caja', 'ARS', 600_000);

        foreach ([1, 2] as $monthsAgo) {
            $date = Carbon::today()->subMonths($monthsAgo)->startOfMonth()->addDays(5);
            $this->income(500_000, $date->toDateString());
            $this->expense(200_000, 'Supermercado', true, $date->toDateString());
        }

        $report = app(InsightService::class)->report([$this->user->id], 6);
        $runway = collect($report['findings'])->firstWhere('key', 'colchon');

        $this->assertNotNull($runway);
        // Promedia solo los meses con movimiento (2), no los vacios:
        // 600.000 disponibles sobre 200.000 de gasto promedio = 3 meses.
        $this->assertSame(2, $runway['numbers']['meses_con_movimiento']);
        $this->assertSame(3.0, $runway['numbers']['meses_cubiertos']);
    }

    public function test_the_report_warns_about_budgets_heading_over_the_limit(): void
    {
        $budget = Budget::create([
            'user_id' => $this->user->id,
            'name' => 'Salidas',
            'amount' => 50_000,
            'amount_usd' => 50,
            'period' => 'mensual',
        ]);

        VariableExpense::create([
            'user_id' => $this->user->id,
            'budget_id' => $budget->id,
            'description' => 'Restaurante',
            'amount' => 60_000,
            'currency' => 'ARS',
            'amount_usd' => 60,
            'date' => Carbon::today()->toDateString(),
            'category' => 'Restaurantes / Salidas',
            'is_necessary' => false,
        ]);

        $report = app(InsightService::class)->report([$this->user->id], 6);
        $budgets = collect($report['findings'])->firstWhere('key', 'presupuestos');

        $this->assertNotNull($budgets);
        $this->assertSame(120.0, $budgets['numbers']['presupuestos'][0]['porcentaje']);
    }

    public function test_the_report_warns_about_goals_that_will_not_make_it(): void
    {
        $account = $this->account('Ahorro', 'ARS', 10_000);
        $goal = $this->goal([
            'target_amount' => 1_000_000,
            'start_date' => Carbon::today()->subMonths(6)->toDateString(),
            'target_date' => Carbon::today()->addMonth()->toDateString(),
        ]);
        $goal->accounts()->sync([$account->id]);

        $report = app(InsightService::class)->report([$this->user->id], 6);
        $atRisk = collect($report['findings'])->firstWhere('key', 'objetivos_en_riesgo');

        $this->assertNotNull($atRisk);
        $this->assertSame('Mudanza', $atRisk['numbers']['atrasados'][0]['objetivo']);
        $this->assertArrayNotHasKey('pasados_de_limite', $atRisk['numbers']);
    }

    public function test_the_current_month_is_left_out_of_the_diagnosis(): void
    {
        // Un mes en curso con un gasto enorme no debe arruinar el diagnostico,
        // porque todavia no termino.
        $this->income(1_000_000, Carbon::today()->subMonth()->startOfMonth()->addDays(2)->toDateString());
        $this->expense(900_000, 'Supermercado', true, Carbon::today()->toDateString());

        $report = app(InsightService::class)->report([$this->user->id], 6);

        $this->assertSame(Carbon::today()->format('Y-m'), $report['period']['current_month']);
        $this->assertSame(100.0, $report['totals']['savings_rate']);
    }

    public function test_a_broken_spending_ceiling_is_not_reported_as_running_late(): void
    {
        $this->expense(60_000, 'Restaurantes / Salidas', false);

        $this->goal([
            'name' => 'Techo salidas',
            'type' => 'habito',
            'metric' => 'gasto_innecesario',
            'direction' => 'limitar',
            'period' => 'mensual',
            'target_amount' => 40_000,
        ]);

        $report = app(InsightService::class)->report([$this->user->id], 6);
        $finding = collect($report['findings'])->firstWhere('key', 'objetivos_en_riesgo');

        $this->assertNotNull($finding);
        $this->assertSame('Techo salidas', $finding['numbers']['pasados_de_limite'][0]['objetivo']);
        $this->assertArrayNotHasKey('atrasados', $finding['numbers']);
        $this->assertStringContainsString('se paso del limite', $finding['title']);
    }

    public function test_a_goal_already_met_is_not_reported_as_at_risk(): void
    {
        $account = $this->account('Ahorro', 'ARS', 2_000_000);

        $goal = $this->goal([
            'target_amount' => 1_000_000,
            'start_date' => Carbon::today()->subMonths(6)->toDateString(),
            'target_date' => Carbon::today()->addMonth()->toDateString(),
        ]);
        $goal->accounts()->sync([$account->id]);

        $report = app(InsightService::class)->report([$this->user->id], 6);

        $this->assertNull(collect($report['findings'])->firstWhere('key', 'objetivos_en_riesgo'));
    }

    public function test_never_marking_a_gasto_as_unnecessary_is_reported_as_a_gap_not_a_win(): void
    {
        foreach ([1, 2] as $monthsAgo) {
            $date = Carbon::today()->subMonths($monthsAgo)->startOfMonth()->addDays(5);
            $this->income(500_000, $date->toDateString());
            // Todo marcado como necesario.
            $this->expense(200_000, 'Supermercado', true, $date->toDateString());
        }

        $report = app(InsightService::class)->report([$this->user->id], 6);
        $finding = collect($report['findings'])->firstWhere('key', 'gasto_innecesario');

        $this->assertNotNull($finding);
        $this->assertSame('info', $finding['severity'], 'Cero innecesarios no puede figurar como "bien"');
        $this->assertStringContainsString('No estas marcando', $finding['title']);
    }

    public function test_the_reports_page_loads(): void
    {
        $this->income(100_000, Carbon::today()->subMonth()->toDateString());

        $props = $this->get(route('reports.index'))->assertOk()->viewData('page')['props'];

        $this->assertArrayHasKey('findings', $props['report']);
        $this->assertArrayHasKey('monthly', $props['report']);
    }

    public function test_the_new_sections_are_reachable_from_the_mcp(): void
    {
        $names = (new \App\Mcp\ToolRegistry(\App\Mcp\Context::boot($this->user->email)))->names();

        foreach (['goals_list', 'goal_create', 'goal_milestones_set', 'insights_report'] as $tool) {
            $this->assertContains($tool, $names);
        }
    }
}
