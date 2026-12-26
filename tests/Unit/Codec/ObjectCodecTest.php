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

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\IgnoreDeprecations;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Codec\DecodeException;
use Polunich\WpJsonApi\Codec\IntegerCodec;
use Polunich\WpJsonApi\Codec\Lifecycle;
use Polunich\WpJsonApi\Codec\NullableCodec;
use Polunich\WpJsonApi\Codec\ObjectCodec;
use Polunich\WpJsonApi\Codec\Pointer;
use Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\WpJsonApi\Codec\Violation;
use Polunich\WpJsonApi\Codec\VisibilityFilter;
use Polunich\WpJsonApi\Tests\Fixtures\Codec\FilterDeprecations;
use Polunich\WpJsonApi\Tests\Fixtures\Codec\Phases;

/**
 * @internal
 */
#[CoversClass(ObjectCodec::class)]
final class ObjectCodecTest extends TestCase
{
    private const DIRECTIONS_DEPRECATED = 'Since polunich/wp-jsonapi 1.4.0: the arguments readOnly and writeOnly of'
        . ' ' . ObjectCodec::class . ' are deprecated, and 2.0 removes them; declare visibility: [Lifecycle::Read]'
        . ' for a read-only member, and every phase but Lifecycle::Read for a write-only one';

    public function testTheDeclaredMembersAreDecoded(): void
    {
        $codec = new ObjectCodec(['type' => new StringCodec(), 'id' => new StringCodec()], ['type', 'id']);

        $decoded = $codec->decode(self::wire('{"id":"1","type":"pets"}'), Pointer::root(), Phases::ofCreate());

        self::assertSame(['type' => 'pets', 'id' => '1'], $decoded);
    }

    public function testTheDecodedMembersFollowTheDeclarationOrder(): void
    {
        $codec = new ObjectCodec(['type' => new StringCodec(), 'id' => new StringCodec()]);

        $decoded = $codec->decode(self::wire('{"id":"1","type":"pets"}'), Pointer::root(), Phases::ofCreate());

        self::assertSame(['type', 'id'], array_keys($decoded));
    }

