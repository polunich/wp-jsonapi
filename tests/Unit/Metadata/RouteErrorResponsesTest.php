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
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Metadata\RouteErrorResponses;
use Polunich\WpJsonApi\Operation\OperationKind;
use ReflectionClass;

/**
 * @internal
 */
#[CoversClass(RouteErrorResponses::class)]
final class RouteErrorResponsesTest extends TestCase
{
    public function testTheClassIsFinalReadonlyAndInternal(): void
    {
        $class = new ReflectionClass(RouteErrorResponses::class);

        self::assertTrue($class->isFinal());
        self::assertTrue($class->isReadOnly());
        self::assertStringContainsString('@internal', (string) $class->getDocComment());
    }

    public function testResponsesPerEnabledKindOfTheOwnRoutesPass(): void
    {
        self::check([
            OperationKind::FetchResource->value => [410 => 'the pet left the store'],
            OperationKind::FetchCollection->value => [503 => 'the store is down'],
        ], true);

        $this->addToAssertionCount(1);
    }

    public function testAKindOfAnotherOwnersRoutesIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'type "pets" declares error responses for fetch_related, which is no route of its own: elsewhere',
        );

        self::check([OperationKind::FetchRelated->value => [410 => 'gone']], true);
    }

    public function testAKindTheDeclarationDoesNotEnableIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('type "pets" declares error responses for fetch_resource, which it does not'
            . ' enable');

        self::check([OperationKind::FetchResource->value => [410 => 'gone']], false);
    }

    public function testAResponseOfAKindIsCheckedUnderTheKind(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('type "pets" for fetch_resource declares an error response of 304, and an error'
            . ' response has a 4xx or 5xx status');

        self::check([OperationKind::FetchResource->value => [304 => 'not modified']], true);
    }

    /**
     * @param array<value-of<OperationKind>, array<int, string>> $errorResponses
     */
    private static function check(array $errorResponses, bool $enabled): void
    {
        RouteErrorResponses::check(
            $errorResponses,
            [OperationKind::FetchCollection, OperationKind::FetchResource],
            static function () use ($enabled): bool {
                return $enabled;
            },
            'type "pets"',
            'elsewhere',
        );
    }
}
