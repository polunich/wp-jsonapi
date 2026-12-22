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

namespace Polunich\WpJsonApi\Tests\Unit\WordPress;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Http\Headers;
use Polunich\WpJsonApi\WordPress\CustomizerRequest;
use ReflectionClass;

/**
 * @internal
 */
#[CoversClass(CustomizerRequest::class)]
final class CustomizerRequestTest extends TestCase
{
    /**
     * `{"blogname":"It's (a) preview!","blogdescription":"100% new"}`,
     * as jQuery encodes it
     */
    private const CHANGES = "customized=%7B%22blogname%22%3A%22It's+(a)+preview!%22%2C"
        . '%22blogdescription%22%3A%22100%25+new%22%7D';

    private const CHANGESET = ['customize_changeset_uuid' => '5f0b8a52-3c1e-4d53-9a53-0f2f5c1c8f10'];

    private const FORM = 'application/x-www-form-urlencoded; charset=UTF-8';

    private const JSON_API = 'application/vnd.api+json';

    public function testTheClassIsFinalReadonlyAndInternal(): void
    {
        $class = new ReflectionClass(CustomizerRequest::class);

        self::assertTrue($class->isFinal());
        self::assertTrue($class->isReadOnly());
        self::assertStringContainsString('@internal', (string) $class->getDocComment());
    }

    /**
     * @param array<string, string> $framing the field that gives the body
     *                                       its length
     */
    #[DataProvider('requestsWithoutData')]
    public function testARequestWithoutDataHasNoContent(string $method, array $framing): void
    {
        $request = CustomizerRequest::restored(
            $method,
            new Headers(['Accept' => '*/*', 'Content-Type' => self::FORM, ...$framing]),
            self::CHANGESET,
            self::CHANGES,
        );

        self::assertSame('', $request->body);
        self::assertSame(self::CHANGESET, $request->query);
        self::assertSame(['accept' => ['*/*']], $request->headers->all());
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function requestsWithoutData(): iterable
    {
        $length = ['Content-Length' => (string) strlen(self::CHANGES)];
        $chunked = ['Transfer-Encoding' => 'chunked'];

        yield 'GET' => ['GET', $length];
        yield 'HEAD' => ['HEAD', $length];
        yield 'DELETE' => ['DELETE', $length];
        yield 'GET in chunks' => ['GET', $chunked];
        yield 'DELETE in chunks' => ['DELETE', $chunked];
    }

    /**
     * the URL jQuery writes for a GET holds both, and PHP decodes them together
     */
    #[DataProvider('readingMethods')]
    public function testTheDataOfAReadingFollowsItsQuery(string $method): void
    {
        $body = 'page%5Bnumber%5D=2&tags%5B%5D=c&filter%5Bname%5D=a+%26+b&' . self::CHANGES;
        $request = CustomizerRequest::restored(
            $method,
            self::headers(self::FORM, $body),
            ['page' => ['size' => '1'], 'tags' => ['a', 'b'], 7 => 'x', ...self::CHANGESET],
            $body,
        );

        self::assertSame([
            'page' => ['size' => '1', 'number' => '2'],
            'tags' => ['a', 'b', 'c'],
            7 => 'x',
            ...self::CHANGESET,
            'filter' => ['name' => 'a & b'],
        ], $request->query);
        self::assertSame('', $request->body);
        self::assertSame(['accept' => ['*/*']], $request->headers->all());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function readingMethods(): iterable
    {
        yield 'GET' => ['GET'];
        yield 'HEAD' => ['HEAD'];
    }

    #[DataProvider('contents')]
    public function testAWriteKeepsTheContentBeforeTheChanges(string $mediaType, string $content): void
    {
        $body = $content . '&' . self::CHANGES;
        $request = CustomizerRequest::restored(
            'PATCH',
            self::headers($mediaType, $body),
            self::CHANGESET,
            $body,
        );

        self::assertSame($content, $request->body);
        self::assertSame(self::CHANGESET, $request->query);
        self::assertSame(
            ['accept' => ['*/*'], 'content-type' => [$mediaType]],
            $request->headers->all(),
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function contents(): iterable
    {
        yield 'a document' => [self::JSON_API, '{"data": {"type": "pets", "id": "1"}}'];
        yield 'a document that names the field itself' => [
            self::JSON_API,
            '{"data": {"attributes": {"name": "a&customized=%7B%7D"}}}',
        ];
        yield 'a form' => [self::FORM, 'name=Rex&tags%5B%5D=good'];
    }

    /**
     * @param array<array-key, mixed> $query
     */
    #[DataProvider('otherRequests')]
    public function testAnyOtherRequestIsReturnedAsItWasSent(string $method, array $query, string $body): void
    {
        $headers = self::headers(self::FORM, $body);
        $request = CustomizerRequest::restored($method, $headers, $query, $body);

        self::assertSame($headers, $request->headers);
        self::assertSame($query, $request->query);
        self::assertSame($body, $request->body);
    }

    /**
     * @return iterable<string, array{string, array<array-key, mixed>, string}>
     */
    public static function otherRequests(): iterable
    {
        yield 'no preview' => ['GET', ['page' => ['size' => '1']], self::CHANGES];
        yield 'a preview without unsaved changes' => ['GET', self::CHANGESET, ''];
        yield 'content without the changes' => ['POST', self::CHANGESET, 'name=Rex'];
        yield 'a document that ends with the field in a string' => [
            'POST',
            self::CHANGESET,
            '{"data": {"attributes": {"name": "a&customized=%7B%7D"}}}',
        ];
        yield 'a field whose name ends with the one of the changes' => [
            'POST',
            self::CHANGESET,
            'un' . self::CHANGES,
        ];
        yield 'a field of the name that holds no object' => ['POST', self::CHANGESET, 'customized=yes'];
        yield 'a field after the changes' => ['POST', self::CHANGESET, self::CHANGES . '&name=Rex'];
        yield 'a line feed after the changes' => ['POST', self::CHANGESET, self::CHANGES . "\n"];
    }

    private static function headers(string $mediaType, string $body): Headers
    {
        return new Headers([
            'Accept' => '*/*',
            'Content-Type' => $mediaType,
            'Content-Length' => (string) strlen($body),
        ]);
    }
}
