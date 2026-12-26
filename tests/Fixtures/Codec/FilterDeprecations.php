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

use Polunich\WpJsonApi\Codec\Codec;
use Polunich\WpJsonApi\Codec\VisibilityFilter;

/**
 * the deprecation notices of a codec used or written
 * without a visibility filter
 *
 * @internal
 */
final readonly class FilterDeprecations
{
    private function __construct() {}

    /**
     * the notice of a call of a built-in codec without a filter
     *
     * @param class-string<Codec<mixed>> $codec
     * @param 'decode'|'schema'          $method
     *
     * @return non-empty-string
     */
    public static function ofCall(string $codec, string $method): string
    {
        return 'Since polunich/wp-jsonapi 1.4.0: calling ' . $codec . '::' . $method . '() without a visibility'
            . ' filter is deprecated, and 2.0 requires one; pass the ' . VisibilityFilter::class
            . ' of the phases the value is for';
    }

    /**
     * the notice of a loaded codec class whose `decode()` or `schema()`
     * takes no filter
     *
     * @param class-string<Codec<mixed>> $class
     *
     * @return non-empty-string
     */
    public static function ofClass(string $class): string
    {
        return 'Since polunich/wp-jsonapi 1.4.0: ' . $class . ' implements ' . Codec::class . ' without the'
            . ' visibility filter, which 2.0 requires in decode() and schema(); declare ?' . VisibilityFilter::class
            . ' $visibilityFilter = null as the last parameter of both';
    }
}
