<?php

namespace App\Mcp\Tools;

use App\Mcp\Context;
use App\Mcp\ToolError;
use App\Services\FinanceService;
use Carbon\Carbon;

/**
 * Shared plumbing for tool providers: schema shorthands and argument coercion.
 */
abstract class Tools
{
    public function __construct(
        protected Context $ctx,
        protected FinanceService $finance,
    ) {
    }

    /** @return array<int,array> */
    abstract public function tools(): array;

    // ---------------------------------------------------------------- schemas

    protected function schema(array $properties, array $required = []): array
    {
        return [
            'type' => 'object',
            // An empty PHP array encodes as [], but JSON Schema needs {} here.
            'properties' => $properties ?: new \stdClass(),
            'required' => $required,
            'additionalProperties' => false,
        ];
    }

    protected function str(string $description, ?array $enum = null): array
    {
        $schema = ['type' => 'string', 'description' => $description];

        if ($enum) {
            $schema['enum'] = $enum;
        }

        return $schema;
    }

    protected function num(string $description): array
    {
        return ['type' => 'number', 'description' => $description];
    }

    protected function int(string $description): array
    {
        return ['type' => 'integer', 'description' => $description];
    }

    protected function bool(string $description): array
    {
        return ['type' => 'boolean', 'description' => $description];
    }

    protected function date(string $description): array
    {
        return ['type' => 'string', 'description' => $description.' (YYYY-MM-DD)'];
    }

    /** Owner selection, accepted by every tool that creates a record. */
    protected function personProps(): array
    {
        return [
            'user_id' => $this->int('Id del titular. Por defecto, el usuario del MCP.'),
            'person' => $this->str('Nombre del titular (alternativa a user_id).'),
        ];
    }

    protected function periodProps(): array
    {
        return [
            'month' => $this->int('Mes 1-12. Por defecto, el mes actual.'),
            'year' => $this->int('Anio. Por defecto, el anio actual.'),
        ];
    }

    protected function currencyProp(): array
    {
        return $this->str('Moneda del monto. ARS por defecto.', ['ARS', 'USD']);
    }

    // -------------------------------------------------------------- arguments

    protected function required(array $args, string $key)
    {
        if (! isset($args[$key]) || $args[$key] === '' || $args[$key] === []) {
            throw new ToolError("Falta el parametro obligatorio \"{$key}\".");
        }

        return $args[$key];
    }

    protected function amount(array $args, string $key = 'amount'): float
    {
        $value = $this->required($args, $key);

        if (! is_numeric($value)) {
            throw new ToolError("\"{$key}\" debe ser un numero.");
        }

        return round((float) $value, 2);
    }

    protected function currency(array $args, string $key = 'currency'): string
    {
        $currency = strtoupper((string) ($args[$key] ?? 'ARS'));

        if (! in_array($currency, ['ARS', 'USD'], true)) {
            throw new ToolError('La moneda debe ser ARS o USD.');
        }

        return $currency;
    }

    protected function dateArg(array $args, string $key = 'date', ?string $default = null): string
    {
        $value = $args[$key] ?? $default;

        if (! $value) {
            return Carbon::today()->toDateString();
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            throw new ToolError("\"{$key}\" no es una fecha valida: {$value}");
        }
    }

    protected function month(array $args): int
    {
        $month = (int) ($args['month'] ?? Carbon::today()->month);

        if ($month < 1 || $month > 12) {
            throw new ToolError('El mes debe estar entre 1 y 12.');
        }

        return $month;
    }

    protected function year(array $args): int
    {
        return (int) ($args['year'] ?? Carbon::today()->year);
    }

    protected function boolArg(array $args, string $key, bool $default = true): bool
    {
        if (! array_key_exists($key, $args) || $args[$key] === null) {
            return $default;
        }

        return filter_var($args[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    /** Only the keys the caller actually sent, for partial updates. */
    protected function only(array $args, array $keys): array
    {
        return array_intersect_key($args, array_flip($keys));
    }

    protected function limit(array $args, int $default = 50, int $max = 500): int
    {
        return max(1, min($max, (int) ($args['limit'] ?? $default)));
    }

    /** Accept either account_id or an account name. */
    protected function resolveAccountId(array $args, string $idKey = 'account_id', string $nameKey = 'account'): ?int
    {
        if (! empty($args[$idKey])) {
            return $this->ctx->account((int) $args[$idKey])->id;
        }

        if (empty($args[$nameKey])) {
            return null;
        }

        $name = (string) $args[$nameKey];

        $accounts = \App\Models\Account::whereIn('user_id', $this->ctx->familyUserIds)->get();

        $exact = $accounts->first(fn ($a) => mb_strtolower($a->name) === mb_strtolower($name));

        if ($exact) {
            return $exact->id;
        }

        $matches = $accounts->filter(
            fn ($a) => str_contains(mb_strtolower($a->name), mb_strtolower($name))
                || str_contains(mb_strtolower((string) $a->institution), mb_strtolower($name))
        );

        if ($matches->count() === 1) {
            return $matches->first()->id;
        }

        $available = $accounts->pluck('name')->implode(', ');

        throw new ToolError(
            $matches->count() > 1
                ? "\"{$name}\" coincide con varias cuentas. Cuentas: {$available}."
                : "No encontre una cuenta que coincida con \"{$name}\". Cuentas: {$available}."
        );
    }

    /** Accept either budget_id or a budget name. */
    protected function resolveBudgetId(array $args): ?int
    {
        if (! empty($args['budget_id'])) {
            $budget = \App\Models\Budget::whereIn('user_id', $this->ctx->familyUserIds)
                ->find((int) $args['budget_id']);

            if (! $budget) {
                throw new ToolError("No existe el presupuesto {$args['budget_id']} en tu familia.");
            }

            return $budget->id;
        }

        if (empty($args['budget'])) {
            return null;
        }

        $name = (string) $args['budget'];

        $budgets = \App\Models\Budget::whereIn('user_id', $this->ctx->familyUserIds)->get();

        $match = $budgets->first(fn ($b) => mb_strtolower($b->name) === mb_strtolower($name))
            ?? $budgets->first(fn ($b) => str_contains(mb_strtolower($b->name), mb_strtolower($name)));

        if (! $match) {
            $available = $budgets->pluck('name')->implode(', ') ?: 'ninguno';

            throw new ToolError("No encontre el presupuesto \"{$name}\". Presupuestos: {$available}.");
        }

        return $match->id;
    }

    protected function accountProps(): array
    {
        return [
            'account_id' => $this->int('Id de la cuenta que se debita o acredita.'),
            'account' => $this->str('Nombre de la cuenta (alternativa a account_id).'),
        ];
    }

    /**
     * Los topes del plan valen igual por chat que por la web: si no, el MCP
     * seria una puerta para saltearlos.
     */
    protected function assertPlanAllows(string $what): void
    {
        $plans = app(\App\Services\PlanService::class);

        if (! $plans->canAdd($this->ctx->family, $what)) {
            throw new ToolError($plans->limitMessage($this->ctx->family, $what));
        }
    }

    protected function money(float $amount): string
    {
        return number_format($amount, 2, ',', '.');
    }
}
