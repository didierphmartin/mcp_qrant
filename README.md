# vector — PHP Qdrant MCP server

Standalone MCP server (Streamable HTTP) over Qdrant Cloud. Text in → Qdrant Cloud
Inference embeds → store/search. The server embeds nothing.

## Setup
1. `composer install`
2. `cp .env.example .env` and fill in `QDRANT_URL` + `QDRANT_API_KEY`.
3. Enable **Cloud Inference** on the cluster (Qdrant console → cluster → Inference).
4. Serve under XAMPP: endpoint is `http://localhost/vector/public/index.php`
   (or map a vhost / rewrite to `…/vector/mcp`).

## MCP endpoint
`POST` the MCP endpoint with JSON-RPC. `initialize` returns an `Mcp-Session-Id`
header; responses are SSE-framed (`event: message\ndata: {…}`).

## Tools
- `qdrant-store {information, metadata?, collection_name?, model?}`
- `qdrant-find {query, limit?, collection_name?, model?}`

## Register in the gpt app
Add it as a global MCP server (Admin → MCP servers) with the endpoint URL above.

## Tests
`XDEBUG_MODE=off vendor/bin/phpunit`
