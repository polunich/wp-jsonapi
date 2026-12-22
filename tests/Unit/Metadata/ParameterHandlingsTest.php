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

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Codec\StringCodec;
use Polunich\WpJsonApi\Metadata\ParameterHandlings;
use Polunich\WpJsonApi\Metadata\QueryParameterMetadata;
use Polunich\WpJsonApi\Metadata\RouteQuery;
use Polunich\WpJsonApi\Metadata\WordPressQueryParameters;
use Polunich\WpJsonApi\Query\ParameterFamily;
use Polunich\WpJsonApi\Query\ParameterHandling;
use ReflectionClass;

/**
 * @internal
 */
#[CoversClass(ParameterHandlings::class)]
final class ParameterHandlingsTest extends TestCase
{
    public function testTheClassIsFinalReadonlyAndInternal(): void
    {
        $class = new ReflectionClass(ParameterHandlings::class);

        self::assertTrue($class->isFinal());
        self::assertTrue($class->isReadOnly());
        self::assertStringContainsString('@internal', (string) $class->getDocComment());
    }

    public function testTheDefaultIsTheTableOfWordPressAndEveryOtherNameIsRefused(): void
    {
        $handlings = ParameterHandlings::ofWordPress();

        self::assertSame(WordPressQueryParameters::HANDLINGS, $handlings->all());
        self::assertHandling(ParameterHandling::Carry, $handlings, '_locale');
        self::assertHandling(ParameterHandling::Refuse, $handlings, '_Locale');
        self::assertHandling(ParameterHandling::Refuse, $handlings, 'utm_source');
        self::assertHandling(ParameterHandling::Refuse, $handlings, '');
    }

    public function testAHandlingReplacesTheOneOfTheNameAloneAndLeavesTheOriginal(): void
    {
        $original = ParameterHandlings::ofWordPress();
        $changed = $original
            ->with('_locale', ParameterHandling::Refuse)
            ->with('_fields', ParameterHandling::Carry)
            ->with('lang', ParameterHandling::Carry)
            ->with('7', ParameterHandling::Pass);

        self::assertHandling(ParameterHandling::Refuse, $changed, '_locale');
        self::assertHandling(ParameterHandling::Carry, $changed, '_fields');
        self::assertHandling(ParameterHandling::Carry, $changed, 'lang');
        self::assertHandling(ParameterHandling::Pass, $changed, '7');
        self::assertHandling(ParameterHandling::Pass, $changed, '_wpnonce');
        self::assertHandling(ParameterHandling::Carry, $original, '_locale');
        self::assertHandling(ParameterHandling::Refuse, $original, 'lang');
    }

    public function testTheRouteOfTheRequestPassesWhateverTheHandlings(): void
    {
        $handlings = ParameterHandlings::ofWordPress();

        self::assertHandling(ParameterHandling::Pass, $handlings, 'rest_route');
        self::assertHandling(ParameterHandling::Pass, $handlings->cleared(), 'rest_route');
        self::assertArrayNotHasKey('rest_route', $handlings->all());
    }

    public function testWhatTheRouteReadsStandsOnTheLinksWhateverTheHandling(): void
    {
        $route = new RouteQuery(
            [ParameterFamily::Include],
            [new QueryParameterMetadata('createdAfter', new StringCodec(), false)],
        );
        $handlings = ParameterHandlings::ofWordPress(['uiLocale'])->with('createdAfter', ParameterHandling::Refuse);

        self::assertSame(ParameterHandling::Carry, $handlings->handlingOf('createdAfter', $route));
        self::assertSame(ParameterHandling::Carry, $handlings->handlingOf('include', $route));
        self::assertSame(ParameterHandling::Carry, $handlings->handlingOf('uiLocale', $route));
        self::assertSame(ParameterHandling::Refuse, $handlings->handlingOf('sort', $route));
        self::assertHandling(ParameterHandling::Carry, $handlings, 'uiLocale');
        self::assertHandling(ParameterHandling::Refuse, $handlings, 'createdAfter');
    }

    /**
     * the declaration decides on it, so the filter is not given one
     */
    public function testALanguageParameterUnderANameOfWordPressTakesNoHandling(): void
    {
        $handlings = ParameterHandlings::ofWordPress(['doing_wp_cron']);

        self::assertArrayNotHasKey('doing_wp_cron', $handlings->all());
        self::assertHandling(ParameterHandling::Carry, $handlings, 'doing_wp_cron');
    }

    public function testACredentialTheRouteReadsStandsOnNoLinkWhateverItsHandling(): void
    {
        $route = new RouteQuery([], [
            new QueryParameterMetadata('apiKey', new StringCodec(), true),
            new QueryParameterMetadata('customize_preview_nonce', new StringCodec(), false),
        ]);
        $handlings = ParameterHandlings::ofWordPress()->withApiKey('partner', 'apiKey');

        foreach ([$handlings, $handlings->with('apiKey', ParameterHandling::Refuse), $handlings->cleared()] as $each) {
            self::assertSame(ParameterHandling::Pass, $each->handlingOf('apiKey', $route));
            self::assertSame(ParameterHandling::Pass, $each->handlingOf('customize_preview_nonce', $route));
        }
    }

    public function testWhatTheRouteRefusesIsRefusedWhateverTheHandling(): void
    {
        $handlings = ParameterHandlings::ofWordPress()->with('_envelope', ParameterHandling::Carry);

        self::assertHandling(ParameterHandling::Carry, $handlings, '_envelope');
        self::assertSame(
            ParameterHandling::Refuse,
            $handlings->handlingOf('_envelope', new RouteQuery([], [], ['_envelope'])),
        );
    }

