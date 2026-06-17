# vector — PHP Qdrant MCP server

Standalone MCP server (Streamable HTTP) over Qdrant Cloud. Text in → Qdrant Cloud
Inference embeds → store/search. The server embeds nothing.

## Setup
1. `composer install`
2. `cp .env.example .env` and fill in `QDRANT_URL` + `QDRANT_API_KEY`.
3. Enable **Cloud Inference** on the cluster (Qdrant console → cluster → Inference).
4. Serve under XAMPP: endpoint is `http://localhost/vector/public/index.php`
   (or `http://localhost/vector/public/`). Optionally map a vhost with
   `DocumentRoot …/vector/public` for a cleaner `…/vector/mcp` URL.

## Security (important when serving from htdocs)
The whole project sits under the XAMPP web root, but **only `public/` is meant to
be reachable**. A whitelist `.htaccess` pair enforces this:
- `.htaccess` (project root) → `Require all denied` — blocks `.env`, `.git/`,
  `src/`, `vendor/`, `composer.*`, `docs/`, `tests/` (all return 403).
- `public/.htaccess` → `Require all granted` — re-allows the entry point.

Requires Apache `AllowOverride All` (XAMPP default). If you instead point a vhost
`DocumentRoot` at `public/`, the rest of the tree is never exposed and these files
are belt-and-braces. **Never expose `.env` over HTTP — it holds your API key.**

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
