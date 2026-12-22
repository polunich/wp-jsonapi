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

namespace Polunich\WpJsonApi\Tests\Unit\Rendering;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Codec\DigitsCodec;
use Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\WpJsonApi\Http\Headers;
use Polunich\WpJsonApi\Http\ServerRequest;
use Polunich\WpJsonApi\Metadata\Capability;
use Polunich\WpJsonApi\Metadata\Endpoint\MediaResponseMetadata;
use Polunich\WpJsonApi\Metadata\EndpointRoute;
use Polunich\WpJsonApi\Metadata\LanguageSourceMetadata;
use Polunich\WpJsonApi\Metadata\LanguageSources;
use Polunich\WpJsonApi\Metadata\OperationRoute;
use Polunich\WpJsonApi\Metadata\ParameterHandlings;
use Polunich\WpJsonApi\Metadata\QueryParameterMetadata;
use Polunich\WpJsonApi\Metadata\ResourceRegistry;
use Polunich\WpJsonApi\Operation\OperationKind;
use Polunich\WpJsonApi\Query\ParameterHandling;
use Polunich\WpJsonApi\Rendering\LinkQuery;
use Polunich\WpJsonApi\Routing\PathParameter;
use Polunich\WpJsonApi\Tests\Fixtures\Metadata\Samples;
use ReflectionClass;

/**
 * @internal
 */
#[CoversClass(LinkQuery::class)]
final class LinkQueryTest extends TestCase
{
    public function testTheClassIsFinalReadonlyAndInternal(): void
    {
        $class = new ReflectionClass(LinkQuery::class);

        self::assertTrue($class->isFinal());
        self::assertTrue($class->isReadOnly());
        self::assertStringContainsString('@internal', (string) $class->getDocComment());
    }

    public function testALinkToARouteKeepsWhatTheRouteReadsAndTheLanguageParameters(): void
    {
        $query = self::linkQuery([
            'fields' => ['pets' => 'name'],
            'previewMode' => 'on',
            'lang' => 'uk',
            'include' => 'owner',
        ])->to(self::fetchResource());

        self::assertSame(
            ['fields' => ['pets' => 'name'], 'previewMode' => 'on', 'lang' => 'uk', 'include' => 'owner'],
            $query,
        );
    }

    public function testALinkToARouteLeavesOutAParameterTheRouteDoesNotRead(): void
    {
        $query = self::linkQuery([
            'notifyOwner' => 'true',
            'sort' => 'name',
            'include' => 'owner',
        ])->to(self::fetchResource());

        self::assertSame(['include' => 'owner'], $query);
    }

    public function testALinkCarriesNoParameterWordPressConsumes(): void
    {
        $query = self::linkQuery([
            'rest_route' => '/acme/v1/pets/1',
            '_method' => 'DELETE',
            '_wpnonce' => 'abc123',
            'customize_preview_nonce' => 'def456',
            'customize_messenger_channel' => 'preview-0',
            'doing_wp_cron' => '1767225600.0000000000000000000000',
        ])->to(self::fetchResource());

        self::assertSame([], $query);
    }

    public function testALinkThatRepeatsTheRequestCarriesWhatWordPressReadsToGenerateTheResponse(): void
    {
        $parameters = [
            '_locale' => 'user',
            'wp_theme_preview' => 'twentytwentyfive',
            'customize_changeset_uuid' => '5f0b8a52-3c1e-4d53-9a53-0f2f5c1c8f10',
            'customize_autosaved' => 'on',
            'customize_theme' => 'twentytwentyfive',
        ];

        self::assertSame($parameters, self::linkQuery($parameters)->to(self::fetchResource()));
        self::assertSame($parameters, self::linkQuery($parameters)->toEndpoint(Samples::endpoint()));
    }

    public function testALinkToAnEndpointKeepsWhatTheEndpointReads(): void
    {
        $endpoint = Samples::endpoint(queryParameters: [
            new QueryParameterMetadata('adoptionNote', new StringCodec(), false),
        ]);

        self::assertSame(
            ['adoptionNote' => 'gently'],
            self::linkQuery(['adoptionNote' => 'gently', '_method' => 'PUT'])->toEndpoint($endpoint),
        );
    }

    public function testALinkToAnotherResourceCarriesTheDecidingLanguageParameterAlone(): void
    {
        self::assertSame(
            ['lang' => 'uk'],
            self::linkQuery(['lang' => 'uk', 'include' => 'owner', '_locale' => 'user'])->language(),
        );
    }

    /**
     * `include` and `previewMode` are read by the route of the monitor too,
     * where they would name fields and a mode of another type
     */
    public function testTheLinkToAMonitorCarriesWhatMeansTheSameOnEveryRoute(): void
    {
        $handlings = ParameterHandlings::ofWordPress(['lang'])->with('utm_source', ParameterHandling::Pass);

        self::assertSame(
            ['_locale' => 'user', 'lang' => 'uk', 'wp_theme_preview' => 'twentytwentyfive'],
            self::linkQuery([
                'include' => 'owner',
                '_locale' => 'user',
                'previewMode' => 'on',
                'lang' => 'uk',
                'notifyOwner' => 'true',
                'utm_source' => 'newsletter',
                '_method' => 'PUT',
                'wp_theme_preview' => 'twentytwentyfive',
            ], $handlings)->toMonitor(self::fetchResource()),
        );
    }

