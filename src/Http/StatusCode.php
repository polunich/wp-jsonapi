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

namespace Polunich\WpJsonApi\Http;

/**
 * what RFC 9110 ties to a status code: its class, the first digit (15),
 * and the header fields of an error response with that status
 *
 * @internal
 */
final readonly class StatusCode
{
    public const CLIENT_ERROR_CLASS = 4;

    public const SERVER_ERROR_CLASS = 5;

    /**
     * no range check: a value below 100 gets a class below 1, and one above 599 a class above 5,
     * so neither is an error
     */
    public static function classOf(int $status): int
    {
        return intdiv($status, 100);
    }

    public static function isClientError(int $status): bool
    {
        return self::classOf($status) === self::CLIENT_ERROR_CLASS;
    }

    public static function isServerError(int $status): bool
    {
        return self::classOf($status) === self::SERVER_ERROR_CLASS;
    }

    public static function isError(int $status): bool
    {
        return self::isClientError($status) || self::isServerError($status);
    }

    /**
     * the header fields an error response carries for its status, by RFC 9110:
     *
     * - `WWW-Authenticate` on a 401, which the server "MUST send" (15.5.2)
     * - `Allow` on a 405, which the server "MUST generate" (15.5.6),
     *   even empty where the target allows no method (10.2.1)
     * - `Accept` on a 415, to name the media types
     *   that "would have been accepted in the request" (15.5.16);
     *   left out where the target reads no content, as there is none to name
     *
     * @param list<MediaType> $readableMediaTypes the media types of the content the target reads
     *
     * @return list<FieldName::WWW_AUTHENTICATE|FieldName::ALLOW|FieldName::ACCEPT>
     */
    public static function fieldsOf(int $status, array $readableMediaTypes): array
    {
        return match ($status) {
            401 => [FieldName::WWW_AUTHENTICATE],
            405 => [FieldName::ALLOW],
            415 => $readableMediaTypes === [] ? [] : [FieldName::ACCEPT],
            default => [],
        };
    }
}
