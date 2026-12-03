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

namespace Polunich\WpJsonApi\Tests\Unit\OpenApi;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Codec\IntegerCodec;
use Polunich\WpJsonApi\Codec\ObjectCodec;
use Polunich\WpJsonApi\Http\FieldName;
use Polunich\WpJsonApi\Http\MediaType;
use Polunich\WpJsonApi\Metadata\ApiMetadata;
use Polunich\WpJsonApi\Metadata\Capability;
use Polunich\WpJsonApi\Metadata\Endpoint\ResponseMetadata;
use Polunich\WpJsonApi\Metadata\Endpoint\ResponseShapeKind;
use Polunich\WpJsonApi\Metadata\EndpointMetadata;
use Polunich\WpJsonApi\Metadata\RelationshipUpdate;
use Polunich\WpJsonApi\Metadata\ResourceMetadata;
use Polunich\WpJsonApi\Metadata\ResourceRegistry;
use Polunich\WpJsonApi\Metadata\VersionPolicy;
use Polunich\WpJsonApi\OpenApi\PreconditionBuilder;
use Polunich\WpJsonApi\Operation\OperationKind;
use Polunich\WpJsonApi\Query\NamingPolicy;
use Polunich\WpJsonApi\Tests\Fixtures\Metadata\Samples;
use Polunich\WpJsonApi\Tests\Fixtures\OpenApi\SchemaMembers;
use ReflectionClass;
use stdClass;

/**
 * @internal
 */
#[CoversClass(PreconditionBuilder::class)]
final class PreconditionBuilderTest extends TestCase
{
    /** how a conditional field of a representation without an entity tag starts */
    private const UNTAGGED_CONDITION = '"*" for any current representation: the representation carries no entity'
        . ' tag, so a listed tag never matches; ';

    public function testTheClassIsFinalAndInternal(): void
    {
        $class = new ReflectionClass(PreconditionBuilder::class);

        self::assertTrue($class->isFinal());
        self::assertStringContainsString('@internal', (string) $class->getDocComment());
    }

    /**
     * a listed entity tag matches only the tag of the representation (RFC 9110 13.1.1, 13.1.2),
     * so a field of a representation with a tag names that tag or `*`,
     * and states that a response without `ETag` matches `*` alone
     */
    #[DataProvider('taggedOperations')]
    public function testAConditionalFieldOfATaggedRepresentationNamesItsTagOrTheWildcard(OperationKind $kind): void
    {
        $api = self::api(versioned: true);
        $fields = (new PreconditionBuilder($api))->parameters($kind, $api->resources->get('pets'));

        foreach ($fields as $position => $field) {
            $text = self::descriptionOf($field);
            $where = sprintf('field %d', $position);

            self::assertStringContainsString(', or "*" for any current representation; ', $text, $where);
            self::assertStringEndsWith(
                'where a response carries no ETag, its representation matches "*" alone',
                $text,
                $where,
            );
        }
    }

    /**
     * a reading and a write of the resource route of a versioned type,
     * which compare the tag of its record;
     * which kinds compare one is `OperationKind::mayCompareEntityTag()`'s
     *
     * @return iterable<string, array{OperationKind}>
     */
    public static function taggedOperations(): iterable
    {
        yield 'a reading' => [OperationKind::FetchResource];
        yield 'a write' => [OperationKind::UpdateResource];
    }

    #[DataProvider('untaggedOperations')]
    public function testAConditionalFieldOfARepresentationWithoutATagAdmitsTheWildcardAlone(
        OperationKind $kind,
        bool $versioned,
    ): void {
        $api = self::api($versioned);
        $fields = (new PreconditionBuilder($api))->parameters($kind, $api->resources->get('pets'));

        foreach ($fields as $position => $field) {
            self::assertStringStartsWith(
                self::UNTAGGED_CONDITION,
                self::descriptionOf($field),
                sprintf('field %d', $position),
            );
        }
    }

    /**
     * the collection and a create compare a representation without a tag even on a versioned type,
     * and no kind compares one on a type without a version
     *
     * @return iterable<string, array{OperationKind, bool}>
     */
    public static function untaggedOperations(): iterable
    {
        yield 'a reading of the collection of a versioned type' => [OperationKind::FetchCollection, true];
        yield 'a create of a versioned type' => [OperationKind::CreateResource, true];
        yield 'a reading of a type without a version' => [OperationKind::FetchResource, false];
        yield 'a write of a type without a version' => [OperationKind::UpdateResource, false];
    }

