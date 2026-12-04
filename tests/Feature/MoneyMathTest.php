<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\AccountTransfer;
use App\Models\Budget;
use App\Models\CreditCard;
use App\Models\CreditCardExpense;
use App\Models\CreditCardPayment;
use App\Models\Family;
use App\Models\FixedExpense;
use App\Models\Income;
use App\Models\SupermarketProduct;
use App\Models\SupermarketPurchase;
use App\Models\User;
use App\Models\VariableExpense;
use App\Services\FinanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * End-to-end cover for every figure the app reports.
 *
 * The rate is fixed at 1000 ARS/USD so each expected number can be written out
 * by hand instead of being derived with the same code under test.
 */
class MoneyMathTest extends TestCase
{
    use RefreshDatabase;

    private const RATE = 1000.0;

    private User $user;

    private Family $family;

    private Account $ars;

    private Account $usd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->family = Family::create(['name' => 'Test', 'usd_rate' => self::RATE]);

        $this->user = User::create([
            'name' => 'Tomas',
            'email' => 'test@bynad.test',
            'password' => 'secret',
            'email_verified_at' => now(),
            'is_admin' => true,
            'is_approved' => true,
        ]);

        $this->family->users()->attach($this->user->id, ['role' => 'admin']);
        $this->actingAs($this->user);

