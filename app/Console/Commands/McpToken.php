<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class McpToken extends Command
{
    protected $signature = 'mcp:token
        {--rotate : Generar un token nuevo y reemplazar el actual}
        {--revoke : Apagar el endpoint remoto borrando el token}
        {--show : Mostrar el token actual completo}';

    protected $description = 'Gestiona el token del endpoint MCP remoto (POST /mcp)';

    public function handle(): int
    {
        $current = (string) config('mcp.http_token');

        if ($this->option('revoke')) {
            $this->write('');
            $this->warn('Token borrado: el endpoint remoto quedo apagado y responde 503.');
            $this->line('El connector de Claude va a dejar de funcionar hasta que generes uno nuevo.');

            return self::SUCCESS;
        }

        if ($this->option('rotate') || $current === '') {
            $token = bin2hex(random_bytes(32));
            $this->write($token);

            $this->info($current === '' ? 'Token generado.' : 'Token rotado: el anterior ya no sirve.');
            $this->newLine();
            $this->line('  URL del connector:  '.rtrim((string) config('app.url'), '/').'/mcp');
            $this->line('  Token:              '.$token);
            $this->newLine();
            $this->comment('Pegalo en claude.ai > Customize > Connectors > Add custom connector,');
            $this->comment('como credencial fija (Authorization: Bearer <token>).');

            return self::SUCCESS;
        }

        if ($current === '') {
            $this->warn('No hay token configurado: el endpoint remoto esta apagado.');

            return self::SUCCESS;
        }

        $this->info('El endpoint remoto esta activo.');
        $this->line('  URL:   '.rtrim((string) config('app.url'), '/').'/mcp');
        $this->line('  Token: '.($this->option('show')
            ? $current
            : substr($current, 0, 6).str_repeat('*', 20).substr($current, -4).'   (usa --show para verlo completo)'));

        return self::SUCCESS;
    }

    /** Persist the token in .env, adding the key when it is not there yet. */
    private function write(string $token): void
    {
        $path = base_path('.env');
        $contents = file_get_contents($path);

        if (preg_match('/^MCP_HTTP_TOKEN=.*$/m', $contents)) {
            $contents = preg_replace('/^MCP_HTTP_TOKEN=.*$/m', 'MCP_HTTP_TOKEN='.$token, $contents);
        } else {
            $contents = rtrim($contents, "\n")
                ."\n\n# Token del endpoint MCP remoto (php artisan mcp:token)\nMCP_HTTP_TOKEN=".$token."\n";
        }

        file_put_contents($path, $contents);

        // The config cache would otherwise keep serving the old token.
        if (file_exists(base_path('bootstrap/cache/config.php'))) {
            $this->call('config:cache');
        }
    }
}
