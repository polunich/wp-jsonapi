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

use Polunich\WpJsonApi\Http\FieldName;
use Polunich\WpJsonApi\Http\Headers;
use Polunich\WpJsonApi\Http\Method;
use Polunich\WpJsonApi\Metadata\WordPressQueryParameters;

/**
 * the header fields, the query and the body of a request
 * as its caller gave them to jQuery in a preview of the customizer.
 *
 * while a setting holds an unsaved change, `customize-preview.js`
 * rewrites every ajax request jQuery sends to the site:
 *
 * - it appends the changes to the body as the field `customized`,
 *   whatever the media type: a JSON:API document is no JSON any more,
 *   and a request without content has some.
 * - it sends every request as a POST, with any other method in `_method`.
 *   jQuery writes the data of a GET or a HEAD into the URL
 *   and that of a POST into the body,
 *   so the parameters of a rewritten GET or HEAD stand in the body.
 *
 * the changes are dropped: WordPress reads them from `$_POST` alone,
 * which PHP fills from a form before the library sees the request
 *
 * @internal
 */
final readonly class CustomizerRequest
{
    /**
     * the field at the end of the body, a JSON object `jQuery.param()` encoded.
     * no JSON text ends this way:
     * a quote and a closing bracket are encoded in it
     */
    private const CHANGES = '/(?:^|&)customized=%7B[A-Za-z0-9\-_.!~*\'()%+]*+$/D';

    /**
     * the fields that describe the body the script sent
     */
    private const CONTENT_FIELDS = [
        FieldName::CONTENT_TYPE,
        FieldName::CONTENT_LENGTH,
        FieldName::TRANSFER_ENCODING,
    ];

    /**
     * @param array<array-key, mixed> $query
     */
    private function __construct(
        public Headers $headers,
        public array $query,
        public string $body,
    ) {}

    /**
     * a request the script did not rewrite is returned as it was sent
     *
     * @param string                  $method the one the route was matched with
     * @param array<array-key, mixed> $query
     */
    public static function restored(string $method, Headers $headers, array $query, string $body): self
    {
        $data = array_key_exists(WordPressQueryParameters::CHANGESET, $query)
            ? preg_replace(self::CHANGES, '', $body) ?? $body
            : $body;

        if ($data === $body) {
            return new self($headers, $query, $body);
        }

        if (Method::retrieves($method)) {
            return new self(self::without($headers, self::CONTENT_FIELDS), self::joined($query, $data), '');
        }

        $stale = $data === '' ? self::CONTENT_FIELDS : [FieldName::CONTENT_LENGTH];

        return new self(self::without($headers, $stale), $query, $data);
    }

    /**
     * the query of the URL jQuery writes for a GET:
     * its own and the data after it.
     * PHP decodes both together,
     * so a list or an object may start in one and go on in the other
     *
     * @param array<array-key, mixed> $query
     *
     * @return array<array-key, mixed>
     */
    private static function joined(array $query, string $data): array
    {
        $joined = [];
        parse_str(http_build_query($query, '', '&') . '&' . $data, $joined);

        return $joined;
    }

    /**
     * @param list<string> $names
     */
    private static function without(Headers $headers, array $names): Headers
    {
        return new Headers(array_diff_key($headers->all(), array_change_key_case(array_flip($names))));
    }
}
