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

namespace Polunich\WpJsonApi\Tests\Fixtures\Api;

use Override;
use Polunich\WpJsonApi\Error\ErrorDescription;
use Polunich\WpJsonApi\Error\ExceptionMapper;
use Polunich\WpJsonApi\Error\JsonApiException;
use Throwable;

/**
 * @implements ExceptionMapper<PetReservedException>
 *
 * @internal
 */
final readonly class PetReservedMapper implements ExceptionMapper
{
    public const CODE = 'pet_reserved';

    /** Locked (RFC 4918 11.3), which no check of the library gives */
    public const STATUS = 423;

    #[Override]
    public function exceptionClass(): string
    {
        return PetReservedException::class;
    }

    #[Override]
    public function map(Throwable $exception): JsonApiException
    {
        return JsonApiException::ofStatus(
            self::STATUS,
            [new ErrorDescription(self::CODE, detail: 'an adoption under way reserves the pet')],
            $exception,
        );
    }
}
