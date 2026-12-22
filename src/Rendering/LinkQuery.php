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

namespace Polunich\WpJsonApi\Rendering;

use OutOfBoundsException;
use Polunich\WpJsonApi\Http\ServerRequest;
use Polunich\WpJsonApi\Metadata\EndpointMetadata;
use Polunich\WpJsonApi\Metadata\LanguageSources;
use Polunich\WpJsonApi\Metadata\ParameterHandlings;
use Polunich\WpJsonApi\Metadata\ResourceRegistry;
use Polunich\WpJsonApi\Metadata\Route;
use Polunich\WpJsonApi\Metadata\RouteQuery;
use Polunich\WpJsonApi\Query\ParameterHandling;

/**
 * the queries of the links in the response to one request.
 * a link repeats, as the client wrote it, each parameter of the request
 * whose handling on the route it leads to is `Carry`
 * (`Metadata\ParameterHandlings`).
 * any other would break the link: the read a write links to responds with 400
 * to a parameter only the write reads, and WordPress applies one that passes,
 * such as `_method`, to the GET of the link as well
 *
 * @internal
 */
final readonly class LinkQuery
{
    public function __construct(
        private ServerRequest $request,
        private ParameterHandlings $handlings,
        private ResourceRegistry $resources,
        private LanguageSources $languageSources,
    ) {}

    /**
     * @return array<array-key, mixed>
     *
     * @throws OutOfBoundsException when the type or the relationship of the route is not declared
     */
    public function to(Route $route): array
    {
        return $this->carried(RouteQuery::ofRoute($route, $this->resources));
    }

    /**
     * @return array<array-key, mixed>
     */
    public function toEndpoint(EndpointMetadata $endpoint): array
    {
        return $this->carried(RouteQuery::ofEndpoint($endpoint));
    }

    /**
     * the query of a link to the monitor of an accepted write,
     * a resource the request did not address.
     * what the route of the request read is left out:
     * the monitor's route may refuse it, or read it as a parameter of its own.
     * a language parameter and one that is carried by its handling
     * mean the same on every route
     *
     * @param Route $route responds to the fetch of the monitor
     *
     * @return array<array-key, mixed>
     *
     * @throws OutOfBoundsException when the type of the route is not declared
     */
    public function toMonitor(Route $route): array
    {
        $refused = RouteQuery::ofRoute($route, $this->resources)->refused;

        return $this->carried(new RouteQuery([], [], $refused));
    }

    /**
     * the query of a link that does not repeat the request, such as a resource object's self link:
     * the language parameter that decided, alone
     *
     * @return array<array-key, mixed>
     */
    public function language(): array
    {
        return $this->languageSources->linkQuery($this->request);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function carried(RouteQuery $route): array
    {
        $carried = [];

        foreach ($this->request->query as $key => $value) {
            if ($this->handlings->handlingOf((string) $key, $route) === ParameterHandling::Carry) {
                $carried[$key] = $value;
            }
        }

        return $carried;
    }
}
