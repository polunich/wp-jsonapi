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

namespace Polunich\WpJsonApi\Metadata;

use InvalidArgumentException;
use Polunich\WpJsonApi\Http\StatusCode;

/**
 * a declared error response always has a description,
 * as OpenAPI requires one of every Response Object
 *
 * @internal
 */
final readonly class DeclaredErrorResponses
{
    private function __construct() {}

    /**
     * @param array<int, string> $errorResponses status => description
     * @param string             $declaration    names what declares them, escaped by the caller,
     *                                           such as `the endpoint "adoptPet"`
     *
     * @throws InvalidArgumentException when a status is not 4xx or 5xx, or a description is empty
     */
    public static function check(array $errorResponses, string $declaration): void
    {
        foreach ($errorResponses as $status => $description) {
            if (!StatusCode::isError($status)) {
                throw new InvalidArgumentException(sprintf(
                    '%s declares an error response of %d, and an error response has a 4xx or 5xx status',
                    $declaration,
                    $status,
                ));
            }

            DeclaredText::check(
                $description,
                $declaration,
                sprintf('description of its error response of %d', $status),
            );
        }
    }
}
