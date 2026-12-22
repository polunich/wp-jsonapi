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

namespace Polunich\WpJsonApi\Tests\Integration\WordPress;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;
use Polunich\WpJsonApi\Access\AllowAny;
use Polunich\WpJsonApi\Api;
use Polunich\WpJsonApi\Authentication\SecurityScheme;
use Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\WpJsonApi\Declaration\Implementation;
use Polunich\WpJsonApi\Declaration\ResponseShape;
use Polunich\WpJsonApi\Endpoint\Handler;
use Polunich\WpJsonApi\Endpoint\Request;
use Polunich\WpJsonApi\Endpoint\Response;
use Polunich\WpJsonApi\JsonApi;
use Polunich\WpJsonApi\Query\ParameterHandling;
use Polunich\WpJsonApi\Tests\Fixtures\Api\PetsApi;
use Polunich\WpJsonApi\Tests\Fixtures\Store\PetStore;
use Polunich\WpJsonApi\Tests\Integration\RestClient;
use Polunich\WpJsonApi\Tests\Integration\RestResponse;
use Polunich\WpJsonApi\Tests\Integration\WordPressTestCase;
use RuntimeException;

/**
 * the handlings through the filter, on the fixture API,
 * and through the builder, on an API of its own beside it
 *
 * @internal
 */
#[CoversNothing]
final class QueryParameterHandlingTest extends WordPressTestCase
{
    private const FILTER = 'polunich_wp_jsonapi_query_parameter_handling';

    private const BUILT_NAMESPACE = 'handlings/v1';

    #[Override]
    public static function setUpBeforeClass(): void
    {
        JsonApi::register(static function (): Api {
            $store = PetsApi::store();
            $api = JsonApi::api('handlings', '1.0.0', self::BUILT_NAMESPACE);
            $api->get('/partner-pets', Implementation::instance(self::partnerPets($store)))
                ->name('partnerPets')
                ->queryParameter('apiKey', new StringCodec(), required: true)
                ->responds(ResponseShape::collection(PetStore::TYPE))
                ->permission(Implementation::instance(new AllowAny()))
                ->description('the pets a partner lists by the key of its own');

            return $api
                ->resource(PetsApi::pets($store, Implementation::instance(PetsApi::permission(true))))
                ->securitySchemes(
                    SecurityScheme::restNonce(),
                    new SecurityScheme('partner', ['type' => 'apiKey', 'in' => 'query', 'name' => 'apiKey']),
                )
                ->queryParameterHandling('_locale', ParameterHandling::Refuse)
                ->queryParameterHandling('_fields', ParameterHandling::Pass)
                ->queryParameterHandling('lang', ParameterHandling::Carry)
                ->queryParameterHandling('utm_source', ParameterHandling::Pass)
                ->build();
        });
    }

    public function testTheBuilderSetsWhatPassesWhatTheLinksCarryAndWhatIsRefused(): void
    {
        $passed = self::sendToBuilt(['lang' => 'uk', 'utm_source' => 'newsletter', 'wp_theme_preview' => 'acme']);
        $refused = self::sendToBuilt(['_locale' => 'user']);
        $link = $passed->member('links', 'self');

        self::assertSame(200, $passed->status, $passed->body);
        self::assertIsString($link);
        self::assertStringContainsString('lang=uk', $link);
        self::assertStringContainsString('wp_theme_preview=acme', $link);
        self::assertStringNotContainsString('utm_source', $link);
        self::assertFetchable($link);
        self::assertRefused('_locale', $refused);
    }

    public function testAnApiKeyOfASecuritySchemePassesAndStandsOnNoLink(): void
    {
        $response = self::sendToBuilt(['apiKey' => 's3cret', 'lang' => 'uk']);

        self::assertSame(200, $response->status, $response->body);
        self::assertStringContainsString('lang=uk', $response->body);
        self::assertStringNotContainsString('s3cret', $response->body);
        self::assertRefused('apiKey', self::send('GET', '/pets', ['apiKey' => 's3cret']));
    }

