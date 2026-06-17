<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Vector\Support\Env;
use Vector\Qdrant\Client;
use Vector\Qdrant\CurlTransport;
use Vector\Qdrant\ModelRegistry;
use Vector\Mcp\Server;
use Vector\Mcp\Transport;
use Vector\Mcp\Tools\QdrantStore;
use Vector\Mcp\Tools\QdrantFind;

Env::load(__DIR__ . '/../.env');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// Streamable HTTP v1: no server-initiated stream, so GET is not supported.
if ($method !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo 'Method Not Allowed';
    exit;
}

$raw = file_get_contents('php://input') ?: '';
$msg = json_decode($raw, true);
if (!is_array($msg)) {
    http_response_code(400);
    header('Content-Type: application/json');
    echo json_encode(['jsonrpc' => '2.0', 'id' => null,
        'error' => ['code' => -32700, 'message' => 'Parse error']]);
    exit;
}

// Wire the server.
$baseUrl   = rtrim((string) Env::get('QDRANT_URL', ''), '/');
$apiKey    = (string) Env::get('QDRANT_API_KEY', '');
$qdrant    = new Client(new CurlTransport($baseUrl, $apiKey));
$models    = new ModelRegistry();
$collection = (string) Env::get('DEFAULT_COLLECTION', 'documents');
$model      = (string) Env::get('DEFAULT_MODEL', 'sentence-transformers/all-minilm-l6-v2');
$distance   = (string) Env::get('DEFAULT_DISTANCE', 'Cosine');

$server = new Server('qdrant-php', '1.0.0');
$server->register(new QdrantStore($qdrant, $models, $collection, $model, $distance));
$server->register(new QdrantFind($qdrant, $models, $collection, $model));

$response = $server->handle($msg);

// Notification → 202 with no body.
if ($response === null) {
    http_response_code(202);
    exit;
}

// Mint an opaque session id on initialize (wire-compat; not stored/validated).
if (($msg['method'] ?? '') === 'initialize') {
    header('Mcp-Session-Id: ' . Transport::newSessionId());
}

http_response_code(200);
foreach (Transport::sseHeaders() as $h) {
    header($h);
}
echo Transport::frame($response);
