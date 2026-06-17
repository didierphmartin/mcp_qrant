<?php
declare(strict_types=1);
namespace Vector\Qdrant;

use Vector\Support\Env;

/**
 * Maps Cloud Inference model ids to their dense-vector dimension (for collection
 * auto-create) and injects server-side provider keys into Cloud Inference options.
 */
final class ModelRegistry
{
    /** @var array<string,int> lower-cased model id => dense dimension */
    private const DIMS = [
        'sentence-transformers/all-minilm-l6-v2' => 384,
        'openai/text-embedding-3-small'          => 1536,
        'openai/text-embedding-3-large'          => 3072,
    ];

    public function dimensionFor(string $model, ?int $override = null): int
    {
        if ($override !== null) {
            return $override;
        }
        $key = strtolower($model);
        if (!isset(self::DIMS[$key])) {
            throw new \InvalidArgumentException(
                "Unknown embedding model dimension for '{$model}'. Add it to ModelRegistry::DIMS or pass 'dimensions'."
            );
        }
        return self::DIMS[$key];
    }

    /** @return array<string,mixed> options injected into the Cloud Inference Document */
    public function optionsFor(string $model): array
    {
        $model = strtolower($model);
        $opts = [];
        if (str_starts_with($model, 'openai/')) {
            $k = Env::get('OPENAI_API_KEY');
            if ($k !== null && $k !== '') {
                $opts['openai-api-key'] = $k;
            }
        } elseif (str_starts_with($model, 'cohere/')) {
            $k = Env::get('COHERE_API_KEY');
            if ($k !== null && $k !== '') {
                $opts['cohere-api-key'] = $k;
            }
        } elseif (str_starts_with($model, 'jina/')) {
            $k = Env::get('JINA_API_KEY');
            if ($k !== null && $k !== '') {
                $opts['jina-api-key'] = $k;
            }
        }
        return $opts;
    }
}
