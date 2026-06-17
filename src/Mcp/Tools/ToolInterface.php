<?php
declare(strict_types=1);
namespace Vector\Mcp\Tools;

interface ToolInterface
{
    /** MCP tool name, e.g. "qdrant-store". */
    public function name(): string;

    /** @return array{description:string,inputSchema:array} */
    public function schema(): array;

    /**
     * Execute the tool.
     * @param array<string,mixed> $args
     * @return array{content:array<int,array{type:string,text:string}>,isError:bool}
     */
    public function invoke(array $args): array;
}
