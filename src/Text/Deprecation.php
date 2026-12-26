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

namespace Polunich\WpJsonApi\Text;

/**
 * raises the notice of a use of the library
 * that a later major release removes.
 *
 * the notice is a silenced `E_USER_DEPRECATED`
 * of the form `Since <package> <version>: <message>`,
 * as the Symfony deprecation contracts raise theirs:
 * a handler set by `set_error_handler()` receives it,
 * and PHP's own handler neither shows nor logs it.
 * a notice PHP shows would land in the body of a response,
 * since under `WP_DEBUG` WordPress shows errors on the screen
 * and hides them only for a request
 * whose `Accept` or `Content-Type` is a JSON media type
 *
 * @internal
 */
final readonly class Deprecation
{
    private const PACKAGE = 'polunich/wp-jsonapi';

    /**
     * @param string $version the release that deprecated the use
     * @param string $message what is deprecated and what replaces it
     */
    public static function trigger(string $version, string $message): void
    {
        @trigger_error(sprintf('Since %s %s: %s', self::PACKAGE, $version, $message), E_USER_DEPRECATED);
    }
}