    /**
     * the endpoint reads the key itself,
     * and the links leave it to the client all the same
     */
    public function testAnApiKeyAnEndpointDeclaresStandsOnNoLink(): void
    {
        $response = RestClient::send(
            'GET',
            '/' . self::BUILT_NAMESPACE . '/partner-pets',
            ['apiKey' => 's3cret', 'lang' => 'uk'],
            ['accept' => self::JSON_API],
        );
        $link = $response->member('links', 'self');

        self::assertSame(200, $response->status, $response->body);
        self::assertIsString($link);
        self::assertStringContainsString('lang=uk', $link);
        self::assertStringNotContainsString('s3cret', $response->body);
    }

    public function testTheFilterRunsOncePerRequest(): void
    {
        $calls = 0;
        $this->filter(self::FILTER, static function (array $handlings) use (&$calls): array {
            ++$calls;

            return $handlings;
        });

        self::send('GET', '/pets', ['_locale' => 'user', '_wpnonce' => 'abc123', 'nonsense' => '1']);
        self::assertSame(1, $calls);

        self::send('GET', '/pets');
        self::assertSame(2, $calls);
    }

    public function testACallbackThatThrowsFailsTheRequestBeforeAnythingIsWritten(): void
    {
        wp_set_current_user(1);
        $this->filter(self::FILTER, static function (): never {
            throw new RuntimeException('the callback broke');
        });

        $response = self::send('DELETE', '/pets/1');
        remove_all_filters(self::FILTER);

        self::assertSame(500, $response->status, $response->body);
        self::assertSame(200, self::send('GET', '/pets/1')->status);
    }

    public function testTheFilterChangesTheHandlingsOfTheApiItIsToldOfAlone(): void
    {
        $namespaces = [];
        $this->filter(self::FILTER, static function (array $handlings, string $restNamespace) use (&$namespaces): array {
            $namespaces[$restNamespace] = true;

            if ($restNamespace === self::BUILT_NAMESPACE) {
                return $handlings;
            }

            unset($handlings['wp_theme_preview']);

            return ['preview' => 'carry', '_locale' => 'pass'] + $handlings;
        }, 10, 2);

        $response = self::send('GET', '/pets', ['preview' => 'draft', '_locale' => 'user']);
        $link = $response->member('links', 'self');

        self::assertSame(200, $response->status, $response->body);
        self::assertIsString($link);
        self::assertStringContainsString('preview=draft', $link);
        self::assertStringNotContainsString('_locale', $link);
        self::assertRefused('wp_theme_preview', self::send('GET', '/pets', ['wp_theme_preview' => 'acme']));
        self::assertRefused('preview', self::sendToBuilt(['preview' => 'draft']));
        self::assertSame(200, self::sendToBuilt(['wp_theme_preview' => 'acme'])->status);
        self::assertSame([ltrim(self::ROUTE_PREFIX, '/'), self::BUILT_NAMESPACE], array_keys($namespaces));
    }

    /**
     * the callback of another plugin neither stops the API
     * nor puts a credential on a link
     */
    public function testAnEntryTheLibraryRefusesIsReportedAndTheHandlingOfTheApiStays(): void
    {
        $reports = [];
        $this->filter('doing_it_wrong_run', static function (string $function, string $message) use (&$reports): void {
            $reports[$function][$message] = true;
        }, 10, 2);
        $this->filter('doing_it_wrong_trigger_error', static function (): bool {
            return false;
        });
        $this->filter(self::FILTER, static function (array $handlings): array {
            return ['_wpnonce' => 'carry', '_locale' => 'allow'] + $handlings;
        });

        $response = self::send('GET', '/pets', ['_locale' => 'user', '_wpnonce' => 'abc123']);

        self::assertSame(200, $response->status, $response->body);
        self::assertStringContainsString('_locale=user', $response->body);
        self::assertStringNotContainsString('abc123', $response->body);
        self::assertSame([self::FILTER], array_keys($reports));
        self::assertCount(2, $reports[self::FILTER]);
    }

    /**
     * WordPress strips the tags of a message before it triggers the notice
     */
    public function testAReportKeepsANameThatReadsAsATag(): void
    {
        $messages = [];
        $this->filter('doing_it_wrong_run', static function (string $function, string $message) use (&$messages): void {
            $messages[] = wp_kses($message, []);
        }, 10, 2);
        $this->filter('doing_it_wrong_trigger_error', static function (): bool {
            return false;
        });
        $this->filter(self::FILTER, static function (array $handlings): array {
            return ['<lang>' => 'allow'] + $handlings;
        });

        self::send('GET', '/pets');

        self::assertCount(1, $messages);
        self::assertStringContainsString('<lang>', html_entity_decode($messages[0]));
    }

