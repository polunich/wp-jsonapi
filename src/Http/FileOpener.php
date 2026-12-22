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

namespace Polunich\WpJsonApi\Http;

use RuntimeException;

/**
 * opens the file of a content by its path.
 * any readable stream of PHP may stand for the file, one in memory too
 *
 * @internal
 */
interface FileOpener
{
    /**
     * @return resource a readable stream at the start of the file,
     *                  which the caller closes
     *
     * @throws RuntimeException when the file cannot be opened
     */
    public function open(string $path): mixed;
}
