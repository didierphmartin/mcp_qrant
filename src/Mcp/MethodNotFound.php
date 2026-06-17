<?php
declare(strict_types=1);
namespace Vector\Mcp;

/** Thrown when a JSON-RPC method or tool name is unknown → maps to -32601. */
final class MethodNotFound extends \RuntimeException
{
}
