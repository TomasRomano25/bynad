<?php

namespace App\Mcp;

/**
 * Minimal MCP server over stdio: newline-delimited JSON-RPC 2.0 on STDIN/STDOUT.
 *
 * Nothing else may ever write to STDOUT while this runs — a stray echo or PHP
 * warning corrupts the stream and the client drops the connection.
 */
class McpServer
{
    private const SUPPORTED_PROTOCOL = '2025-06-18';

    private bool $shouldStop = false;

    public function __construct(
        private ToolRegistry $tools,
        private string $serverName = 'bynad-finance',
        private string $serverVersion = '1.0.0',
    ) {
    }

    public function run($in = STDIN, $out = STDOUT): int
    {
        while (! $this->shouldStop && ($line = fgets($in)) !== false) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $message = json_decode($line, true);

            if (! is_array($message)) {
                $this->write($out, $this->error(null, -32700, 'Parse error'));

                continue;
            }

            // A batch is a plain array of messages; handle each in order.
            $batch = array_is_list($message) ? $message : [$message];

            foreach ($batch as $single) {
                if (! is_array($single)) {
                    continue;
                }

                $response = $this->handle($single);

                if ($response !== null) {
                    $this->write($out, $response);
                }
            }
        }

        return 0;
    }

    /**
     * Route one JSON-RPC message and return the response, or null when the
     * message was a notification. Shared by the stdio loop and the HTTP endpoint.
     */
    public function handle(array $message): ?array
    {
        $id = $message['id'] ?? null;
        $method = $message['method'] ?? '';
        $params = $message['params'] ?? [];

        // Notifications carry no id and must never be answered.
        $isNotification = ! array_key_exists('id', $message);

        try {
            $result = match ($method) {
                'initialize' => $this->initialize($params),
                'notifications/initialized', 'initialized' => null,
                'notifications/cancelled' => null,
                'ping' => new \stdClass(),
                'tools/list' => ['tools' => $this->tools->definitions()],
                'tools/call' => $this->callTool($params),
                // Advertised as unsupported, but answer politely if asked.
                'resources/list' => ['resources' => []],
                'resources/templates/list' => ['resourceTemplates' => []],
                'prompts/list' => ['prompts' => []],
                'shutdown' => $this->shutdown(),
                default => throw new MethodNotFound($method),
            };
        } catch (MethodNotFound $e) {
            return $isNotification ? null : $this->error($id, -32601, "Method not found: {$e->getMessage()}");
        } catch (\Throwable $e) {
            $this->logStderr($e);

            return $isNotification ? null : $this->error($id, -32603, $e->getMessage());
        }

        if ($isNotification) {
            return null;
        }

        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'result' => $result ?? new \stdClass(),
        ];
    }

    private function initialize(array $params): array
    {
        $requested = $params['protocolVersion'] ?? null;

        // Echo back the client's version when it looks like a spec date, so we
        // interoperate with older and newer clients alike.
        $version = is_string($requested) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $requested)
            ? $requested
            : self::SUPPORTED_PROTOCOL;

        return [
            'protocolVersion' => $version,
            'capabilities' => [
                'tools' => ['listChanged' => false],
            ],
            'serverInfo' => [
                'name' => $this->serverName,
                'version' => $this->serverVersion,
            ],
            'instructions' => $this->tools->instructions(),
        ];
    }

    private function callTool(array $params): array
    {
        $name = $params['name'] ?? '';
        $arguments = $params['arguments'] ?? [];

        if (! is_array($arguments)) {
            $arguments = [];
        }

        try {
            $result = $this->tools->call($name, $arguments);
        } catch (ToolError $e) {
            return $this->toolText($e->getMessage(), true);
        } catch (\Throwable $e) {
            $this->logStderr($e);

            return $this->toolText(
                get_class($e).': '.$e->getMessage(),
                true
            );
        }

        if (is_string($result)) {
            return $this->toolText($result);
        }

        $json = json_encode(
            $result,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        return $this->toolText($json === false ? 'null' : $json);
    }

    private function toolText(string $text, bool $isError = false): array
    {
        $payload = ['content' => [['type' => 'text', 'text' => $text]]];

        if ($isError) {
            $payload['isError'] = true;
        }

        return $payload;
    }

    private function shutdown(): \stdClass
    {
        $this->shouldStop = true;

        return new \stdClass();
    }

    private function error($id, int $code, string $message): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => ['code' => $code, 'message' => $message],
        ];
    }

    private function write($out, array $payload): void
    {
        fwrite($out, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
        fflush($out);
    }

    private function logStderr(\Throwable $e): void
    {
        fwrite(STDERR, sprintf(
            "[bynad-mcp] %s: %s @ %s:%d\n",
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        ));
    }
}
