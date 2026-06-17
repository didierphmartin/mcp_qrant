<?php
declare(strict_types=1);
namespace Vector\Mcp;

use Vector\Mcp\Tools\ToolInterface;

/**
 * Pure JSON-RPC 2.0 dispatch for the MCP server. Knows nothing about HTTP framing;
 * returns an array response (or null for notifications) for the transport layer.
 */
final class Server
{
    private const PROTOCOL_VERSION = '2024-11-05';

    /** @var array<string,ToolInterface> */
    private array $tools = [];

    public function __construct(
        private string $serverName = 'qdrant-php',
        private string $serverVersion = '1.0.0'
    ) {}

    public function register(ToolInterface $tool): void
    {
        $this->tools[$tool->name()] = $tool;
    }

    /** @return array|null JSON-RPC response, or null for notifications (no body). */
    public function handle(array $msg): ?array
    {
        if (($msg['jsonrpc'] ?? null) !== '2.0') {
            return $this->error($msg['id'] ?? null, -32600, 'Invalid Request: jsonrpc must be "2.0"');
        }
        $method = (string) ($msg['method'] ?? '');
        $id     = $msg['id'] ?? null;
        $params = is_array($msg['params'] ?? null) ? $msg['params'] : [];

        // Notifications carry no id and expect no response.
        if (str_starts_with($method, 'notifications/')) {
            return null;
        }

        try {
            $result = match ($method) {
                'initialize' => $this->initialize(),
                'tools/list' => $this->listTools(),
                'tools/call' => $this->callTool($params),
                'ping'       => new \stdClass(),
                default      => throw new MethodNotFound("Method not found: {$method}"),
            };
            return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];
        } catch (MethodNotFound $e) {
            return $this->error($id, -32601, $e->getMessage());
        } catch (\InvalidArgumentException $e) {
            return $this->error($id, -32602, $e->getMessage());
        } catch (\Throwable $e) {
            return $this->error($id, -32603, $e->getMessage());
        }
    }

    private function initialize(): array
    {
        return [
            'protocolVersion' => self::PROTOCOL_VERSION,
            'capabilities'    => ['tools' => ['listChanged' => false]],
            'serverInfo'      => ['name' => $this->serverName, 'version' => $this->serverVersion],
        ];
    }

    private function listTools(): array
    {
        $tools = [];
        foreach ($this->tools as $t) {
            $s = $t->schema();
            $tools[] = [
                'name'        => $t->name(),
                'description' => $s['description'] ?? '',
                'inputSchema' => $s['inputSchema'] ?? ['type' => 'object'],
            ];
        }
        return ['tools' => $tools];
    }

    /** @param array<string,mixed> $params */
    private function callTool(array $params): array
    {
        $name = (string) ($params['name'] ?? '');
        if (!isset($this->tools[$name])) {
            throw new MethodNotFound("Tool not found: {$name}");
        }
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        return $this->tools[$name]->invoke($args);
    }

    private function error($id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }
}
