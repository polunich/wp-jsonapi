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
use Override;
use Polunich\WpJsonApi\Codec\Schema\JsonType;
use Polunich\WpJsonApi\Codec\Schema\Schema;
use Polunich\WpJsonApi\Text\Deprecation;
use Polunich\WpJsonApi\Text\Printable;
use stdClass;

/**
 * decodes into an array of the declared members in declaration order,
 * followed by the undeclared members `$additionalProperties` keeps, in document order.
 *
 * each member is visible in the phases `$visibility` names for it,
 * in every phase by default.
 * `decode()` refuses a member the filter does not admit at its own pointer,
 * as `read_only_member` where it is visible in `Read` alone,
 * and as `member_not_allowed` otherwise,
 * and requires a required member only where the filter admits it;
 * the values of the members are decoded with `VisibilityFilter::nested()`.
 * `encode()` writes the members visible in `Read`,
 * and requires a required one among them.
 * a missing required member is reported at the object itself,
 * since a pointer names only a value that exists.
 *
 * `$readOnly` and `$writeOnly` are deprecated since 1.4.0
 * in favor of `$visibility`, and 2.0 removes them
 *
 * @implements Codec<array<int|string, mixed>>
 */
final readonly class ObjectCodec implements Codec
{
    private PartVisibility $partVisibility;

    /**
     * @param array<int|string, Codec<mixed>>    $properties
     *        member name => codec
     * @param list<string>                       $required
     * @param bool                               $additionalProperties
     *        keep undeclared members raw
     * @param list<string>                       $readOnly
     *        deprecated: members visible in `Read` alone
     * @param list<string>                       $writeOnly
     *        deprecated: members visible in every phase but `Read`
     * @param array<int|string, list<Lifecycle>> $visibility
     *        member name => the phases it is visible in
     *
     * @throws InvalidArgumentException when a required, read-only
     *                                  or write-only name
     *                                  is no declared property,
     *                                  a member is read-only and write-only,
     *                                  a member of `$visibility`
     *                                  is read-only or write-only too,
     *                                  or `$visibility` names
     *                                  no declared property,
     *                                  no phase or a phase twice
     */
    public function __construct(
        private array $properties,
        private array $required = [],
        private bool $additionalProperties = false,
        array $readOnly = [],
        array $writeOnly = [],
        array $visibility = [],
    ) {
        foreach (['required' => $required, 'read-only' => $readOnly, 'write-only' => $writeOnly] as $kind => $names) {
            foreach ($names as $name) {
                if (!array_key_exists($name, $properties)) {
                    throw new InvalidArgumentException('a ' . $kind . ' member must be a declared'
                        . ' property: ' . Printable::of($name));
                }
            }
        }

        foreach ($readOnly as $name) {
            if (in_array($name, $writeOnly, true)) {
                throw new InvalidArgumentException('a member travels in one direction, and '
                    . Printable::of($name) . ' is both read-only and write-only');
            }
        }

        foreach ([...$readOnly, ...$writeOnly] as $name) {
            if (array_key_exists($name, $visibility)) {
                throw new InvalidArgumentException('a member declares its visibility once, and '
                    . Printable::of($name) . ' is in the visibility and read-only or write-only too');
            }
        }

        if ($readOnly !== [] || $writeOnly !== []) {
            Deprecation::trigger('1.4.0', sprintf(
                'the arguments readOnly and writeOnly of %s are deprecated, and 2.0 removes them;'
                . ' declare visibility: [Lifecycle::Read] for a read-only member,'
                . ' and every phase but Lifecycle::Read for a write-only one',
                self::class,
            ));
        }

        foreach ($readOnly as $name) {
            $visibility[$name] = [Lifecycle::Read];
        }

        foreach ($writeOnly as $name) {
            $visibility[$name] = Lifecycle::requestPhases();
        }

        $this->partVisibility = new PartVisibility($visibility, array_keys($properties), 'member');
    }

    /**
     * @return array<int|string, mixed>
     */
    #[Override]
    public function decode(mixed $input, Pointer $pointer, ?VisibilityFilter $visibilityFilter = null): array
    {
        FilteredCall::reportCallWithoutFilter($visibilityFilter, self::class, 'decode');
        $filter = $visibilityFilter ?? FilteredCall::defaultDecodeFilter();

        if (!$input instanceof stdClass) {
            throw new DecodeException([
                ViolationCode::InvalidType->at($pointer, JsonType::Object->value),
            ]);
        }

        $members = get_object_vars($input);
        $nested = $filter->nested();
        $violations = [];
        $decoded = [];

        foreach ($this->properties as $key => $codec) {
            $name = (string) $key;
            $visible = $this->partVisibility->admits($key, $filter);

            if (!array_key_exists($name, $members)) {
                if ($visible && in_array($name, $this->required, true)) {
                    $violations[] = ViolationCode::MissingMember->at($pointer, $name);
                }

                continue;
            }

            if (!$visible) {
                $refusal = $this->partVisibility->readOnly($key) === true
                    ? ViolationCode::ReadOnlyMember
                    : ViolationCode::MemberNotAllowed;
                $violations[] = $refusal->at($pointer->descend($name), $name);

                continue;
            }

            try {
                $decoded[$name] = FilteredCall::decode($codec, $members[$name], $pointer->descend($name), $nested);
            } catch (DecodeException $exception) {
                foreach ($exception->violations() as $violation) {
                    $violations[] = $violation;
                }
            }
        }

        foreach ($members as $key => $member) {
            $name = (string) $key;

            if (array_key_exists($name, $this->properties)) {
                continue;
            }

            if ($this->additionalProperties) {
                $decoded[$name] = $member;

                continue;
            }

            $violations[] = ViolationCode::UnexpectedMember->at($pointer->descend($name), $name);
        }

        if ($violations !== []) {
            throw new DecodeException($violations);
        }

        return $decoded;
    }

    #[Override]
    public function encode(mixed $value): stdClass
    {
        if (!is_array($value)) {
            throw new InvalidArgumentException('the value must be an array of members');
        }

        $read = VisibilityFilter::anyOf(Lifecycle::Read);
        $encoded = [];

        foreach ($this->properties as $key => $codec) {
            $name = (string) $key;

            if (!$this->partVisibility->admits($key, $read)) {
                continue;
            }

            if (!array_key_exists($name, $value)) {
                if (in_array($name, $this->required, true)) {
                    throw new InvalidArgumentException('a required member is missing: ' . Printable::of($name));
                }

                continue;
            }

            $encoded[$name] = $codec->encode($value[$name]);
        }

        foreach ($value as $key => $member) {
            $name = (string) $key;

            if (array_key_exists($name, $this->properties)) {
                continue;
            }

            if (!$this->additionalProperties) {
                throw new InvalidArgumentException('the member is not declared: ' . Printable::of($name));
            }

            $encoded[$name] = $member;
        }

        return (object) $encoded;
    }

    /**
     * the members the filter admits, and the required ones among them.
     * a member visible in `Read` alone is marked `readOnly`,
     * and a member not visible in `Read` is marked `writeOnly`
     */
    #[Override]
    public function schema(?VisibilityFilter $visibilityFilter = null): Schema
    {
        FilteredCall::reportCallWithoutFilter($visibilityFilter, self::class, 'schema');
        $filter = $visibilityFilter ?? FilteredCall::defaultSchemaFilter();
        $nested = $filter->nested();
        $properties = [];
        $required = [];

        foreach ($this->properties as $key => $codec) {
            $name = (string) $key;

            if (!$this->partVisibility->admits($key, $filter)) {
                continue;
            }

            $properties[$name] = FilteredCall::schema($codec, $nested)->withAnnotations(
                readOnly: $this->partVisibility->readOnly($key),
                writeOnly: $this->partVisibility->writeOnly($key),
            );
        }

        foreach ($this->required as $name) {
            if (array_key_exists($name, $properties)) {
                $required[] = $name;
            }
        }

        return new Schema(
            type: JsonType::Object,
            properties: $properties,
            required: $required,
            additionalProperties: $this->additionalProperties,
        );
    }
}
