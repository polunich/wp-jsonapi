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

namespace Polunich\WpJsonApi\Tests\Unit\Codec;

use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Codec\Codec;
use Polunich\WpJsonApi\Codec\FilteredCall;
use Polunich\WpJsonApi\Codec\Lifecycle;
use Polunich\WpJsonApi\Codec\Pointer;
use Polunich\WpJsonApi\Codec\Schema\Schema;
use Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\WpJsonApi\Codec\VisibilityFilter;
use Polunich\WpJsonApi\Tests\Fixtures\Codec\FilterDeprecations;
use Polunich\WpJsonApi\Tests\Fixtures\Codec\Phases;
use Polunich\WpJsonApi\Tests\Fixtures\Codec\TextCodec;
use Polunich\WpJsonApi\Tests\Fixtures\Codec\UnfilteredDecodeCodec;
use Polunich\WpJsonApi\Tests\Fixtures\Codec\UnfilteredSchemaCodec;

/**
 * each test runs in a process of its own:
 * a codec class written without the filter
 * stays declared for the rest of the process,
 * and every later call of `reportClassesWithoutFilter()` would report it.
 * a test that expects no notice asserts nothing more:
 * the run fails on a deprecation no test expects
 *
 * @internal
 */
#[CoversClass(FilteredCall::class)]
#[RunTestsInSeparateProcesses]
final class FilteredCallTest extends TestCase
{
    public function testACodecThatDeclaresTheFilterTakesIt(): void
    {
        $codec = new class implements Codec {
            #[Override]
            public function decode(
                mixed $input,
                Pointer $pointer,
                ?VisibilityFilter $visibilityFilter = null,
            ): ?VisibilityFilter {
                return $visibilityFilter;
            }

            #[Override]
            public function encode(mixed $value): mixed
            {
                return $value;
            }

            #[Override]
            public function schema(?VisibilityFilter $visibilityFilter = null): Schema
            {
                return new Schema(description: $visibilityFilter?->admits([Lifecycle::Read]) ? 'Read' : null);
            }
        };

        $filter = Phases::ofUpdate();

        self::assertSame($filter, FilteredCall::decode($codec, 'x', Pointer::root(), $filter));
        self::assertSame('Read', FilteredCall::schema($codec, Phases::ofRead())->description);
    }

    /**
     * a parameter without a type, or of `mixed`, takes the filter as well
     */
    public function testAnUntypedParameterAtThePlaceOfTheFilterTakesIt(): void
    {
        $codec = new class implements Codec {
            #[Override]
            public function decode(mixed $input, Pointer $pointer, mixed $visibilityFilter = null): mixed
            {
                return $visibilityFilter;
            }

            #[Override]
            public function encode(mixed $value): mixed
            {
                return $value;
            }

            /**
             * @param mixed $visibilityFilter
             */
            #[Override]
            public function schema($visibilityFilter = null): Schema
            {
                return new Schema(description: get_debug_type($visibilityFilter));
            }
        };

        self::assertInstanceOf(
            VisibilityFilter::class,
            FilteredCall::decode($codec, 'x', Pointer::root(), Phases::ofRead()),
        );
        self::assertSame(VisibilityFilter::class, FilteredCall::schema($codec, Phases::ofRead())->description);
    }

    public function testAParameterOfObjectOrOfAUnionWithTheFilterTakesIt(): void
    {
        $codec = new class implements Codec {
            #[Override]
            public function decode(mixed $input, Pointer $pointer, ?object $visibilityFilter = null): ?object
            {
                return $visibilityFilter;
            }

            #[Override]
            public function encode(mixed $value): mixed
            {
                return $value;
            }

            #[Override]
            public function schema(VisibilityFilter|string|null $visibilityFilter = null): Schema
            {
                return new Schema(description: get_debug_type($visibilityFilter));
            }
        };

        self::assertInstanceOf(
            VisibilityFilter::class,
            FilteredCall::decode($codec, 'x', Pointer::root(), Phases::ofRead()),
        );
        self::assertSame(VisibilityFilter::class, FilteredCall::schema($codec, Phases::ofRead())->description);
    }

    /**
     * the verdict on one method is not taken for the other
     */
    public function testEachMethodTakesTheFilterByItsOwnSignature(): void
    {
        $codec = new class implements Codec {
            #[Override]
            public function decode(
                mixed $input,
                Pointer $pointer,
                ?VisibilityFilter $visibilityFilter = null,
            ): ?VisibilityFilter {
                return $visibilityFilter;
            }

            #[Override]
            public function encode(mixed $value): mixed
            {
                return $value;
            }

            #[Override]
            public function schema(): Schema
            {
                return new Schema(maxLength: func_num_args());
            }
        };

        $filter = Phases::ofCreate();

        self::assertSame($filter, FilteredCall::decode($codec, 'x', Pointer::root(), $filter));
        self::assertSame(0, FilteredCall::schema($codec, $filter)->maxLength);
    }

