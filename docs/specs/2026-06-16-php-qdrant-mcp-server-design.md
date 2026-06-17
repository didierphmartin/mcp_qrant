# PHP Qdrant MCP Server — Design Spec

**Date:** 2026-06-16
**Project:** `htdocs/vector` (standalone)
**Status:** Draft for review

## 1. Purpose

A standalone PHP MCP server that exposes a Qdrant **Cloud** vector database to MCP
clients over **Streamable HTTP**. It is built in PHP to sit alongside the other
MCP servers the `gpt` app registers (same registration model: a URL in the
`mcp_servers` catalog).

**Scope boundary.** The server is **agnostic about its caller**. It exposes two MCP
tools (`qdrant-store`, `qdrant-find`), receives parameters per call, and translates
them to Qdrant Cloud REST. It knows nothing about how a caller produced those
parameters — no pipeline, splitter, or "last node" concepts leak in. It trusts the
host to pass valid params and validates them at the tool boundary (§5).

**Embedding.** This server is **text-native**: a call carries text, and **Qdrant
Cloud Inference embeds it server-side** — the PHP server embeds nothing. (Qdrant is
the "DB has internal embeddings" case; a no-inference DB would be a different MCP
server that takes a pre-computed vector — out of scope here.)

> *Context only, not a dependency:* one known consumer is `gpt`'s ingestion workflow,
> whose final node passes text chunks to `qdrant-store`. This is background for
> reviewers; nothing in the server's design depends on it.

## 2. Why the PHP server does not embed

Two distinct "self-embedding" mechanisms were conflated early in design; this
spec is explicit about which one we use:

- The official Python `mcp-server-qdrant` embeds **inside its own process** with a
  bundled library (FastEmbed / ONNX, `all-MiniLM-L6-v2`). A PHP process cannot
  replicate that, and we do not try.
- **Qdrant Cloud (SaaS) embeds server-side** via *Qdrant Cloud Inference*. You
  upsert a "Document" inference object `{"text": ..., "model": ..., "options": ...}`
  and the cluster produces the vector. This is what we use. The PHP server is a
  thin protocol translator; the embedding math happens in Qdrant Cloud.

This requires **Cloud Inference enabled on the cluster** (Qdrant console →
cluster → Inference tab).

## 3. Architecture

```
MCP client (gpt ingestion last node, Claude Desktop, etc.)
        │  MCP Streamable HTTP (JSON-RPC, SSE-framed, Mcp-Session-Id)
        ▼
  public/index.php            ── HTTP entry: routes POST/GET, sets SSE/JSON headers,
        │                        mints opaque Mcp-Session-Id at initialize
        ▼
  Mcp\Server                  ── JSON-RPC dispatch: initialize / tools/list / tools/call / ping
        │
        ▼
  Mcp\Tools\{QdrantStore, QdrantFind}
        │
        ▼
  Qdrant\Client               ── cURL → Qdrant Cloud REST (api-key header)
        │
        ▼
  Qdrant Cloud (+ Cloud Inference)
```

Each unit has one purpose and a defined interface:

- **`public/index.php`** — reads the raw request, enforces method/headers, owns the
  transport (status codes, `Content-Type`, SSE framing). Mints an opaque
  `Mcp-Session-Id` at `initialize`; does not persist or validate it. Knows nothing
  about Qdrant.
- **`Mcp\Server`** — pure JSON-RPC: validates `jsonrpc 2.0`, routes `method` to a
  handler, shapes success/error envelopes. Knows nothing about HTTP framing.
- **`Mcp\Tools\*`** — one class per MCP tool; maps validated args to a `Qdrant\Client`
  call and shapes the `content` result.
- **`Qdrant\Client`** — Qdrant Cloud REST over cURL: `upsertPoints`, `queryPoints`,
  `ensureCollection`. Knows nothing about MCP.
- **`Support\Env`** — ~15-line `.env` parser (zero runtime deps).

