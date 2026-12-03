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
use Polunich\WpJsonApi\Error\ConflictException;
use Polunich\WpJsonApi\Error\ErrorDescription;
use Polunich\WpJsonApi\Error\ExceptionMapper;
use Throwable;

/**
 * @implements ExceptionMapper<PetOwnedAlreadyException>
 *
 * @internal
 */
final readonly class PetOwnedAlreadyMapper implements ExceptionMapper
{
    public const CODE = 'pet_owned_already';

    #[Override]
    public function exceptionClass(): string
    {
        return PetOwnedAlreadyException::class;
    }

    #[Override]
    public function map(Throwable $exception): ConflictException
    {
        return new ConflictException(
            [new ErrorDescription(self::CODE, detail: 'the customer who adopts the pet owns it already')],
            $exception,
        );
    }
}