    #[DataProvider('valuesThatAreNoJsonObject')]
    public function testAValueThatIsNoJsonObjectIsRefused(mixed $input): void
    {
        $violation = self::violations(new ObjectCodec([]), $input, Phases::ofCreate())[0];

        self::assertSame('invalid_type', $violation->code);
        self::assertSame(['expected' => 'object'], $violation->parameters);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function valuesThatAreNoJsonObject(): iterable
    {
        yield 'null' => [null];
        yield 'a string' => ['{}'];
        yield 'an empty list, the wire form of []' => [[]];
        yield 'a list' => [['a']];
        yield 'an associative array' => [['type' => 'pets']];
    }

    public function testAnEmptyObjectIsDecodedAsAnEmptyArray(): void
    {
        self::assertSame([], (new ObjectCodec([]))->decode(self::wire('{}'), Pointer::root(), Phases::ofCreate()));
    }

    public function testARequiredMemberThatIsAbsentIsReportedAtTheObject(): void
    {
        $codec = new ObjectCodec(['type' => new StringCodec()], ['type']);

        $pointer = Pointer::root()->descend('data');

        $violation = self::violations($codec, self::wire('{}'), Phases::ofCreate(), $pointer)[0];

        self::assertSame('missing_member', $violation->code);
        self::assertSame(['member' => 'type'], $violation->parameters);
        self::assertSame('/data', $violation->pointer->toString());
    }

    public function testARequiredMemberWhoseValueIsNullIsPresent(): void
    {
        $codec = new ObjectCodec(['name' => new NullableCodec(new StringCodec())], ['name']);

        $decoded = $codec->decode(self::wire('{"name":null}'), Pointer::root(), Phases::ofCreate());

        self::assertSame(['name' => null], $decoded);
    }

    public function testAMemberThatIsNotDeclaredIsReportedAtItself(): void
    {
        $violation = self::violations(new ObjectCodec([]), self::wire('{"extra":"x"}'), Phases::ofCreate())[0];

        self::assertSame('unexpected_member', $violation->code);
        self::assertSame(['member' => 'extra'], $violation->parameters);
        self::assertSame('/extra', $violation->pointer->toString());
    }

    public function testAMemberNameOfDigitsStaysAMemberName(): void
    {
        $violation = self::violations(new ObjectCodec([]), self::wire('{"0":"x"}'), Phases::ofCreate())[0];

        self::assertSame('unexpected_member', $violation->code);
        self::assertSame(['member' => '0'], $violation->parameters);
        self::assertSame('/0', $violation->pointer->toString());
    }

    /**
     * guards the cast of the key: `Pointer::descend()` takes a string,
     * and an int key there fails with a `TypeError`,
     * not the `DecodeException` the interface promises
     */
    public function testAMemberNameOfDigitsIsDecodedByTheCodecThatDeclaresIt(): void
    {
        $codec = new ObjectCodec(['0' => new StringCodec()], ['0']);

        $decoded = $codec->decode(self::wire('{"0":"x"}'), Pointer::root(), Phases::ofCreate());

        self::assertSame([0], array_keys($decoded));
        self::assertSame(['x'], array_values($decoded));
    }

    public function testARequiredMemberWithANameOfDigitsThatIsAbsentIsReported(): void
    {
        $codec = new ObjectCodec(['0' => new StringCodec()], ['0']);

        $violation = self::violations($codec, self::wire('{}'), Phases::ofCreate())[0];

        self::assertSame('missing_member', $violation->code);
        self::assertSame(['member' => '0'], $violation->parameters);
    }

    public function testAViolationOfADeclaredMemberWithANameOfDigitsPointsAtThatMember(): void
    {
        $codec = new ObjectCodec(['0' => new IntegerCodec()]);

        $violation = self::violations($codec, self::wire('{"0":"x"}'), Phases::ofCreate())[0];

        self::assertSame('invalid_type', $violation->code);
        self::assertSame('/0', $violation->pointer->toString());
    }

    public function testAnUndeclaredMemberIsKeptWhenAdditionalPropertiesAreAllowed(): void
    {
        $codec = new ObjectCodec(['type' => new StringCodec()], [], true);

        $decoded = $codec->decode(self::wire('{"type":"pets","extra":{"a":1}}'), Pointer::root(), Phases::ofCreate());

        self::assertSame(['type', 'extra'], array_keys($decoded));
        self::assertEquals((object) ['a' => 1], $decoded['extra']);
    }

    public function testEveryInvalidMemberRaisesItsOwnViolation(): void
    {
        $codec = new ObjectCodec(
            ['type' => new StringCodec(), 'id' => new StringCodec(), 'age' => new IntegerCodec()],
            ['type'],
        );

        $violations = self::violations($codec, self::wire('{"id":1,"age":"x","extra":true}'), Phases::ofCreate());

        self::assertSame(
            ['missing_member', 'invalid_type', 'invalid_type', 'unexpected_member'],
            array_column($violations, 'code'),
        );
        self::assertSame(
            ['', '/id', '/age', '/extra'],
            array_map(static function (Violation $violation): string {
                return $violation->pointer->toString();
            }, $violations),
        );
    }

    public function testARequiredMemberMustBeADeclaredProperty(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('a required member must be a declared property: id');

        new ObjectCodec(['type' => new StringCodec()], ['id']);
    }

    public function testTheSchemaCarriesThePropertiesTheRequiredMembersAndAdditionalProperties(): void
    {
        $codec = new ObjectCodec(
            ['type' => new StringCodec(), 'age' => new IntegerCodec(minimum: 0, maximum: 130)],
            ['type'],
        );

        self::assertSame(
            '{"type":"object","properties":{"type":{"type":"string"},'
            . '"age":{"type":"integer","minimum":0,"maximum":130}},'
            . '"required":["type"],"additionalProperties":false}',
            json_encode($codec->schema(Phases::ofCreate())->toObject()),
        );
    }

    public function testTheSchemaWritesAMemberNameOfDigitsAsAMemberName(): void
    {
        $codec = new ObjectCodec(['0' => new StringCodec()], ['0']);

        self::assertSame(
            '{"type":"object","properties":{"0":{"type":"string"}},'
            . '"required":["0"],"additionalProperties":false}',
            json_encode($codec->schema(Phases::ofCreate())->toObject()),
        );
    }

    public function testEncodeReturnsAStdClass(): void
    {
        $encoded = (new ObjectCodec(['type' => new StringCodec()]))->encode(['type' => 'pets']);

        self::assertEquals((object) ['type' => 'pets'], $encoded);
        self::assertSame('{"type":"pets"}', json_encode($encoded));
    }

    public function testEncodeWritesAnEmptyObjectAsAnEmptyObject(): void
    {
        self::assertSame('{}', json_encode((new ObjectCodec([]))->encode([])));
    }

    public function testEncodeRefusesAValueThatIsNoArrayOfMembers(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('the value must be an array of members');

        (new ObjectCodec([]))->encode('pets');
    }

    public function testEncodeRefusesAMissingRequiredMember(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('a required member is missing: type');

        (new ObjectCodec(['type' => new StringCodec()], ['type']))->encode([]);
    }

    public function testEncodeRefusesAMissingRequiredMemberWithANameOfDigits(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('a required member is missing: 0');

        (new ObjectCodec(['0' => new StringCodec()], ['0']))->encode([]);
    }

    public function testEncodeWritesAMemberNameOfDigitsAsAMemberName(): void
    {
        $encoded = (new ObjectCodec(['0' => new StringCodec()]))->encode(['0' => 'x']);

        self::assertSame('{"0":"x"}', json_encode($encoded));
    }

    public function testEncodeRefusesAnUndeclaredMember(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('the member is not declared: extra');

        (new ObjectCodec([]))->encode(['extra' => 'x']);
    }

    public function testEncodeKeepsAnUndeclaredMemberWhenAdditionalPropertiesAreAllowed(): void
    {
        $encoded = (new ObjectCodec([], [], true))->encode(['extra' => 'x']);

        self::assertEquals((object) ['extra' => 'x'], $encoded);
    }

    private static function wire(string $json): mixed
    {
        return json_decode($json, false, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param ?VisibilityFilter $visibilityFilter null for a call without one
     *
     * @return non-empty-list<Violation>
     */
    private static function violations(
        ObjectCodec $codec,
        mixed $input,
        ?VisibilityFilter $visibilityFilter,
        ?Pointer $pointer = null,
    ): array {
        try {
            $codec->decode($input, $pointer ?? Pointer::root(), $visibilityFilter);
        } catch (DecodeException $exception) {
            return $exception->violations();
        }

        self::fail('the codec accepted the value');
    }

    public function testARequiredNameNoPropertyDeclaresIsWrittenEscaped(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('a required member must be a declared property: a\\nb');

        new ObjectCodec(['name' => new StringCodec()], ["a\nb"]);
    }

    public function testAMissingRequiredMemberIsNamedEscapedWhereAValueIsEncoded(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('a required member is missing: a\\nb');

        (new ObjectCodec(["a\nb" => new StringCodec()], ["a\nb"]))->encode([]);
    }

    public function testAnUndeclaredMemberIsNamedEscapedWhereAValueIsEncoded(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('the member is not declared: a\\nb');

        (new ObjectCodec(['name' => new StringCodec()]))->encode(["a\nb" => 'x']);
    }

    /**
     * a member visible in `Read` alone is the one the contract marks `readOnly`
     */
    public function testAMemberVisibleInReadAloneIsRefusedAtItselfAsReadOnly(): void
    {
        $codec = new ObjectCodec(
            ['version' => new IntegerCodec(), 'day' => new StringCodec()],
            visibility: ['version' => [Lifecycle::Read]],
        );

        $violations = self::violations(
            $codec,
            self::wire('{"version":3,"day":"mon"}'),
            Phases::ofCreate(),
            Pointer::root()->descend('schedule'),
        );

        self::assertCount(1, $violations);
        self::assertSame('read_only_member', $violations[0]->code);
        self::assertSame(['member' => 'version'], $violations[0]->parameters);
        self::assertSame('/schedule/version', $violations[0]->pointer->toString());
    }

    public function testARequiredMemberThePhaseDoesNotAdmitIsNoMemberTheValueLacks(): void
    {
        $codec = new ObjectCodec(
            ['version' => new IntegerCodec(), 'day' => new StringCodec()],
            ['version', 'day'],
            visibility: ['version' => [Lifecycle::Read]],
        );

        self::assertSame(
            ['day' => 'mon'],
            $codec->decode(self::wire('{"day":"mon"}'), Pointer::root(), Phases::ofCreate()),
        );
    }

    public function testAMemberIsDecodedInAPhaseThatAdmitsIt(): void
    {
        $codec = new ObjectCodec(
            ['name' => new StringCodec(), 'day' => new StringCodec()],
            visibility: ['name' => [Lifecycle::Create, Lifecycle::Read]],
        );

        self::assertSame(
            ['name' => 'Rex', 'day' => 'mon'],
            $codec->decode(self::wire('{"name":"Rex","day":"mon"}'), Pointer::root(), Phases::ofCreate()),
        );
    }

    #[DataProvider('requestPhasesWithoutACreate')]
    public function testAMemberIsRefusedAtItselfInAPhaseThatDoesNotAdmitIt(VisibilityFilter $visibilityFilter): void
    {
        $codec = new ObjectCodec(
            ['name' => new StringCodec()],
            visibility: ['name' => [Lifecycle::Create, Lifecycle::Read]],
        );

        $violations = self::violations($codec, self::wire('{"name":"Rex"}'), $visibilityFilter);

        self::assertCount(1, $violations);
        self::assertSame('member_not_allowed', $violations[0]->code);
        self::assertSame(['member' => 'name'], $violations[0]->parameters);
        self::assertSame('/name', $violations[0]->pointer->toString());
    }

    /**
     * @return iterable<string, array{VisibilityFilter}>
     */
    public static function requestPhasesWithoutACreate(): iterable
    {
        yield 'an update' => [Phases::ofUpdate()];
        yield 'a delete' => [Phases::ofDelete()];
        yield 'a query' => [Phases::ofQuery()];
    }

    public function testARequiredMemberIsRequiredInAPhaseThatAdmitsIt(): void
    {
        $codec = new ObjectCodec(
            ['name' => new StringCodec()],
            ['name'],
            visibility: ['name' => [Lifecycle::Create, Lifecycle::Read]],
        );

        $violations = self::violations($codec, self::wire('{}'), Phases::ofCreate());

        self::assertCount(1, $violations);
        self::assertSame('missing_member', $violations[0]->code);
        self::assertSame(['member' => 'name'], $violations[0]->parameters);
    }

    public function testAMemberIsVisibleWhereTheFilterAdmitsAnyOfItsPhases(): void
    {
        $codec = new ObjectCodec(
            ['name' => new StringCodec()],
            visibility: ['name' => [Lifecycle::Create]],
        );

        self::assertSame(
            ['name' => 'Rex'],
            $codec->decode(
                self::wire('{"name":"Rex"}'),
                Pointer::root(),
                VisibilityFilter::anyOf(Lifecycle::Update, Lifecycle::Create),
            ),
        );
    }

    /**
     * an update of the object creates the objects of its members anew,
     * so their members are decoded in the phases of a create as well
     */
    public function testTheMembersOfAMemberAreDecodedInTheNestedPhases(): void
    {
        $owner = new ObjectCodec(
            ['name' => new StringCodec()],
            visibility: ['name' => [Lifecycle::Create, Lifecycle::Read]],
        );
        $codec = new ObjectCodec(
            ['owner' => $owner, 'tag' => new StringCodec()],
            visibility: ['tag' => [Lifecycle::Create, Lifecycle::Read]],
        );

        self::assertSame(
            ['owner' => ['name' => 'Ann']],
            $codec->decode(self::wire('{"owner":{"name":"Ann"}}'), Pointer::root(), Phases::ofUpdate()),
        );

        $violation = self::violations($codec, self::wire('{"tag":"x"}'), Phases::ofUpdate())[0];

        self::assertSame('member_not_allowed', $violation->code);
        self::assertSame('/tag', $violation->pointer->toString());
    }

    public function testEncodeWritesTheMembersVisibleInRead(): void
    {
        self::assertSame(
            '{"version":3,"day":"mon"}',
            json_encode(self::schedule()->encode(['version' => 3, 'secret' => 'x', 'day' => 'mon'])),
        );
    }

    public function testEncodeRequiresARequiredMemberVisibleInRead(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('a required member is missing: version');

        self::schedule()->encode(['secret' => 'x']);
    }

    public function testARequiredMemberNotVisibleInReadIsNoMemberEncodeLacks(): void
    {
        self::assertSame('{"version":3}', json_encode(self::schedule()->encode(['version' => 3])));
    }

    /**
     * `version` and `secret` are required;
     * `version` is visible in `Read` alone,
     * `secret` in a create and an update, and `day` in every phase
     */
    private static function schedule(): ObjectCodec
    {
        return new ObjectCodec(
            ['version' => new IntegerCodec(), 'secret' => new StringCodec(), 'day' => new StringCodec()],
            ['version', 'secret'],
            visibility: [
                'version' => [Lifecycle::Read],
                'secret' => [Lifecycle::Create, Lifecycle::Update],
            ],
        );
    }

    public function testTheSchemaOfAPhaseHoldsTheMembersItAdmitsAndMarksTheirDirection(): void
    {
        $codec = new ObjectCodec(
            [
                'version' => new IntegerCodec(minimum: 1, maximum: 9),
                'secret' => new StringCodec(),
                'name' => new StringCodec(),
                'day' => new StringCodec(),
            ],
            ['version', 'secret', 'name', 'day'],
            visibility: [
                'version' => [Lifecycle::Read],
                'secret' => [Lifecycle::Create, Lifecycle::Update],
                'name' => [Lifecycle::Create, Lifecycle::Read],
            ],
        );

        self::assertSame(
            '{"type":"object","properties":{"secret":{"type":"string","writeOnly":true},"name":{"type":"string"},'
            . '"day":{"type":"string"}},"required":["secret","name","day"],"additionalProperties":false}',
            json_encode($codec->schema(Phases::ofCreate())->toObject()),
        );
        self::assertSame(
            '{"type":"object","properties":{"secret":{"type":"string","writeOnly":true},"day":{"type":"string"}},'
            . '"required":["secret","day"],"additionalProperties":false}',
            json_encode($codec->schema(Phases::ofUpdate())->toObject()),
        );
        self::assertSame(
            '{"type":"object","properties":{"version":{"type":"integer","minimum":1,"maximum":9,"readOnly":true},'
            . '"name":{"type":"string"},"day":{"type":"string"}},"required":["version","name","day"],'
            . '"additionalProperties":false}',
            json_encode($codec->schema(Phases::ofRead())->toObject()),
        );
    }

    public function testTheSchemaOfAMemberIsWrittenInTheNestedPhases(): void
    {
        $owner = new ObjectCodec(
            ['name' => new StringCodec()],
            visibility: ['name' => [Lifecycle::Create, Lifecycle::Read]],
        );

        self::assertSame(
            '{"type":"object","properties":{"owner":{"type":"object","properties":{"name":{"type":"string"}},'
            . '"additionalProperties":false}},"additionalProperties":false}',
            json_encode((new ObjectCodec(['owner' => $owner]))->schema(Phases::ofUpdate())->toObject()),
        );
    }

    /**
     * @param array<int|string, list<Lifecycle>> $visibility
     */
    #[DataProvider('refusedVisibilities')]
    public function testAVisibilityOutsideTheDeclaredMembersAndPhasesIsRefused(array $visibility, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new ObjectCodec(['day' => new StringCodec()], visibility: $visibility);
    }

    /**
     * @return iterable<
     *     string,
     *     array{array<int|string, list<Lifecycle>>, string}
     * >
     */
    public static function refusedVisibilities(): iterable
    {
        yield 'an undeclared member' => [
            ['version' => [Lifecycle::Read]],
            'the visibility names the member "version", which is not declared',
        ];
        yield 'no phase' => [
            ['day' => []],
            'the visibility of the member "day" names no phase, and a part must be visible in at least one',
        ];
        yield 'a phase twice' => [
            ['day' => [Lifecycle::Read, Lifecycle::Read]],
            'the visibility of the member "day" names the phase Read twice',
        ];
    }

    #[IgnoreDeprecations]
    public function testTheArgumentsOfOneDirectionAreDeprecated(): void
    {
        $this->expectUserDeprecationMessage(self::DIRECTIONS_DEPRECATED);

        new ObjectCodec(['version' => new IntegerCodec()], readOnly: ['version']);
    }

    #[IgnoreDeprecations]
    public function testDecodeWithoutAFilterIsDeprecated(): void
    {
        $this->expectUserDeprecationMessage(FilterDeprecations::ofCall(ObjectCodec::class, 'decode'));

        (new ObjectCodec([]))->decode(self::wire('{}'), Pointer::root());
    }

    #[IgnoreDeprecations]
    public function testSchemaWithoutAFilterIsDeprecated(): void
    {
        $this->expectUserDeprecationMessage(FilterDeprecations::ofCall(ObjectCodec::class, 'schema'));

        (new ObjectCodec([]))->schema();
    }

    /**
     * a call without a filter decodes as 1.3 did, in every phase of a request
     */
    #[IgnoreDeprecations]
    public function testAReadOnlyMemberARequestSendsIsRefusedAtItself(): void
    {
        $this->expectUserDeprecationMessage(self::DIRECTIONS_DEPRECATED);
        $this->expectUserDeprecationMessage(FilterDeprecations::ofCall(ObjectCodec::class, 'decode'));
        $codec = new ObjectCodec(['version' => new IntegerCodec(), 'day' => new StringCodec()], readOnly: ['version']);

        $violations = self::violations(
            $codec,
            self::wire('{"version":3,"day":"mon"}'),
            null,
            Pointer::root()->descend('schedule'),
        );

        self::assertCount(1, $violations);
        self::assertSame('read_only_member', $violations[0]->code);
        self::assertSame(['member' => 'version'], $violations[0]->parameters);
        self::assertSame('/schedule/version', $violations[0]->pointer->toString());
    }

    #[IgnoreDeprecations]
    public function testARequiredReadOnlyMemberIsNoMemberARequestLacks(): void
    {
        $this->expectUserDeprecationMessage(self::DIRECTIONS_DEPRECATED);
        $codec = new ObjectCodec(
            ['version' => new IntegerCodec(), 'day' => new StringCodec()],
            ['version', 'day'],
            readOnly: ['version'],
        );

        self::assertSame(['day' => 'mon'], $codec->decode(self::wire('{"day":"mon"}'), Pointer::root()));
    }

    #[IgnoreDeprecations]
    public function testEncodeWritesAReadOnlyMemberAndRequiresARequiredOne(): void
    {
        $this->expectUserDeprecationMessage(self::DIRECTIONS_DEPRECATED);
        $codec = new ObjectCodec(['version' => new IntegerCodec()], ['version'], readOnly: ['version']);

        self::assertSame('{"version":3}', json_encode($codec->encode(['version' => 3])));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('a required member is missing: version');

        $codec->encode([]);
    }

    /**
     * `writeOnly` names every phase but `Read`,
     * so a request of every kind writes the member
     */
    #[DataProvider('requestFilters')]
    #[IgnoreDeprecations]
    public function testAWriteOnlyMemberIsDecodedInEveryRequest(?VisibilityFilter $visibilityFilter): void
    {
        $this->expectUserDeprecationMessage(self::DIRECTIONS_DEPRECATED);
        $codec = new ObjectCodec(['secret' => new StringCodec()], writeOnly: ['secret']);

        self::assertSame(
            ['secret' => 'x'],
            $codec->decode(self::wire('{"secret":"x"}'), Pointer::root(), $visibilityFilter),
        );
    }

    #[DataProvider('requestFilters')]
    #[IgnoreDeprecations]
    public function testARequiredWriteOnlyMemberIsRequiredInEveryRequest(?VisibilityFilter $visibilityFilter): void
    {
        $this->expectUserDeprecationMessage(self::DIRECTIONS_DEPRECATED);
        $codec = new ObjectCodec(['secret' => new StringCodec()], ['secret'], writeOnly: ['secret']);

        $violations = self::violations($codec, self::wire('{}'), $visibilityFilter);

        self::assertCount(1, $violations);
        self::assertSame('missing_member', $violations[0]->code);
        self::assertSame(['member' => 'secret'], $violations[0]->parameters);
    }

    /**
     * @return iterable<string, array{?VisibilityFilter}>
     */
    public static function requestFilters(): iterable
    {
        yield 'a create' => [Phases::ofCreate()];
        yield 'an update' => [Phases::ofUpdate()];
        yield 'a delete' => [Phases::ofDelete()];
        yield 'a query' => [Phases::ofQuery()];
        yield 'a call without a filter, which decodes as 1.3 did' => [null];
    }

    /**
     * a decoded value holds its write-only members, so encoding it again must not refuse them
     */
    #[IgnoreDeprecations]
    public function testEncodeNeverWritesAWriteOnlyMember(): void
    {
        $this->expectUserDeprecationMessage(self::DIRECTIONS_DEPRECATED);
        $codec = new ObjectCodec(
            ['secret' => new StringCodec(), 'day' => new StringCodec()],
            ['secret'],
            writeOnly: ['secret'],
        );

        self::assertSame('{"day":"mon"}', json_encode($codec->encode(['secret' => 'x', 'day' => 'mon'])));
        self::assertSame('{}', json_encode($codec->encode([])));
    }

    /**
     * a call without a filter describes every phase
     * and marks each member of one direction,
     * and the deprecated `forRequest()` and `forResponse()`
     * leave out the members of the other direction
     */
    #[IgnoreDeprecations]
    public function testTheSchemaMarksTheMembersOfOneDirection(): void
    {
        $this->expectUserDeprecationMessage(self::DIRECTIONS_DEPRECATED);
        $this->expectUserDeprecationMessage(FilterDeprecations::ofCall(ObjectCodec::class, 'schema'));
        $codec = new ObjectCodec(
            [
                'version' => new IntegerCodec(minimum: 1, maximum: 9),
                'secret' => new StringCodec(),
                'day' => new StringCodec(),
            ],
            ['version', 'secret', 'day'],
            readOnly: ['version'],
            writeOnly: ['secret'],
        );

        self::assertSame(
            '{"type":"object","properties":{"version":{"type":"integer","minimum":1,"maximum":9,"readOnly":true},'
            . '"secret":{"type":"string","writeOnly":true},"day":{"type":"string"}},'
            . '"required":["version","secret","day"],"additionalProperties":false}',
            json_encode($codec->schema()->toObject()),
        );
        self::assertSame(
            '{"type":"object","properties":{"secret":{"type":"string","writeOnly":true},"day":{"type":"string"}},'
            . '"required":["secret","day"],"additionalProperties":false}',
            json_encode($codec->schema()->forRequest()->toObject()),
        );
        self::assertSame(
            '{"type":"object","properties":{"version":{"type":"integer","minimum":1,"maximum":9,"readOnly":true},'
            . '"day":{"type":"string"}},"required":["version","day"],"additionalProperties":false}',
            json_encode($codec->schema()->forResponse()->toObject()),
        );
    }

    /**
     * @param array{list<string>, list<string>} $directions read-only and write-only names
     */
    #[DataProvider('undeclaredDirections')]
    public function testAMemberOfOneDirectionMustBeADeclaredProperty(array $directions, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new ObjectCodec(['day' => new StringCodec()], readOnly: $directions[0], writeOnly: $directions[1]);
    }

    /**
     * @return iterable<string, array{array{list<string>, list<string>}, string}>
     */
    public static function undeclaredDirections(): iterable
    {
        yield 'read-only' => [[['version'], []], 'a read-only member must be a declared property: version'];
        yield 'write-only' => [[[], ['secret']], 'a write-only member must be a declared property: secret'];
    }

    public function testAMemberIsNeverBothReadOnlyAndWriteOnly(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('a member travels in one direction, and day is both read-only and write-only');

        new ObjectCodec(['day' => new StringCodec()], readOnly: ['day'], writeOnly: ['day']);
    }

    /**
     * `$directions` holds the read-only and the write-only names
     *
     * @param array{list<string>, list<string>} $directions
     */
    #[DataProvider('directionsOfAMember')]
    public function testAMemberDeclaresItsVisibilityOnce(array $directions): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'a member declares its visibility once, and day is in the visibility and read-only or write-only too',
        );

        new ObjectCodec(
            ['day' => new StringCodec()],
            readOnly: $directions[0],
            writeOnly: $directions[1],
            visibility: ['day' => [Lifecycle::Read]],
        );
    }

    /**
     * @return iterable<string, array{array{list<string>, list<string>}}>
     */
    public static function directionsOfAMember(): iterable
    {
        yield 'read-only' => [[['day'], []]];
        yield 'write-only' => [[[], ['day']]];
    }
}
