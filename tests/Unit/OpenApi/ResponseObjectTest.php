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

namespace Polunich\WpJsonApi\Tests\Unit\OpenApi;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Http\MediaType;
use Polunich\WpJsonApi\OpenApi\ResponseObject;
use ReflectionClass;
use stdClass;

/**
 * @internal
 */
#[CoversClass(ResponseObject::class)]
final class ResponseObjectTest extends TestCase
{
    public function testTheClassIsFinalAndInternal(): void
    {
        $class = new ReflectionClass(ResponseObject::class);

        self::assertTrue($class->isFinal());
        self::assertStringContainsString('@internal', (string) $class->getDocComment());
    }

    public function testEachResponseNamesTheFieldsItCarries(): void
    {
        $document = ResponseObject::document('the pet', 'pets.document', ['ETag']);
        $empty = ResponseObject::withoutContent('the pet is deleted', ['ETag']);
        $error = ResponseObject::error(403, 'the request is denied', [MediaType::jsonApi()]);

        self::assertSame(['Content-Language', 'Vary', 'ETag'], self::headerNames($document));
        self::assertSame(['Vary', 'ETag'], self::headerNames($empty));
        self::assertSame(['Vary'], self::headerNames($error));
        self::assertEquals(
            (object) ['$ref' => '#/components/headers/ETag'],
            self::headersOf($empty)['ETag'] ?? null,
        );
    }

    public function testOnlyAResponseWithContentCarriesASchema(): void
    {
        self::assertSame(
            ['description', 'headers'],
            array_keys(get_object_vars(ResponseObject::withoutContent('the pet is deleted'))),
        );
        self::assertEquals(
            [MediaType::JSON_API => (object) ['schema' => (object) ['$ref' => '#/components/schemas/errors']]],
            get_object_vars(ResponseObject::error(403, 'the request is denied', []))['content'] ?? null,
        );
        self::assertEquals(
            ['text/csv' => (object) ['schema' => (object) ['type' => 'string']]],
            get_object_vars(ResponseObject::document(
                'the pets as a table',
                (object) ['type' => 'string'],
                [],
                'text/csv',
            ))['content'] ?? null,
        );
    }

    /**
     * the fields of each status are `Http\StatusCode::fieldsOf()`'s, which `StatusCodeTest` covers;
     * this checks only that the media types the target reads reach it
     */
    public function testA415NamesAcceptOnlyWhereItsTargetReadsContent(): void
    {
        self::assertSame(
            ['Vary', 'Accept'],
            self::headerNames(ResponseObject::error(415, 'the pet store refuses', [MediaType::jsonApi()])),
        );
        self::assertSame(['Vary'], self::headerNames(ResponseObject::error(415, 'the pet store refuses', [])));
    }

    public function testAHeaderNamedTwiceIsReferencedOnce(): void
    {
        self::assertSame(
            ['Content-Language', 'Vary', 'ETag', 'Content-Length'],
            array_keys(ResponseObject::headers(['Content-Language', 'Vary', 'ETag', 'Vary', 'Content-Length'])),
        );
    }

    /**
     * @return list<string>
     */
    private static function headerNames(stdClass $response): array
    {
        return array_map('strval', array_keys(self::headersOf($response)));
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function headersOf(stdClass $response): array
    {
        $headers = get_object_vars($response)['headers'] ?? null;

        self::assertIsArray($headers);

        return $headers;
    }
}
