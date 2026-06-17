<?php
declare(strict_types=1);
namespace Vector\Tests\Mcp;

use PHPUnit\Framework\TestCase;
use Vector\Mcp\Server;
use Vector\Mcp\Tools\ToolInterface;

final class ServerTest extends TestCase
{
    private function fakeTool(): ToolInterface
    {
        return new class implements ToolInterface {
            public function name(): string { return 'qdrant-store'; }
            public function schema(): array {
                return ['description' => 'd', 'inputSchema' => ['type' => 'object']];
            }
            public function invoke(array $args): array {
                return ['content' => [['type' => 'text', 'text' => 'called:' . ($args['x'] ?? '')]], 'isError' => false];
            }
        };
    }

    private function server(): Server
    {
        $s = new Server('qdrant-php', '1.0.0');
        $s->register($this->fakeTool());
        return $s;
    }

    public function test_invalid_jsonrpc_returns_minus_32600(): void
    {
        $r = $this->server()->handle(['method' => 'initialize', 'id' => 1]);
        $this->assertSame(-32600, $r['error']['code']);
    }

    public function test_initialize_returns_server_info(): void
    {
        $r = $this->server()->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize']);
        $this->assertSame('2024-11-05', $r['result']['protocolVersion']);
        $this->assertSame('qdrant-php', $r['result']['serverInfo']['name']);
    }

    public function test_tools_list_includes_registered_tool(): void
    {
        $r = $this->server()->handle(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list']);
        $names = array_column($r['result']['tools'], 'name');
        $this->assertContains('qdrant-store', $names);
    }

    public function test_tools_call_routes_to_tool(): void
    {
        $r = $this->server()->handle([
            'jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call',
            'params' => ['name' => 'qdrant-store', 'arguments' => ['x' => 'Y']],
        ]);
        $this->assertSame('called:Y', $r['result']['content'][0]['text']);
    }

    public function test_unknown_tool_returns_minus_32601(): void
    {
        $r = $this->server()->handle([
            'jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call',
            'params' => ['name' => 'nope'],
        ]);
        $this->assertSame(-32601, $r['error']['code']);
    }

    public function test_unknown_method_returns_minus_32601(): void
    {
        $r = $this->server()->handle(['jsonrpc' => '2.0', 'id' => 5, 'method' => 'bogus']);
        $this->assertSame(-32601, $r['error']['code']);
    }

    public function test_notification_returns_null(): void
    {
        $r = $this->server()->handle(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);
        $this->assertNull($r);
    }
}
