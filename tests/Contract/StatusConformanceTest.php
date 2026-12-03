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

namespace Polunich\WpJsonApi\Tests\Contract;

use LogicException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Access\AllowAny;
use Polunich\WpJsonApi\Http\Headers;
use Polunich\WpJsonApi\Http\MediaType;
use Polunich\WpJsonApi\Http\Method;
use Polunich\WpJsonApi\Http\ServerRequest;
use Polunich\WpJsonApi\Metadata\ApiMetadata;
use Polunich\WpJsonApi\Metadata\AtomicRoute;
use Polunich\WpJsonApi\Metadata\EndpointRoute;
use Polunich\WpJsonApi\Metadata\OperationRoute;
use Polunich\WpJsonApi\Metadata\Route;
use Polunich\WpJsonApi\Routing\PathParameter;
use Polunich\WpJsonApi\Testing\JsonApiAssertions;
use Polunich\WpJsonApi\Tests\Fixtures\Api\FixtureApi;
use Polunich\WpJsonApi\Tests\Fixtures\Api\InMemoryStore;
use Polunich\WpJsonApi\Tests\Fixtures\Api\RecordingLogger;

/**
 * probes every enabled route of the route table, not a list written by hand,
 * so a route added later is probed too.
 * each probe targets a check the library makes on every route,
 * and the contract must describe the response it gets
 *
 * @internal
 */
#[CoversNothing]
final class StatusConformanceTest extends TestCase
{
    use JsonApiAssertions;

    /**
     * an existing record of each type, so a request reaches the checks after the load of its target
     */
    private const IDS = [
        InMemoryStore::PETS => '1',
        InMemoryStore::CUSTOMERS => '1',
        InMemoryStore::ORDERS => '00000000-0000-4000-8000-000000000001',
    ];

    /**
     * a value of each query parameter an endpoint requires,
     * so a probe is not refused for its absence before the check it targets
     */
    private const REQUIRED_QUERY = ['listedAfter' => '2026-02-01T00:00:00Z'];

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>  $query
     */
    #[DataProvider('probes')]
    public function testEveryProbeOfEveryOperationGetsAResponseTheContractDescribes(
        int $routeIndex,
        string $method,
        array $headers,
        array $query,
        string $body,
    ): void {
        $metadata = self::metadata();
        $route = $metadata->routes->all()[$routeIndex];
        $parameters = self::pathValues($route);
        $server = FixtureApi::compose($metadata, new RecordingLogger());
        $request = new ServerRequest($method, new Headers($headers), $query, $parameters, $body);
        $response = $server->authorize($route, $request) ?? $server->handle($route, $request);
        $document = match (true) {
            $response->content !== null => implode('', iterator_to_array($response->content->pieces(), false)),
            $response->document !== null => json_encode(
                $response->document,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
            ),
            default => '',
        };

        self::assertLessThan(500, $response->status, $document);
        self::assertResponseMatchesContract(
            GeneratedOpenApiTest::CONTRACT,
            self::concretePath($route, $parameters),
            $method,
            $response->status,
            $response->headers->line('Content-Type'),
            $document,
        );
    }

    /**
     * @return iterable<string, array{
     *     int,
     *     string,
     *     array<string, string>,
     *     array<string, mixed>,
     *     string,
     * }>
     */
    public static function probes(): iterable
    {
        $metadata = self::metadata();

        foreach ($metadata->routes->all() as $index => $route) {
            if (!$metadata->routes->enables($route)) {
                continue;
            }

            $query = self::requiredQuery($route);

            foreach ($route->methods as $method) {
                if ($method === Method::HEAD) {
                    continue;
                }

                [$contentType, $body] = self::readableContent($route, $method);
                $content = $contentType === null ? [] : ['content-type' => $contentType];
                $name = sprintf('%s %s: ', $method, $route->template->path);

                yield $name . 'If-Match' => [
                    $index,
                    $method,
                    ['accept' => '*/*', 'if-match' => '"no-such-tag"'] + $content,
                    $query,
                    $body,
                ];
                yield $name . 'If-None-Match' => [
                    $index,
                    $method,
                    ['accept' => '*/*', 'if-none-match' => '*'] + $content,
                    $query,
                    $body,
                ];
                yield $name . 'content the route does not read' => [
                    $index,
                    $method,
                    ['accept' => '*/*', 'content-type' => 'text/plain'],
                    $query,
                    'hello',
                ];
                yield $name . 'an unacceptable Accept' => [
                    $index,
                    $method,
                    ['accept' => 'text/x-unknown'] + $content,
                    $query,
                    $body,
                ];
                yield $name . 'a query parameter no route processes' => [
                    $index,
                    $method,
                    ['accept' => '*/*'] + $content,
                    $query + ['unknownParameter' => '1'],
                    $body,
                ];
            }
        }
    }

    private static function metadata(): ApiMetadata
    {
        return FixtureApi::metadata(InMemoryStore::seeded(), new AllowAny());
    }

    /**
     * @return array<string, string>
     */
    private static function pathValues(Route $route): array
    {
        $values = [];

        foreach ($route->template->parameters() as $parameter) {
            $type = match (true) {
                $route instanceof OperationRoute => $route->type,
                $route instanceof EndpointRoute => $route->endpoint->bindings[$parameter->name] ?? null,
                default => null,
            };

            $values[$parameter->name] = self::IDS[(string) $type] ?? throw new LogicException(sprintf(
                'the probes know no record for the parameter "%s" of %s',
                $parameter->name,
                $route->template->path,
            ));
        }

        return $values;
    }

    /**
     * @param array<string, string> $values
     */
    private static function concretePath(Route $route, array $values): string
    {
        $segments = array_map(static function (string|PathParameter $segment) use ($values): string {
            return $segment instanceof PathParameter ? $values[$segment->name] : rawurlencode($segment);
        }, $route->template->segments);

        return '/' . implode('/', $segments);
    }

    /**
     * @return array<string, mixed>
     */
    private static function requiredQuery(Route $route): array
    {
        $query = [];

        if (!$route instanceof EndpointRoute) {
            return $query;
        }

        foreach ($route->endpoint->queryParameters as $parameter) {
            if ($parameter->required) {
                $query[$parameter->name] = self::REQUIRED_QUERY[$parameter->name] ?? throw new LogicException(sprintf(
                    'the probes know no value of the query parameter "%s" the endpoint "%s" requires',
                    $parameter->name,
                    $route->endpoint->name,
                ));
            }
        }

        return $query;
    }

    /**
     * a media type the route reads with the method and content in it,
     * so a probe gets past the check of the content type; none where the route reads none
     *
     * @return array{?string, string}
     */
    private static function readableContent(Route $route, string $method): array
    {
        if (Method::isSafe($method)) {
            return [null, ''];
        }

        $mediaType = match (true) {
            $route instanceof AtomicRoute => MediaType::jsonApi([MediaType::ATOMIC_EXTENSION]),
            $route instanceof EndpointRoute => $route->endpoint->readableMediaTypes()[0] ?? null,
            default => MediaType::jsonApi(),
        };

        if ($mediaType === null) {
            return [null, ''];
        }

        // a form carries its parts in PHP's superglobals, so its content stays empty
        return [
            $mediaType->toHeaderValue(),
            $mediaType->essence() === MediaType::MULTIPART_FORM_DATA ? '' : '{}',
        ];
    }
}
