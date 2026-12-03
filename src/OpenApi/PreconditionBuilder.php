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

namespace Polunich\WpJsonApi\OpenApi;

use Polunich\WpJsonApi\Http\FieldName;
use Polunich\WpJsonApi\Http\MediaType;
use Polunich\WpJsonApi\Http\Method;
use Polunich\WpJsonApi\Metadata\ApiMetadata;
use Polunich\WpJsonApi\Metadata\AtomicRouteMetadata;
use Polunich\WpJsonApi\Metadata\EndpointMetadata;
use Polunich\WpJsonApi\Metadata\ResourceMetadata;
use Polunich\WpJsonApi\Operation\OperationKind;
use stdClass;

/**
 * the contract of the preconditions `Execution\Preconditions` evaluates:
 * the `If-Match` and `If-None-Match` an operation reads,
 * in the order RFC 9110 13.2.2 evaluates them,
 * and the 304, 412 and 428 the evaluation responds with.
 * `$tagged` says whether the preconditions of the operation compare an entity tag
 *
 * @internal
 */
final readonly class PreconditionBuilder
{
    private const READING_PRECONDITION_FAILED = 'the If-Match field of the request is malformed, or no entity tag'
        . ' it lists is the current one [primary: RFC 9110 13.1.1]';

    private const WRITE_PRECONDITION_FAILED = 'the If-Match field of the request is malformed, or no entity tag it'
        . ' lists is the current one, or the If-None-Match field is "*" or lists the current entity tag [primary:'
        . ' RFC 9110 13.1.1, 13.1.2]';

    private const ATOMIC_PRECONDITION_FAILED = 'the request carries If-Match, which never holds on an atomic route:'
        . ' its POST addresses no representation [primary: RFC 9110 13.1.1]';

    /** completed by what writes the resource, such as `the write targets` */
    private const PRECONDITION_REQUIRED = '%s a resource that is changed only by a conditional request, and the'
        . ' request carries no If-Match [primary: RFC 6585 3]';

    private const ATOMIC_PRECONDITION_REQUIRED = 'an operation of the request writes an existing resource that is'
        . ' changed only by a conditional request, which an atomic operation cannot be: it carries no precondition'
        . ' of its own, and this route refuses If-Match with 412. such a write is sent as a single request to its'
        . ' own route, with If-Match [primary: RFC 6585 3]';

    public function __construct(private ApiMetadata $api) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function parameters(OperationKind $kind, ResourceMetadata $resource): array
    {
        $tagged = $resource->comparesEntityTag($kind);

        if (Method::retrieves($kind->method())) {
            return self::readingParameters($tagged);
        }

        return self::writeParameters(
            self::writeIfMatchParameter(required: $resource->requiresIfMatch($kind), tagged: $tagged),
            tagged: $tagged,
        );
    }

    /**
     * the precondition responses of an operation of a route of a type, keyed by status
     *
     * @param list<MediaType> $readableMediaTypes the media types of the content the route reads
     *
     * @return array<int, stdClass>
     */
    public function responses(OperationKind $kind, ResourceMetadata $resource, array $readableMediaTypes): array
    {
        return self::evaluationResponses(
            Method::retrieves($kind->method()),
            tagged: $resource->comparesEntityTag($kind),
            required: $resource->requiresIfMatch($kind),
            subject: 'the write targets',
            readableMediaTypes: $readableMediaTypes,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function atomicParameters(): array
    {
        return [
            self::headerParameter(
                FieldName::IF_MATCH,
                'never holds here: the POST of an atomic route addresses no representation, so a request that'
                . ' carries the field gets 412 [primary: RFC 9110 13.1.1]',
            ),
        ];
    }

    /**
     * 428 where the route runs a write that requires `If-Match`,
     * which an atomic operation cannot carry;
     * its text says how to resubmit the write, as RFC 6585 3 asks
     *
     * @param list<MediaType> $readableMediaTypes the media types of the content the route reads
     *
     * @return array<int, stdClass>
     */
    public function atomicResponses(AtomicRouteMetadata $atomicRoute, array $readableMediaTypes): array
    {
        $responses = [412 => ResponseObject::error(412, self::ATOMIC_PRECONDITION_FAILED, $readableMediaTypes)];

        if ($this->runsWriteRequiringIfMatch($atomicRoute)) {
            $responses[428] = ResponseObject::error(428, self::ATOMIC_PRECONDITION_REQUIRED, $readableMediaTypes);
        }

        return $responses;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function endpointParameters(EndpointMetadata $endpoint): array
    {
        $tagged = $this->api->resources->endpointComparesEntityTag($endpoint);

        if (Method::retrieves($endpoint->method)) {
            return self::readingParameters($tagged);
        }

        return self::writeParameters(
            self::endpointIfMatchParameter(
                $endpoint,
                $tagged,
                $this->api->resources->endpointRequiresIfMatch($endpoint),
            ),
            tagged: $tagged,
        );
    }

    /**
     * @return array<int, stdClass>
     */
    public function endpointResponses(EndpointMetadata $endpoint): array
    {
        return self::evaluationResponses(
            Method::retrieves($endpoint->method),
            tagged: $this->api->resources->endpointComparesEntityTag($endpoint),
            required: $this->api->resources->endpointRequiresIfMatch($endpoint),
            subject: 'the endpoint writes',
            readableMediaTypes: $endpoint->readableMediaTypes(),
        );
    }

    /**
     * a kind the type does not enable is left out:
     * the gate refuses it with 403 before the preconditions are evaluated
     */
    private function runsWriteRequiringIfMatch(AtomicRouteMetadata $atomicRoute): bool
    {
        foreach ($atomicRoute->types as $type) {
            $resource = $this->api->resources->get($type);

            foreach (OperationKind::cases() as $kind) {
                if ($resource->enables($kind) && $resource->requiresIfMatch($kind)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * an endpoint that leaves its precondition record unchanged writes nothing,
     * so its `If-Match` conditions the request and is never required
     *
     * @return array<string, mixed>
     */
    private static function endpointIfMatchParameter(EndpointMetadata $endpoint, bool $tagged, bool $required): array
    {
        if ($endpoint->leavesUnchanged) {
            return self::headerParameter(FieldName::IF_MATCH, self::conditionText(
                'the entity tag the request is conditional on',
                'a request whose condition does not hold gets 412',
                $tagged,
            ));
        }

        return self::writeIfMatchParameter(required: $required, tagged: $tagged);
    }

    /**
     * @param bool            $retrieves          whether the method is GET or HEAD
     * @param list<MediaType> $readableMediaTypes the media types of the content the target reads
     *
     * @return array<int, stdClass>
     */
    private static function evaluationResponses(
        bool $retrieves,
        bool $tagged,
        bool $required,
        string $subject,
        array $readableMediaTypes,
    ): array {
        $responses = [];

        if ($retrieves) {
            $responses[304] = self::notModified($tagged);
        }

        $responses[412] = ResponseObject::error(
            412,
            $retrieves ? self::READING_PRECONDITION_FAILED : self::WRITE_PRECONDITION_FAILED,
            $readableMediaTypes,
        );

        if ($required) {
            $responses[428] = ResponseObject::error(
                428,
                sprintf(self::PRECONDITION_REQUIRED, $subject),
                $readableMediaTypes,
            );
        }

        return $responses;
    }

    private static function notModified(bool $tagged): stdClass
    {
        if (!$tagged) {
            return ResponseObject::withoutContent(
                'the If-None-Match field of the request is "*", which any current representation matches, so the'
                . ' response carries no content [primary: RFC 9110 13.1.2, 15.4.5]',
            );
        }

        return ResponseObject::withoutContent(
            'the If-None-Match field of the request is "*", or an entity tag it lists matches the current one by the'
            . ' weak comparison, so the response carries no content [primary: RFC 9110 13.1.2, 15.4.5]',
            [FieldName::ETAG],
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function readingParameters(bool $tagged): array
    {
        return [
            self::headerParameter(FieldName::IF_MATCH, self::conditionText(
                'the entity tag the reading is conditional on',
                'a reading whose condition does not hold gets 412',
                $tagged,
            )),
            self::headerParameter(FieldName::IF_NONE_MATCH, self::conditionText(
                'the entity tags the client already holds',
                'a reading whose condition does not hold gets 304',
                $tagged,
            )),
        ];
    }

    /**
     * @param array<string, mixed> $ifMatch
     *
     * @return list<array<string, mixed>>
     */
    private static function writeParameters(array $ifMatch, bool $tagged): array
    {
        return [
            $ifMatch,
            self::headerParameter(FieldName::IF_NONE_MATCH, self::conditionText(
                'the entity tags none of which may be current for the write to run',
                'a write whose condition does not hold gets 412',
                $tagged,
            )),
        ];
    }

    /**
     * the required field leaves `$tagged` unread, as `$required` implies it:
     * only a versioned type requires `If-Match`, and only on a write that compares its tag
     *
     * @return array<string, mixed>
     */
    private static function writeIfMatchParameter(bool $required, bool $tagged): array
    {
        if ($required) {
            return self::headerParameter(
                FieldName::IF_MATCH,
                'the entity tag the write is conditional on. this resource is changed only by a conditional'
                . ' request, so a write without the field gets 428',
                required: true,
            );
        }

        return self::headerParameter(FieldName::IF_MATCH, self::conditionText(
            'the entity tag the write is conditional on',
            'a write whose condition does not hold gets 412',
            $tagged,
        ));
    }

    /**
     * @param string $listed  what a listed entity tag stands for,
     *                        such as `the entity tag the reading is conditional on`
     * @param string $failure such as `a reading whose condition does not hold gets 304`
     */
    private static function conditionText(string $listed, string $failure, bool $tagged): string
    {
        if (!$tagged) {
            return '"*" for any current representation: the representation carries no entity tag, so a listed tag'
                . ' never matches; ' . $failure;
        }

        return sprintf(
            '%s, or "*" for any current representation; %s. where a response carries no ETag, its representation'
            . ' matches "*" alone',
            $listed,
            $failure,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function headerParameter(string $name, string $description, bool $required = false): array
    {
        $parameter = ['name' => $name, 'in' => 'header'];

        if ($required) {
            $parameter['required'] = true;
        }

        $parameter['description'] = $description;
        $parameter['schema'] = (object) ['type' => 'string'];

        return $parameter;
    }
}
