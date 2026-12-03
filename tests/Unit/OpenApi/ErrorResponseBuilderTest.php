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
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Http\MediaType;
use Polunich\WpJsonApi\Metadata\ApiMetadata;
use Polunich\WpJsonApi\Metadata\Capability;
use Polunich\WpJsonApi\Metadata\Endpoint\BodyMetadata;
use Polunich\WpJsonApi\Metadata\Endpoint\BodyShapeKind;
use Polunich\WpJsonApi\Metadata\EndpointMetadata;
use Polunich\WpJsonApi\Metadata\ResourceRegistry;
use Polunich\WpJsonApi\OpenApi\ErrorResponseBuilder;
use Polunich\WpJsonApi\OpenApi\ParameterBuilder;
use Polunich\WpJsonApi\Operation\OperationKind;
use Polunich\WpJsonApi\Query\NamingPolicy;
use Polunich\WpJsonApi\Tests\Fixtures\Metadata\Samples;
use Polunich\WpJsonApi\Tests\Fixtures\OpenApi\SchemaMembers;
use ReflectionClass;
use stdClass;

/**
 * @internal
 */
#[CoversClass(ErrorResponseBuilder::class)]
final class ErrorResponseBuilderTest extends TestCase
{
    public function testTheClassIsFinalAndInternal(): void
    {
        $class = new ReflectionClass(ErrorResponseBuilder::class);

        self::assertTrue($class->isFinal());
        self::assertStringContainsString('@internal', (string) $class->getDocComment());
    }

    /**
     * a route of a type applies no extension and the atomic route applies its own,
     * and an endpoint applies none, so each 415 names an ext the route does not apply
     */
    public function testThe415NamesAnExtensionTheRouteDoesNotApply(): void
    {
        $builder = self::builder();
        $readable = self::jsonApi();

        foreach ([
            OperationKind::FetchCollection->value => $builder->responses(OperationKind::FetchCollection, $readable),
            OperationKind::CreateResource->value => $builder->responses(OperationKind::CreateResource, $readable),
            OperationKind::DeleteResource->value => $builder->responses(OperationKind::DeleteResource, $readable),
            'atomic' => $builder->atomicResponses(self::atomic()),
        ] as $where => $responses) {
            self::assertStringContainsString(
                'or an ext that names an extension the route does not apply or leaves out one it applies',
                self::descriptionOf($responses, 415),
                $where,
            );
        }

        self::assertStringContainsString(
            'or an ext parameter, since an endpoint applies no extension',
            self::descriptionOf($builder->endpointResponses(self::documentEndpoint()), 415),
        );
    }

    /**
     * a route and an endpoint share each text,
     * worded apart only where it names its subject or what the request carries
     */
    public function testARouteAndAnEndpointShareTheTextsOfTheStatusesTheyGiveAlike(): void
    {
        $builder = self::builder();
        $route = $builder->responses(OperationKind::UpdateResource, self::jsonApi());
        $endpoint = $builder->endpointResponses(self::documentEndpoint());

        self::assertEquals($route[401], $endpoint[401]);
        self::assertEquals($route[500], $endpoint[500]);
        self::assertSame(
            str_replace('the route can respond', 'the endpoint can respond', self::descriptionOf($route, 406)),
            self::descriptionOf($endpoint, 406),
        );
        self::assertSame(
            str_replace('the document of the request', 'the body of the request', self::descriptionOf($route, 422)),
            self::descriptionOf($endpoint, 422),
        );
    }

    /**
     * the derived response keeps every member but its description
     */
    public function testADeclaredStatusTheLibraryDerivesFollowsItsDescription(): void
    {
        $builder = self::builder();
        $derived = $builder->endpointResponses(self::documentEndpoint());
        $merged = $builder->withDeclared($derived, self::jsonApi(), [409 => 'the pet is adopted already']);

        self::assertSame(array_keys($derived), array_keys($merged));
        self::assertSame(
            self::descriptionOf($derived, 409) . '; the pet is adopted already',
            self::descriptionOf($merged, 409),
        );
        self::assertEquals(
            array_diff_key(get_object_vars($derived[409]), ['description' => true]),
            array_diff_key(get_object_vars($merged[409]), ['description' => true]),
        );
    }

    /**
     * the statuses also come out in ascending order, not in the order they are declared
     */
    public function testTheApiDeclarationComesFirstAndADescriptionIsWrittenOnce(): void
    {
        $merged = self::builder([503 => 'the store is down'])->withDeclared(
            [500 => SchemaMembers::object(self::builder()->atomicResponses(self::atomic()), '500')],
            self::atomic(),
            [503 => 'the adoption office is closed', 423 => 'another adoption of the pet runs'],
            [503 => 'the store is down'],
        );

        self::assertSame([423, 500, 503], array_keys($merged));
        self::assertSame('the store is down; the adoption office is closed', self::descriptionOf($merged, 503));
    }

    public function testAStatusDeclaredAloneNamesTheFieldsTheServerWritesOnIt(): void
    {
        $declared = [415 => 'the pet store refuses the content of the request'];

        self::assertSame(
            ['Vary', 'Accept'],
            self::headerNames(self::builder()->withDeclared([], self::jsonApi(), $declared)[415]),
        );
        self::assertSame(['Vary'], self::headerNames(self::builder()->withDeclared([], [], $declared)[415]));
    }

    public function testThe415OfAnEndpointNamesAcceptWhereTheEndpointReadsContent(): void
    {
        $builder = self::builder();

        self::assertSame(
            ['Vary', 'Accept'],
            self::headerNames(SchemaMembers::object($builder->endpointResponses(self::documentEndpoint()), '415')),
        );
        self::assertSame(
            ['Vary'],
            self::headerNames(SchemaMembers::object($builder->endpointResponses(Samples::endpoint()), '415')),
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

    /**
     * @param array<int, stdClass> $responses
     */
    private static function descriptionOf(array $responses, int $status): string
    {
        return SchemaMembers::text(SchemaMembers::object($responses, (string) $status), 'description');
    }

    private static function documentEndpoint(): EndpointMetadata
    {
        return Samples::endpoint(body: new BodyMetadata(BodyShapeKind::ToOne, 'customers', null, null));
    }

    /**
     * @param array<int, string> $errorResponses the API's, status => description
     */
    private static function builder(array $errorResponses = []): ErrorResponseBuilder
    {
        $registry = new ResourceRegistry([
            Samples::resource('pets', [Samples::attribute('name')], [], [Capability::CollectionReader]),
            Samples::resource('customers', [Samples::attribute('name')]),
        ]);
        $api = new ApiMetadata(
            'petstore',
            '1.0',
            'acme/v1',
            $registry,
            [],
            [],
            Samples::operators(),
            [],
            null,
            Samples::languageSources(),
            NamingPolicy::SnakeCase,
            true,
            $errorResponses,
        );

        return new ErrorResponseBuilder($api, new ParameterBuilder($api));
    }
}
