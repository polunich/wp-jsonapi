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

namespace Polunich\WpJsonApi\WordPress;

use Closure;
use Override;
use Polunich\WpJsonApi\Metadata\ParameterHandlingResolver;
use Polunich\WpJsonApi\Metadata\ParameterHandlings;
use Polunich\WpJsonApi\Query\ParameterHandling;
use Polunich\WpJsonApi\Text\Printable;

/**
 * the handlings of the API as the filter `FILTER` leaves them.
 *
 * the filter carries text alone, `['_locale' => 'carry']`,
 * and never a class of the library:
 * two plugins may hold two copies of it under two namespaces,
 * and both apply this filter.
 * the REST namespace beside it tells the callback which API asks.
 *
 * the array a callback returns replaces the handlings,
 * so a name it leaves out is refused.
 * a callback comes from any plugin of the site, so a mistake in what it returns
 * does not stop the API:
 * the entry is reported, and the handling of the API stays.
 * what a callback throws fails the request
 *
 * @internal
 */
final readonly class HookParameterHandlingResolver implements ParameterHandlingResolver
{
    /**
     * the name is part of the public API
     */
    public const FILTER = 'polunich_wp_jsonapi_query_parameter_handling';

    /**
     * the filter is `apply_filters()` on `FILTER` with the REST namespace,
     * and the report `_doing_it_wrong()`
     *
     * @param Closure(array<array-key, string>, string): mixed $filter
     * @param Closure(string): void                            $report
     */
    public function __construct(
        private string $restNamespace,
        private Closure $filter,
        private Closure $report,
    ) {}

    #[Override]
    public function resolve(ParameterHandlings $handlings): ParameterHandlings
    {
        $ofApi = $handlings->all();
        $returned = ($this->filter)(
            array_map(static function (ParameterHandling $handling): string {
                return $handling->value;
            }, $ofApi),
            $this->restNamespace,
        );

        if (!is_array($returned)) {
            ($this->report)(sprintf(
                'a callback returns the array of the handlings by the name of the query parameter, got %s',
                get_debug_type($returned),
            ));

            return $handlings;
        }

        $resolved = $handlings->cleared();

        foreach ($returned as $key => $value) {
            $name = (string) $key;
            $handling = is_string($value) ? ParameterHandling::tryFrom($value) : null;
            $refusal = $handling === null
                ? self::unknownHandling($name, $value)
                : $handlings->refusalOf($name, $handling);

            if ($refusal !== null) {
                ($this->report)($refusal);
                $handling = $ofApi[$key] ?? null;
            }

            if ($handling !== null) {
                $resolved = $resolved->with($name, $handling);
            }
        }

        return $resolved;
    }

    private static function unknownHandling(string $name, mixed $value): string
    {
        return sprintf(
            'the handling of the query parameter "%s" is one of "%s", got %s',
            Printable::of($name),
            implode('", "', array_column(ParameterHandling::cases(), 'value')),
            is_string($value) ? '"' . Printable::of($value) . '"' : get_debug_type($value),
        );
    }
}