    public function testACodecWrittenWithoutTheFilterIsCalledWithoutIt(): void
    {
        $codec = new class implements Codec {
            #[Override]
            public function decode(mixed $input, Pointer $pointer): int
            {
                return func_num_args();
            }

            #[Override]
            public function encode(mixed $value): mixed
            {
                return $value;
            }

            #[Override]
            public function schema(): Schema
            {
                return new Schema(maxLength: func_num_args());
            }
        };

        self::assertSame(2, FilteredCall::decode($codec, 'x', Pointer::root(), Phases::ofCreate()));
        self::assertSame(0, FilteredCall::schema($codec, Phases::ofCreate())->maxLength);
    }

    /**
     * a codec written without the filter may declare a parameter of its own
     * at the place of the filter, which would refuse it with a `TypeError`
     */
    public function testACodecWithAParameterOfItsOwnAtThePlaceOfTheFilterIsCalledWithoutIt(): void
    {
        $codec = new class implements Codec {
            #[Override]
            public function decode(mixed $input, Pointer $pointer, bool $strict = false): bool
            {
                return $strict;
            }

            #[Override]
            public function encode(mixed $value): mixed
            {
                return $value;
            }

            #[Override]
            public function schema(int ...$depths): Schema
            {
                return new Schema(maxItems: count($depths));
            }
        };

        self::assertFalse(FilteredCall::decode($codec, 'x', Pointer::root(), Phases::ofCreate()));
        self::assertSame(0, FilteredCall::schema($codec, Phases::ofCreate())->maxItems);
    }

    public function testACallOfABuiltInCodecWithAFilterIsNotReported(): void
    {
        FilteredCall::reportCallWithoutFilter(Phases::ofQuery(), StringCodec::class, 'decode');
        FilteredCall::reportCallWithoutFilter(Phases::ofQuery(), StringCodec::class, 'schema');

        $this->addToAssertionCount(1);
    }

    #[IgnoreDeprecations]
    public function testACallOfABuiltInCodecWithoutAFilterRaisesANotice(): void
    {
        $this->expectUserDeprecationMessage(FilterDeprecations::ofCall(StringCodec::class, 'decode'));
        $this->expectUserDeprecationMessage(FilterDeprecations::ofCall(StringCodec::class, 'schema'));

        FilteredCall::reportCallWithoutFilter(null, StringCodec::class, 'decode');
        FilteredCall::reportCallWithoutFilter(null, StringCodec::class, 'schema');
    }

    /**
     * a built-in codec called without a filter takes these defaults,
     * so it refuses only a part visible in `Read` alone
     * and describes every part
     */
    public function testWithoutAFilterADecodeIsForEveryRequestPhaseAndASchemaForEveryPhase(): void
    {
        self::assertSame(
            [Lifecycle::Create, Lifecycle::Update, Lifecycle::Delete, Lifecycle::Query],
            Phases::admittedBy(FilteredCall::defaultDecodeFilter()),
        );
        self::assertSame(
            [Lifecycle::Create, Lifecycle::Read, Lifecycle::Update, Lifecycle::Delete, Lifecycle::Query],
            Phases::admittedBy(FilteredCall::defaultSchemaFilter()),
        );
    }

    /**
     * a class is seen once PHP has loaded it,
     * as the declaration of an API loads the codecs it makes
     */
    #[IgnoreDeprecations]
    public function testACodecClassWithoutTheFilterInDecodeIsReported(): void
    {
        class_exists(UnfilteredDecodeCodec::class);
        $this->expectUserDeprecationMessage(FilterDeprecations::ofClass(UnfilteredDecodeCodec::class));

        FilteredCall::reportClassesWithoutFilter();
    }

    #[IgnoreDeprecations]
    public function testACodecClassWithoutTheFilterInSchemaIsReported(): void
    {
        class_exists(UnfilteredSchemaCodec::class);
        $this->expectUserDeprecationMessage(FilterDeprecations::ofClass(UnfilteredSchemaCodec::class));

        FilteredCall::reportClassesWithoutFilter();
    }

    /**
     * the process of this test loads no codec class written without the filter
     */
    public function testACodecClassThatDeclaresTheFilterIsNotReported(): void
    {
        new StringCodec();

        FilteredCall::reportClassesWithoutFilter();

        $this->addToAssertionCount(1);
    }

    /**
     * `Codec` declares the methods an abstract class leaves to its subclasses,
     * and each subclass is judged by its own
     */
    public function testAnAbstractCodecClassThatLeavesAMethodToItsSubclassesIsNotReported(): void
    {
        class_exists(TextCodec::class);

        FilteredCall::reportClassesWithoutFilter();

        $this->addToAssertionCount(1);
    }
}
