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

namespace Polunich\WpJsonApi\Codec;

use Polunich\WpJsonApi\Codec\Schema\Schema;
use Polunich\WpJsonApi\Text\Deprecation;
use Polunich\WpJsonApi\Text\Printable;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionUnionType;

/**
 * the calls of a codec, with the visibility filter
 * where the method of the codec takes it.
 * `Codec` declares the filter in a comment of its signatures,
 * so the library passes it to a `Codec` in this class alone,
 * where the configuration of PHPStan ignores the argument it counts too many.
 * a method whose parameter at the place of the filter
 * has a type the filter does not satisfy is called without it
 *
 * @internal
 */
final readonly class FilteredCall
{
    private function __construct() {}

    /**
     * @template T
     *
     * @param Codec<T> $codec
     *
     * @return T
     *
     * @throws DecodeException with one violation per invalid member
     */
    public static function decode(
        Codec $codec,
        mixed $input,
        Pointer $pointer,
        VisibilityFilter $visibilityFilter,
    ): mixed {
        return self::takesFilter($codec, 'decode')
            ? $codec->decode($input, $pointer, $visibilityFilter)
            : $codec->decode($input, $pointer);
    }

    /**
     * @param Codec<mixed> $codec
     */
    public static function schema(Codec $codec, VisibilityFilter $visibilityFilter): Schema
    {
        return self::takesFilter($codec, 'schema') ? $codec->schema($visibilityFilter) : $codec->schema();
    }

    /**
     * raises a deprecation notice where a built-in codec is called
     * without a filter, which 2.0 requires
     *
     * @param class-string<Codec<mixed>> $codec
     * @param 'decode'|'schema'          $method
     */
    public static function reportCallWithoutFilter(?VisibilityFilter $given, string $codec, string $method): void
    {
        if ($given !== null) {
            return;
        }

        Deprecation::trigger('1.4.0', sprintf(
            'calling %s::%s() without a visibility filter is deprecated, and 2.0 requires one;'
            . ' pass the %s of the phases the value is for',
            $codec,
            $method,
            VisibilityFilter::class,
        ));
    }

    /**
     * the filter of a call of `decode()` without one:
     * every phase of a request,
     * so a part is refused only where it is visible in `Read` alone
     */
    public static function defaultDecodeFilter(): VisibilityFilter
    {
        return VisibilityFilter::anyOf(...Lifecycle::requestPhases());
    }

    /**
     * the filter of a call of `schema()` without one:
     * every phase, so the schema holds every part
     * and marks one that travels one way `readOnly` or `writeOnly`
     */
    public static function defaultSchemaFilter(): VisibilityFilter
    {
        return VisibilityFilter::anyOf(...Lifecycle::cases());
    }

    /**
     * raises a deprecation notice for each loaded class of a codec
     * that implements `decode()` or `schema()` without the filter,
     * which the signatures of 2.0 require.
     * a class PHP has not loaded is not seen,
     * so the call belongs after the codecs are made
     */
    public static function reportClassesWithoutFilter(): void
    {
        foreach (get_declared_classes() as $class) {
            if (!is_subclass_of($class, Codec::class)) {
                continue;
            }

            $decode = new ReflectionMethod($class, 'decode');
            $schema = new ReflectionMethod($class, 'schema');

            if (
                ($decode->getDeclaringClass()->isInterface() || self::declaresFilter($decode))
                && ($schema->getDeclaringClass()->isInterface() || self::declaresFilter($schema))
            ) {
                continue;
            }

            Deprecation::trigger('1.4.0', sprintf(
                '%s implements %s without the visibility filter, which 2.0 requires in decode() and schema();'
                . ' declare ?%s $visibilityFilter = null as the last parameter of both',
                Printable::of($class),
                Codec::class,
                VisibilityFilter::class,
            ));
        }
    }

    /**
     * whether the method of the codec takes the filter,
     * decided once for each class
     *
     * @param Codec<mixed>      $codec
     * @param 'decode'|'schema' $method
     */
    private static function takesFilter(Codec $codec, string $method): bool
    {
        /** @var array<string, bool> $verdicts */
        static $verdicts = [];

        $key = $codec::class . '::' . $method;

        return $verdicts[$key] ??= self::declaresFilter(new ReflectionMethod($codec, $method));
    }

    /**
     * whether the method declares a parameter at the place of the filter,
     * the third of `decode()` and the first of `schema()`,
     * of a type the filter satisfies
     */
    private static function declaresFilter(ReflectionMethod $method): bool
    {
        $parameter = $method->getParameters()[$method->getName() === 'decode' ? 2 : 0] ?? null;

        if ($parameter === null) {
            return false;
        }

        $type = $parameter->getType();

        if ($type === null) {
            return true;
        }

        foreach ($type instanceof ReflectionUnionType ? $type->getTypes() : [$type] as $member) {
            if (
                $member instanceof ReflectionNamedType
                && in_array($member->getName(), ['mixed', 'object', VisibilityFilter::class], true)
            ) {
                return true;
            }
        }

        return false;
    }
}
