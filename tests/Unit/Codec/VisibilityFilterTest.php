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

namespace Polunich\WpJsonApi\Tests\Unit\Codec;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Codec\Lifecycle;
use Polunich\WpJsonApi\Codec\VisibilityFilter;
use Polunich\WpJsonApi\Tests\Fixtures\Codec\Phases;

/**
 * @internal
 */
#[CoversClass(VisibilityFilter::class)]
final class VisibilityFilterTest extends TestCase
{
    /**
     * @param list<Lifecycle> $visibility
     */
    #[DataProvider('visibilitiesOfACreateOrAnUpdate')]
    public function testAVisibilityIsAdmittedWhereItSharesAPhaseWithTheFilter(array $visibility, bool $admitted): void
    {
        self::assertSame($admitted, VisibilityFilter::anyOf(Lifecycle::Create, Lifecycle::Update)->admits($visibility));
    }

    /**
     * @return iterable<string, array{list<Lifecycle>, bool}>
     */
    public static function visibilitiesOfACreateOrAnUpdate(): iterable
    {
        yield 'one phase shared' => [[Lifecycle::Read, Lifecycle::Update], true];
        yield 'no phase shared' => [[Lifecycle::Read, Lifecycle::Query], false];
        yield 'no phase' => [[], false];
    }

    /**
     * @param non-empty-list<Lifecycle> $phases
     * @param list<Lifecycle>           $nested
     */
    #[DataProvider('nestedFilters')]
    public function testTheNestedFilterAddsACreateToAFilterThatAdmitsAnUpdate(array $phases, array $nested): void
    {
        self::assertSame($nested, Phases::admittedBy(VisibilityFilter::anyOf(...$phases)->nested()));
    }

    /**
     * @return iterable<string, array{
     *     non-empty-list<Lifecycle>,
     *     list<Lifecycle>,
     * }>
     */
    public static function nestedFilters(): iterable
    {
        yield 'an update' => [[Lifecycle::Update], [Lifecycle::Create, Lifecycle::Update]];
        yield 'an update and Read' => [
            [Lifecycle::Update, Lifecycle::Read],
            [Lifecycle::Create, Lifecycle::Read, Lifecycle::Update],
        ];
        yield 'a create' => [[Lifecycle::Create], [Lifecycle::Create]];
        yield 'Read' => [[Lifecycle::Read], [Lifecycle::Read]];
        yield 'a delete' => [[Lifecycle::Delete], [Lifecycle::Delete]];
        yield 'a query' => [[Lifecycle::Query], [Lifecycle::Query]];
    }
}
