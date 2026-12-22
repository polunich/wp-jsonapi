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

use Polunich\WpJsonApi\Query\ParameterHandling;

/**
 * the query parameters WordPress reads from a REST request
 * and those it adds to one by itself:
 * its scripts add `_locale` and the parameters of a preview,
 * and the redirect of alternate cron adds `doing_wp_cron`
 *
 * @internal
 */
final readonly class WordPressQueryParameters
{
    /**
     * the route of a REST request on a site without pretty permalinks.
     * `HANDLINGS` leaves it out, since its handling is fixed
     */
    public const REST_ROUTE = 'rest_route';

    /**
     * the fields WordPress keeps of a JSON response after dispatch
     */
    public const FIELDS = '_fields';

    /**
     * WordPress puts the response, its status and its header fields
     * into a JSON object
     */
    public const ENVELOPE = '_envelope';

    /**
     * the function WordPress wraps a JSON response in
     */
    public const JSONP = '_jsonp';

    /**
     * the method WordPress applies in place of the one of the request
     */
    public const METHOD = '_method';

    /**
     * the changeset a customizer preview shows,
     * which stands in every request of the preview
     */
    public const CHANGESET = 'customize_changeset_uuid';

    /**
     * the nonces WordPress authenticates a request by
     *
     * @var list<string>
     */
    public const CREDENTIALS = ['_wpnonce', 'customize_preview_nonce'];

    /**
     * the default handling of each, by what WordPress does with it:
     *
     * - `Pass`: WordPress is done with it before the library reads the request,
     *   as with the method or a nonce;
     * - `Carry`: WordPress generates the response from it,
     *   as from the locale of the user or the previewed theme,
     *   so a link without it would lead to another response;
     * - `Refuse`: WordPress changes the response of the library by it.
     *   the refusal does not stop `_envelope`, `_jsonp` and `_pretty`,
     *   which WordPress applies to the error response after dispatch
     *
     * @var array<string, ParameterHandling>
     */
    public const HANDLINGS = [
        self::METHOD => ParameterHandling::Pass,
        '_wpnonce' => ParameterHandling::Pass,
        'customize_preview_nonce' => ParameterHandling::Pass,
        'customize_messenger_channel' => ParameterHandling::Pass,
        'doing_wp_cron' => ParameterHandling::Pass,
        '_locale' => ParameterHandling::Carry,
        'wp_theme_preview' => ParameterHandling::Carry,
        self::CHANGESET => ParameterHandling::Carry,
        'customize_autosaved' => ParameterHandling::Carry,
        'customize_theme' => ParameterHandling::Carry,
        self::FIELDS => ParameterHandling::Refuse,
        '_embed' => ParameterHandling::Refuse,
        self::ENVELOPE => ParameterHandling::Refuse,
        self::JSONP => ParameterHandling::Refuse,
        '_pretty' => ParameterHandling::Refuse,
    ];

    private function __construct() {}
}
