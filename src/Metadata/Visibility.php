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
use Polunich\WpJsonApi\Codec\Codec;
use Polunich\WpJsonApi\Codec\FilteredCall;
use Polunich\WpJsonApi\Codec\Lifecycle;
use Polunich\WpJsonApi\Codec\Schema\Schema;
use Polunich\WpJsonApi\Codec\VisibilityFilter;
use Polunich\WpJsonApi\Http\Method;
use Polunich\WpJsonApi\Operation\OperationKind;
use Polunich\WpJsonApi\Text\Printable;

/**
 * the phases each value of a request or a response
 * is decoded and described for, kept in one place
 * so that a value is described for the phases it is decoded for.
 *
 * a request is in the phases of its method,
 * for its body and its parameters alike, and a response is in `Read`.
 * a JSON:API document is read by its operation,
 * whichever route or endpoint carries it:
 * a create, an atomic `add` included, is in `Create`,
 * and an update in `Update`
 *
 * @internal
 */
final readonly class Visibility
{
    private function __construct() {}

    public static function ofResponse(): VisibilityFilter
    {
        return VisibilityFilter::anyOf(Lifecycle::Read);
    }

    /**
     * @throws InvalidArgumentException for a method
     *                                  the library serves no request of
     */
    public static function ofMethod(string $method): VisibilityFilter
    {
        return match ($method) {
            Method::GET, Method::HEAD => VisibilityFilter::anyOf(Lifecycle::Query),
            Method::POST => VisibilityFilter::anyOf(Lifecycle::Create),
            Method::PUT => VisibilityFilter::anyOf(Lifecycle::Create, Lifecycle::Update),
            Method::PATCH => VisibilityFilter::anyOf(Lifecycle::Update),
            Method::DELETE => VisibilityFilter::anyOf(Lifecycle::Delete),
            default => throw new InvalidArgumentException(sprintf(
                'the library serves no request of the method %s, so no phase is read for it',
                Printable::of($method),
            )),
        };
    }

    /**
     * the phase of the request of the operation: its parameters, its route id,
     * and the primary data of its document
     */
    public static function ofOperation(OperationKind $kind): VisibilityFilter
    {
        return self::ofMethod($kind->method());
    }

    /**
     * the phase of the values a resource object of the operation holds:
     * its attributes, and the identifiers of its relationships,
     * which are members of the object and take the filter of a nested value
     */
    public static function ofResourceMembers(OperationKind $kind): VisibilityFilter
    {
        return self::ofOperation($kind)->nested();
    }

    /**
     * the phase of the operand of a filter, a query parameter of a GET request
     */
    public static function ofFilter(): VisibilityFilter
    {
        return self::ofMethod(Method::GET);
    }

    /**
     * the phase of the values a cursor carries, which a response wrote
     */
    public static function ofCursor(): VisibilityFilter
    {
        return self::ofResponse();
    }

    /**
     * every phase, for a value that one schema describes wherever it stands,
     * such as an id, which stands in the path of every method of its route
     */
    public static function ofEveryPhase(): VisibilityFilter
    {
        return VisibilityFilter::anyOf(...Lifecycle::cases());
    }

    /**
     * the schema the contract writes of a value a response carries
     *
     * @param Codec<mixed> $codec
     */
    public static function schemaOfResponse(Codec $codec): Schema
    {
        return self::contractSchema($codec, self::ofResponse());
    }

    /**
     * the schema the contract writes of a value a request of the method carries
     *
     * @param Codec<mixed> $codec
     *
     * @throws InvalidArgumentException for a method
     *                                  the library serves no request of
     */
    public static function schemaOfMethod(Codec $codec, string $method): Schema
    {
        return self::contractSchema($codec, self::ofMethod($method));
    }

    /**
     * the schema the contract writes of a value
     * that a resource object of the operation holds
     *
     * @param Codec<mixed> $codec
     */
    public static function schemaOfResourceMembers(Codec $codec, OperationKind $kind): Schema
    {
        return self::contractSchema($codec, self::ofResourceMembers($kind));
    }

    /**
     * the schema the contract writes of the operand of a filter
     *
     * @param Codec<mixed> $codec
     */
    public static function schemaOfFilter(Codec $codec): Schema
    {
        return self::contractSchema($codec, self::ofFilter());
    }

    /**
     * the schema the contract writes of a value
     * it describes once for every phase
     *
     * @param Codec<mixed> $codec
     */
    public static function schemaOfEveryPhase(Codec $codec): Schema
    {
        return self::contractSchema($codec, self::ofEveryPhase());
    }

    /**
     * @param Codec<mixed> $codec
     */
    private static function contractSchema(Codec $codec, VisibilityFilter $visibilityFilter): Schema
    {
        return FilteredCall::schema($codec, $visibilityFilter)->directedBy($visibilityFilter);
    }
}
