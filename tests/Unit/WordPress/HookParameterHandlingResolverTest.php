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

namespace Polunich\WpJsonApi\Tests\Unit\WordPress;

use Closure;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Polunich\WpJsonApi\Metadata\ParameterHandlingResolver;
use Polunich\WpJsonApi\Metadata\ParameterHandlings;
use Polunich\WpJsonApi\Query\ParameterHandling;
use Polunich\WpJsonApi\WordPress\HookParameterHandlingResolver;
use ReflectionClass;
use RuntimeException;
use stdClass;

/**
 * @internal
 */
#[CoversClass(HookParameterHandlingResolver::class)]
final class HookParameterHandlingResolverTest extends TestCase
{
    /**
     * the arguments by call
     *
     * @var list<array{array<array-key, string>, string}>
     */
    private array $calls = [];

    /** @var list<string> what the resolver reported, in order */
    private array $reports = [];

    public function testTheClassIsAFinalReadonlyInternalResolver(): void
    {
        $class = new ReflectionClass(HookParameterHandlingResolver::class);

        self::assertTrue($class->isFinal());
        self::assertTrue($class->isReadOnly());
        self::assertTrue($class->implementsInterface(ParameterHandlingResolver::class));
        self::assertMatchesRegularExpression('/@internal\b/', (string) $class->getDocComment());
    }

    /**
     * the callbacks of other plugins name the filter, so a new name breaks them
     */
    public function testTheNameOfTheFilterIsPublicApi(): void
    {
        self::assertSame('polunich_wp_jsonapi_query_parameter_handling', HookParameterHandlingResolver::FILTER);
    }

    public function testTheFilterGetsTheHandlingsAsTextAndTheNamespaceOnce(): void
    {
        $handlings = ParameterHandlings::ofWordPress()->cleared()
            ->with('_locale', ParameterHandling::Carry)
            ->with('7', ParameterHandling::Pass);

        $resolved = $this->resolved(function (array $handlings, string $restNamespace): array {
            $this->calls[] = [$handlings, $restNamespace];

            return $handlings;
        }, $handlings);

        self::assertSame($handlings->all(), $resolved);
        self::assertSame([[['_locale' => 'carry', 7 => 'pass'], 'acme/v1']], $this->calls);
        self::assertSame([], $this->reports);
    }

    public function testTheReturnedArrayReplacesTheHandlings(): void
    {
        $resolved = $this->resolved(static function (): array {
            return ['_fields' => 'pass', 'lang' => 'carry', '7' => 'pass', '_wpnonce' => 'refuse'];
        });

        self::assertSame([
            '_fields' => ParameterHandling::Pass,
            'lang' => ParameterHandling::Carry,
            7 => ParameterHandling::Pass,
            '_wpnonce' => ParameterHandling::Refuse,
        ], $resolved);
        self::assertSame([], $this->reports);
    }

    public function testAValueThatIsNoArrayIsReportedAndLeavesTheHandlingsOfTheApi(): void
    {
        $handlings = ParameterHandlings::ofWordPress();
        $resolved = $this->resolved(static function (): mixed {
            return null;
        }, $handlings);

        self::assertSame($handlings->all(), $resolved);
        self::assertSame(
            ['a callback returns the array of the handlings by the name of the query parameter, got null'],
            $this->reports,
        );
    }

    #[DataProvider('refusedEntries')]
    public function testARefusedEntryIsReportedAndTheHandlingOfTheApiStays(
        string $name,
        mixed $value,
        ?ParameterHandling $handling,
        string $report,
    ): void {
        $resolved = $this->resolved(static function (array $handlings) use ($name, $value): array {
            return [...$handlings, 'lang' => 'pass', $name => $value];
        });

        self::assertSame($handling, $resolved[$name] ?? null);
        self::assertCount(1, $this->reports);
        self::assertStringContainsString($report, $this->reports[0]);
        self::assertSame(ParameterHandling::Pass, $resolved['lang'] ?? null);
    }

    /**
     * @return iterable<string, array{string, mixed, ?ParameterHandling, string}>
     */
    public static function refusedEntries(): iterable
    {
        $carry = ParameterHandling::Carry;
        $pass = ParameterHandling::Pass;

        yield 'no handling' => [
            '_locale',
            'allow',
            $carry,
            'the handling of the query parameter "_locale" is one of "pass", "carry", "refuse", got "allow"',
        ];
        yield 'no text' => ['_locale', true, $carry, 'got bool'];
        yield 'an object' => ['preview', new stdClass(), null, 'got stdClass'];
        yield 'a case of the enum' => ['_locale', ParameterHandling::Pass, $carry, 'got ' . ParameterHandling::class];
        yield 'a nonce on the links' => ['_wpnonce', 'carry', $pass, '"_wpnonce": it is a credential'];
        yield 'an API key on the links' => ['apiKey', 'carry', $pass, '"apiKey": it is a credential'];
        yield 'the method on the links' => ['_method', 'carry', $pass, 'apply it to the GET of the link'];
        yield 'the route of the request' => ['rest_route', 'refuse', null, 'it names the route'];
        yield 'a family' => ['sort', 'pass', null, 'it is a family JSON:API defines itself'];
        yield 'a language parameter' => ['uiLocale', 'refuse', null, 'it names the language of a request'];
        yield 'a control character' => ["bad\nname", 'allow', null, '"bad\nname" is one of "pass"'];
    }

    public function testWhatACallbackThrowsIsNotCaught(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('the callback broke');

        $this->resolved(static function (): never {
            throw new RuntimeException('the callback broke');
        });
    }

    /**
     * @param Closure(array<array-key, string>, string): mixed $filter
     *
     * @return array<array-key, ParameterHandling>
     */
    private function resolved(Closure $filter, ?ParameterHandlings $handlings = null): array
    {
        $resolver = new HookParameterHandlingResolver(
            'acme/v1',
            $filter,
            function (string $message): void {
                $this->reports[] = $message;
            },
        );

        return $resolver
            ->resolve($handlings ?? ParameterHandlings::ofWordPress(['uiLocale'])->withApiKey('partner', 'apiKey'))
            ->all();
    }
}
