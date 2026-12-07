<?php

namespace App\Console\Commands;

use App\Models\McpToken as TokenRecord;
use App\Models\User;
use Illuminate\Console\Command;

class McpToken extends Command
{
    protected $signature = 'mcp:token
        {action=list : list, issue o revoke}
        {who? : Email (o nombre) de la persona al emitir, o id del token al revocar}
        {--label= : Nota para reconocer el token (ej: "celular de Karen")}';

    protected $description = 'Emite, lista y revoca los tokens del endpoint MCP remoto (POST /mcp)';

    public function handle(): int
    {
        return match ($this->argument('action')) {
            'issue' => $this->issue(),
            'revoke' => $this->revoke(),
            'list' => $this->list(),
            default => $this->invalidAction(),
        };
    }

    private function issue(): int
    {
        $who = (string) $this->argument('who');

        if ($who === '') {
            $this->error('Deci para quien: php artisan mcp:token issue karen@ejemplo.com');

            return self::FAILURE;
        }

        $user = User::where('email', $who)->first()
            ?? User::where('name', $who)->first();

        if (! $user) {
            $this->error("No encontre un usuario con email o nombre \"{$who}\".");
            $this->newLine();
            $this->line('Usuarios disponibles:');

            foreach (User::orderBy('id')->get() as $u) {
                $this->line("  {$u->id}  {$u->name}  <{$u->email}>");
            }

            return self::FAILURE;
        }

        [$record, $token] = TokenRecord::issueFor($user, $this->option('label'));

        $this->info("Token emitido para {$user->name} <{$user->email}>.");
        $this->newLine();
        $this->line('  URL del connector:  '.rtrim((string) config('app.url'), '/').'/mcp');
        $this->line('  Authorization:      Bearer '.$token);
        $this->newLine();
        $this->comment('Se muestra una sola vez: en la base queda solo un hash.');
        $this->comment('Para revocarlo: php artisan mcp:token revoke '.$record->id);

        return self::SUCCESS;
    }

    private function revoke(): int
    {
        $id = (string) $this->argument('who');

        if ($id === '') {
            $this->error('Deci cual: php artisan mcp:token revoke <id>  (vele el id con mcp:token list)');

            return self::FAILURE;
        }

        $token = TokenRecord::with('user')->find((int) $id);

        if (! $token) {
            $this->error("No existe un token con id {$id}.");

            return self::FAILURE;
        }

        $owner = $token->user?->name ?? 'usuario eliminado';
        $token->delete();

        $this->info("Token {$id} de {$owner} revocado: deja de funcionar ya mismo.");

        if (TokenRecord::count() === 0) {
            $this->warn('No quedan tokens: el endpoint remoto quedo apagado (responde 503).');
        }

        return self::SUCCESS;
    }

    private function list(): int
    {
        $tokens = TokenRecord::with('user')->orderBy('id')->get();

        if ($tokens->isEmpty()) {
            $this->warn('No hay tokens emitidos: el endpoint remoto esta apagado.');
            $this->line('Para habilitarlo: php artisan mcp:token issue tu@email.com');

            return self::SUCCESS;
        }

        $this->line('Endpoint: '.rtrim((string) config('app.url'), '/').'/mcp');
        $this->newLine();

        $this->table(
            ['id', 'persona', 'email', 'nota', 'token', 'ultimo uso'],
            $tokens->map(fn (TokenRecord $t) => [
                $t->id,
                $t->user?->name ?? '(usuario eliminado)',
                $t->user?->email ?? '-',
                $t->label ?? '-',
                $t->token_hint,
                $t->last_used_at?->diffForHumans() ?? 'nunca',
            ])->all()
        );

        return self::SUCCESS;
    }

    private function invalidAction(): int
    {
        $this->error('Accion invalida. Usa: list, issue <email> o revoke <id>.');

        return self::FAILURE;
    }
}