        $this->ars = $this->account('Mercado Pago', 'ARS', 1_000_000);
        $this->usd = $this->account('ARQ', 'USD', 1_000);
    }

    // ------------------------------------------------------------------ setup

    private function account(string $name, string $currency, float $balance): Account
    {
        return Account::create([
            'user_id' => $this->user->id,
            'name' => $name,
            'type' => 'billetera_virtual',
            'currency' => $currency,
            'balance' => $balance,
            'balance_usd' => $currency === 'USD' ? $balance : $balance / self::RATE,
            'opening_balance' => $balance,
        ]);
    }

    private function finance(): FinanceService
    {
        return app(FinanceService::class);
    }

    private function balance(Account $account): float
    {
        return (float) $account->fresh()->balance;
    }

    /** Dashboard props for a month. */
    private function dashboard(?int $month = null, ?int $year = null): array
    {
        $response = $this->get(route('dashboard', [
            'month' => $month ?? now()->month,
            'year' => $year ?? now()->year,
        ]));

        $response->assertOk();

        return $response->viewData('page')['props'];
    }

    private function card(float $limit = 1_000_000): CreditCard
    {
        return CreditCard::create([
            'user_id' => $this->user->id,
            'account_id' => $this->ars->id,
            'name' => 'Visa',
            'brand' => 'visa',
            'limit_amount' => $limit,
            'limit_amount_usd' => $limit / self::RATE,
        ]);
    }

    private function purchase(CreditCard $card, float $amount, int $installments, string $date, string $currency = 'ARS'): CreditCardExpense
    {
        return CreditCardExpense::create([
            'credit_card_id' => $card->id,
            'user_id' => $this->user->id,
            'description' => 'Compra',
            'amount' => $amount,
            'currency' => $currency,
            'amount_usd' => $currency === 'USD' ? $amount : $amount / self::RATE,
            'total_installments' => $installments,
            'current_installment' => 1,
            'installment_amount' => round($amount / $installments, 2),
            'purchase_date' => $date,
        ]);
    }

    // ------------------------------------------------------------------- bug 1

    public function test_fixed_expense_in_usd_is_converted_in_every_total(): void
    {
        $expense = FixedExpense::create([
            'user_id' => $this->user->id,
            'account_id' => $this->ars->id,
            'name' => 'Hosting',
            'amount' => 100,
            'currency' => 'USD',
            'amount_usd' => 100,
            'category' => 'Servicios',
        ]);

        $this->post(route('fixed-expenses.toggle-payment', $expense), [
            'month' => now()->month,
            'year' => now()->year,
            'account_id' => $this->ars->id,
        ])->assertRedirect();

        $props = $this->dashboard();

        // 100 USD at 1000 = 100.000 ARS, not 100.
        $this->assertSame(100_000.0, $props['stats']['totalFixedExpenses']);

        // The category chart has to report the same figure as the total.
        $servicios = collect($props['expensesByCategory'])->firstWhere('category', 'Servicios');
        $this->assertSame(100_000.0, $servicios['total']);

        // And the account paid it in its own currency: 100 USD = 100.000 ARS.
        $this->assertSame(900_000.0, $this->balance($this->ars));
    }

    // ------------------------------------------------------------------- bug 2

    public function test_card_installments_weigh_on_every_month_they_are_due(): void
    {
        $card = $this->card();
        $start = now()->startOfMonth();

        // 60.000 in 6 cuotas = 10.000 per month, for six months.
        $this->purchase($card, 60_000, 6, $start->toDateString());

        foreach (range(0, 5) as $offset) {
            $month = $start->copy()->addMonths($offset);

            $this->assertSame(
                10_000.0,
                $this->dashboard($month->month, $month->year)['stats']['totalCreditCard'],
                "La cuota {$offset} deberia pesar en ".$month->format('Y-m')
            );
        }

        // Once the instalments are over the card stops weighing.
        $after = $start->copy()->addMonths(6);
        $this->assertSame(
            0.0,
            $this->dashboard($after->month, $after->year)['stats']['totalCreditCard']
        );
    }

    // ------------------------------------------------------------------- bug 3

    public function test_budget_spent_converts_usd_expenses(): void
    {
        $budget = Budget::create([
            'user_id' => $this->user->id,
            'name' => 'Servicios',
            'amount' => 100_000,
            'amount_usd' => 100,
            'period' => 'mensual',
        ]);

        $this->post(route('variable-expenses.store'), [
            'user_id' => $this->user->id,
            'description' => 'Hosting',
            'amount' => 50,
            'currency' => 'USD',
            'budget_id' => $budget->id,
            'date' => now()->toDateString(),
        ])->assertRedirect();

        // 50 USD = 50.000 ARS, half of the budget.
        $this->assertSame(50_000.0, $this->finance()->budgetSpentArs($budget, now()->month, now()->year));
        $this->assertSame(50_000.0, $budget->fresh()->spent);

        $dashboardBudget = collect($this->dashboard()['budgets'])->firstWhere('id', $budget->id);
        $this->assertSame(50_000.0, $dashboardBudget['spent']);
        $this->assertSame(50.0, $dashboardBudget['percentage']);

        $props = $this->get(route('variable-expenses.index'))->viewData('page')['props'];
        $this->assertSame(50_000.0, collect($props['budgets'])->firstWhere('id', $budget->id)['spent']);
    }

    // ---------------------------------------------------------------- bugs 4,5

    public function test_card_limit_converts_usd_and_frees_finished_installments(): void
    {
        $card = $this->card(1_000_000);

        // 30 USD in one cuota this month -> 30.000 ARS against the limit.
        $this->purchase($card, 30, 1, now()->toDateString(), 'USD');

        // 12.000 ARS in one cuota five months ago -> already paid off.
        $this->purchase($card, 12_000, 1, now()->copy()->subMonths(5)->toDateString());

        $card->refresh()->load('expenses');

        $this->assertSame(30_000.0, $card->used_amount);
        $this->assertSame(970_000.0, $card->available);

        $props = $this->get(route('credit-cards.index'))->viewData('page')['props'];
        $this->assertSame(30_000.0, (float) $props['cards'][0]['used_amount']);
        $this->assertSame(970_000.0, (float) $props['cards'][0]['available']);
    }

    // ------------------------------------------------------------------- bug 6

    public function test_unpaying_a_fixed_expense_restores_exactly_what_was_deducted(): void
    {
        $expense = FixedExpense::create([
            'user_id' => $this->user->id,
            'account_id' => $this->ars->id,
            'name' => 'Alquiler',
            'amount' => 100_000,
            'currency' => 'ARS',
            'amount_usd' => 100,
        ]);

        $before = $this->balance($this->ars);

        $this->post(route('fixed-expenses.toggle-payment', $expense), [
            'month' => now()->month,
            'year' => now()->year,
            'account_id' => $this->ars->id,
        ])->assertRedirect();

        $this->assertSame($before - 100_000, $this->balance($this->ars));

        // The rent goes up after having paid this month.
        $this->put(route('fixed-expenses.update', $expense), [
            'name' => 'Alquiler',
            'amount' => 150_000,
            'currency' => 'ARS',
            'account_id' => $this->ars->id,
        ])->assertRedirect();

        // Undoing the payment gives back the 100.000 that left, not 150.000.
        $this->post(route('fixed-expenses.toggle-payment', $expense), [
            'month' => now()->month,
            'year' => now()->year,
        ])->assertRedirect();

        $this->assertSame($before, $this->balance($this->ars));
    }

    // ------------------------------------------------------------------- bug 7

    public function test_supermarket_purchase_moves_the_account_balance(): void
    {
        $product = SupermarketProduct::create([
            'name' => 'Leche',
            'category' => 'Lacteos',
            'default_price' => 1_800,
            'default_price_usd' => 1.8,
        ]);

        $before = $this->balance($this->ars);

        $this->post(route('supermarket.purchases.store'), [
            'account_id' => $this->ars->id,
            'date' => now()->toDateString(),
            'store' => 'Carrefour',
            'items' => [
                ['supermarket_product_id' => $product->id, 'quantity' => 3, 'price' => 1_850],
                ['custom_name' => 'Pan', 'quantity' => 1, 'price' => 2_500],
            ],
        ])->assertRedirect();

        $purchase = SupermarketPurchase::firstOrFail();
        $this->assertSame(8_050.0, (float) $purchase->total);
        $this->assertSame($before - 8_050, $this->balance($this->ars));

        $this->delete(route('supermarket.purchases.destroy', $purchase))->assertRedirect();
        $this->assertSame($before, $this->balance($this->ars));
    }

    // ------------------------------------------------------------------- bug 8

    public function test_recalculating_a_balance_matches_the_running_balance(): void
    {
        $this->seedEveryKindOfMovement();

        $incremental = $this->balance($this->ars);

        $account = $this->ars->fresh();
        $account->recalculateBalance();

        $this->assertSame(
            $incremental,
            (float) $account->fresh()->balance,
            'Recalcular el saldo no puede dar distinto que el saldo acumulado'
        );
    }

    public function test_creating_an_account_stores_its_opening_balance(): void
    {
        $this->post(route('accounts.store'), [
            'user_id' => $this->user->id,
            'name' => 'Galicia',
            'type' => 'banco',
            'currency' => 'ARS',
            'balance' => 250_000,
        ])->assertRedirect();

        $account = Account::where('name', 'Galicia')->firstOrFail();

        $this->assertSame(250_000.0, (float) $account->opening_balance);
        $this->assertSame(0.0, $account->movementsTotal());
    }

    public function test_a_manual_balance_adjustment_survives_a_rebuild(): void
    {
        $this->seedEveryKindOfMovement();

        // The real bank says 777.000; the user forces it to reconcile.
        $this->put(route('accounts.update', $this->ars), [
            'user_id' => $this->user->id,
            'name' => $this->ars->name,
            'type' => $this->ars->type,
            'currency' => 'ARS',
            'balance' => 777_000,
        ])->assertRedirect();

        $this->assertSame(777_000.0, $this->balance($this->ars));

        $account = $this->ars->fresh();
        $account->recalculateBalance();

        $this->assertSame(777_000.0, (float) $account->fresh()->balance);
    }

    public function test_balance_always_equals_opening_plus_movements(): void
    {
        $this->seedEveryKindOfMovement();

        foreach ([$this->ars, $this->usd] as $account) {
            $account = $account->fresh();

            $this->assertSame(
                round((float) $account->opening_balance + $account->movementsTotal(), 2),
                round((float) $account->balance, 2),
                "El saldo de \"{$account->name}\" no coincide con inicial + movimientos"
            );
        }
    }

    // ---------------------------------------------------------------- bugs 9,10

    public function test_account_statement_adds_up_to_the_balance(): void
    {
        $opening = $this->balance($this->ars);

        $this->seedEveryKindOfMovement();

        $props = $this->get(route('accounts.show', $this->ars))->viewData('page')['props'];

        $in = (float) $props['summary']['total_in'];
        $out = (float) $props['summary']['total_out'];

        $this->assertSame(
            round($opening + $in - $out, 2),
            round($this->balance($this->ars), 2),
            'El extracto tiene que cerrar con el saldo de la cuenta'
        );

        $types = collect($props['movements'])->pluck('type');
        $this->assertTrue($types->contains('credit_card_payment'), 'Falta el pago de resumen en el extracto');
        $this->assertTrue($types->contains('transfer_out'));

        // The outgoing transfer shows what actually left: 100.000, not 100.000 + 500.
        $transferOut = collect($props['movements'])->firstWhere('type', 'transfer_out');
        $this->assertSame(100_000.0, (float) $transferOut['amount']);
    }

    // ------------------------------------------------------------------ bug 11

    public function test_paying_a_statement_charges_only_that_month(): void
    {
        $card = $this->card();
        $this->purchase($card, 60_000, 6, now()->startOfMonth()->toDateString());

        $before = $this->balance($this->ars);

        $this->post(route('credit-cards.pay-statement', $card), [
            'month' => now()->month,
            'year' => now()->year,
            'account_id' => $this->ars->id,
        ])->assertRedirect();

        // One cuota of 10.000, not the whole 60.000.
        $this->assertSame(10_000.0, (float) CreditCardPayment::firstOrFail()->amount);
        $this->assertSame($before - 10_000, $this->balance($this->ars));

        // Paying again toggles it off and gives the money back.
        $this->post(route('credit-cards.pay-statement', $card), [
            'month' => now()->month,
            'year' => now()->year,
            'account_id' => $this->ars->id,
        ])->assertRedirect();

        $this->assertSame($before, $this->balance($this->ars));
        $this->assertSame(0, CreditCardPayment::count());
    }

    // --------------------------------------------------------- transfers / USD

    public function test_transfer_across_currencies_keeps_both_balances_right(): void
    {
        $this->post(route('accounts.transfer'), [
            'from_account_id' => $this->usd->id,
            'to_account_id' => $this->ars->id,
            'amount' => 100,
            'commission' => 2,
        ])->assertRedirect();

        // The source loses the full 100; the destination gets (100 - 2) * 1000.
        $this->assertSame(900.0, $this->balance($this->usd));
        $this->assertSame(1_098_000.0, $this->balance($this->ars));

        $transfer = AccountTransfer::firstOrFail();
        $this->assertSame(98_000.0, (float) $transfer->amount_received);

        $this->delete(route('accounts.transfers.destroy', $transfer))->assertRedirect();

        $this->assertSame(1_000.0, $this->balance($this->usd));
        $this->assertSame(1_000_000.0, $this->balance($this->ars));
    }

    public function test_editing_a_transfer_reverses_the_old_amounts_first(): void
    {
        $this->post(route('accounts.transfer'), [
            'from_account_id' => $this->usd->id,
            'to_account_id' => $this->ars->id,
            'amount' => 100,
            'commission' => 2,
        ])->assertRedirect();

        $transfer = AccountTransfer::firstOrFail();

        // Correct it to 300 with no commission.
        $this->put(route('accounts.transfers.update', $transfer), [
            'amount' => 300,
            'commission' => 0,
        ])->assertRedirect();

        // Only the new figures may be reflected: 1000 - 300 and 1.000.000 + 300.000.
        $this->assertSame(700.0, $this->balance($this->usd));
        $this->assertSame(1_300_000.0, $this->balance($this->ars));
        $this->assertSame(300_000.0, (float) $transfer->fresh()->amount_received);

        $this->delete(route('accounts.transfers.destroy', $transfer))->assertRedirect();

        $this->assertSame(1_000.0, $this->balance($this->usd));
        $this->assertSame(1_000_000.0, $this->balance($this->ars));
    }

    public function test_dashboard_total_is_the_sum_of_its_parts(): void
    {
        $this->seedEveryKindOfMovement();

        $stats = $this->dashboard()['stats'];

        $this->assertSame(
            round(
                $stats['totalFixedExpenses']
                + $stats['totalVariableExpenses']
                + $stats['totalSupermarket']
                + $stats['totalCreditCard'],
                2
            ),
            round($stats['totalExpenses'], 2)
        );

        $this->assertSame(
            round($stats['totalIncomes'] - $stats['totalExpenses'], 2),
            round($stats['balance'], 2)
        );

        $this->assertSame(
            round($stats['necessaryExpenses'] + $stats['unnecessaryExpenses'], 2),
            round($stats['totalVariableExpenses'], 2)
        );
    }

    public function test_every_movement_can_be_undone_back_to_the_opening_balance(): void
    {
        $openingArs = $this->balance($this->ars);
        $openingUsd = $this->balance($this->usd);

        $this->seedEveryKindOfMovement();

        $this->assertNotSame($openingArs, $this->balance($this->ars));

        // Undo everything through the same endpoints that created it.
        foreach (CreditCardPayment::all() as $payment) {
            $this->post(route('credit-cards.pay-statement', $payment->credit_card_id), [
                'month' => $payment->month,
                'year' => $payment->year,
                'account_id' => $payment->account_id,
            ])->assertRedirect();
        }

        foreach (SupermarketPurchase::all() as $purchase) {
            $this->delete(route('supermarket.purchases.destroy', $purchase))->assertRedirect();
        }

        foreach (FixedExpense::all() as $expense) {
            $this->post(route('fixed-expenses.toggle-payment', $expense), [
                'month' => now()->month,
                'year' => now()->year,
            ])->assertRedirect();
        }

        foreach (VariableExpense::all() as $expense) {
            $this->delete(route('variable-expenses.destroy', $expense))->assertRedirect();
        }

        foreach (Income::all() as $income) {
            $this->delete(route('incomes.destroy', $income))->assertRedirect();
        }

        foreach (AccountTransfer::all() as $transfer) {
            $this->delete(route('accounts.transfers.destroy', $transfer))->assertRedirect();
        }

        $this->assertSame($openingArs, $this->balance($this->ars), 'La cuenta en pesos no volvio a su saldo inicial');
        $this->assertSame($openingUsd, $this->balance($this->usd), 'La cuenta en dolares no volvio a su saldo inicial');
    }

    /**
     * One of every kind of movement on the ARS account, each through its own
     * endpoint so the controllers' arithmetic is what gets exercised.
     */
    private function seedEveryKindOfMovement(): void
    {
        $this->post(route('incomes.store'), [
            'user_id' => $this->user->id,
            'description' => 'Factura',
            'amount' => 500,
            'currency' => 'USD',
            'account_id' => $this->ars->id,
            'date' => now()->toDateString(),
        ])->assertRedirect();

        $this->post(route('variable-expenses.store'), [
            'user_id' => $this->user->id,
            'description' => 'Nafta',
            'amount' => 35_000,
            'currency' => 'ARS',
            'account_id' => $this->ars->id,
            'date' => now()->toDateString(),
            'category' => 'Transporte',
            'is_necessary' => true,
        ])->assertRedirect();

        $this->post(route('variable-expenses.store'), [
            'user_id' => $this->user->id,
            'description' => 'Cine',
            'amount' => 12_000,
            'currency' => 'ARS',
            'account_id' => $this->ars->id,
            'date' => now()->toDateString(),
            'category' => 'Salidas',
            'is_necessary' => false,
        ])->assertRedirect();

        $fixed = FixedExpense::create([
            'user_id' => $this->user->id,
            'account_id' => $this->ars->id,
            'name' => 'Luz',
            'amount' => 40_000,
            'currency' => 'ARS',
            'amount_usd' => 40,
            'category' => 'Servicios',
        ]);

        $this->post(route('fixed-expenses.toggle-payment', $fixed), [
            'month' => now()->month,
            'year' => now()->year,
            'account_id' => $this->ars->id,
        ])->assertRedirect();

        $this->post(route('supermarket.purchases.store'), [
            'account_id' => $this->ars->id,
            'date' => now()->toDateString(),
            'store' => 'Dia',
            'items' => [['custom_name' => 'Verdura', 'quantity' => 2, 'price' => 4_000]],
        ])->assertRedirect();

        $card = $this->card();
        $this->purchase($card, 60_000, 6, now()->startOfMonth()->toDateString());

        $this->post(route('credit-cards.pay-statement', $card), [
            'month' => now()->month,
            'year' => now()->year,
            'account_id' => $this->ars->id,
        ])->assertRedirect();

        $this->post(route('accounts.transfer'), [
            'from_account_id' => $this->ars->id,
            'to_account_id' => $this->usd->id,
            'amount' => 100_000,
            'commission' => 500,
        ])->assertRedirect();
    }
}
