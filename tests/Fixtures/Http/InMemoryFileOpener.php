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

namespace Polunich\WpJsonApi\Tests\Fixtures\Http;

use LogicException;
use Override;
use Polunich\WpJsonApi\Http\FileOpener;
use RuntimeException;

/**
 * the files are streams in memory, so a test reads one without a file system
 *
 * @internal
 */
final readonly class InMemoryFileOpener implements FileOpener
{
    /**
     * @param array<string, string> $files the bytes of each file by its path
     */
    public function __construct(private array $files = []) {}

    /**
     * @return resource
     */
    #[Override]
    public function open(string $path): mixed
    {
        $bytes = $this->files[$path] ?? throw new RuntimeException(sprintf('no file lies at "%s"', $path));
        $stream = fopen('php://memory', 'w+b');

        if ($stream === false) {
            throw new LogicException('a stream in memory cannot be opened');
        }

        fwrite($stream, $bytes);
        rewind($stream);

        return $stream;
    }
}
