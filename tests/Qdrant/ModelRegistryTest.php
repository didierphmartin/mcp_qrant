<?php
declare(strict_types=1);
namespace Vector\Tests\Qdrant;

use PHPUnit\Framework\TestCase;
use Vector\Qdrant\ModelRegistry;
use Vector\Support\Env;

final class ModelRegistryTest extends TestCase
{
    protected function setUp(): void { Env::reset(); }

    public function test_dimension_for_known_model(): void
    {
        $r = new ModelRegistry();
        $this->assertSame(384, $r->dimensionFor('sentence-transformers/all-minilm-l6-v2'));
        $this->assertSame(1536, $r->dimensionFor('openai/text-embedding-3-small'));
    }

    public function test_dimension_override_wins(): void
    {
        $r = new ModelRegistry();
        $this->assertSame(512, $r->dimensionFor('openai/text-embedding-3-large', 512));
    }

    public function test_unknown_model_without_override_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new ModelRegistry())->dimensionFor('mystery/model');
    }

    public function test_options_inject_openai_key_from_env(): void
    {
        Env::set('OPENAI_API_KEY', 'sk-test');
        $r = new ModelRegistry();
        $this->assertSame(['openai-api-key' => 'sk-test'], $r->optionsFor('openai/text-embedding-3-small'));
    }

    public function test_options_empty_for_qdrant_hosted_model(): void
    {
        $r = new ModelRegistry();
        $this->assertSame([], $r->optionsFor('sentence-transformers/all-minilm-l6-v2'));
    }
}
