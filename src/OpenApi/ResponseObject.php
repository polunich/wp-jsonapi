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
use Polunich\WpJsonApi\Http\StatusCode;
use stdClass;

/**
 * the Response Objects of the contract, each naming the header fields its responses carry
 * by reference to `components.headers`.
 * every one names `Vary`, which the server writes on every response, an error and a 204 included
 *
 * @internal
 */
final readonly class ResponseObject
{
    private function __construct() {}

    /**
     * a response that carries a representation, whose language `Content-Language` names
     *
     * @param string|stdClass $schema  the name of a component schema, or the schema itself
     * @param list<string>    $headers the fields it carries besides `Content-Language` and `Vary`
     */
    public static function document(
        string $description,
        string|stdClass $schema,
        array $headers = [],
        string $mediaType = MediaType::JSON_API,
    ): stdClass {
        return self::build(
            $description,
            [FieldName::CONTENT_LANGUAGE, FieldName::VARY, ...$headers],
            $schema,
            $mediaType,
        );
    }

    /**
     * no `Content-Language`: without content there is no representation to name the language of
     *
     * @param list<string> $headers the fields it carries besides `Vary`
     */
    public static function withoutContent(string $description, array $headers = []): stdClass
    {
        return self::build($description, [FieldName::VARY, ...$headers], null, MediaType::JSON_API);
    }

    /**
     * no `Content-Language`: the server writes none on an error
     *
     * @param list<MediaType> $readableMediaTypes the media types of the content the target reads
     */
    public static function error(int $status, string $description, array $readableMediaTypes): stdClass
    {
        return self::build(
            $description,
            [FieldName::VARY, ...StatusCode::fieldsOf($status, $readableMediaTypes)],
            DocumentSchemaBuilder::errorDocumentName(),
            MediaType::JSON_API,
        );
    }

    /**
     * the `headers` member of a Response Object;
     * a name given twice is written once, at its first place
     *
     * @param list<string> $names
     *
     * @return array<string, stdClass>
     */
    public static function headers(array $names): array
    {
        $references = [];

        foreach ($names as $name) {
            $references[$name] = (object) ['$ref' => HeaderBuilder::REFERENCE . $name];
        }

        return $references;
    }

    /**
     * @param list<string> $headers
     */
    private static function build(
        string $description,
        array $headers,
        string|stdClass|null $schema,
        string $mediaType,
    ): stdClass {
        $response = ['description' => $description, 'headers' => self::headers($headers)];

        if ($schema !== null) {
            $response['content'] = [$mediaType => (object) [
                'schema' => is_string($schema) ? DocumentSchemaBuilder::reference($schema) : $schema,
            ]];
        }

        return (object) $response;
    }
}
