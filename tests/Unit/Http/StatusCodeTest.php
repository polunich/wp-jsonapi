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

namespace Polunich\WpJsonApi\Tests\Unit\Http;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Http\MediaType;
use Polunich\WpJsonApi\Http\StatusCode;
use ReflectionClass;

/**
 * @internal
 */
#[CoversClass(StatusCode::class)]
final class StatusCodeTest extends TestCase
{
    public function testTheClassIsReadonlyAndInternal(): void
    {
        $class = new ReflectionClass(StatusCode::class);

        self::assertTrue($class->isReadOnly());
        self::assertMatchesRegularExpression('/@internal\b/', (string) $class->getDocComment());
    }

    #[DataProvider('statuses')]
    public function testTellsTheClassOfAStatusByItsFirstDigit(
        int $status,
        int $class,
        bool $clientError,
        bool $serverError,
    ): void {
        self::assertSame($class, StatusCode::classOf($status));
        self::assertSame($clientError, StatusCode::isClientError($status));
        self::assertSame($serverError, StatusCode::isServerError($status));
        self::assertSame($clientError || $serverError, StatusCode::isError($status));
    }

    /**
     * @return iterable<string, array{int, int, bool, bool}>
     */
    public static function statuses(): iterable
    {
        yield 'the first informational' => [100, 1, false, false];
        yield 'the last redirection' => [399, 3, false, false];
        yield 'the first client error' => [400, 4, true, false];
        yield 'the last client error' => [499, 4, true, false];
        yield 'the first server error' => [500, 5, false, true];
        yield 'the last server error' => [599, 5, false, true];
    }

    /**
     * "Values outside the range 100..599 are invalid" (RFC 9110 15), so none is an error;
     * a caller tells by its class on which side of the error classes it lies
     */
    #[DataProvider('invalidStatuses')]
    public function testAValueOutsideTheValidRangeIsNoErrorAndLiesOnOneSideOfTheErrorClasses(
        int $status,
        bool $below,
    ): void {
        self::assertFalse(StatusCode::isError($status));
        self::assertFalse(StatusCode::isClientError($status));
        self::assertFalse(StatusCode::isServerError($status));
        self::assertSame($below, StatusCode::classOf($status) < StatusCode::CLIENT_ERROR_CLASS);
        self::assertSame(!$below, StatusCode::classOf($status) > StatusCode::SERVER_ERROR_CLASS);
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function invalidStatuses(): iterable
    {
        yield 'a negative value' => [-450, true];
        yield 'below 100' => [99, true];
        yield 'above 599' => [600, false];
        yield 'far above 599' => [999, false];
    }

    /**
     * @param list<MediaType> $readable
     * @param list<string>    $fields
     */
    #[DataProvider('errorStatuses')]
    public function testTiesTheFieldsRfc9110NamesToAnErrorStatus(int $status, array $readable, array $fields): void
    {
        self::assertSame($fields, StatusCode::fieldsOf($status, $readable));
    }

    /**
     * @return iterable<string, array{int, list<MediaType>, list<string>}>
     */
    public static function errorStatuses(): iterable
    {
        yield 'a 401' => [401, [], ['WWW-Authenticate']];
        yield 'a 405 of a target that reads nothing' => [405, [], ['Allow']];
        yield 'a 405 of a target that reads content' => [405, [MediaType::jsonApi()], ['Allow']];
        yield 'a 415 of a target that reads content' => [415, [MediaType::jsonApi()], ['Accept']];
        yield 'a 415 of a target that reads nothing' => [415, [], []];
        yield 'a 400' => [400, [MediaType::jsonApi()], []];
        yield 'a 403' => [403, [MediaType::jsonApi()], []];
        yield 'a 500' => [500, [MediaType::jsonApi()], []];
    }
}
