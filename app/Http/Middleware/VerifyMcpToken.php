<?php

namespace App\Http\Middleware;

use App\Models\McpToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the remote MCP endpoint and decides who the caller is.
 *
 * Claude calls from Anthropic's cloud, so the source address tells us nothing:
 * the token is both the credential and the identity. Each person has their own,
 * so what they load is recorded under their name and not someone else's.
 */
class VerifyMcpToken
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->secure() && ! app()->environment('local', 'testing')) {
            return $this->deny('El endpoint MCP solo se puede usar por HTTPS.', 403);
        }

        // With no tokens issued the endpoint is off, which is the default.
        if (McpToken::count() === 0) {
            return $this->deny('El endpoint MCP no esta habilitado: no hay tokens emitidos.', 503);
        }

        $presented = $this->presentedToken($request);

        if ($presented === '') {
            return $this->deny('Falta el token: manda Authorization: Bearer <token>.', 401);
        }

        $token = McpToken::resolve($presented);

        if (! $token || ! $token->user) {
            return $this->deny('Token invalido o revocado.', 401);
        }

        $token->touchUsage();

        // The controller boots the MCP context as this user.
        $request->attributes->set('mcp_user', $token->user);

        return $next($request);
    }

    /** Accept the standard bearer header, or an explicit API-key header. */
    private function presentedToken(Request $request): string
    {
        return (string) ($request->bearerToken()
            ?: $request->header('X-Api-Key', ''));
    }

    private function deny(string $message, int $status): Response
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => null,
            'error' => ['code' => -32001, 'message' => $message],
        ], $status);
    }
}
