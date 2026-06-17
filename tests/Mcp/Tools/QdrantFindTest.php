<?php
declare(strict_types=1);
namespace Vector\Tests\Mcp\Tools;

use PHPUnit\Framework\TestCase;
use Vector\Qdrant\Client;
use Vector\Qdrant\ModelRegistry;
use Vector\Mcp\Tools\QdrantFind;
use Vector\Support\Env;

final class QdrantFindTest extends TestCase
{
    private array $calls = [];

    protected function setUp(): void { Env::reset(); $this->calls = []; }

    private function find(array $responses): QdrantFind
    {
        $i = 0;
        $transport = function (string $m, string $p, ?array $b) use (&$i, $responses): array {
            $this->calls[] = ['method' => $m, 'path' => $p, 'body' => $b];
            return $responses[$i++] ?? ['status' => 200, 'body' => []];
        };
        return new QdrantFind(new Client($transport), new ModelRegistry(),
            'docs', 'sentence-transformers/all-minilm-l6-v2');
    }

    public function test_missing_query_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->find([])->invoke([]);
    }

    public function test_queries_and_formats_hits(): void
    {
        $result = $this->find([[
            'status' => 200,
            'body' => ['result' => ['points' => [
                ['score' => 0.91, 'payload' => ['document' => 'first']],
                ['score' => 0.42, 'payload' => ['document' => 'second']],
            ]]],
        ]])->invoke(['query' => 'cookies', 'limit' => 2]);

        $this->assertSame('POST', $this->calls[0]['method']);
        $this->assertSame('/collections/docs/points/query', $this->calls[0]['path']);
        $this->assertSame('cookies', $this->calls[0]['body']['query']['text']);
        $this->assertSame(2, $this->calls[0]['body']['limit']);

        $text = $result['content'][0]['text'];
        $this->assertStringContainsString('first', $text);
        $this->assertStringContainsString('second', $text);
        $this->assertStringContainsString('[0.9100]', $text); // 4-decimal score prefix
        $this->assertFalse($result['isError']);
    }

    public function test_no_results_message(): void
    {
        $result = $this->find([['status' => 200, 'body' => ['result' => ['points' => []]]]])
            ->invoke(['query' => 'nothing']);
        $this->assertSame('No results.', $result['content'][0]['text']);
    }
}