    /**
     * a failing If-Match gets 412 on a reading and on a write (RFC 9110 13.1.1);
     * a matching If-None-Match gets 304 on a reading and 412 on a write (13.1.2)
     */
    public function testEachConditionalFieldNamesTheStatusOfAConditionThatDoesNotHold(): void
    {
        $api = self::api(versioned: false);
        $pets = $api->resources->get('pets');
        $builder = new PreconditionBuilder($api);
        $reading = $builder->parameters(OperationKind::FetchResource, $pets);
        $write = $builder->parameters(OperationKind::UpdateResource, $pets);

        self::assertStringEndsWith(
            'a reading whose condition does not hold gets 412',
            self::descriptionOf(self::fieldOf($reading, FieldName::IF_MATCH)),
        );
        self::assertStringEndsWith(
            'a reading whose condition does not hold gets 304',
            self::descriptionOf(self::fieldOf($reading, FieldName::IF_NONE_MATCH)),
        );
        self::assertStringEndsWith(
            'a write whose condition does not hold gets 412',
            self::descriptionOf(self::fieldOf($write, FieldName::IF_MATCH)),
        );
        self::assertStringEndsWith(
            'a write whose condition does not hold gets 412',
            self::descriptionOf(self::fieldOf($write, FieldName::IF_NONE_MATCH)),
        );
    }

    /**
     * a 304 comes of `*`, which any current representation matches,
     * or of a listed tag that matches the current one by the weak comparison (RFC 9110 13.1.2);
     * only the 304 of a representation with a tag names `ETag`
     */
    public function testA304NamesBothWaysToItAndTheTagWhereThereIsOne(): void
    {
        $api = self::api(versioned: true);
        $pets = $api->resources->get('pets');
        $builder = new PreconditionBuilder($api);
        $readable = self::jsonApi();
        $tagged = SchemaMembers::object($builder->responses(OperationKind::FetchResource, $pets, $readable), '304');
        $untagged = SchemaMembers::object($builder->responses(OperationKind::FetchCollection, $pets, $readable), '304');

        self::assertStringStartsWith(
            'the If-None-Match field of the request is "*", or an entity tag it lists matches the current one by'
            . ' the weak comparison',
            SchemaMembers::text($tagged, 'description'),
        );
        self::assertSame(['Vary', 'ETag'], self::headerNames($tagged));
        self::assertStringStartsWith(
            'the If-None-Match field of the request is "*", which any current representation matches',
            SchemaMembers::text($untagged, 'description'),
        );
        self::assertSame(['Vary'], self::headerNames($untagged));
    }

    /**
     * a matching If-None-Match ends a reading with 304 and a write with 412,
     * so only the 412 of a write names that field
     */
    public function testThe412OfAWriteNamesBothConditionalFields(): void
    {
        $api = self::api(versioned: false);
        $pets = $api->resources->get('pets');
        $builder = new PreconditionBuilder($api);
        $text = static function (OperationKind $kind) use ($builder, $pets): string {
            return SchemaMembers::text(
                SchemaMembers::object($builder->responses($kind, $pets, self::jsonApi()), '412'),
                'description',
            );
        };

        self::assertStringNotContainsString('If-None-Match', $text(OperationKind::FetchResource));
        self::assertStringContainsString(
            'the If-None-Match field is "*" or lists the current entity tag',
            $text(OperationKind::UpdateResource),
        );
    }

    public function testAWriteOfATypeThatRequiresPreconditionsRequiresIfMatch(): void
    {
        $api = self::api(versioned: true, preconditionsRequired: true);
        $pets = $api->resources->get('pets');
        $builder = new PreconditionBuilder($api);

        foreach (OperationKind::cases() as $kind) {
            $required = $kind->isConditionalWrite();

            self::assertSame(
                $required,
                $builder->parameters($kind, $pets)[0]['required'] ?? false,
                $kind->value,
            );
            self::assertSame(
                $required,
                array_key_exists(428, $builder->responses($kind, $pets, self::jsonApi())),
                $kind->value,
            );
        }
    }

