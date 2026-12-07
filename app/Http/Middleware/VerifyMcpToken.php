<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the remote MCP endpoint with a fixed bearer token.
 *
 * Claude calls this endpoint from Anthropic's cloud, so the source address is
 * not something we can pin down: the token is the only thing standing between
 * the internet and the family's finances. It is compared in constant time, and
 * the endpoint refuses to work at all unless a token is configured.
 */
class VerifyMcpToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('mcp.http_token');

        if ($expected === '') {
            return $this->deny('El endpoint MCP no esta habilitado: falta MCP_HTTP_TOKEN.', 503);
        }

        if (! hash_equals($expected, $this->presentedToken($request))) {
            return $this->deny('Token invalido.', 401);
        }

        if (! $request->secure() && ! app()->environment('local', 'testing')) {
            return $this->deny('El endpoint MCP solo se puede usar por HTTPS.', 403);
        }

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
