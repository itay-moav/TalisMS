<?php

declare(strict_types=1);

namespace Talis\Tests\Unit\Message;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Talis\Message\ResponseType;

final class ResponseTypeTest extends TestCase
{
    /**
     * @return array<string, array{ResponseType, string}>
     */
    public static function cases(): array
    {
        return [
            'response' => [ResponseType::Response, 'response'],
            'dependency' => [ResponseType::Dependency, 'dependency'],
            'error' => [ResponseType::Error, 'error'],
        ];
    }

    #[DataProvider('cases')]
    public function testCaseValues(ResponseType $case, string $value): void
    {
        self::assertSame($value, $case->value);
    }

    public function testNoOtherCases(): void
    {
        self::assertSame(array_column(self::cases(), 0), ResponseType::cases());
    }

    public function testFromString(): void
    {
        self::assertEquals(ResponseType::Error, ResponseType::from('error'));
        self::assertEquals(null, ResponseType::tryFrom('nope'));
    }
}
