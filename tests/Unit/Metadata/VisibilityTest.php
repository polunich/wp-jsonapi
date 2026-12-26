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

namespace Polunich\WpJsonApi\Tests\Unit\Metadata;

use Closure;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Codec\IntegerCodec;
use Polunich\WpJsonApi\Codec\Lifecycle;
use Polunich\WpJsonApi\Codec\ObjectCodec;
use Polunich\WpJsonApi\Codec\Schema\JsonType;
use Polunich\WpJsonApi\Codec\Schema\Schema;
use Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\WpJsonApi\Codec\VisibilityFilter;
use Polunich\WpJsonApi\Metadata\Visibility;
use Polunich\WpJsonApi\Operation\OperationKind;
use Polunich\WpJsonApi\Tests\Fixtures\Codec\Phases;
use Polunich\WpJsonApi\Tests\Fixtures\Metadata\DescribedCodec;

/**
 * @internal
 */
#[CoversClass(Visibility::class)]
final class VisibilityTest extends TestCase
{
    /**
     * a request is read in the phases of its method,
     * an operation in those of the method of its kind,
     * the members of the resource object of an update
     * as a create writes them too,
     * a response and a cursor in `Read`, and a filter as a query
     *
     * @param Closure(): VisibilityFilter $place
     * @param list<Lifecycle>             $phases
     */
    #[DataProvider('phasesOfPlaces')]
    public function testEachPlaceIsReadInItsPhase(Closure $place, array $phases): void
    {
        self::assertSame($phases, Phases::admittedBy($place()));
    }

    /**
     * @return iterable<string, array{
     *     Closure(): VisibilityFilter,
     *     list<Lifecycle>,
     * }>
     */
    public static function phasesOfPlaces(): iterable
    {
        yield 'a GET' => [
            static function (): VisibilityFilter {
                return Visibility::ofMethod('GET');
            },
            [Lifecycle::Query],
        ];
        yield 'a HEAD' => [
            static function (): VisibilityFilter {
                return Visibility::ofMethod('HEAD');
            },
            [Lifecycle::Query],
        ];
        yield 'a POST' => [
            static function (): VisibilityFilter {
                return Visibility::ofMethod('POST');
            },
            [Lifecycle::Create],
        ];
        yield 'a PUT' => [
            static function (): VisibilityFilter {
                return Visibility::ofMethod('PUT');
            },
            [Lifecycle::Create, Lifecycle::Update],
        ];
        yield 'a PATCH' => [
            static function (): VisibilityFilter {
                return Visibility::ofMethod('PATCH');
            },
            [Lifecycle::Update],
        ];
        yield 'a DELETE' => [
            static function (): VisibilityFilter {
                return Visibility::ofMethod('DELETE');
            },
            [Lifecycle::Delete],
        ];
        yield 'a create' => [
            static function (): VisibilityFilter {
                return Visibility::ofOperation(OperationKind::CreateResource);
            },
            [Lifecycle::Create],
        ];
        yield 'an update' => [
            static function (): VisibilityFilter {
                return Visibility::ofOperation(OperationKind::UpdateResource);
            },
            [Lifecycle::Update],
        ];
        yield 'a fetch of a collection' => [
            static function (): VisibilityFilter {
                return Visibility::ofOperation(OperationKind::FetchCollection);
            },
            [Lifecycle::Query],
        ];
        yield 'the resource members of a create' => [
            static function (): VisibilityFilter {
                return Visibility::ofResourceMembers(OperationKind::CreateResource);
            },
            [Lifecycle::Create],
        ];
        yield 'the resource members of an update' => [
            static function (): VisibilityFilter {
                return Visibility::ofResourceMembers(OperationKind::UpdateResource);
            },
            [Lifecycle::Create, Lifecycle::Update],
        ];
        yield 'a response' => [
            static function (): VisibilityFilter {
                return Visibility::ofResponse();
            },
            [Lifecycle::Read],
        ];
        yield 'a cursor' => [
            static function (): VisibilityFilter {
                return Visibility::ofCursor();
            },
            [Lifecycle::Read],
        ];
        yield 'a filter' => [
            static function (): VisibilityFilter {
                return Visibility::ofFilter();
            },
            [Lifecycle::Query],
        ];
        yield 'every phase' => [
            static function (): VisibilityFilter {
                return Visibility::ofEveryPhase();
            },
            Lifecycle::cases(),
        ];
    }

