<?php
declare(strict_types=1);
namespace Vector\Mcp\Tools;

use Vector\Qdrant\Client;
use Vector\Qdrant\ModelRegistry;
use Vector\Support\Uuid;

final class QdrantStore implements ToolInterface
{
    public function __construct(
        private Client $qdrant,
        private ModelRegistry $models,
        private string $defaultCollection,
        private string $defaultModel,
        private string $distance
    ) {}

    public function name(): string { return 'qdrant-store'; }

    public function schema(): array
    {
        return [
            'description' => 'Store a text chunk in Qdrant. Qdrant Cloud Inference embeds it server-side.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'information'     => ['type' => 'string', 'description' => 'Text to embed and store'],
                    'metadata'        => ['type' => 'object', 'description' => 'Optional payload metadata'],
                    'collection_name' => ['type' => 'string'],
                    'model'           => ['type' => 'string', 'description' => 'Cloud Inference model id'],
                    'dimensions'      => ['type' => 'integer', 'description' => 'Vector size override, for models not in the dimension map (used only when auto-creating the collection)'],
                ],
                'required' => ['information'],
            ],
        ];
    }

    public function invoke(array $args): array
    {
        $information = $args['information'] ?? null;
        if (!is_string($information) || trim($information) === '') {
            throw new \InvalidArgumentException('information is required and must be a non-empty string');
        }
        $collection = (string) ($args['collection_name'] ?? $this->defaultCollection);
        $model      = (string) ($args['model'] ?? $this->defaultModel);
        $metadata   = is_array($args['metadata'] ?? null) ? $args['metadata'] : [];
        $dimensions = isset($args['dimensions']) ? (int) $args['dimensions'] : null;

        $this->ensureCollection($collection, $model, $dimensions);

        $payload = array_merge($metadata, ['document' => $information]);
        $options = $this->models->optionsFor($model);
        $this->qdrant->upsertTextPoint($collection, Uuid::v4(), $information, $model, $payload, $options);

        return [
            'content' => [['type' => 'text', 'text' => "Stored 1 point in '{$collection}'."]],
            'isError' => false,
        ];
    }

    private function ensureCollection(string $name, string $model, ?int $dimensions): void
    {
        if ($this->qdrant->collectionExists($name)) {
            return;
        }
        $size = $this->models->dimensionFor($model, $dimensions);
        $this->qdrant->createCollection($name, $size, $this->distance);
    }
}