    /**
     * an endpoint reads the entity tag of its precondition record;
     * without one its representation carries none, so its conditional fields admit `*` alone
     */
    public function testAnEndpointWithoutAPreconditionRecordAdmitsTheWildcardAlone(): void
    {
        $builder = new PreconditionBuilder(self::api(versioned: true));

        foreach ([Samples::endpoint(), self::statsEndpoint()] as $endpoint) {
            foreach ($builder->endpointParameters($endpoint) as $parameter) {
                self::assertStringStartsWith(
                    self::UNTAGGED_CONDITION,
                    self::descriptionOf($parameter),
                    $endpoint->name,
                );
            }
        }

        self::assertStringStartsWith(
            'the entity tag the reading is conditional on, or "*" for any current representation; ',
            self::descriptionOf($builder->endpointParameters(
                Samples::endpoint('petCard', 'GET', '/pets/{id}/card', preconditionParameter: 'id'),
            )[0]),
        );
    }

    public function testTheIfMatchOfAnEndpointThatLeavesItsRecordUnchangedConditionsTheRequest(): void
    {
        $builder = new PreconditionBuilder(self::api(versioned: true));
        $ifMatch = self::fieldOf(
            $builder->endpointParameters(Samples::endpoint(preconditionParameter: 'id', leavesUnchanged: true)),
            FieldName::IF_MATCH,
        );

        self::assertStringStartsWith(
            'the entity tag the request is conditional on, or "*" for any current representation; a request whose'
            . ' condition does not hold gets 412',
            self::descriptionOf($ifMatch),
        );
    }

    public function testAnEndpointWhoseRecordTypeHasNoVersionAdmitsTheWildcardAlone(): void
    {
        $builder = new PreconditionBuilder(self::api(versioned: false));
        $reading = Samples::endpoint('petCard', 'GET', '/pets/{id}/card', preconditionParameter: 'id');

        foreach ([$reading, Samples::endpoint(preconditionParameter: 'id')] as $endpoint) {
            foreach ($builder->endpointParameters($endpoint) as $parameter) {
                self::assertStringStartsWith(
                    self::UNTAGGED_CONDITION,
                    self::descriptionOf($parameter),
                    $endpoint->name,
                );
            }
        }

        self::assertSame(
            ['Vary'],
            self::headerNames(SchemaMembers::object($builder->endpointResponses($reading), '304')),
        );
    }

    public function testAnEndpointRespondsWith304WhereItRetrieves(): void
    {
        $builder = new PreconditionBuilder(self::api(versioned: false));

        self::assertSame([304, 412], array_keys($builder->endpointResponses(self::statsEndpoint())));
        self::assertSame([412], array_keys($builder->endpointResponses(Samples::endpoint())));
    }

    /**
     * the POST of an atomic route addresses no representation, so any If-Match gets 412
     * and If-None-Match always holds (RFC 9110 13.1.1, 13.1.2)
     */
    public function testTheAtomicRouteReadsIfMatchAloneAndRefusesIt(): void
    {
        $builder = new PreconditionBuilder(self::api(versioned: true, preconditionsRequired: true));
        $parameters = $builder->atomicParameters();
        $responses = $builder->atomicResponses(Samples::atomicRoute(), self::atomic());

        self::assertSame(['If-Match'], array_column($parameters, 'name'));
        self::assertStringStartsWith('never holds here', self::descriptionOf($parameters[0]));
        self::assertSame([412, 428], array_keys($responses));
        self::assertStringStartsWith(
            'the request carries If-Match, which never holds on an atomic route',
            SchemaMembers::text(SchemaMembers::object($responses, '412'), 'description'),
        );
        // the field that would satisfy a 428 elsewhere gets 412 here,
        // so the 428 sends the write to its own route
        self::assertStringContainsString(
            'such a write is sent as a single request to its own route, with If-Match',
            SchemaMembers::text(SchemaMembers::object($responses, '428'), 'description'),
        );
        self::assertSame(
            [412],
            array_keys((new PreconditionBuilder(self::api(versioned: false)))->atomicResponses(
                Samples::atomicRoute(),
                self::atomic(),
            )),
        );
    }