    public function testAMethodTheLibraryServesNoRequestOfHasNoPhase(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'the library serves no request of the method OPTIONS, so no phase is read for it',
        );

        Visibility::ofMethod('OPTIONS');
    }

    /**
     * the codec of `schedule()` holds `version`, visible in `Read` alone,
     * `secret`, visible in a create,
     * and `name`, visible in `Read` and in a query
     *
     * @param Closure(ObjectCodec): Schema $place
     * @param list<string>                 $names
     */
    #[DataProvider('membersOfPlaces')]
    public function testTheContractDescribesAValueInThePhaseOfItsPlace(Closure $place, array $names): void
    {
        self::assertSame($names, self::names($place(self::schedule())));
    }

    /**
     * @return iterable<string, array{
     *     Closure(ObjectCodec): Schema,
     *     list<string>,
     * }>
     */
    public static function membersOfPlaces(): iterable
    {
        yield 'a response' => [
            static function (ObjectCodec $codec): Schema {
                return Visibility::schemaOfResponse($codec);
            },
            ['version', 'name'],
        ];
        yield 'a POST' => [
            static function (ObjectCodec $codec): Schema {
                return Visibility::schemaOfMethod($codec, 'POST');
            },
            ['secret'],
        ];
        yield 'a filter' => [
            static function (ObjectCodec $codec): Schema {
                return Visibility::schemaOfFilter($codec);
            },
            ['name'],
        ];
        yield 'the resource members of an update' => [
            static function (ObjectCodec $codec): Schema {
                return Visibility::schemaOfResourceMembers($codec, OperationKind::UpdateResource);
            },
            ['secret'],
        ];
        yield 'every phase' => [
            static function (ObjectCodec $codec): Schema {
                return Visibility::schemaOfEveryPhase($codec);
            },
            ['version', 'secret', 'name'],
        ];
    }

    /**
     * a member visible in a request and in `Read` is no read-only member,
     * so the contract of the request keeps it without a notice
     */
    public function testAMemberVisibleInReadAndInTheRequestStaysInTheContractOfTheRequest(): void
    {
        $codec = new ObjectCodec(
            ['name' => new StringCodec()],
            visibility: ['name' => [Lifecycle::Read, Lifecycle::Query]],
        );

        $schema = Visibility::schemaOfFilter($codec);

        self::assertSame(['name'], self::names($schema));
        self::assertNull($schema->properties['name']->readOnly ?? null);
    }

    /**
     * a codec that marks the members of its schema itself
     * keeps the contract of 1.x:
     * that of a request leaves out the members it marks `readOnly`,
     * and that of a response those it marks `writeOnly`
     */
    #[IgnoreDeprecations]
    public function testTheMembersACodecMarksAreLeftOutOfTheOtherDirection(): void
    {
        $this->expectUserDeprecationMessage(
            'Since polunich/wp-jsonapi 1.4.0: a codec marks a member of its schema readOnly or writeOnly, which'
            . ' leaves the member out of the contract of a request or of a response, and 2.0 keeps it; declare the'
            . ' visibility of the member on its ObjectCodec instead',
        );
        $codec = new DescribedCodec(new Schema(
            type: JsonType::Object,
            properties: [
                'version' => new Schema(type: JsonType::Integer, readOnly: true),
                'secret' => new Schema(type: JsonType::String, writeOnly: true),
            ],
        ));

        self::assertSame(['secret'], self::names(Visibility::schemaOfMethod($codec, 'PATCH')));
        self::assertSame(['version'], self::names(Visibility::schemaOfResponse($codec)));
        self::assertSame(['secret'], self::names(Visibility::schemaOfMethod($codec, 'PUT')));
    }

    private static function schedule(): ObjectCodec
    {
        return new ObjectCodec(
            ['version' => new IntegerCodec(), 'secret' => new StringCodec(), 'name' => new StringCodec()],
            visibility: [
                'version' => [Lifecycle::Read],
                'secret' => [Lifecycle::Create],
                'name' => [Lifecycle::Read, Lifecycle::Query],
            ],
        );
    }

    /**
     * @return list<int|string>
     */
    private static function names(Schema $schema): array
    {
        return array_keys($schema->properties ?? []);
    }
}
