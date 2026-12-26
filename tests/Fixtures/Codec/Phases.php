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

namespace Polunich\WpJsonApi\Tests\Fixtures\Codec;

use Polunich\WpJsonApi\Codec\Lifecycle;
use Polunich\WpJsonApi\Codec\VisibilityFilter;

/**
 * the visibility filters of one phase each,
 * for the tests where a value is decoded or described in that phase,
 * and the phases a filter admits, for the tests of a filter
 *
 * @internal
 */
final readonly class Phases
{
    private function __construct() {}

    /**
     * @return list<Lifecycle> in the order of `Lifecycle::cases()`
     */
    public static function admittedBy(VisibilityFilter $visibilityFilter): array
    {
        $admitted = [];

        foreach (Lifecycle::cases() as $phase) {
            if ($visibilityFilter->admits([$phase])) {
                $admitted[] = $phase;
            }
        }

        return $admitted;
    }

    public static function ofCreate(): VisibilityFilter
    {
        return VisibilityFilter::anyOf(Lifecycle::Create);
    }

    public static function ofRead(): VisibilityFilter
    {
        return VisibilityFilter::anyOf(Lifecycle::Read);
    }

    public static function ofUpdate(): VisibilityFilter
    {
        return VisibilityFilter::anyOf(Lifecycle::Update);
    }

    public static function ofDelete(): VisibilityFilter
    {
        return VisibilityFilter::anyOf(Lifecycle::Delete);
    }

    public static function ofQuery(): VisibilityFilter
    {
        return VisibilityFilter::anyOf(Lifecycle::Query);
    }
}
