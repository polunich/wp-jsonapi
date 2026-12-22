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

use Override;
use Polunich\WpJsonApi\Http\FileOpener;
use Polunich\WpJsonApi\Text\Printable;
use RuntimeException;

/**
 * opens a file with `fopen()`,
 * so a path may name a stream wrapper of PHP as well
 *
 * @internal
 */
final readonly class PhpFileOpener implements FileOpener
{
    /**
     * the message carries the warning of PHP, which alone states the reason.
     * a directory is refused first:
     * `fopen()` may open one, and only the read after it fails
     *
     * @return resource
     */
    #[Override]
    public function open(string $path): mixed
    {
        $warning = null;
        set_error_handler(static function (int $severity, string $message) use (&$warning): bool {
            $warning = $message;

            return true;
        });

        try {
            $handle = is_dir($path) ? false : fopen($path, 'rb');
        } finally {
            restore_error_handler();
        }

        if ($handle === false) {
            throw new RuntimeException(sprintf(
                'the content file "%s" cannot be opened for reading%s',
                Printable::of($path),
                $warning === null ? '' : ': ' . $warning,
            ));
        }

        return $handle;
    }
}
