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

namespace Polunich\WpJsonApi\Tests\Integration\WordPress;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use Polunich\WpJsonApi\Tests\Fixtures\Plugin\FixturePlugin;
use Polunich\WpJsonApi\Tests\Integration\RestResponse;
use Polunich\WpJsonApi\Tests\Integration\WordPressTestCase;

/**
 * the ajax requests of a customizer preview
 * whose settings hold unsaved changes,
 * as `customize-preview.js` and jQuery send them
 *
 * @internal
 */
#[CoversNothing]
final class CustomizerPreviewTest extends WordPressTestCase
{
    private const CHANGES = 'customized=%7B%22blogname%22%3A%22A+preview%22%7D';

    private const FORM = 'application/x-www-form-urlencoded; charset=UTF-8';

    private const ORDER = '00000000-0000-4000-8000-000000000002';

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        wp_set_current_user(1);
    }

    /**
     * the library reads the requests back from this form,
     * which no documentation of WordPress states
     */
    public function testTheScriptRewritesARequestAsTheLibraryReadsIt(): void
    {
        $script = (string) file_get_contents(ABSPATH . 'wp-includes/js/customize-preview.js');

        foreach (
            [
                'queryParams._method = requestMethod;',
                "options.type = 'POST';",
                'customized: JSON.stringify( dirtyValues )',
                'queryParams.customize_changeset_uuid = api.settings.changeset.uuid;',
            ] as $statement
        ) {
            self::assertStringContainsString($statement, $script);
        }
    }

    public function testAReadingIsServed(): void
    {
        foreach (['/pets', '/pets/1', '/pets/1/orders', '/pets/1/relationships/orders'] as $path) {
            $response = self::rewritten('GET', $path);

            self::assertSame(200, $response->status, $path . "\n" . $response->body);
            self::assertMatchesContract($response, $path, 'GET');
        }
    }

    public function testTheDataOfAReadingIsReadAsItsQuery(): void
    {
        $response = self::rewritten('GET', '/pets', 'page%5Bsize%5D=1&sort=name');
        $next = $response->member('links', 'next');

        self::assertSame(200, $response->status, $response->body);
        self::assertCount(1, $response->members('data'));
        self::assertIsString($next);
        self::assertStringContainsString('sort=name', $next);
        self::assertStringContainsString('customize_changeset_uuid=', $next);

        $refused = self::rewritten('GET', '/pets', 'unknownParameter=1');

        self::assertSame(400, $refused->status, $refused->body);
        self::assertSame('unknownParameter', $refused->member('errors', 0, 'source', 'parameter'));
    }

    public function testAWriteIsReadWithoutTheChanges(): void
    {
        $created = self::rewritten(
            'POST',
            '/pets',
            '{"data": {"type": "pets", "attributes": {"name": "A previewed pet",'
            . ' "listedAt": "2026-09-01T00:00:00Z"},'
            . ' "relationships": {"owner": {"data": {"type": "customers", "id": "3"}}}}}',
            self::JSON_API,
        );

        self::assertSame(201, $created->status, $created->body);
        self::assertSame('A previewed pet', $created->member('data', 'attributes', 'name'));

        $updated = self::rewritten(
            'PATCH',
            '/pets/1',
            '{"data": {"type": "pets", "id": "1", "attributes": {"name": "Previewed"}}}',
            self::JSON_API,
        );

        self::assertSame(200, $updated->status, $updated->body);
        self::assertSame('Previewed', $updated->member('data', 'attributes', 'name'));
    }

    public function testADeletionHasNoContent(): void
    {
        $response = self::rewritten('DELETE', '/shop/orders/' . self::ORDER);

        self::assertSame(204, $response->status, $response->body);
        self::assertNull(FixturePlugin::store()->find('orders', self::ORDER));
    }

    /**
     * @param string $data what jQuery holds as the data of the request
     */
    private static function rewritten(
        string $method,
        string $path,
        string $data = '',
        string $mediaType = self::FORM,
    ): RestResponse {
        $body = $data === '' ? self::CHANGES : $data . '&' . self::CHANGES;
        $fields = [];

        if ($mediaType === self::FORM) {
            parse_str($body, $fields);
        }

        return self::send(
            'POST',
            $path,
            [
                ...($method === 'POST' ? [] : ['_method' => $method]),
                'customize_changeset_uuid' => '5f0b8a52-3c1e-4d53-9a53-0f2f5c1c8f10',
                'customize_autosaved' => 'on',
                'customize_preview_nonce' => 'def456',
            ],
            ['content-type' => $mediaType, 'content-length' => (string) strlen($body)],
            $body,
            $fields,
        );
    }
}