    #[DataProvider('refusedHandlings')]
    public function testAHandlingThatCannotHoldIsRefused(
        string $name,
        ParameterHandling $handling,
        string $message,
    ): void {
        $handlings = ParameterHandlings::ofWordPress(['uiLocale'])->withApiKey('partner', 'apiKey')->cleared();

        self::assertStringContainsString($message, (string) $handlings->refusalOf($name, $handling));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $handlings->with($name, $handling);
    }

    /**
     * @return iterable<string, array{string, ParameterHandling, string}>
     */
    public static function refusedHandlings(): iterable
    {
        $undecoded = 'takes no handling: PHP decodes no query parameter to that name';

        yield 'the empty name' => ['', ParameterHandling::Pass, $undecoded];
        yield 'a member of a parameter' => ['page[size]', ParameterHandling::Pass, $undecoded];
        yield 'a dot' => ['utm.source', ParameterHandling::Pass, $undecoded];
        yield 'a space ahead' => [' lang', ParameterHandling::Pass, $undecoded];
        yield 'a family' => ['sort', ParameterHandling::Pass, '"sort" takes no handling: it is a family JSON:API'];
        yield 'the route' => ['rest_route', ParameterHandling::Refuse, '"rest_route" takes no handling: it names the'];
        yield 'a language parameter' => [
            'uiLocale',
            ParameterHandling::Carry,
            '"uiLocale" takes no handling: it names the language of a request',
        ];
        yield 'a nonce on a link' => ['_wpnonce', ParameterHandling::Carry, '"_wpnonce": it is a credential'];
        yield 'the nonce of a preview on a link' => [
            'customize_preview_nonce',
            ParameterHandling::Carry,
            '"customize_preview_nonce": it is a credential',
        ];
        yield 'an API key on a link' => ['apiKey', ParameterHandling::Carry, '"apiKey": it is a credential'];
        yield 'the method on a link' => [
            '_method',
            ParameterHandling::Carry,
            '"_method": WordPress would apply it to the GET of the link',
        ];
    }

    public function testACredentialAndTheMethodMayPassOrBeRefused(): void
    {
        $handlings = ParameterHandlings::ofWordPress()->withApiKey('partner', 'apiKey');

        foreach (['_wpnonce', 'customize_preview_nonce', 'apiKey', '_method'] as $name) {
            self::assertNull($handlings->refusalOf($name, ParameterHandling::Pass), $name);
            self::assertHandling(ParameterHandling::Pass, $handlings, $name);
            self::assertHandling(
                ParameterHandling::Refuse,
                $handlings->with($name, ParameterHandling::Refuse),
                $name,
            );
        }
    }

    public function testAnApiKeyPassesUnderTheNamePhpDecodes(): void
    {
        $handlings = ParameterHandlings::ofWordPress()->withApiKey('partner', 'api.key');

        self::assertHandling(ParameterHandling::Pass, $handlings, 'api_key');
        self::assertSame(
            [...array_keys(WordPressQueryParameters::HANDLINGS), 'api_key'],
            array_keys($handlings->all()),
        );
    }

    /**
     * the nonce of cookie authentication is a key
     * WordPress itself reads from the query
     */
    public function testASchemeMayReadANonceOfWordPress(): void
    {
        $handlings = ParameterHandlings::ofWordPress()->withApiKey('nonce', '_wpnonce');

        self::assertSame(WordPressQueryParameters::HANDLINGS, $handlings->all());
    }

    #[DataProvider('parametersWithoutRoomForAKey')]
    public function testASchemeWhoseParameterHasAnotherMeaningIsRefused(string $parameter, string $reason): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf(
            'the security scheme "partner" reads its key from the query parameter "%s", where no request can hold one:'
            . ' %s',
            $parameter,
            $reason,
        ));

        ParameterHandlings::ofWordPress(['uiLocale'])->withApiKey('partner', $parameter);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function parametersWithoutRoomForAKey(): iterable
    {
        yield 'the empty name' => ['', 'PHP drops a query parameter of that name'];
        yield 'a family' => ['sort', 'it is a family JSON:API defines itself'];
        yield 'a member of a family' => ['filter[key]', 'it is a family JSON:API defines itself'];
        yield 'the route' => ['rest_route', 'it names the route on a site without pretty permalinks'];
        yield 'a language parameter' => ['uiLocale', 'it names the language of a request on every route'];
        yield 'the method' => ['_method', 'WordPress reads it for a purpose of its own'];
        yield 'the locale' => ['_locale', 'WordPress reads it for a purpose of its own'];
        yield 'the indented JSON' => ['_pretty', 'WordPress reads it for a purpose of its own'];
    }

    public function testClearedRefusesEveryOtherNameAndKeepsTheBounds(): void
    {
        $cleared = ParameterHandlings::ofWordPress()->withApiKey('partner', 'apiKey')->cleared();

        self::assertSame([], $cleared->all());
        self::assertHandling(ParameterHandling::Refuse, $cleared, '_locale');
        self::assertHandling(ParameterHandling::Refuse, $cleared, 'apiKey');
        self::assertNotNull($cleared->refusalOf('apiKey', ParameterHandling::Carry));
    }

    /**
     * on a route that reads nothing
     */
    private static function assertHandling(
        ParameterHandling $expected,
        ParameterHandlings $handlings,
        string $name,
    ): void {
        self::assertSame($expected, $handlings->handlingOf($name, new RouteQuery([], [])), $name);
    }
}
