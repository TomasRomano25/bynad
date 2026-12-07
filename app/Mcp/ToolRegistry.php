<?php

namespace App\Mcp;

use App\Mcp\Tools\AccountTools;
use App\Mcp\Tools\AssetTools;
use App\Mcp\Tools\BudgetTools;
use App\Mcp\Tools\CreditCardTools;
use App\Mcp\Tools\FixedExpenseTools;
use App\Mcp\Tools\GoalTools;
use App\Mcp\Tools\IncomeTools;
use App\Mcp\Tools\InsightTools;
use App\Mcp\Tools\OverviewTools;
use App\Mcp\Tools\SupermarketTools;
use App\Mcp\Tools\TransferTools;
use App\Mcp\Tools\VariableExpenseTools;
use App\Services\FinanceService;

class ToolRegistry
{
    /** @var array<string,array> */
    private array $tools = [];

    public function __construct(private Context $context)
    {
        $finance = new FinanceService($context->usdRate);

        $providers = [
            OverviewTools::class,
            AccountTools::class,
            TransferTools::class,
            VariableExpenseTools::class,
            FixedExpenseTools::class,
            IncomeTools::class,
            CreditCardTools::class,
            BudgetTools::class,
            AssetTools::class,
            SupermarketTools::class,
            GoalTools::class,
            InsightTools::class,
        ];

        foreach ($providers as $provider) {
            foreach ((new $provider($context, $finance))->tools() as $tool) {
                $this->tools[$tool['name']] = $tool;
            }
        }
    }

    /** Tool list in the shape the MCP spec expects. */
    public function definitions(): array
    {
        return array_values(array_map(function (array $tool) {
            $definition = [
                'name' => $tool['name'],
                'description' => $tool['description'],
                'inputSchema' => $tool['schema'],
            ];

            if (isset($tool['title'])) {
                $definition['title'] = $tool['title'];
            }

            $definition['annotations'] = [
                'readOnlyHint' => (bool) ($tool['readOnly'] ?? false),
                'destructiveHint' => (bool) ($tool['destructive'] ?? false),
                'idempotentHint' => (bool) ($tool['idempotent'] ?? false),
                'openWorldHint' => false,
            ];

            return $definition;
        }, $this->tools));
    }

    public function call(string $name, array $arguments)
    {
        if (! isset($this->tools[$name])) {
            throw new ToolError("No existe la herramienta \"{$name}\".");
        }

        return ($this->tools[$name]['handler'])($arguments);
    }

    public function names(): array
    {
        return array_keys($this->tools);
    }

    public function instructions(): string
    {
        $members = $this->context->members()
            ->map(fn ($m) => "{$m['name']} (id {$m['id']})")
            ->implode(', ');

        return implode("\n", [
            'Bynad Finance: finanzas familiares (cuentas, tarjetas, gastos, ingresos, patrimonio).',
            "Actuando como: {$this->context->user->name} <{$this->context->user->email}>.",
            'Familia: '.($this->context->family->name ?? 'sin familia')." | Miembros: {$members}.",
            'Cotizacion USD vigente: '.number_format($this->context->usdRate, 2).' ARS por dolar.',
            '',
            'Convenciones:',
            '- Los montos se guardan en la moneda indicada en "currency" (ARS por defecto); la conversion a la otra moneda la hace el sistema con la cotizacion de la familia.',
            '- Las fechas van en formato YYYY-MM-DD. Si se omiten, se usa la fecha de hoy.',
            '- Si un gasto o ingreso se vincula a una cuenta (account_id), el saldo de esa cuenta se ajusta solo.',
            '- Para saber que cuentas, tarjetas, presupuestos y categorias existen, llama primero a finance_context.',
        ]);
    }
}