    public function testTheFieldsOfWordPressAreTakenFromADocumentAndLeaveAnyOtherResponse(): void
    {
        $this->passes('_fields');

        $document = self::send('GET', '/pets/1', ['_fields' => 'data.id']);
        $csv = self::send('GET', '/pets/export', ['_fields' => 'data'], ['accept' => 'text/csv']);
        wp_set_current_user(1);
        $deleted = self::send('DELETE', '/pets/1', ['_fields' => 'data']);

        self::assertSame('{"data":{"id":"1"}}', $document->body);
        self::assertSame(200, $csv->status, $csv->body);
        self::assertStringStartsWith("id,name\n", $csv->body);
        self::assertSame(204, $deleted->status, $deleted->body);
        self::assertSame('', $deleted->body);
    }

    public function testTheFieldsOfWordPressInTheBodyChangeNoDocument(): void
    {
        wp_set_current_user(1);

        $response = self::send(
            'PATCH',
            '/pets/1',
            [],
            ['content-type' => self::JSON_API],
            '{"_fields": "data.id", "data": {"type": "pets", "id": "1", "attributes": {"name": "Changed"}}}',
        );

        self::assertSame(200, $response->status, $response->body);
        self::assertSame('Changed', $response->member('data', 'attributes', 'name'));
    }

    public function testAWrappedDocumentIsAScript(): void
    {
        $refused = self::send('GET', '/pets/1', ['_jsonp' => 'show']);
        $this->passes('_jsonp');
        $wrapped = self::send('GET', '/pets/1', ['_jsonp' => 'show']);
        $csv = self::send('GET', '/pets/export', ['_jsonp' => 'show'], ['accept' => 'text/csv']);

        foreach ([400 => $refused, 200 => $wrapped] as $status => $response) {
            self::assertSame($status, $response->status, $response->body);
            self::assertStringStartsWith('/**/show({"', $response->body);
            self::assertStringStartsWith('application/javascript', (string) $response->header('Content-Type'));
        }

        self::assertSame('text/csv', $csv->header('Content-Type'));
        self::assertStringStartsWith("id,name\n", $csv->body);
    }

    public function testTheEnvelopeHoldsADocumentAndIsRefusedWhereAnEndpointRespondsWithAMediaType(): void
    {
        $this->passes('_envelope');

        $enveloped = self::send('GET', '/pets/1', ['_envelope' => '1']);
        $export = self::send('GET', '/pets/export', ['_envelope' => '1'], ['accept' => 'text/csv']);

        self::assertSame(200, $enveloped->member('status'), $enveloped->body);
        self::assertSame('1', $enveloped->member('body', 'data', 'id'));
        self::assertSame(self::JSON_API, $enveloped->member('headers', 'content-type'));
        self::assertStringStartsWith('application/json', (string) $enveloped->header('Content-Type'));
        self::assertSame(400, $export->member('status'), $export->body);
        self::assertSame('_envelope', $export->member('body', 'errors', 0, 'source', 'parameter'));
    }

    private static function partnerPets(PetStore $store): Handler
    {
        return new readonly class ($store) implements Handler {
            public function __construct(private PetStore $store) {}

            #[Override]
            public function handle(Request $request): Response
            {
                return Response::collection($this->store->pets());
            }
        };
    }

    private function passes(string $name): void
    {
        $this->filter(self::FILTER, static function (array $handlings) use ($name): array {
            return [$name => 'pass'] + $handlings;
        });
    }

    /**
     * @param array<string, string> $query
     */
    private static function sendToBuilt(array $query): RestResponse
    {
        return RestClient::send('GET', '/' . self::BUILT_NAMESPACE . '/pets', $query, ['accept' => self::JSON_API]);
    }

    private static function assertRefused(string $name, RestResponse $response): void
    {
        self::assertSame(400, $response->status, $response->body);
        self::assertSame('unsupported_query_parameter', $response->member('errors', 0, 'code'));
        self::assertSame($name, $response->member('errors', 0, 'source', 'parameter'));
    }
}
