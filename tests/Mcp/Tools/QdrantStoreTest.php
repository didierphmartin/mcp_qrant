<?php
declare(strict_types=1);
namespace Vector\Tests\Mcp\Tools;

use PHPUnit\Framework\TestCase;
use Vector\Qdrant\Client;
use Vector\Qdrant\ModelRegistry;
use Vector\Mcp\Tools\QdrantStore;
use Vector\Support\Env;

final class QdrantStoreTest extends TestCase
{
    private array $calls = [];

    protected function setUp(): void { Env::reset(); $this->calls = []; }

    private function store(array $responses): QdrantStore
    {
        $i = 0;
        $transport = function (string $m, string $p, ?array $b) use (&$i, $responses): array {
            $this->calls[] = ['method' => $m, 'path' => $p, 'body' => $b];
            return $responses[$i++] ?? ['status' => 200, 'body' => []];
        };
        $client = new Client($transport);
        return new QdrantStore($client, new ModelRegistry(), 'docs', 'sentence-transformers/all-minilm-l6-v2', 'Cosine');
    }

    public function test_missing_information_throws_invalid_argument(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->store([])->invoke([]);
    }

    public function test_creates_collection_when_absent_then_upserts(): void
    {
        // 1) collectionExists -> 404, 2) createCollection -> 200, 3) upsert -> 200
        $result = $this->store([
            ['status' => 404, 'body' => null],
            ['status' => 200, 'body' => ['result' => true]],
            ['status' => 200, 'body' => ['result' => ['status' => 'completed']]],
        ])->invoke(['information' => 'hello world', 'metadata' => ['chunk' => 1]]);

        // collection auto-created with the default model's dimension (384)
        $this->assertSame('PUT', $this->calls[1]['method']);
        $this->assertSame(['vectors' => ['size' => 384, 'distance' => 'Cosine']], $this->calls[1]['body']);

        // upsert carries the Document object + payload with document text + metadata
        $point = $this->calls[2]['body']['points'][0];
        $this->assertSame('hello world', $point['vector']['text']);
        $this->assertSame('sentence-transformers/all-minilm-l6-v2', $point['vector']['model']);
        $this->assertSame('hello world', $point['payload']['document']);
        $this->assertSame(1, $point['payload']['chunk']);

        $this->assertFalse($result['isError']);
        $this->assertSame('text', $result['content'][0]['type']);
    }

    public function test_skips_create_when_collection_exists(): void
    {
        // 1) collectionExists -> 200, 2) upsert -> 200
        $this->store([
            ['status' => 200, 'body' => []],
            ['status' => 200, 'body' => []],
        ])->invoke(['information' => 'hi']);

        $this->assertCount(2, $this->calls);                 // no create call
        $this->assertSame('GET', $this->calls[0]['method']);
        $this->assertStringContainsString('/points', $this->calls[1]['path']);
    }
}
