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

use InvalidArgumentException;
use Polunich\WpJsonApi\Text\Printable;

/**
 * the phases each part of a value is visible in:
 * a member of an object or a variant of a union.
 * a part the declaration does not name is visible in every phase
 *
 * @internal
 */
final readonly class PartVisibility
{
    /**
     * @param array<int|string, list<Lifecycle>> $phases
     *        part => the phases it is visible in
     * @param list<int|string>                   $parts
     *        the declared parts
     * @param string                             $kind
     *        the word a message names a part by
     *
     * @throws InvalidArgumentException when a part is not declared,
     *                                  or its phases are empty
     *                                  or name a phase twice
     */
    public function __construct(private array $phases, array $parts, string $kind)
    {
        foreach ($phases as $part => $visibility) {
            $name = Printable::of((string) $part);

            if (!in_array($part, $parts, true)) {
                throw new InvalidArgumentException(sprintf(
                    'the visibility names the %s "%s", which is not declared',
                    $kind,
                    $name,
                ));
            }

            if ($visibility === []) {
                throw new InvalidArgumentException(sprintf(
                    'the visibility of the %s "%s" names no phase, and a part must be visible in at least one',
                    $kind,
                    $name,
                ));
            }

            $seen = [];

            foreach ($visibility as $phase) {
                if (in_array($phase, $seen, true)) {
                    throw new InvalidArgumentException(sprintf(
                        'the visibility of the %s "%s" names the phase %s twice',
                        $kind,
                        $name,
                        $phase->name,
                    ));
                }

                $seen[] = $phase;
            }
        }
    }

    public function admits(int|string $part, VisibilityFilter $visibilityFilter): bool
    {
        return $visibilityFilter->admits($this->of($part));
    }

    /**
     * the `readOnly` annotation of JSON Schema (validation, section 9.4):
     * true for a part visible in `Read` alone, which no request writes.
     * a part visible in a request as well gets none,
     * since it stands in the schema of that request,
     * where `readOnly` would tell a client not to send it
     */
    public function readOnly(int|string $part): ?bool
    {
        return $this->of($part) === [Lifecycle::Read] ? true : null;
    }

    /**
     * the `writeOnly` annotation of JSON Schema (validation, section 9.4):
     * true for a part not visible in `Read`, which no response carries,
     * and none for any other part
     */
    public function writeOnly(int|string $part): ?bool
    {
        return in_array(Lifecycle::Read, $this->of($part), true) ? null : true;
    }

    /**
     * @return list<Lifecycle>
     */
    private function of(int|string $part): array
    {
        return $this->phases[$part] ?? Lifecycle::cases();
    }
}
