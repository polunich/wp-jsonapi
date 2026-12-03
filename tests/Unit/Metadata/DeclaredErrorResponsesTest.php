<?php

/**
 * wp-jsonapi: JSON:API 1.1 on the WordPress REST API.
 * Copyright (C) 2026 Polunich
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, see <https://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace Polunich\WpJsonApi\Tests\Unit\Metadata;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Metadata\DeclaredErrorResponses;
use ReflectionClass;

/**
 * @internal
 */
#[CoversClass(DeclaredErrorResponses::class)]
final class DeclaredErrorResponsesTest extends TestCase
{
    public function testTheClassIsFinalReadonlyAndInternal(): void
    {
        $class = new ReflectionClass(DeclaredErrorResponses::class);

        self::assertTrue($class->isFinal());
        self::assertTrue($class->isReadOnly());
        self::assertStringContainsString('@internal', (string) $class->getDocComment());
    }

    public function testA4xxAndA5xxWithADescriptionPass(): void
    {
        DeclaredErrorResponses::check([
            400 => 'the adoption names no customer',
            409 => 'another adoption of the pet runs',
            599 => 'the payment service timed out',
        ], 'the endpoint "adoptPet"');
        DeclaredErrorResponses::check([], 'the endpoint "adoptPet"');

        $this->addToAssertionCount(1);
    }

    #[DataProvider('outsideTheErrorClasses')]
    public function testAStatusOutside4xxAnd5xxIsRefused(int $status): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf(
            'the endpoint "adoptPet" declares an error response of %d, and an error response has a 4xx or 5xx'
            . ' status',
            $status,
        ));

        DeclaredErrorResponses::check([$status => 'a status'], 'the endpoint "adoptPet"');
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function outsideTheErrorClasses(): iterable
    {
        yield 'a redirection' => [399];
        yield 'beyond the server errors' => [600];
        yield 'a success' => [200];
    }

    public function testAnEmptyDescriptionIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('the endpoint "adoptPet" declares an empty description of its error response'
            . ' of 409, and a declared text is never empty');

        DeclaredErrorResponses::check([409 => ''], 'the endpoint "adoptPet"');
    }
}
