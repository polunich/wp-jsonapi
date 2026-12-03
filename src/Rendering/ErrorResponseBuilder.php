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

use InvalidArgumentException;
use Polunich\WpJsonApi\Document\DocumentEncoder;
use Polunich\WpJsonApi\Document\ErrorDocument;
use Polunich\WpJsonApi\Document\ErrorObject;
use Polunich\WpJsonApi\Document\JsonApiObject;
use Polunich\WpJsonApi\Error\ErrorDescription;
use Polunich\WpJsonApi\Error\ErrorFactory;
use Polunich\WpJsonApi\Error\JsonApiException;
use Polunich\WpJsonApi\Error\UnauthorizedException;
use Polunich\WpJsonApi\Http\FieldName;
use Polunich\WpJsonApi\Http\FieldValueGrammar;
use Polunich\WpJsonApi\Http\Headers;
use Polunich\WpJsonApi\Http\MediaType;
use Polunich\WpJsonApi\Http\Response;
use Polunich\WpJsonApi\Http\ServerRequest;
use Polunich\WpJsonApi\Http\StatusCode;
use Polunich\WpJsonApi\Metadata\LanguageSources;
use Polunich\WpJsonApi\Text\Printable;

/**
 * the response of a failed request: one error object per description of the exception, in order,
 * each worded by `ErrorFactory`, which also roots its pointer at a failed atomic operation.
 *
 * the status is `JsonApiException::status()` as it stands:
 * the choice among several problems and between 401 and 403 is made before this class.
 * a 401 without challenges is written as it is,
 * since a throw here would leave the request with no response at all.
 *
 * header fields: `Content-Type` always, as an error response always carries a document;
 * `Vary` as a success to the same request would carry;
 * and the fields `Http\StatusCode::fieldsOf()` ties to the status.
 * no `Content-Language`: a text comes from a catalog the project may replace,
 * or from the description itself, so its language is unknown.
 * no `ETag`, `Location` or `Content-Location`:
 * an error document is no representation of the target resource
 *
 * @internal
 */
final readonly class ErrorResponseBuilder
{
    public function __construct(
        private ErrorFactory $errors,
        private DocumentEncoder $encoder,
        private LanguageSources $languageSources,
    ) {}

    /**
     * a null `$contentType` means the request failed before or inside the negotiation,
     * which the library responds to with the bare JSON:API media type.
     * `$operationPosition` is zero-based, and null outside an atomic request
     *
     * @param ServerRequest   $request            `Vary` is read off it
     * @param list<string>    $allowedMethods     the methods of the target resource
     * @param list<MediaType> $readableMediaTypes the media types of the content the target reads
     *
     * @throws InvalidArgumentException when the position is negative,
     *                                  a method is no token (RFC 9110, 9),
     *                                  or a method repeats
     */
    public function response(
        JsonApiException $error,
        ServerRequest $request,
        ?MediaType $contentType,
        array $allowedMethods,
        array $readableMediaTypes,
        ?int $operationPosition = null,
    ): Response {
        $status = $error->status();

        self::checkMethods($allowedMethods);

        $objects = array_map(
            function (ErrorDescription $description) use ($status, $operationPosition): ErrorObject {
                return $this->errors->create(
                    $description,
                    $status,
                    $operationPosition,
                );
            },
            $error->descriptions(),
        );

        $document = new ErrorDocument(
            $objects,
            new JsonApiObject(
                JsonApiObject::VERSION,
                $contentType?->ext() ?? [],
                $contentType?->profile() ?? [],
            ),
        );

        $headers = new Headers([
            FieldName::CONTENT_TYPE => ($contentType ?? MediaType::jsonApi())->toHeaderValue(),
            FieldName::VARY => ResponseBuilder::vary($this->languageSources, $request),
        ]);

        foreach (StatusCode::fieldsOf($status, $readableMediaTypes) as $field) {
            $headers = match ($field) {
                // one line per challenge:
                // several on one line "might not be interoperable" (RFC 9110, 11.6.1)
                FieldName::WWW_AUTHENTICATE => self::withChallenges($headers, $error),
                // one line: `Allow = #method` is a comma-separated list (RFC 9110, 10.2.1)
                FieldName::ALLOW => $headers->with(FieldName::ALLOW, implode(', ', $allowedMethods)),
                FieldName::ACCEPT => $headers->with(FieldName::ACCEPT, implode(', ', array_map(
                    static function (MediaType $mediaType): string {
                        return $mediaType->toHeaderValue();
                    },
                    $readableMediaTypes,
                ))),
            };
        }

        return new Response($status, $headers, $this->encoder->encode($document));
    }

    private static function withChallenges(Headers $headers, JsonApiException $error): Headers
    {
        if (!$error instanceof UnauthorizedException) {
            return $headers;
        }

        foreach ($error->challenges() as $challenge) {
            $headers = $headers->withAdded(FieldName::WWW_AUTHENTICATE, $challenge->toHeaderValue());
        }

        return $headers;
    }

    /**
     * `Allow` lists "the set of methods advertised as supported by the target resource"
     * (RFC 9110, 10.2.1), so each method is a token and stands once
     *
     * @param list<string> $methods
     *
     * @throws InvalidArgumentException
     */
    private static function checkMethods(array $methods): void
    {
        $seen = [];

        foreach ($methods as $method) {
            if (!FieldValueGrammar::isToken($method)) {
                throw new InvalidArgumentException(sprintf(
                    'the Allow field lists methods, and "%s" is no token, "method = token"'
                    . ' (RFC 9110 9)',
                    Printable::of($method),
                ));
            }

            if (in_array($method, $seen, true)) {
                throw new InvalidArgumentException(sprintf(
                    'the Allow field lists the methods of the target resource, each once, and "%s" stands'
                    . ' twice (RFC 9110 10.2.1)',
                    $method,
                ));
            }

            $seen[] = $method;
        }
    }
}
