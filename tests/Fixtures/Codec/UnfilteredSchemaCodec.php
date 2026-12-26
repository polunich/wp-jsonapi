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

use Override;
use Polunich\WpJsonApi\Codec\Pointer;
use Polunich\WpJsonApi\Codec\Schema\JsonType;
use Polunich\WpJsonApi\Codec\Schema\Schema;
use Polunich\WpJsonApi\Codec\VisibilityFilter;

/**
 * a codec whose `schema()` takes no visibility filter, as 1.x allows,
 * while its `decode()` takes one
 *
 * @internal
 */
final class UnfilteredSchemaCodec extends TextCodec
{
    #[Override]
    public function decode(mixed $input, Pointer $pointer, ?VisibilityFilter $visibilityFilter = null): string
    {
        return is_string($input) ? $input : '';
    }

    #[Override]
    public function schema(): Schema
    {
        return new Schema(type: JsonType::String);
    }
}
