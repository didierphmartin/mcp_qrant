<?php
declare(strict_types=1);
namespace Vector\Tests\Support;

use PHPUnit\Framework\TestCase;
use Vector\Support\Uuid;

final class UuidTest extends TestCase
{
    public function test_generates_valid_v4_and_is_unique(): void
    {
        $a = Uuid::v4();
        $b = Uuid::v4();
        $re = '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';
        $this->assertMatchesRegularExpression($re, $a);
        $this->assertMatchesRegularExpression($re, $b);
        $this->assertNotSame($a, $b);
    }
}
