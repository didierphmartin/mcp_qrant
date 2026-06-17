<?php
declare(strict_types=1);
namespace Vector\Qdrant;

/**
 * Qdrant Cloud REST client. All HTTP goes through an injected transport callable
 * `fn(string $method, string $path, ?array $body): array{status:int, body:?array}`
 * so the wire shape is unit-testable without a network.
 */
final class Client
{
    /** @var callable(string,string,?array):array */
    private $transport;

    /** @param callable(string,string,?array):array $transport */
    public function __construct(callable $transport)
    {
        $this->transport = $transport;
    }

    public function collectionExists(string $name): bool
    {
        $res = ($this->transport)('GET', "/collections/{$name}", null);
        return ($res['status'] ?? 0) === 200;
    }

    public function createCollection(string $name, int $size, string $distance): void
    {
        $res = ($this->transport)('PUT', "/collections/{$name}", [
            'vectors' => ['size' => $size, 'distance' => $distance],
        ]);
        $this->assertOk($res, 'createCollection');
    }

    /**
     * Upsert one Cloud Inference point (Qdrant embeds the text server-side).
     * @return array decoded Qdrant response
     */
    public function upsertTextPoint(
        string $collection, string $id, string $text, string $model, array $payload, array $options
    ): array {
        $vector = ['text' => $text, 'model' => $model];
        if ($options !== []) {
            $vector['options'] = $options;
        }
        $res = ($this->transport)('PUT', "/collections/{$collection}/points?wait=true", [
            'points' => [['id' => $id, 'payload' => $payload, 'vector' => $vector]],
        ]);
        $this->assertOk($res, 'upsert');
        return $res['body'] ?? [];
    }

    /** Query by text; Qdrant embeds the query server-side. @return array decoded response */
    public function queryText(string $collection, string $text, string $model, int $limit, array $options): array
    {
        $query = ['text' => $text, 'model' => $model];
        if ($options !== []) {
            $query['options'] = $options;
        }
        $res = ($this->transport)('POST', "/collections/{$collection}/points/query", [
            'query' => $query, 'limit' => $limit, 'with_payload' => true,
        ]);
        $this->assertOk($res, 'query');
        return $res['body'] ?? [];
    }

    private function assertOk(array $res, string $op): void
    {
        $status = (int) ($res['status'] ?? 0);
        if ($status < 200 || $status >= 300) {
            $detail = is_array($res['body'] ?? null) ? json_encode($res['body']) : '';
            throw new \RuntimeException("Qdrant {$op} failed (HTTP {$status}) {$detail}");
        }
    }
}
