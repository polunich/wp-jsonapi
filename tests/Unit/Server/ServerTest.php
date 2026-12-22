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

namespace Polunich\WpJsonApi\Tests\Unit\Server;

use PHPUnit\Framework\Attributes\CoversClass;
use Polunich\WpJsonApi\OpenApi\OpenApiBuilder;
use Polunich\WpJsonApi\Server\Server;
use Polunich\WpJsonApi\Tests\Fixtures\Server\JournaledServerTestCase;
use ReflectionClass;

/**
 * the shape of the server: its class, its routes and its contract
 *
 * @internal
 */
#[CoversClass(Server::class)]
final class ServerTest extends JournaledServerTestCase
{
    public function testTheClassIsFinalReadonlyAndInternal(): void
    {
        $class = new ReflectionClass(Server::class);

        self::assertTrue($class->isFinal());
        self::assertTrue($class->isReadOnly());
        self::assertMatchesRegularExpression('/@internal\b/', (string) $class->getDocComment());
    }

    public function testTheRoutesAreTheOnesOfTheRouteTable(): void
    {
        $api = self::api(self::registry(), true);

        self::assertEquals($api->routes->all(), self::server(self::journal())->routes());
    }

    public function testTheOpenApiJsonIsTheOneTheBuilderWrites(): void
    {
        $api = self::api(self::registry(), true);

        self::assertSame((new OpenApiBuilder($api))->json(), self::server(self::journal())->openApiJson());
    }
}
