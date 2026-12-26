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

namespace Polunich\WpJsonApi\Codec;

/**
 * a phase of the lifecycle of a resource.
 * a codec declares the phases each part of its value is visible in,
 * every phase by default, and decodes and describes the value
 * for the phases a `VisibilityFilter` admits.
 *
 * a response is in `Read`, and a request in the phases of its method:
 * GET and HEAD in `Query`, POST in `Create`, PATCH in `Update`,
 * PUT in `Create` and `Update`, DELETE in `Delete`
 */
enum Lifecycle
{
    case Create;

    case Read;

    case Update;

    case Delete;

    /** a value sent in a query, such as the operand of a filter */
    case Query;

    /**
     * every phase but `Read`, the phase of a response
     *
     * @internal
     *
     * @return non-empty-list<self>
     */
    public static function requestPhases(): array
    {
        return array_values(array_filter(self::cases(), static function (self $phase): bool {
            return $phase !== self::Read;
        }));
    }
}
