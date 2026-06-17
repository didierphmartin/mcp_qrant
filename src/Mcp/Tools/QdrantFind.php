<?php
declare(strict_types=1);
namespace Vector\Mcp\Tools;

use Vector\Qdrant\Client;
use Vector\Qdrant\ModelRegistry;

final class QdrantFind implements ToolInterface
{
    public function __construct(
        private Client $qdrant,
        private ModelRegistry $models,
        private string $defaultCollection,
        private string $defaultModel
    ) {}

    public function name(): string { return 'qdrant-find'; }

    public function schema(): array
    {
        return [
            'description' => 'Search Qdrant with a natural-language query. Qdrant Cloud Inference embeds the query.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'query'           => ['type' => 'string', 'description' => 'Natural-language query'],
                    'limit'           => ['type' => 'integer', 'description' => 'Max results (default 10)'],
                    'collection_name' => ['type' => 'string'],
                    'model'           => ['type' => 'string'],
                ],
                'required' => ['query'],
            ],
        ];
    }

    public function invoke(array $args): array
    {
        $query = $args['query'] ?? null;
        if (!is_string($query) || trim($query) === '') {
            throw new \InvalidArgumentException('query is required and must be a non-empty string');
        }
        $collection = (string) ($args['collection_name'] ?? $this->defaultCollection);
        $model      = (string) ($args['model'] ?? $this->defaultModel);
        $limit      = max(1, (int) ($args['limit'] ?? 10));
        $options    = $this->models->optionsFor($model);

        $res = $this->qdrant->queryText($collection, $query, $model, $limit, $options);
        $points = $res['result']['points'] ?? $res['result'] ?? [];

        $lines = [];
        foreach ($points as $p) {
            $doc = $p['payload']['document'] ?? json_encode($p['payload'] ?? new \stdClass());
            $lines[] = isset($p['score'])
                ? sprintf('[%.4f] %s', (float) $p['score'], (string) $doc)
                : (string) $doc;
        }
        $text = $lines === [] ? 'No results.' : implode("\n", $lines);

        return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => false];
    }
}
