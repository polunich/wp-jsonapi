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

/**
 * the handlings that hold for one request.
 * it runs once per request and before anything is written,
 * so what it throws fails the request and leaves the store as it was
 *
 * @internal
 */
interface ParameterHandlingResolver
{
    /**
     * @param ParameterHandlings $handlings those the API is built with
     */
    public function resolve(ParameterHandlings $handlings): ParameterHandlings;
}
