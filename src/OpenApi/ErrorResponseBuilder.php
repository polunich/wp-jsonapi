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

use Polunich\WpJsonApi\Http\MediaType;
use Polunich\WpJsonApi\Metadata\ApiMetadata;
use Polunich\WpJsonApi\Metadata\Endpoint\BodyShapeKind;
use Polunich\WpJsonApi\Metadata\Endpoint\MediaBodyShapeKind;
use Polunich\WpJsonApi\Metadata\EndpointMetadata;
use Polunich\WpJsonApi\Operation\OperationKind;
use stdClass;

/**
 * the error responses the library responds with on its own, those of the preconditions aside;
 * `withDeclared()` merges in the ones a declaration lists.
 * every target responds with 415, one that reads no content included:
 * `Parsing\Negotiator` checks the content of a request on every method
 *
 * @internal
 */
final readonly class ErrorResponseBuilder
{
    private const DOCUMENT_TARGET_NOT_FOUND = 'the target of the request, or a related resource its document names,'
        . ' does not exist';

    /** completed by what the request carries, such as `the document of the request` */
    private const REFUSED_FIELDS = '%s names an unknown field, a field its write rule refuses, or a value a codec'
        . ' refuses';

    public function __construct(private ApiMetadata $api, private ParameterBuilder $parameters) {}

    /**
     * the error responses of an operation of a route of a type, keyed by status
     *
     * @param list<MediaType> $readableMediaTypes the media types of the content the route reads
     *
     * @return array<int, stdClass>
     */
    public function responses(OperationKind $kind, array $readableMediaTypes): array
    {
        $carriesContent = $kind->carriesContent();
        $responses = $this->commonResponses($readableMediaTypes);

        if ($kind !== OperationKind::FetchCollection) {
            $responses[404] = ResponseObject::error(404, $carriesContent
                ? self::DOCUMENT_TARGET_NOT_FOUND
                : 'the target of the request does not exist, or the client may not see it', $readableMediaTypes);
        }

        if (!$kind->isFetch()) {
            $responses[409] = ResponseObject::error(409, 'the request conflicts with the state of the API: a type or'
                . ' an id that does not match the URL, an id that already exists, or a server constraint the write'
                . ' violates', $readableMediaTypes);
        }

        if ($carriesContent) {
            $responses[422] = ResponseObject::error(
                422,
                sprintf(self::REFUSED_FIELDS, 'the document of the request'),
                $readableMediaTypes,
            );
        }

        return $responses;
    }

    /**
     * the error responses of an atomic route, keyed by status:
     * it reads a document on every request and may run a write of any of its types
     *
     * @param list<MediaType> $readableMediaTypes the media types of the content the route reads
     *
     * @return array<int, stdClass>
     */
    public function atomicResponses(array $readableMediaTypes): array
    {
        return $this->commonResponses($readableMediaTypes) + [
            404 => ResponseObject::error(404, self::DOCUMENT_TARGET_NOT_FOUND, $readableMediaTypes),
            409 => ResponseObject::error(409, 'the request conflicts with the state of the API: an operation that'
                . ' targets a type the route does not take, an id that already exists, or a server constraint a'
                . ' write violates', $readableMediaTypes),
            422 => ResponseObject::error(
                422,
                sprintf(self::REFUSED_FIELDS, 'the document of the request'),
                $readableMediaTypes,
            ),
        ];
    }

    /**
     * @return array<int, stdClass>
     */
    public function endpointResponses(EndpointMetadata $endpoint): array
    {
        $readableMediaTypes = $endpoint->readableMediaTypes();
        $readsForm = self::readsForm($endpoint);
        $responses = [
            400 => $this->badRequest('endpoint', $readsForm, $readableMediaTypes),
            401 => self::unauthorized($readableMediaTypes),
            403 => ResponseObject::error(403, 'the request is denied', $readableMediaTypes),
        ];

        if ($endpoint->template->parameters() !== []) {
            $responses[404] = ResponseObject::error(404, 'a parameter of the path names nothing, or the record it'
                . ' names does not exist or is hidden from the client', $readableMediaTypes);
        }

        $responses[406] = self::notAcceptable('endpoint', $readableMediaTypes);
        $body = $endpoint->body;

        if ($body !== null && $body->kind !== BodyShapeKind::Meta) {
            $responses[409] = ResponseObject::error(409, 'the document of the request names a type or an id the'
                . ' endpoint does not accept at that place', $readableMediaTypes);
        }

        $reads = $readableMediaTypes !== [];

        if ($readsForm) {
            $responses[413] = ResponseObject::error(
                413,
                'the form of the request, or a file of it, is larger than the site takes; an error of a file names'
                . ' its field in the member field of its meta',
                $readableMediaTypes,
            );
        }

        $responses[415] = ResponseObject::error(
            415,
            $reads
                ? 'the content of the request is in a media type the endpoint reads no body of, or a JSON:API media'
                    . ' type that carries a parameter other than ext and profile, or an ext parameter, since an'
                    . ' endpoint applies no extension [spec, Content Negotiation]'
                : 'the request carries content, and the endpoint reads none',
            $readableMediaTypes,
        );

        if ($reads) {
            $responses[422] = ResponseObject::error(
                422,
                sprintf(self::REFUSED_FIELDS, 'the body of the request')
                    . ($readsForm ? '; an error of a form field names the field in the member field of its meta,'
                        . ' since no member of source names one' : ''),
                $readableMediaTypes,
            );
        }

        $responses[500] = self::internalError($readableMediaTypes);

        return $responses;
    }

    /**
     * merges the declared error responses, the API's before the operation's, into the derived ones.
     * a status of both keeps the derived response, its description followed by the declared ones,
     * as a Responses Object holds "only one property per code" (OpenAPI 3.1.2)
     *
     * @param array<int, stdClass> $responses          the derived responses, keyed by status
     * @param list<MediaType>      $readableMediaTypes the content media types the target reads
     * @param array<int, string>   ...$declared        status => description,
     *                                                 one array for each declaration that applies
     *
     * @return array<int, stdClass> keyed by status, in ascending order
     */
    public function withDeclared(array $responses, array $readableMediaTypes, array ...$declared): array
    {
        /** @var array<int, list<string>> $descriptions */
        $descriptions = [];

        foreach ([$this->api->errorResponses, ...$declared] as $declaration) {
            foreach ($declaration as $status => $description) {
                if (!in_array($description, $descriptions[$status] ?? [], true)) {
                    $descriptions[$status][] = $description;
                }
            }
        }

        foreach ($descriptions as $status => $texts) {
            $text = implode('; ', $texts);
            $derived = $responses[$status] ?? null;

            if ($derived === null) {
                $responses[$status] = ResponseObject::error($status, $text, $readableMediaTypes);

                continue;
            }

            $own = $derived->description ?? null;
            $responses[$status] = (object) (
                ['description' => (is_string($own) ? $own . '; ' : '') . $text] + get_object_vars($derived)
            );
        }

        ksort($responses);

        return $responses;
    }

    /**
     * the error responses a route of a type and an atomic route share, keyed by status
     *
     * @param list<MediaType> $readableMediaTypes the media types of the content the route reads
     *
     * @return array<int, stdClass>
     */
    private function commonResponses(array $readableMediaTypes): array
    {
        return [
            400 => $this->badRequest('route', readsForm: false, readableMediaTypes: $readableMediaTypes),
            401 => self::unauthorized($readableMediaTypes),
            403 => ResponseObject::error(
                403,
                'the request is denied, or it asks for an operation the declaration does not enable',
                $readableMediaTypes,
            ),
            406 => self::notAcceptable('route', $readableMediaTypes),
            415 => ResponseObject::error(
                415,
                'the content of the request is not the JSON:API media type, or that media type carries a'
                . ' parameter other than ext and profile, or an ext that names an extension the route does not'
                . ' apply or leaves out one it applies [spec, Content Negotiation]',
                $readableMediaTypes,
            ),
            500 => self::internalError($readableMediaTypes),
        ];
    }

    /**
     * the 400 of a route and of an endpoint: one text,
     * as both read their query and their content alike
     *
     * @param 'endpoint'|'route' $subject
     * @param list<MediaType>    $readableMediaTypes the media types of the content the target reads
     */
    private function badRequest(string $subject, bool $readsForm, array $readableMediaTypes): stdClass
    {
        $fault = $this->parameters->languageFault();

        return ResponseObject::error(400, sprintf(
            'the request names a query parameter the %s does not process, lacks one it requires%s, or carries a'
            . ' value or a document it cannot read%s',
            $subject,
            $fault === null ? '' : ', ' . $fault,
            $readsForm ? ', or a file of its form arrived cut' : '',
        ), $readableMediaTypes);
    }

    /**
     * @param list<MediaType> $readableMediaTypes the media types of the content the target reads
     */
    private static function unauthorized(array $readableMediaTypes): stdClass
    {
        return ResponseObject::error(
            401,
            'the request carries no valid credentials and a challenge applies to it [primary: RFC 9110 15.5.2]',
            $readableMediaTypes,
        );
    }

    /**
     * @param 'endpoint'|'route' $subject
     * @param list<MediaType>    $readableMediaTypes the media types of the content the target reads
     */
    private static function notAcceptable(string $subject, array $readableMediaTypes): stdClass
    {
        return ResponseObject::error(406, sprintf(
            'no representation the %s can respond with is acceptable to the Accept field of the request [spec,'
            . ' Content Negotiation]',
            $subject,
        ), $readableMediaTypes);
    }

    /**
     * @param list<MediaType> $readableMediaTypes the media types of the content the target reads
     */
    private static function internalError(array $readableMediaTypes): stdClass
    {
        return ResponseObject::error(
            500,
            'the request could not be carried out and the reason is written to the log of the site',
            $readableMediaTypes,
        );
    }

    private static function readsForm(EndpointMetadata $endpoint): bool
    {
        foreach ($endpoint->mediaBodies as $mediaBody) {
            if ($mediaBody->kind === MediaBodyShapeKind::Form) {
                return true;
            }
        }

        return false;
    }
}
