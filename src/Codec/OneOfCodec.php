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

use Closure;
use InvalidArgumentException;
use Override;
use Polunich\WpJsonApi\Codec\Schema\JsonType;
use Polunich\WpJsonApi\Codec\Schema\Schema;
use Polunich\WpJsonApi\Text\Printable;
use stdClass;
use TypeError;

/**
 * the value of one discriminating member picks the variant, which decodes the whole object.
 *
 * each variant should pin that member with a `ConstCodec`,
 * since `oneOf` requires exactly one subschema to match.
 *
 * each variant is visible in the phases `$visibility` names for it,
 * in every phase by default.
 * `decode()` refuses a variant the filter does not admit
 * at the discriminating member, and `schema()` leaves it out;
 * the variant decodes and describes with the filter unchanged.
 * `encode()` writes only a value of a variant visible in `Read`.
 * a filter that admits no variant describes no value,
 * and `oneOf` may not be empty, so `decode()` and `schema()` refuse it.
 *
 * a discriminator value of digits is an int key in `$variants`, hence the `int|string` key type;
 * the string the document carries still finds it, because PHP casts a digit string key on lookup
 *
 * @template T
 *
 * @implements Codec<T>
 */
final readonly class OneOfCodec implements Codec
{
    private PartVisibility $partVisibility;

    /**
     * @param array<int|string, Codec<T>>        $variants
     *        discriminator value => codec
     * @param Closure(T): string                 $discriminatorOf
     *        the discriminator of a decoded value
     * @param array<int|string, list<Lifecycle>> $visibility
     *        discriminator value => the phases its variant is visible in
     *
     * @throws InvalidArgumentException when there is no variant,
     *                                  or `$visibility` names
     *                                  no declared variant,
     *                                  no phase or a phase twice
     */
    public function __construct(
        private string $discriminator,
        private array $variants,
        private Closure $discriminatorOf,
        array $visibility = [],
    ) {
        if ($variants === []) {
            throw new InvalidArgumentException('the codec must have at least one variant');
        }

        $this->partVisibility = new PartVisibility($visibility, array_keys($variants), 'variant');
    }

    /**
     * @return T
     *
     * @throws InvalidArgumentException when the filter admits no variant
     */
    #[Override]
    public function decode(mixed $input, Pointer $pointer, ?VisibilityFilter $visibilityFilter = null): mixed
    {
        FilteredCall::reportCallWithoutFilter($visibilityFilter, self::class, 'decode');
        $filter = $visibilityFilter ?? FilteredCall::defaultDecodeFilter();
        $visible = $this->visibleVariants($filter);

        if (!$input instanceof stdClass) {
            throw new DecodeException([
                ViolationCode::InvalidType->at($pointer, JsonType::Object->value),
            ]);
        }

        $members = get_object_vars($input);

        if (!array_key_exists($this->discriminator, $members)) {
            throw new DecodeException([
                ViolationCode::MissingMember->at($pointer, $this->discriminator),
            ]);
        }

        $member = $pointer->descend($this->discriminator);
        $value = $members[$this->discriminator];

        if (!is_string($value)) {
            throw new DecodeException([
                ViolationCode::InvalidType->at($member, JsonType::String->value),
            ]);
        }

        $variant = $this->variants[$value] ?? null;

        if ($variant === null) {
            throw new DecodeException([
                ViolationCode::ValueNotAllowed->at($member, implode(', ', array_keys($visible))),
            ]);
        }

        if (!$this->partVisibility->admits($value, $filter)) {
            throw new DecodeException([
                ViolationCode::VariantNotAllowed->at($member, $value),
            ]);
        }

        return FilteredCall::decode($variant, $input, $pointer, $filter);
    }

    /**
     * a value of the wrong type fails the parameter type of `$discriminatorOf` with a `TypeError`,
     * rethrown as the `InvalidArgumentException` `Codec::encode()` promises
     *
     * @param T $value
     */
    #[Override]
    public function encode(mixed $value): mixed
    {
        try {
            $key = ($this->discriminatorOf)($value);
        } catch (TypeError $error) {
            throw new InvalidArgumentException('the value is not one this codec decodes', 0, $error);
        }

        if (!isset($this->variants[$key])) {
            throw new InvalidArgumentException('the value belongs to no declared'
                . ' variant: ' . Printable::of((string) $key));
        }

        if (!$this->partVisibility->admits($key, VisibilityFilter::anyOf(Lifecycle::Read))) {
            throw new InvalidArgumentException('the value is of a variant not visible in Read,'
                . ' which no response carries: ' . Printable::of((string) $key));
        }

        return $this->variants[$key]->encode($value);
    }

    /**
     * the `oneOf` of the variants the filter admits.
     * a variant visible in `Read` alone is marked `readOnly`,
     * and a variant not visible in `Read` is marked `writeOnly`
     *
     * @throws InvalidArgumentException when the filter admits no variant
     */
    #[Override]
    public function schema(?VisibilityFilter $visibilityFilter = null): Schema
    {
        FilteredCall::reportCallWithoutFilter($visibilityFilter, self::class, 'schema');
        $filter = $visibilityFilter ?? FilteredCall::defaultSchemaFilter();
        $variants = [];

        foreach ($this->visibleVariants($filter) as $key => $variant) {
            $variants[] = FilteredCall::schema($variant, $filter)->withAnnotations(
                readOnly: $this->partVisibility->readOnly($key),
                writeOnly: $this->partVisibility->writeOnly($key),
            );
        }

        return new Schema(oneOf: $variants);
    }

    /**
     * @return non-empty-array<int|string, Codec<T>>
     *
     * @throws InvalidArgumentException when the filter admits none
     */
    private function visibleVariants(VisibilityFilter $filter): array
    {
        $visible = [];

        foreach ($this->variants as $key => $variant) {
            if ($this->partVisibility->admits($key, $filter)) {
                $visible[$key] = $variant;
            }
        }

        if ($visible === []) {
            $phases = [];

            foreach (Lifecycle::cases() as $phase) {
                if ($filter->admits([$phase])) {
                    $phases[] = $phase->name;
                }
            }

            throw new InvalidArgumentException(sprintf(
                'the codec has no variant visible in %s, and a oneOf of no variant describes no value',
                implode(', ', $phases),
            ));
        }

        return $visible;
    }
}