    /**
     * an atomic operation gets 428 only where it is a conditional write the type enables;
     * a write of a relationship counts as one of a resource does
     */
    public function testTheAtomicRouteResponds428OnlyWhereItRunsAWriteThatRequiresIfMatch(): void
    {
        $requiring = new VersionPolicy(static function (object $record): string {
            return 'v1';
        }, true);
        $customers = Samples::resource('customers', [Samples::attribute('name')]);
        $creating = Samples::resource(
            'pets',
            [Samples::attribute('name')],
            [],
            [Capability::CollectionReader, Capability::ResourceCreator],
            versionPolicy: $requiring,
        );
        $replacing = Samples::resource(
            'pets',
            [Samples::attribute('name')],
            [Samples::toOne('owner', 'customers', true, false, [RelationshipUpdate::Replace])],
            [Capability::RelatedLoader, Capability::RelationshipReplacer],
            versionPolicy: $requiring,
        );

        self::assertSame(
            [412],
            array_keys((new PreconditionBuilder(self::apiOf([$creating, $customers])))->atomicResponses(
                Samples::atomicRoute(),
                self::atomic(),
            )),
        );
        self::assertSame(
            [412, 428],
            array_keys((new PreconditionBuilder(self::apiOf([$replacing, $customers])))->atomicResponses(
                Samples::atomicRoute(),
                self::atomic(),
            )),
        );
    }

    /**
     * @return list<string>
     */
    private static function headerNames(stdClass $response): array
    {
        $headers = get_object_vars($response)['headers'] ?? null;

        self::assertIsArray($headers);

        return array_map('strval', array_keys($headers));
    }

    /**
     * @param list<array<string, mixed>> $parameters
     *
     * @return array<string, mixed>
     */
    private static function fieldOf(array $parameters, string $name): array
    {
        foreach ($parameters as $parameter) {
            if (($parameter['name'] ?? null) === $name) {
                return $parameter;
            }
        }

        self::fail(sprintf('no parameter reads the field %s', $name));
    }

    /**
     * @param array<string, mixed> $parameter
     */
    private static function descriptionOf(array $parameter): string
    {
        $description = $parameter['description'] ?? null;

        self::assertIsString($description);

        return $description;
    }

    private static function api(bool $versioned, bool $preconditionsRequired = false): ApiMetadata
    {
        return self::apiOf([
            self::pets($versioned ? new VersionPolicy(static function (object $record): string {
                return 'v1';
            }, $preconditionsRequired) : null),
            Samples::resource('customers', [Samples::attribute('name')]),
            Samples::resource('orders', [Samples::attribute('address')], [], [Capability::CollectionReader]),
        ]);
    }

    /**
     * @param list<ResourceMetadata> $resources
     */
    private static function apiOf(array $resources): ApiMetadata
    {
        return new ApiMetadata(
            'petstore',
            '1.0',
            'acme/v1',
            new ResourceRegistry($resources),
            [],
            [],
            Samples::operators(),
            [],
            null,
            Samples::languageSources(),
            NamingPolicy::SnakeCase,
            true,
        );
    }

    private static function pets(?VersionPolicy $versionPolicy): ResourceMetadata
    {
        return Samples::resource(
            'pets',
            [Samples::attribute('name')],
            [
                Samples::toOne('owner', 'customers', true, false, [RelationshipUpdate::Replace]),
                Samples::toMany('orders', 'orders', true, false, [RelationshipUpdate::Add, RelationshipUpdate::Remove]),
            ],
            [
                Capability::CollectionReader,
                Capability::ResourceCreator,
                Capability::ResourceUpdater,
                Capability::ResourceDeleter,
                Capability::RelatedLoader,
                Capability::RelationshipReplacer,
                Capability::RelationshipAdder,
                Capability::RelationshipRemover,
            ],
            versionPolicy: $versionPolicy,
        );
    }

    private static function statsEndpoint(): EndpointMetadata
    {
        return Samples::endpoint(
            'stats',
            'GET',
            '/stats',
            [],
            responses: [200 => new ResponseMetadata(
                ResponseShapeKind::Meta,
                null,
                null,
                null,
                null,
                new ObjectCodec(['pets' => new IntegerCodec()], ['pets']),
            )],
        );
    }

    /**
     * the media types a route of a type reads
     *
     * @return list<MediaType>
     */
    private static function jsonApi(): array
    {
        return [MediaType::jsonApi()];
    }

    /**
     * the media types the atomic route reads
     *
     * @return list<MediaType>
     */
    private static function atomic(): array
    {
        return [MediaType::jsonApi([MediaType::ATOMIC_EXTENSION])];
    }
}
