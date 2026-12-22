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
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Metadata\WordPressQueryParameters;
use Polunich\WpJsonApi\Query\ParameterFamily;
use ReflectionClass;

/**
 * @internal
 */
#[CoversClass(WordPressQueryParameters::class)]
final class WordPressQueryParametersTest extends TestCase
{
    public function testTheClassIsFinalAndInternal(): void
    {
        $class = new ReflectionClass(WordPressQueryParameters::class);

        self::assertTrue($class->isFinal());
        self::assertStringContainsString('@internal', (string) $class->getDocComment());
    }

    /**
     * `rest_route` has no handling to change, so the table leaves it out
     */
    public function testTheTableHoldsTheParametersOfWordPressAndNotTheRoute(): void
    {
        self::assertEqualsCanonicalizing(
            [
                '_method',
                '_wpnonce',
                'customize_preview_nonce',
                'customize_messenger_channel',
                'doing_wp_cron',
                '_locale',
                'wp_theme_preview',
                'customize_changeset_uuid',
                'customize_autosaved',
                'customize_theme',
                '_fields',
                '_embed',
                '_envelope',
                '_jsonp',
                '_pretty',
            ],
            array_keys(WordPressQueryParameters::HANDLINGS),
        );
        self::assertSame('rest_route', WordPressQueryParameters::REST_ROUTE);
    }

    /**
     * a route reads a family before the handlings,
     * so a parameter under the name of one would lose its handling
     */
    public function testNoParameterOfWordPressIsAFamilyOfTheSpecification(): void
    {
        $names = [WordPressQueryParameters::REST_ROUTE, ...array_keys(WordPressQueryParameters::HANDLINGS)];

        self::assertSame([], array_intersect($names, array_column(ParameterFamily::cases(), 'value')));
    }
}