    /**
     * an endpoint may take the place of the fetch of the monitor
     */
    public function testTheLinkToAMonitorLeavesOutAParameterItsRouteRefuses(): void
    {
        $handlings = ParameterHandlings::ofWordPress(['lang'])->with('_envelope', ParameterHandling::Carry);
        $csv = new MediaResponseMetadata(MediaResponseMetadata::mediaType('text/csv', 'the export'), null);
        $export = new EndpointRoute(Samples::endpoint(method: 'GET', mediaResponses: [$csv]), null);
        $linkQuery = self::linkQuery(['_envelope' => '1', '_locale' => 'user'], $handlings);

        self::assertSame(
            ['_envelope' => '1', '_locale' => 'user'],
            $linkQuery->toMonitor(self::fetchResource()),
        );
        self::assertSame(['_locale' => 'user'], $linkQuery->toMonitor($export));
    }

    public function testALinkCarriesAParameterByItsHandling(): void
    {
        $handlings = ParameterHandlings::ofWordPress(['lang'])
            ->with('_locale', ParameterHandling::Pass)
            ->with('preview', ParameterHandling::Carry)
            ->with('utm_source', ParameterHandling::Pass);

        self::assertSame(
            ['preview' => 'draft', 'include' => 'owner'],
            self::linkQuery([
                '_locale' => 'user',
                'preview' => 'draft',
                'utm_source' => 'newsletter',
                'include' => 'owner',
            ], $handlings)->to(self::fetchResource()),
        );
    }

    /**
     * PHP keeps the name as an `int` key of the query
     */
    public function testALinkCarriesAParameterOfDigitsByItsHandling(): void
    {
        $handlings = ParameterHandlings::ofWordPress(['lang'])->with('7', ParameterHandling::Carry);

        self::assertSame(['7' => 'x'], self::linkQuery(['7' => 'x'], $handlings)->to(self::fetchResource()));
    }

    public function testNoLinkCarriesACredentialItsRouteReads(): void
    {
        $handlings = ParameterHandlings::ofWordPress(['lang'])->withApiKey('partner', 'apiKey');
        $endpoint = Samples::endpoint(queryParameters: [
            new QueryParameterMetadata('apiKey', new StringCodec(), false),
            new QueryParameterMetadata('customize_preview_nonce', new StringCodec(), false),
            new QueryParameterMetadata('adoptionNote', new StringCodec(), false),
        ]);
        $query = ['apiKey' => 's3cret', 'customize_preview_nonce' => 'def456', 'adoptionNote' => 'gently'];

        self::assertSame(['adoptionNote' => 'gently'], self::linkQuery($query, $handlings)->toEndpoint($endpoint));
    }

    /**
     * the write that carries `_envelope` may link a read that refuses it
     */
    public function testALinkLeavesOutAParameterItsRouteRefusesWhateverTheHandling(): void
    {
        $handlings = ParameterHandlings::ofWordPress(['lang'])->with('_envelope', ParameterHandling::Carry);
        $csv = new MediaResponseMetadata(MediaResponseMetadata::mediaType('text/csv', 'the export'), null);
        $export = Samples::endpoint(method: 'GET', mediaResponses: [$csv]);
        $linkQuery = self::linkQuery(['_envelope' => '1'], $handlings);

        self::assertSame(['_envelope' => '1'], $linkQuery->to(self::fetchResource()));
        self::assertSame([], $linkQuery->toEndpoint($export));
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private static function linkQuery(array $query, ?ParameterHandlings $handlings = null): LinkQuery
    {
        return new LinkQuery(
            self::request($query),
            $handlings ?? ParameterHandlings::ofWordPress(['lang']),
            new ResourceRegistry([
                Samples::resource(
                    'pets',
                    relationships: [Samples::toOne('owner', 'customers')],
                    capabilities: [Capability::ResourceUpdater],
                    queryParameters: [
                        OperationKind::FetchResource->value => [
                            new QueryParameterMetadata('previewMode', new StringCodec(), false),
                        ],
                        OperationKind::UpdateResource->value => [
                            new QueryParameterMetadata('notifyOwner', new StringCodec(), false),
                        ],
                    ],
                ),
                Samples::resource('customers'),
            ]),
            new LanguageSources([
                LanguageSourceMetadata::queryParameter('lang'),
                LanguageSourceMetadata::acceptLanguage(),
            ]),
        );
    }

    private static function fetchResource(): OperationRoute
    {
        return new OperationRoute(
            OperationKind::FetchResource,
            'pets',
            null,
            new PathParameter('id', new DigitsCodec()),
            ['pets'],
        );
    }

    /**
     * @param array<array-key, mixed> $query
     */
    private static function request(array $query): ServerRequest
    {
        return new ServerRequest('PATCH', new Headers([]), $query, [], '');
    }
}
