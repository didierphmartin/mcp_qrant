<?php
declare(strict_types=1);
namespace Vector\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Vector\Qdrant\Client;
use Vector\Qdrant\CurlTransport;
use Vector\Qdrant\ModelRegistry;
use Vector\Mcp\Tools\QdrantStore;
use Vector\Mcp\Tools\QdrantFind;

final class LiveQdrantTest extends TestCase
{
    private string $collection;
    private Client $client;
    private ModelRegistry $models;

    protected function setUp(): void
    {
        $url = getenv('QDRANT_URL');
        $key = getenv('QDRANT_API_KEY');
        if ($url === false || $key === false || $url === '' || $key === '') {
            $this->markTestSkipped('Set QDRANT_URL + QDRANT_API_KEY to run live integration test.');
        }
        $this->collection = 'mcp_it_' . substr(bin2hex(random_bytes(4)), 0, 8);
        $this->client = new Client(new CurlTransport(rtrim($url, '/'), $key));
        $this->models = new ModelRegistry();
    }

    public function test_store_then_find_round_trip(): void
    {
        $model = 'sentence-transformers/all-minilm-l6-v2';
        $store = new QdrantStore($this->client, $this->models, $this->collection, $model, 'Cosine');
        $find  = new QdrantFind($this->client, $this->models, $this->collection, $model);

        $store->invoke(['information' => 'The Eiffel Tower is in Paris.', 'metadata' => ['src' => 'it']]);
        $store->invoke(['information' => 'Mount Fuji is in Japan.']);

        $result = $find->invoke(['query' => 'famous landmark in France', 'limit' => 1]);
        $this->assertStringContainsString('Eiffel', $result['content'][0]['text']);
    }
}
