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
use Polunich\WpJsonApi\Query\ParameterFamily;
use Polunich\WpJsonApi\Query\ParameterHandling;
use Polunich\WpJsonApi\Text\Printable;

/**
 * the handling of every query parameter on every route.
 * a request is checked and its links are written by the same handlings,
 * so no link carries what the route it leads to refuses.
 *
 * a route reads what `RouteQuery` returns for it and the language parameters.
 * any other name has the handling set for it, and without one it is refused,
 * as JSON:API asks for a parameter the server does not know how to process.
 *
 * three bounds hold whatever handling is set:
 *
 * - `rest_route` passes and is not carried:
 *   it names the route on a site without pretty permalinks,
 *   and the URL of a link writes its own;
 * - a family of the specification and a language parameter take none:
 *   the declaration decides on them;
 * - no link carries a credential, a nonce or an API key,
 *   even one its route reads,
 *   since "URIs are intended to be shared, not secured" (RFC 9110 17.9),
 *   nor `_method`, which WordPress would apply to the GET of the link
 *
 * @internal
 */
final readonly class ParameterHandlings
{
    /**
     * PHP makes a name of digits an int key
     *
     * @param array<array-key, ParameterHandling> $handlings by name
     * @param list<string>                        $credentials
     * @param list<string>                        $languageParameters
     */
    private function __construct(
        private array $handlings,
        private array $credentials,
        private array $languageParameters,
    ) {}

    /**
     * a language parameter under a name of WordPress has no handling
     *
     * @param list<string> $languageParameters those of the API
     */
    public static function ofWordPress(array $languageParameters = []): self
    {
        return new self(
            array_diff_key(WordPressQueryParameters::HANDLINGS, array_flip($languageParameters)),
            WordPressQueryParameters::CREDENTIALS,
            $languageParameters,
        );
    }

    /**
     * the key a security scheme reads from the query passes on every route
     *
     * @param string $scheme    the name of the scheme
     * @param string $parameter as the contract writes it;
     *                          PHP decodes `api.key` to `api_key`
     *
     * @throws InvalidArgumentException when no request can hold the key there:
     *                                  PHP drops a parameter of that name,
     *                                  or the name has another meaning
     */
    public function withApiKey(string $scheme, string $parameter): self
    {
        $name = self::decoded($parameter);

        if ($name === null) {
            throw self::keyless($scheme, $parameter, 'PHP drops a query parameter of that name');
        }

        $meaning = $this->meaningOf($name);

        if ($meaning !== null) {
            throw self::keyless($scheme, $parameter, $meaning);
        }

        if (
            array_key_exists($name, WordPressQueryParameters::HANDLINGS)
            && !in_array($name, WordPressQueryParameters::CREDENTIALS, true)
        ) {
            throw self::keyless($scheme, $parameter, 'WordPress reads it for a purpose of its own');
        }

        return new self(
            array_replace($this->handlings, [$name => ParameterHandling::Pass]),
            [...$this->credentials, $name],
            $this->languageParameters,
        );
    }

    /**
     * @throws InvalidArgumentException when `refusalOf()` refuses the handling
     */
    public function with(string $name, ParameterHandling $handling): self
    {
        $refusal = $this->refusalOf($name, $handling);

        if ($refusal !== null) {
            throw new InvalidArgumentException($refusal);
        }

        return new self(
            array_replace($this->handlings, [$name => $handling]),
            $this->credentials,
            $this->languageParameters,
        );
    }

    /**
     * why the name cannot take the handling, null where it can
     */
    public function refusalOf(string $name, ParameterHandling $handling): ?string
    {
        if (self::decoded($name) !== $name) {
            return sprintf(
                'the query parameter "%s" takes no handling: PHP decodes no query parameter to that name.'
                . ' name it as PHP decodes it, without brackets and with "_" for a space or a dot',
                Printable::of($name),
            );
        }

        $meaning = $this->meaningOf($name);

        if ($meaning !== null) {
            return sprintf('the query parameter "%s" takes no handling: %s', $name, $meaning);
        }

        if ($handling !== ParameterHandling::Carry) {
            return null;
        }

        if (in_array($name, $this->credentials, true)) {
            return sprintf(
                'no link carries the query parameter "%s": it is a credential, so let it pass or refuse it',
                Printable::of($name),
            );
        }

        if ($name === WordPressQueryParameters::METHOD) {
            return sprintf(
                'no link carries the query parameter "%s": WordPress would apply it to the GET of the link,'
                . ' so let it pass or refuse it',
                $name,
            );
        }

        return null;
    }

    /**
     * every name refused, with the bounds kept
     */
    public function cleared(): self
    {
        return new self([], $this->credentials, $this->languageParameters);
    }

    /**
     * the names with a handling of their own,
     * which `rest_route` and a language parameter do not have
     *
     * @return array<array-key, ParameterHandling>
     */
    public function all(): array
    {
        return $this->handlings;
    }

    /**
     * @param string $name the base name of the parameter
     */
    public function handlingOf(string $name, RouteQuery $route): ParameterHandling
    {
        if (in_array($name, $this->languageParameters, true)) {
            return ParameterHandling::Carry;
        }

        if ($route->reads($name)) {
            return in_array($name, $this->credentials, true) ? ParameterHandling::Pass : ParameterHandling::Carry;
        }

        if ($name === WordPressQueryParameters::REST_ROUTE) {
            return ParameterHandling::Pass;
        }

        if (in_array($name, $route->refused, true)) {
            return ParameterHandling::Refuse;
        }

        return $this->handlings[$name] ?? ParameterHandling::Refuse;
    }

    /**
     * the meaning the name has on every route whatever its handling,
     * null for none
     */
    private function meaningOf(string $name): ?string
    {
        return match (true) {
            ParameterFamily::tryFrom($name) !== null => 'it is a family JSON:API defines itself',
            $name === WordPressQueryParameters::REST_ROUTE => 'it names the route on a site without pretty permalinks',
            in_array($name, $this->languageParameters, true) => 'it names the language of a request on every route',
            default => null,
        };
    }

    private static function keyless(string $scheme, string $parameter, string $reason): InvalidArgumentException
    {
        return new InvalidArgumentException(sprintf(
            'the security scheme "%s" reads its key from the query parameter "%s", where no request can hold one: %s',
            $scheme,
            Printable::of($parameter),
            $reason,
        ));
    }

    /**
     * the base name PHP decodes a query parameter of the name to,
     * null where it drops the parameter:
     * it cuts a name at a bracket or a NUL and writes `_` for a space or a dot,
     * so a name it changes stands in no request
     */
    private static function decoded(string $name): ?string
    {
        $query = [];
        parse_str(rawurlencode($name) . '=', $query);
        $key = array_key_first($query);

        return $key === null ? null : (string) $key;
    }
}
