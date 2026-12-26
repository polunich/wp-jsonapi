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

use Polunich\WpJsonApi\Codec\ConstCodec;
use Polunich\WpJsonApi\Codec\Lifecycle;
use Polunich\WpJsonApi\Codec\ObjectCodec;
use Polunich\WpJsonApi\Codec\OneOfCodec;

/**
 * a `oneOf` of the one variant `{"kind": "dog"}`, visible in the phase given,
 * which describes no value in any other phase
 *
 * @internal
 */
final readonly class OneVariant
{
    private function __construct() {}

    /**
     * @return OneOfCodec<array<int|string, mixed>>
     */
    public static function visibleIn(Lifecycle $phase): OneOfCodec
    {
        return new OneOfCodec(
            'kind',
            ['dog' => new ObjectCodec(['kind' => new ConstCodec('dog')], ['kind'])],
            static function (array $value): string {
                return 'dog';
            },
            ['dog' => [$phase]],
        );
    }
}
