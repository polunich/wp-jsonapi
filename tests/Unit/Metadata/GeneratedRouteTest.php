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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Codec\DigitsCodec;
use Polunich\WpJsonApi\Http\MediaType;
use Polunich\WpJsonApi\Metadata\AtomicRoute;
use Polunich\WpJsonApi\Metadata\GeneratedRoute;
use Polunich\WpJsonApi\Metadata\OperationRoute;
use Polunich\WpJsonApi\Operation\OperationKind;
use Polunich\WpJsonApi\Routing\PathParameter;
use Polunich\WpJsonApi\Tests\Fixtures\Metadata\Samples;
use ReflectionClass;

/**
 * @internal
 */
#[CoversClass(GeneratedRoute::class)]
final class GeneratedRouteTest extends TestCase
{
    public function testTheClassIsAnAbstractReadonlyInternalBase(): void
    {
        $class = new ReflectionClass(GeneratedRoute::class);

        self::assertTrue($class->isAbstract());
        self::assertTrue($class->isReadOnly());
        self::assertMatchesRegularExpression('/@internal\b/', (string) $class->getDocComment());
    }

    /**
     * @param list<string> $extensions
     * @param list<string> $readable
     */
    #[DataProvider('routes')]
    public function testARouteAppliesTheExtensionsOfItsKindAndReadsJsonApiWithThem(
        GeneratedRoute $route,
        array $extensions,
        array $readable,
    ): void {
        self::assertSame($extensions, $route->extensions());
        self::assertSame($readable, array_map(static function (MediaType $mediaType): string {
            return $mediaType->toHeaderValue();
        }, $route->readableMediaTypes()));
    }

    /**
     * @return iterable<string, array{GeneratedRoute, list<string>, list<string>}>
     */
    public static function routes(): iterable
    {
        foreach (OperationKind::cases() as $kind) {
            yield $kind->value => [
                new OperationRoute(
                    $kind,
                    'pets',
                    $kind->targetsRelationship() ? 'owner' : null,
                    $kind->route()->addressesId() ? new PathParameter('id', new DigitsCodec()) : null,
                    ['pets'],
                ),
                [],
                ['application/vnd.api+json'],
            ];
        }

        yield 'atomic' => [
            new AtomicRoute(Samples::atomicRoute()),
            [MediaType::ATOMIC_EXTENSION],
            ['application/vnd.api+json;ext="https://jsonapi.org/ext/atomic"'],
        ];
    }
}
