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

use InvalidArgumentException;
use Override;
use Polunich\WpJsonApi\Codec\Codec;

/**
 * a codec of text that leaves decoding and describing to its subclasses,
 * so `Codec` declares its `decode()` and `schema()`
 *
 * @internal
 *
 * @implements Codec<string>
 */
abstract class TextCodec implements Codec
{
    #[Override]
    public function encode(mixed $value): string
    {
        if (!is_string($value)) {
            throw new InvalidArgumentException('the value must be a string');
        }

        return $value;
    }
}
