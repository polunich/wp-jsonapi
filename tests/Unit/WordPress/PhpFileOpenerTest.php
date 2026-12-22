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

use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Http\Content;
use Polunich\WpJsonApi\Tests\Fixtures\TemporaryDirectory;
use Polunich\WpJsonApi\WordPress\PhpFileOpener;
use ReflectionClass;
use RuntimeException;

/**
 * @internal
 */
#[CoversClass(PhpFileOpener::class)]
final class PhpFileOpenerTest extends TestCase
{
    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = TemporaryDirectory::create();
    }

    #[Override]
    protected function tearDown(): void
    {
        TemporaryDirectory::remove($this->directory);
    }

    public function testTheClassIsFinalReadonlyAndInternal(): void
    {
        $class = new ReflectionClass(PhpFileOpener::class);

        self::assertTrue($class->isFinal());
        self::assertTrue($class->isReadOnly());
        self::assertMatchesRegularExpression('/@internal\b/', (string) $class->getDocComment());
    }

    public function testAContentOfAnOpenedFileStatesItsSizeAndReadsItWhole(): void
    {
        $path = $this->directory . '/rex.csv';
        file_put_contents($path, "id,name\n1,Rex\n");
        $content = Content::file($path);

        $content->open(new PhpFileOpener());

        self::assertSame(14, $content->size());
        self::assertSame(["id,name\n1,Rex\n"], iterator_to_array($content->pieces(), false));
    }

    public function testAMissingFileFailsWithTheReasonPhpGives(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('the content file "' . $this->directory . '/missing.pdf" cannot be opened for'
            . ' reading: ');

        (new PhpFileOpener())->open($this->directory . '/missing.pdf');
    }

    public function testADirectoryIsNoFileToOpen(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('the content file "' . $this->directory . '" cannot be opened for reading');

        (new PhpFileOpener())->open($this->directory);
    }
}
