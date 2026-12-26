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

/**
 * the phases a codec decodes or describes a value for:
 * a part of the value is visible
 * when it is visible in at least one of these phases
 */
final readonly class VisibilityFilter
{
    /**
     * @param non-empty-list<Lifecycle> $phases
     */
    private function __construct(private array $phases) {}

    public static function anyOf(Lifecycle $phase, Lifecycle ...$phases): self
    {
        return new self([$phase, ...array_values($phases)]);
    }

    /**
     * @param list<Lifecycle> $visibility the phases a part is visible in
     */
    public function admits(array $visibility): bool
    {
        foreach ($visibility as $phase) {
            if (in_array($phase, $this->phases, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * the filter of the values a value holds, as the members of an object:
     * one that admits `Update` admits `Create` as well,
     * since a value written into a resource under update is a new value
     */
    public function nested(): self
    {
        return in_array(Lifecycle::Update, $this->phases, true)
            ? self::anyOf(Lifecycle::Create, ...$this->phases)
            : $this;
    }
}
