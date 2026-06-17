<?php
declare(strict_types=1);
namespace Vector\Mcp;

use Vector\Support\Uuid;

/** Streamable-HTTP framing helpers (SSE) + opaque session id minting. */
final class Transport
{
    /** @return string[] */
    public static function sseHeaders(): array
    {
        return [
            'Content-Type: text/event-stream',
            'Cache-Control: no-cache',
            'Connection: keep-alive',
        ];
    }

    public static function frame(array $payload): string
    {
        return "event: message\ndata: " . json_encode($payload, JSON_UNESCAPED_SLASHES) . "\n\n";
    }

    public static function newSessionId(): string
    {
        return Uuid::v4();
    }
}