**No session store.** The server is stateless: every `tools/call` is independent and
there are no server-initiated streams, so nothing needs to persist between requests.
See §4.

## 4. Transport — MCP Streamable HTTP

Single endpoint (Apache-served), e.g. `http://localhost/vector/mcp`. Wire behavior
mirrors the Python `mcp-server-qdrant` streamable-http so a session-aware MCP
client works against either server.

- **`POST` `initialize`** → `200`, response header **`Mcp-Session-Id: <uuid>`**,
  body SSE-framed: `Content-Type: text/event-stream`, payload
  `event: message\ndata: {…jsonrpc result…}\n\n`. Result advertises
  `protocolVersion`, `capabilities.tools`, `serverInfo`.
- **`POST` `notifications/initialized`** → `202 Accepted`, no body.
- **`POST` `tools/list` | `tools/call` | `ping`** → `200`, SSE-framed JSON-RPC
  response. The `Mcp-Session-Id` header is echoed if present but **not required and
  not validated** (see Session handling).
- **`GET`** (server→client stream) → minimal: no server-initiated notifications in
  v1, so respond `405 Method Not Allowed` (or an idle keep-alive stream). Documented
  as intentionally minimal.
- **Trailing slash:** we control routing, so both `/mcp` and `/mcp/` resolve without
  a 307 redirect (the Python server's redirect was a client pain point).

JSON-RPC error codes: `-32600` invalid request, `-32601` method/tool not found,
`-32602` invalid params, `-32603` internal (Qdrant/HTTP failure, message included).

### Session handling — stateless, no store
MCP makes the session id optional and uses it only for servers that keep
per-session state. This server keeps none: every `tools/call` is independent, there
are no server-initiated streams, and under Apache each request is a fresh process.
So we **mint an opaque `Mcp-Session-Id` (UUIDv4) at `initialize` purely for
wire-compatibility** with the Python `mcp-server-qdrant` and `gpt`'s session-aware
client, then **ignore it** — no persistence, no TTL, no validation on later
requests. There is no `SessionStore` and no `storage/` directory.

## 5. Tools

Text-native contract (Qdrant Cloud embeds). `model` defaults to the `.env`
`DEFAULT_MODEL`; `collection_name` defaults to `.env` `DEFAULT_COLLECTION`.

### `qdrant-store`
Input schema:
```json
{
  "type": "object",
  "properties": {
    "information":     { "type": "string", "description": "Text to embed and store" },
    "metadata":        { "type": "object", "description": "Optional payload metadata" },
    "collection_name": { "type": "string" },
    "model":           { "type": "string", "description": "Cloud Inference model id" }
  },
  "required": ["information"]
}
```
Maps to `PUT /collections/{name}/points?wait=true`:
```json
{ "points": [ {
  "id": "<uuid-v4>",
  "payload": { "document": "<information>", "...": "<metadata>" },
  "vector":  { "text": "<information>", "model": "<model>", "options": { ...injected } }
} ] }
```
Returns `content:[{type:text, text:"Stored 1 point in <collection>"}]`.

### `qdrant-find`
Input schema:
```json
{
  "type": "object",
  "properties": {
    "query":           { "type": "string" },
    "limit":           { "type": "integer", "default": 10 },
    "collection_name": { "type": "string" },
    "model":           { "type": "string" }
  },
  "required": ["query"]
}
```
Maps to `POST /collections/{name}/points/query`:
```json
{ "query": { "text": "<query>", "model": "<model>", "options": { ...injected } },
  "limit": <limit>, "with_payload": true }
```
Returns the matched payloads as text content (one entry per hit).

`tools/list` returns both schemas with `type: "object"` `inputSchema` (MCP shape,
matching `AgentMCPController::listTools`).

## 6. Qdrant Cloud Inference details

- **Document object** fields: `text`, `model`, optional `options`.
- **Models:** Qdrant-hosted (`sentence-transformers/all-minilm-l6-v2`,
  `qdrant/bm25`, `qdrant/clip-vit-b-32-text`) need **no external key** — the clean
  default. External providers (`openai/text-embedding-3-large`, Cohere, Jina,
  OpenRouter) require the provider key **in each request's `options`**; Qdrant does
  not store keys.
- **Server-side key injection:** for external models, `Qdrant\Client` injects the
  provider key (and `dimensions` if configured) into `options` from `.env`, keyed by
  model prefix (`openai/` → `OPENAI_API_KEY` → `options["openai-api-key"]`). Keys
  never appear in the MCP request payload or the browser.

## 7. Collection auto-create

On first `qdrant-store`, if the collection is missing, create it with
`PUT /collections/{name}`:
- vector `size` from a `model → dim` map (e.g. `all-minilm-l6-v2`=384,
  `openai/text-embedding-3-large`=`dimensions` or 3072, `bm25`=sparse),
- `distance` = `.env` `DEFAULT_DISTANCE` (default `Cosine`).

Unknown model → error asking the operator to add it to the map (explicit, no silent
wrong-dimension collection).

## 8. Configuration — `.env`

`htdocs/vector/.env` (gitignored; `.env.example` committed). Loaded by `Support\Env`.

```
QDRANT_URL=https://<cluster-id>.<region>.cloud.qdrant.io:6333
QDRANT_API_KEY=<cluster api key>
DEFAULT_COLLECTION=learn_docs
DEFAULT_MODEL=sentence-transformers/all-minilm-l6-v2
DEFAULT_DISTANCE=Cosine
# Optional external-provider keys (only if using their models)
OPENAI_API_KEY=
COHERE_API_KEY=
JINA_API_KEY=
```

## 9. Project layout

```
htdocs/vector/
├── public/index.php          # HTTP entry + transport
├── src/
│   ├── Mcp/Server.php
│   ├── Mcp/Tools/QdrantStore.php
│   ├── Mcp/Tools/QdrantFind.php
│   ├── Qdrant/Client.php
│   └── Support/Env.php
├── docs/specs/2026-06-16-php-qdrant-mcp-server-design.md
├── .env.example
├── .gitignore
├── composer.json             # PSR-4 autoload only, zero require-deps
└── README.md
```

## 10. Testing

- **Unit (no network):** `Qdrant\Client` request-shaping (mock the cURL transport):
  assert the Document object + injected options for store/query, and the
  auto-create body. `Mcp\Server` dispatch + error envelopes. `Support\Env` parsing.
- **Integration (live cluster, opt-in via env):** `initialize` → session id →
  `tools/call qdrant-store` → `tools/call qdrant-find` round-trips a known string;
  guarded so CI without a cluster skips.
- **Transport conformance:** a script doing the real handshake (POST initialize,
  read `Mcp-Session-Id`, parse `event: message` framing) — reusable as the `gpt`
  client's reference.

## 11. Out of scope (v1)

- Collection-management tools (create/list/delete) — auto-create only.
- Any embedding inside PHP.
- The `gpt`-side pieces: the session-aware transport fix in `MCPToolsLoader`,
  `VectorMcpStore` revision, the store-node form. Those live in `gpt`'s dual-mode
  ingestion plan, not here.
- Server-initiated notifications / resumable GET stream.

## 12. Assumptions to confirm on review

1. **Resolved:** this server is text-native — the last node sends text chunks and
   **Qdrant Cloud Inference embeds**. The "available embedding AI" in the node's form
   maps to Cloud Inference model ids. The "caller provides a vector" path is a
   different (no-inference) vector-DB MCP server's concern, out of scope here.
2. The target cluster has **Cloud Inference enabled**.
3. **Resolved (v1):** the accepted endpoint is `http://localhost/vector/public/index.php`
   under XAMPP Apache (the doc root is `public/`). The cleaner `…/vector/mcp` path is
   optional polish — add an `.htaccess`/vhost rewrite later if the `gpt`-app
   registration wants it; not required for v1.
