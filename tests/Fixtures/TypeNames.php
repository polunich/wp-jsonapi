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

namespace Polunich\WpJsonApi\Tests\Fixtures;

use LogicException;
use ReflectionClass;
use ReflectionIntersectionType;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;

/**
 * a declared type as PHP 8.5 writes it, with `self` and `parent` resolved to class names;
 * PHP 8.3 and 8.4 write the keywords themselves, so a cast to string differs by version
 *
 * @internal
 */
final readonly class TypeNames
{
    /**
     * @param ReflectionClass<object> $scope the class that declares the type
     *
     * @return string the empty string for no declared type
     *
     * @throws LogicException when `parent` is declared in a class without a parent
     */
    public static function of(?ReflectionType $type, ReflectionClass $scope): string
    {
        if ($type === null) {
            return '';
        }

        if ($type instanceof ReflectionNamedType) {
            $name = self::resolved($type->getName(), $scope);

            return $type->allowsNull() && $name !== 'mixed' && $name !== 'null' ? '?' . $name : $name;
        }

        if ($type instanceof ReflectionIntersectionType) {
            return implode('&', array_map(static function (ReflectionType $member) use ($scope): string {
                return self::of($member, $scope);
            }, $type->getTypes()));
        }

        if ($type instanceof ReflectionUnionType) {
            return implode('|', array_map(static function (ReflectionType $member) use ($scope): string {
                $name = self::of($member, $scope);

                return $member instanceof ReflectionIntersectionType ? '(' . $name . ')' : $name;
            }, $type->getTypes()));
        }

        throw new LogicException(sprintf('a %s is no type PHP declares', $type::class));
    }

    /**
     * @param ReflectionClass<object> $scope
     *
     * @throws LogicException when `parent` is declared in a class without a parent
     */
    private static function resolved(string $name, ReflectionClass $scope): string
    {
        if ($name === 'self') {
            return $scope->getName();
        }

        if ($name !== 'parent') {
            return $name;
        }

        $parent = $scope->getParentClass();

        if ($parent === false) {
            throw new LogicException(sprintf('class %s declares parent and has none', $scope->getName()));
        }

        return $parent->getName();
    }
}
