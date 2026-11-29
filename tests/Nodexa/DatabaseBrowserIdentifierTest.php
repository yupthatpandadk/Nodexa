<?php

namespace Pterodactyl\Tests\Nodexa;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Pterodactyl\Http\Controllers\Api\Client\Servers\DatabaseBrowserController;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class DatabaseBrowserIdentifierTest extends TestCase
{
    private function quote(string $value): string
    {
        $class = new \ReflectionClass(DatabaseBrowserController::class);
        return $class->getMethod('identifier')->invoke($class->newInstanceWithoutConstructor(), $value);
    }

    public function test_quoted_identifiers_support_spaces_unicode_and_backticks(): void
    {
        self::assertSame('`kunde navn`', $this->quote('kunde navn'));
        self::assertSame('`æøå`', $this->quote('æøå'));
        self::assertSame('`a``b`', $this->quote('a`b'));
        self::assertSame('`x.y`', $this->quote('x.y'));
    }

    #[DataProvider('invalidIdentifiers')]
    public function test_invalid_identifiers_are_rejected(string $value): void
    {
        $this->expectException(HttpException::class);
        $this->quote($value);
    }

    public static function invalidIdentifiers(): array
    {
        return [[''], ["a\0b"], ["a\nb"], [str_repeat('x', 65)]];
    }
}
