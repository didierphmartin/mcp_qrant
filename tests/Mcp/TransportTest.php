<?php
declare(strict_types=1);
namespace Vector\Tests\Mcp;

use PHPUnit\Framework\TestCase;
use Vector\Mcp\Transport;

final class TransportTest extends TestCase
{
    public function test_frame_is_sse_message_event(): void
    {
        $out = Transport::frame(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['ok' => true]]);
        $this->assertSame(
            "event: message\ndata: {\"jsonrpc\":\"2.0\",\"id\":1,\"result\":{\"ok\":true}}\n\n",
            $out
        );
    }

    public function test_sse_headers_declare_event_stream(): void
    {
        $this->assertContains('Content-Type: text/event-stream', Transport::sseHeaders());
    }

    public function test_new_session_id_is_uuid(): void
    {
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            Transport::newSessionId()
        );
    }
}
