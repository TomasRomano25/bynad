<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\AccountRetention;
use App\Models\AccountTransfer;
use App\Models\CreditCardPayment;
use App\Models\FixedExpense;
use App\Models\Income;
use App\Models\Setting;
use App\Models\SupermarketPurchase;
use App\Models\VariableExpense;
use App\Services\FinanceService;
use App\Services\PlanService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class AccountController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $family = $user->families()->first();
        $familyUserIds = $family ? $family->users()->pluck('users.id')->toArray() : [$user->id];

        $usdRate = Setting::getUsdRate();

        $accounts = Account::whereIn('user_id', $familyUserIds)
            ->with(['user', 'activeRetentions'])
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($a) use ($usdRate) {
                $frozen = $a->frozenAmount();
                $arr = $a->toArray();
                $arr['frozen_amount']     = round($frozen, 2);
                $arr['available_balance'] = round((float) $a->balance - $frozen, 2);
                $arr['frozen_amount_usd'] = $a->currency === 'USD'
                    ? round($frozen, 2)
                    : round($frozen / $usdRate, 2);
                $arr['available_balance_usd'] = $a->currency === 'USD'
                    ? round((float) $a->balance - $frozen, 2)
                    : round(((float) $a->balance - $frozen) / $usdRate, 2);
                return $arr;
            });

        $familyUsers = $family ? $family->users()->get(['users.id', 'users.name']) : collect([$user]);

        return Inertia::render('Accounts/Index', [
            'accounts' => $accounts,
            'familyUsers' => $familyUsers,
            'usdRate' => $usdRate,
        ]);
    }

    public function show(Request $request, Account $account)
    {
        $usdRate = Setting::getUsdRate();
        $movements = collect();

        // Incomes
        Income::where('account_id', $account->id)->with('user')->get()
            ->each(function ($i) use (&$movements, $usdRate) {
                $amountArs = ($i->currency ?? 'ARS') === 'USD' ? $i->amount * $usdRate : $i->amount;
                $movements->push([
                    'id'          => 'income-' . $i->id,
                    'date'        => $i->date,
                    'description' => $i->source,
                    'type'        => 'income',
                    'label'       => 'Ingreso',
                    'amount'      => (float) $i->amount,
                    'amount_ars'  => round($amountArs, 2),
                    'currency'    => $i->currency ?? 'ARS',
                    'direction'   => '+',
                    'person'      => $i->user?->name,
                    'category'    => null,
                    'necessary'   => null,
                ]);
            });

        // Variable expenses
        VariableExpense::where('account_id', $account->id)->with('user')->get()
            ->each(function ($e) use (&$movements, $usdRate) {
                $amountArs = ($e->currency ?? 'ARS') === 'USD' ? $e->amount * $usdRate : $e->amount;
                $movements->push([
                    'id'          => 'var-' . $e->id,
                    'date'        => $e->date,
                    'description' => $e->description,
                    'type'        => 'variable_expense',
                    'label'       => 'Gasto Variable',
                    'amount'      => (float) $e->amount,
                    'amount_ars'  => round($amountArs, 2),
                    'currency'    => $e->currency ?? 'ARS',
                    'direction'   => '-',
                    'person'      => $e->user?->name,
                    'category'    => $e->category,
                    'necessary'   => $e->is_necessary,
                ]);
            });

        // Fixed expense payments
        DB::table('fixed_expense_payments')
            ->join('fixed_expenses', 'fixed_expenses.id', '=', 'fixed_expense_payments.fixed_expense_id')
            ->join('users', 'users.id', '=', 'fixed_expenses.user_id')
            ->where('fixed_expenses.account_id', $account->id)
            ->where('fixed_expense_payments.paid', true)
            ->select('fixed_expense_payments.*', 'fixed_expenses.name as expense_name',
                     'fixed_expenses.category', 'fixed_expenses.currency',
                     'users.name as user_name')
            ->get()
            ->each(function ($p) use (&$movements, $usdRate) {
                $amountArs = ($p->currency ?? 'ARS') === 'USD' ? $p->amount_paid * $usdRate : $p->amount_paid;
                $movements->push([
                    'id'          => 'fixed-' . $p->id,
                    'date'        => $p->paid_date ?: \Carbon\Carbon::create($p->year, $p->month, 1)->toDateString(),
                    'description' => $p->expense_name,
                    'type'        => 'fixed_expense',
                    'label'       => 'Gasto Fijo',
                    'amount'      => (float) $p->amount_paid,
                    'amount_ars'  => round($amountArs, 2),
                    'currency'    => $p->currency ?? 'ARS',
                    'direction'   => '-',
                    'person'      => $p->user_name,
                    'category'    => $p->category,
                    'necessary'   => null,
                ]);
            });

        // Supermarket purchases
        SupermarketPurchase::where('account_id', $account->id)->with('user')->get()
            ->each(function ($s) use (&$movements) {
                $movements->push([
                    'id'          => 'super-' . $s->id,
                    'date'        => $s->date,
                    'description' => $s->store ?? 'Compra supermercado',
                    'type'        => 'supermarket',
                    'label'       => 'Supermercado',
                    'amount'      => (float) $s->total,
                    'amount_ars'  => (float) $s->total,
                    'currency'    => 'ARS',
                    'direction'   => '-',
                    'person'      => $s->user?->name,
                    'category'    => 'Supermercado',
                    'necessary'   => true,
                ]);
            });

        // Transfers out
        AccountTransfer::where('from_account_id', $account->id)->with('toAccount')->get()
            ->each(function ($t) use (&$movements, $account) {
                // Only `amount` is deducted from the source: the commission is
                // taken out of it, not charged on top.
                $total = (float) $t->amount;
                $movements->push([
                    'id'                  => 'transfer-out-' . $t->id,
                    'transfer_id'         => $t->id,
                    'transfer_amount'     => (float) $t->amount,
                    'transfer_commission' => (float) $t->commission,
                    'transfer_notes'      => $t->notes,
                    'date'                => $t->transferred_at ?? $t->created_at->toDateString(),
                    'description'         => 'Transferencia a ' . ($t->toAccount?->name ?? '?'),
                    'type'                => 'transfer_out',
                    'label'               => 'Transferencia',
                    'amount'              => $total,
                    'amount_ars'          => $total,
                    'currency'            => $account->currency,
                    'direction'           => '-',
                    'person'              => null,
                    'category'            => null,
                    'necessary'           => null,
                ]);
            });

        // Transfers in
        AccountTransfer::where('to_account_id', $account->id)->with('fromAccount')->get()
            ->each(function ($t) use (&$movements, $account) {
                $movements->push([
                    'id'          => 'transfer-in-' . $t->id,
                    'transfer_id' => $t->id,
                    'transfer_amount' => (float) $t->amount,
                    'transfer_commission' => (float) $t->commission,
                    'transfer_notes' => $t->notes,
                    'date'        => $t->transferred_at ?? $t->created_at->toDateString(),
                    'description' => 'Transferencia desde ' . ($t->fromAccount?->name ?? '?'),
                    'type'        => 'transfer_in',
                    'label'       => 'Transferencia',
                    'amount'      => (float) $t->amount_received,
                    'amount_ars'  => (float) $t->amount_received,
                    'currency'    => $account->currency,
                    'direction'   => '+',
                    'person'      => null,
                    'category'    => null,
                    'necessary'   => null,
                ]);
            });

        // Credit card statements paid from this account also take money out of it.
        CreditCardPayment::where('account_id', $account->id)->with('creditCard')->get()
            ->each(function ($p) use (&$movements, $account, $usdRate) {
                $amountOwn = $account->currency === 'USD'
                    ? round((float) $p->amount / $usdRate, 2)
                    : (float) $p->amount;

                $movements->push([
                    'id'          => 'cc-payment-' . $p->id,
                    'date'        => $p->paid_at
                        ? $p->paid_at->toDateString()
                        : \Carbon\Carbon::create($p->year, $p->month, 1)->toDateString(),
                    'description' => 'Pago resumen ' . ($p->creditCard?->name ?? 'tarjeta')
                        . sprintf(' (%02d/%04d)', $p->month, $p->year),
                    'type'        => 'credit_card_payment',
                    'label'       => 'Tarjeta',
                    'amount'      => $amountOwn,
                    'amount_ars'  => round((float) $p->amount, 2),
                    'currency'    => $account->currency,
                    'direction'   => '-',
                    'person'      => null,
                    'category'    => 'Tarjeta de credito',
                    'necessary'   => null,
                ]);
            });

        $sorted = $movements->sortByDesc('date')->values();

        $retentions = $account->retentions()->orderByRaw('released_at IS NULL DESC')->orderByDesc('date')->get();
        $frozen = $account->frozenAmount();

        return Inertia::render('Accounts/Show', [
            'account'   => $account->load('user'),
            'movements' => $sorted,
            'usdRate'   => $usdRate,
            'retentions'        => $retentions,
            'frozenAmount'      => round($frozen, 2),
            'availableBalance'  => round((float) $account->balance - $frozen, 2),
            'summary'   => [
                'total_in'  => round($movements->where('direction', '+')->sum('amount_ars'), 2),
                'total_out' => round($movements->where('direction', '-')->sum('amount_ars'), 2),
            ],
        ]);
    }

    public function storeRetention(Request $request, Account $account)
    {
        $this->authorizeAccount($request, $account);

        $validated = $request->validate([
            'amount'      => 'required|numeric|min:0.01',
            'currency'    => 'required|in:ARS,USD',
            'description' => 'required|string|max:255',
            'date'        => 'required|date',
            'notes'       => 'nullable|string|max:500',
        ], [
            'amount.required'      => 'Ingresa el monto retenido.',
            'description.required' => 'Describi la retencion (ej: PayPal en revision).',
            'date.required'        => 'Indica la fecha de la retencion.',
        ]);

        AccountRetention::create([
            'account_id'  => $account->id,
            'amount'      => $validated['amount'],
            'currency'    => $validated['currency'],
            'description' => $validated['description'],
            'date'        => $validated['date'],
            'notes'       => $validated['notes'] ?? null,
        ]);

        return redirect()->back()->with('success', 'Retencion registrada.');
    }

    public function releaseRetention(Request $request, AccountRetention $retention)
    {
        $this->authorizeAccount($request, $retention->account);
        $retention->update(['released_at' => now()->toDateString()]);
        return redirect()->back()->with('success', 'Retencion liberada.');
    }

    public function destroyRetention(Request $request, AccountRetention $retention)
    {
        $this->authorizeAccount($request, $retention->account);
        $retention->delete();
        return redirect()->back()->with('success', 'Retencion eliminada.');
    }

    private function authorizeAccount(Request $request, ?Account $account): void
    {
        $family = $request->user()->families()->first();
        $familyUserIds = $family ? $family->users()->pluck('users.id')->toArray() : [$request->user()->id];
        abort_unless($account && in_array($account->user_id, $familyUserIds, true), 403);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'name' => 'required|string|max:255',
            'type' => 'required|in:banco,billetera_virtual,efectivo,otro',
            'institution' => 'nullable|string|max:255',
            'currency' => 'required|string|max:10',
            'balance' => 'required|numeric',
            'color' => 'nullable|string|max:7',
        ], [
            'user_id.required' => 'Selecciona el titular de la cuenta.',
            'name.required' => 'El nombre de la cuenta es obligatorio.',
            'type.required' => 'Selecciona un tipo de cuenta.',
            'currency.required' => 'Selecciona una moneda.',
            'balance.required' => 'Ingresa el saldo de la cuenta.',
            'balance.numeric' => 'El saldo debe ser un numero valido.',
        ]);

        try {
            // El plan gratis tiene un tope de accounts. Nunca esconde lo ya
            // cargado: solo frena agregar mas.
            $plans = app(PlanService::class);
            $family = $request->user()->families()->first();

            if (! $plans->canAdd($family, 'accounts')) {
                return redirect()->back()->with('error', $plans->limitMessage($family, 'accounts'));
            }

            $usdRate = Setting::getUsdRate();
            $validated['balance_usd'] = $validated['currency'] === 'USD'
                ? $validated['balance']
                : round($validated['balance'] / $usdRate, 2);

            // What the account starts with, so the balance can be rebuilt later.
            $validated['opening_balance'] = $validated['balance'];

            Account::create($validated);

            return redirect()->back()->with('success', 'La cuenta "' . $validated['name'] . '" fue creada correctamente.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'No se pudo crear la cuenta. Verifica los datos e intenta nuevamente.');
        }
    }

    public function update(Request $request, Account $account)
    {
        $validated = $request->validate([
            'user_id'     => 'required|exists:users,id',
            'name'        => 'required|string|max:255',
            'type'        => 'required|in:banco,billetera_virtual,efectivo,otro',
            'institution' => 'nullable|string|max:255',
            'currency'    => 'required|string|max:10',
            'color'       => 'nullable|string|max:7',
            'balance'     => 'nullable|numeric',
        ], [
            'user_id.required' => 'Selecciona el titular de la cuenta.',
            'name.required'    => 'El nombre de la cuenta es obligatorio.',
            'balance.numeric'  => 'El saldo debe ser un numero valido.',
        ]);

        try {
            // Balance is normally managed automatically by income/expense/transfer
            // operations, but the user can adjust it manually here to reconcile.
            $manualBalance = $request->has('balance') && $request->get('balance') !== null;
            $balance = $manualBalance ? (float) $validated['balance'] : null;
            unset($validated['balance']);

            $account->fill($validated);

            if ($manualBalance) {
                $usdRate = Setting::getUsdRate();
                $account->balance = $balance;
                $account->balance_usd = $account->currency === 'USD'
                    ? round($balance, 2)
                    : round($balance / $usdRate, 2);

                // Re-anchor the opening balance so a manual adjustment survives
                // a later rebuild instead of being undone by it.
                $account->anchorOpeningBalance();
            }

            $account->save();

            return redirect()->back()->with('success', 'La cuenta "' . $validated['name'] . '" fue actualizada.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'No se pudo actualizar la cuenta. Intenta nuevamente.');
        }
    }

    public function destroy(Account $account)
    {
        try {
            $name = $account->name;
            $account->delete();
            return redirect()->back()->with('success', 'La cuenta "' . $name . '" fue eliminada.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'No se pudo eliminar la cuenta. Puede tener gastos o ingresos asociados.');
        }
    }

    public function updateTransfer(Request $request, AccountTransfer $transfer)
    {
        $validated = $request->validate([
            'amount'     => 'required|numeric|min:0.01',
            'commission' => 'nullable|numeric|min:0',
            'notes'      => 'nullable|string|max:255',
        ]);

        try {
            DB::transaction(function () use ($validated, $transfer) {
                $finance = app(FinanceService::class);

                $finance->reverseTransfer($transfer);

                $from = Account::findOrFail($transfer->from_account_id);
                $to   = Account::findOrFail($transfer->to_account_id);

                $amount     = (float) $validated['amount'];
                $commission = (float) ($validated['commission'] ?? 0);

                $from->balance -= $amount;
                $finance->syncUsd($from);
                $from->save();

                $received = $finance->convert($amount - $commission, $from, $to);

                $to->balance += $received;
                $finance->syncUsd($to);
                $to->save();

                $transfer->update([
                    'amount'          => $amount,
                    'amount_received' => $received,
                    'commission'      => $commission,
                    'notes'           => $validated['notes'] ?? null,
                ]);
            });

            return redirect()->back()->with('success', 'Transferencia actualizada.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'No se pudo actualizar la transferencia.');
        }
    }

    public function destroyTransfer(AccountTransfer $transfer)
    {
        try {
            DB::transaction(function () use ($transfer) {
                app(FinanceService::class)->reverseTransfer($transfer);
                $transfer->delete();
            });

            return redirect()->back()->with('success', 'Transferencia eliminada.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'No se pudo eliminar la transferencia.');
        }
    }

    public function transfer(Request $request)
    {
        $validated = $request->validate([
            'from_account_id' => 'required|exists:accounts,id',
            'to_account_id'   => 'required|exists:accounts,id|different:from_account_id',
            'amount'          => 'required|numeric|min:0.01',
            'commission'      => 'nullable|numeric|min:0',
            'notes'           => 'nullable|string|max:255',
        ], [
            'from_account_id.required'  => 'Selecciona la cuenta de origen.',
            'to_account_id.required'    => 'Selecciona la cuenta de destino.',
            'to_account_id.different'   => 'Las cuentas deben ser distintas.',
            'amount.required'           => 'Ingresa el monto a transferir.',
            'amount.min'                => 'El monto debe ser mayor a 0.',
        ]);

        try {
            app(FinanceService::class)->transfer(
                Account::findOrFail($validated['from_account_id']),
                Account::findOrFail($validated['to_account_id']),
                (float) $validated['amount'],
                (float) ($validated['commission'] ?? 0),
                $validated['notes'] ?? null
            );

            return redirect()->back()->with('success', 'Transferencia realizada correctamente.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'No se pudo realizar la transferencia.');
        }
    }
}
