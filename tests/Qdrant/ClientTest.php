<?php
declare(strict_types=1);
namespace Vector\Tests\Qdrant;

use PHPUnit\Framework\TestCase;
use Vector\Qdrant\Client;

final class ClientTest extends TestCase
{
    /** @var array<int,array{method:string,path:string,body:?array}> */
    private array $calls = [];

    /** Build a Client whose transport records calls and returns queued responses. */
    private function client(array $responses): Client
    {
        $this->calls = [];
        $i = 0;
        $transport = function (string $method, string $path, ?array $body) use (&$i, $responses): array {
            $this->calls[] = ['method' => $method, 'path' => $path, 'body' => $body];
            return $responses[$i++] ?? ['status' => 200, 'body' => []];
        };
        return new Client($transport);
    }

    public function test_collection_exists_true_on_200_false_on_404(): void
    {
        $c = $this->client([['status' => 200, 'body' => []]]);
        $this->assertTrue($c->collectionExists('docs'));
        $this->assertSame('GET', $this->calls[0]['method']);
        $this->assertSame('/collections/docs', $this->calls[0]['path']);

        $c = $this->client([['status' => 404, 'body' => null]]);
        $this->assertFalse($c->collectionExists('docs'));
    }

    public function test_create_collection_sends_vectors_block(): void
    {
        $c = $this->client([['status' => 200, 'body' => ['result' => true]]]);
        $c->createCollection('docs', 384, 'Cosine');
        $this->assertSame('PUT', $this->calls[0]['method']);
        $this->assertSame('/collections/docs', $this->calls[0]['path']);
        $this->assertSame(['vectors' => ['size' => 384, 'distance' => 'Cosine']], $this->calls[0]['body']);
    }

    public function test_upsert_text_point_builds_document_object(): void
    {
        $c = $this->client([['status' => 200, 'body' => ['result' => ['status' => 'completed']]]]);
        $c->upsertTextPoint('docs', 'id-1', 'hello', 'openai/text-embedding-3-small',
            ['document' => 'hello', 'chunk' => 3], ['openai-api-key' => 'sk']);
        $this->assertSame('PUT', $this->calls[0]['method']);
        $this->assertSame('/collections/docs/points?wait=true', $this->calls[0]['path']);
        $this->assertSame([
            'points' => [[
                'id' => 'id-1',
                'payload' => ['document' => 'hello', 'chunk' => 3],
                'vector' => ['text' => 'hello', 'model' => 'openai/text-embedding-3-small',
                             'options' => ['openai-api-key' => 'sk']],
            ]],
        ], $this->calls[0]['body']);
    }

    public function test_upsert_omits_options_when_empty(): void
    {
        $c = $this->client([['status' => 200, 'body' => []]]);
        $c->upsertTextPoint('docs', 'id-1', 'hi', 'sentence-transformers/all-minilm-l6-v2', ['document' => 'hi'], []);
        $this->assertArrayNotHasKey('options', $this->calls[0]['body']['points'][0]['vector']);
    }

    public function test_query_text_builds_query_object(): void
    {
        $c = $this->client([['status' => 200, 'body' => ['result' => ['points' => []]]]]);
        $c->queryText('docs', 'find me', 'sentence-transformers/all-minilm-l6-v2', 5, []);
        $this->assertSame('POST', $this->calls[0]['method']);
        $this->assertSame('/collections/docs/points/query', $this->calls[0]['path']);
        $this->assertSame([
            'query' => ['text' => 'find me', 'model' => 'sentence-transformers/all-minilm-l6-v2'],
            'limit' => 5,
            'with_payload' => true,
        ], $this->calls[0]['body']);
    }

    public function test_upsert_throws_on_error_status(): void
    {
        $c = $this->client([['status' => 400, 'body' => ['status' => ['error' => 'bad']]]]);
        $this->expectException(\RuntimeException::class);
        $c->upsertTextPoint('docs', 'id', 'x', 'm', ['document' => 'x'], []);
    }
}
