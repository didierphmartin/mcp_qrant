<?php
declare(strict_types=1);
namespace Vector\Tests\Support;

use PHPUnit\Framework\TestCase;
use Vector\Support\Env;

final class EnvTest extends TestCase
{
    protected function setUp(): void { Env::reset(); }

    public function test_parses_keys_skips_comments_and_strips_quotes(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($file, "# comment\nQDRANT_URL=https://x.io:6333\nKEY=\"quoted value\"\n\nEMPTY=\n");
        Env::load($file);
        unlink($file);

        $this->assertSame('https://x.io:6333', Env::get('QDRANT_URL'));
        $this->assertSame('quoted value', Env::get('KEY'));
        $this->assertSame('', Env::get('EMPTY'));
    }

    public function test_returns_default_for_missing_key(): void
    {
        $this->assertSame('fallback', Env::get('NOPE', 'fallback'));
        $this->assertNull(Env::get('NOPE'));
    }
}
