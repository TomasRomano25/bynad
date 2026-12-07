<?php

namespace App\Http\Controllers;

use App\Mcp\Context;
use App\Mcp\McpServer;
use App\Mcp\ToolRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Streamable-HTTP transport for the MCP server, so Claude can reach it from
 * the cloud (and therefore from the phone) instead of over local stdio.
 *
 * Stateless: every request carries a whole JSON-RPC message and gets its
 * response back in the same exchange, with no session to keep alive.
 */
class McpHttpController extends Controller
{
    public function __invoke(Request $request): JsonResponse|Response
    {
        $payload = $request->json()->all();

        if (! is_array($payload) || $payload === []) {
            return $this->parseError();
        }

        // Who the caller is was already settled by the token middleware.
        $user = $request->attributes->get('mcp_user');

        $server = new McpServer(
            new ToolRegistry(Context::bootAs($user)),
            'bynad-finance',
            '1.0.0'
        );

        $batch = array_is_list($payload) ? $payload : [$payload];
        $responses = [];

        foreach ($batch as $message) {
            if (! is_array($message)) {
                return $this->parseError();
            }

            $response = $server->handle($message);

            if ($response !== null) {
                $responses[] = $response;
            }
        }

        // Notifications alone get no body, just an acknowledgement.
        if ($responses === []) {
            return response()->noContent(202);
        }

        return response()->json(
            array_is_list($payload) ? $responses : $responses[0],
            200,
            [],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
    }

    private function parseError(): JsonResponse
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => null,
            'error' => ['code' => -32700, 'message' => 'Parse error'],
        ], 400);
    }
}
