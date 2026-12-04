<?php

namespace App\Console\Commands;

use App\Mcp\Context;
use App\Mcp\McpServer;
use App\Mcp\ToolRegistry;
use Illuminate\Console\Command;

class McpServe extends Command
{
    protected $signature = 'mcp:serve
        {--user= : Email del usuario como el que actuar (default: config mcp.user_email)}
        {--list-tools : Imprimir las herramientas disponibles y salir}';

    protected $description = 'Servidor MCP de Bynad Finance sobre stdio (para Claude Code y otros clientes MCP)';

    public function handle(): int
    {
        // Anything printed to STDOUT corrupts the JSON-RPC stream.
        ini_set('display_errors', 'stderr');
        ini_set('log_errors', '1');

        $context = Context::boot($this->option('user'));
        $registry = new ToolRegistry($context);

        if ($this->option('list-tools')) {
            $this->listTools($registry, $context);

            return self::SUCCESS;
        }

        fwrite(STDERR, sprintf(
            "[bynad-mcp] listo: %d herramientas, actuando como %s (familia: %s, USD %s)\n",
            count($registry->names()),
            $context->user->email,
            $context->family->name ?? 'sin familia',
            number_format($context->usdRate, 2)
        ));

        return (new McpServer($registry))->run();
    }

    private function listTools(ToolRegistry $registry, Context $context): void
    {
        $this->info("Actuando como: {$context->user->name} <{$context->user->email}>");
        $this->line('Familia: '.($context->family->name ?? 'sin familia'));
        $this->line('Cotizacion USD: '.number_format($context->usdRate, 2));
        $this->newLine();

        $rows = array_map(function (array $tool) {
            $flags = [];

            if ($tool['annotations']['readOnlyHint']) {
                $flags[] = 'lectura';
            }

            if ($tool['annotations']['destructiveHint']) {
                $flags[] = 'destructiva';
            }

            return [
                $tool['name'],
                implode(', ', $flags) ?: 'escritura',
                mb_strimwidth($tool['description'], 0, 80, '...'),
            ];
        }, $registry->definitions());

        $this->table(['Herramienta', 'Tipo', 'Descripcion'], $rows);
        $this->info(count($rows).' herramientas disponibles.');
    }
}
