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

namespace Polunich\WpJsonApi\Query;

/**
 * what a route does with a query parameter it does not declare,
 * such as one WordPress or another plugin reads.
 * the values are public API as the cases are
 */
enum ParameterHandling: string
{
    /**
     * a request may carry it, and no link does
     */
    case Pass = 'pass';

    /**
     * a request may carry it, and the links that repeat the request do too:
     * the top-level self link and the pagination links of the primary data.
     * for a parameter the response is generated from, such as `_locale`
     */
    case Carry = 'carry';

    /**
     * a request that carries it gets 400 `unsupported_query_parameter`
     */
    case Refuse = 'refuse';
}
