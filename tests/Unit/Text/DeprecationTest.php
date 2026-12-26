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

namespace Polunich\WpJsonApi\Tests\Unit\Text;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Text\Deprecation;

/**
 * @internal
 */
#[CoversClass(Deprecation::class)]
final class DeprecationTest extends TestCase
{
    /**
     * an error handler receives the notice,
     * while the reporting it is raised under excludes it,
     * so PHP's own handler neither shows nor logs it.
     * the test sets the reporting to every level itself,
     * whatever reporting the runner set
     */
    public function testTheNoticeIsASilencedUserDeprecationInTheFormOfTheDeprecationContracts(): void
    {
        $raised = [];
        $reporting = error_reporting(E_ALL);
        set_error_handler(static function (int $level, string $message) use (&$raised): bool {
            $raised[] = [$level, $message, error_reporting() & E_USER_DEPRECATED];

            return true;
        });

        try {
            Deprecation::trigger('1.4.0', 'the argument pets is deprecated');
        } finally {
            restore_error_handler();
            error_reporting($reporting);
        }

        self::assertSame(
            [[E_USER_DEPRECATED, 'Since polunich/wp-jsonapi 1.4.0: the argument pets is deprecated', 0]],
            $raised,
        );
    }
}
