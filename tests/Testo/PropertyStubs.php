<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\Testo\Tests;

use Rasuvaeff\PropertyTesting\Arbitrary\IntArbitrary;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\Generate;
use Rasuvaeff\PropertyTesting\Property;
use Rasuvaeff\PropertyTesting\Runner\EdgeCases;
use Rasuvaeff\PropertyTesting\Runner\Phase;
use Rasuvaeff\PropertyTesting\Runner\ShrinkMode;

/**
 * Fixtures for {@see \Rasuvaeff\PropertyTesting\Testo\Tests\PropertyInterceptorTest}.
 * Not covered by coverage: they exist only to carry #[Property] attributes and
 * generators methods discoverable via reflection.
 */
final class PassingStub
{
    #[Property(runs: 5, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class DiscardBudgetStub
{
    #[Property(runs: 5, seed: 1, generators: 'provide', maxDiscards: 3)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class DefaultDiscardBudgetStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class ConventionStub
{
    #[Property(runs: 3, seed: 1)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function checkGenerators(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class SharedCallableProvider
{
    /** @return array<string, ArbitraryInterface> */
    public static function generators(): array
    {
        return ['x' => Gen::constant(value: 7)];
    }

    /** @return list<list<int>> */
    public static function examples(): array
    {
        return [[7]];
    }
}

final class InvokableCallableProvider
{
    /** @return array<string, ArbitraryInterface> */
    public function __invoke(): array
    {
        return ['x' => Gen::constant(value: 8)];
    }
}

final class InvokableExamplesProvider
{
    /** @return list<list<int>> */
    public function __invoke(): array
    {
        return [[8]];
    }
}

final class ArrayCallableStub
{
    #[Property(runs: 1, seed: 1, generators: [SharedCallableProvider::class, 'generators'])]
    public function check(int $x): void {}
}

final class StringCallableStub
{
    #[Property(runs: 1, seed: 1, generators: SharedCallableProvider::class . '::generators')]
    public function check(int $x): void {}
}

final class InvokableCallableStub
{
    #[Property(runs: 1, seed: 1, generators: new InvokableCallableProvider())]
    public function check(int $x): void {}
}

final class CallableExamplesStub
{
    #[Property(
        runs: 1,
        seed: 1,
        generators: new InvokableCallableProvider(),
        examples: [SharedCallableProvider::class, 'examples'],
    )]
    public function check(int $x): void {}
}

final class InvokableCallableExamplesStub
{
    #[Property(
        runs: 1,
        seed: 1,
        generators: new InvokableCallableProvider(),
        examples: new InvokableExamplesProvider(),
    )]
    public function check(int $x): void {}
}

final class GlobalFunctionCollisionStub
{
    #[Property(runs: 1, seed: 1, generators: 'range')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function range(): array
    {
        return ['x' => Gen::constant(value: 9)];
    }
}

final class ExamplesGlobalFunctionCollisionStub
{
    #[Property(
        runs: 1,
        seed: 1,
        generators: new InvokableCallableProvider(),
        examples: 'compact',
    )]
    public function check(int $x): void {}

    /** @return list<list<int>> */
    public static function compact(): array
    {
        return [[41]];
    }
}

final class MissingCallableGeneratorsStub
{
    #[Property(runs: 1, seed: 1, generators: 'definitelyNotACallable123')]
    public function check(int $x): void {}
}

final class MissingCallableExamplesStub
{
    #[Property(
        runs: 1,
        seed: 1,
        generators: new InvokableCallableProvider(),
        examples: 'definitelyNotACallable123',
    )]
    public function check(int $x): void {}
}

final class NonCallableArrayProviderStub
{
    #[Property(runs: 1, seed: 1, generators: [SharedCallableProvider::class, 'missingMethod'])]
    public function check(int $x): void {}
}

final class FalsifyingStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(51, 100)];
    }
}

final class MultiParamFalsifyingStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(int $a, int $b): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['a' => Gen::intBetween(0, 10), 'b' => Gen::intBetween(51, 100)];
    }
}

final class PlainStub
{
    public function check(int $x): void {}
}

final class MissingParameterGeneratorStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(int $x, int $y): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::int()];
    }
}

final class MissingGeneratorMethodStub
{
    #[Property(runs: 1, seed: 1, generators: 'doesNotExist')]
    public function check(int $x): void {}
}

final class MaxShrinksCapStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide', maxShrinks: 1)]
    public function check(int $a, int $b): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['a' => Gen::intBetween(10, 100), 'b' => Gen::intBetween(10, 100)];
    }
}

final class MaxShrinksDisabledStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide', maxShrinks: 0)]
    public function check(int $a): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['a' => Gen::intBetween(10, 100)];
    }
}

final class NoSeedFalsifyingStub
{
    #[Property(runs: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(51, 100)];
    }
}

final class MixedArgumentsStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(string $s, bool $b, mixed $n, array $a, \DateTimeImmutable $d, int $i): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return [
            's' => Gen::constant('fixed'),
            'b' => Gen::constant(value: false),
            'n' => Gen::constant(null),
            'a' => Gen::constant([1, 2]),
            'd' => Gen::datetime(new \DateTimeImmutable('@5'), new \DateTimeImmutable('@5')),
            'i' => Gen::constant(7),
        ];
    }
}

final class StringableArgStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(mixed $s): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['s' => Gen::constant(new class implements \Stringable {
            #[\Override]
            public function __toString(): string
            {
                return 'STRINGABLE';
            }
        })];
    }
}

final class MappedFalsifyingStub
{
    #[Property(runs: 50, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        // Doubled ints: with integrated shrinking the mapped value shrinks
        // through the source int's tree (pre-2.0, map() did not shrink at all).
        return ['x' => Gen::map(Gen::intBetween(0, 100), static fn(int $n): int => $n * 2)];
    }
}

final class FlatMapFalsifyingStub
{
    #[Property(runs: 50, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        // Dependent generator: the value's domain [0, n] depends on the source n.
        return ['x' => Gen::flatMap(
            Gen::intBetween(1, 10),
            static fn(int $n): ArbitraryInterface => Gen::intBetween(0, $n),
        )];
    }
}

final class DrawFalsifyingStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return [];
    }
}

final class ParamAndDrawFalsifyingStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(int $n): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['n' => Gen::intBetween(11, 100)];
    }
}

final class DrawCountStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(int $n): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['n' => Gen::intBetween(2, 5)];
    }
}

final class DrawMaxShrinksDisabledStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide', maxShrinks: 0)]
    public function check(): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return [];
    }
}

final class DrawExampleStub
{
    #[Property(runs: 2, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }

    /** @return list<list<int>> */
    public static function checkExamples(): array
    {
        return [[5]];
    }
}

final class ConventionExampleStub
{
    #[Property(runs: 3, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }

    /** @return list<list<int>> */
    public static function checkExamples(): array
    {
        return [[100], [200]];
    }
}

final class NamedExampleStub
{
    #[Property(runs: 3, seed: 1, generators: 'provide', examples: 'cases')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }

    /** @return list<list<int>> */
    public static function cases(): array
    {
        return [[5]];
    }
}

final class BadArityExampleStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }

    /** @return list<list<int>> */
    public static function checkExamples(): array
    {
        return [[1, 2]];
    }
}

final class MissingExampleMethodStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide', examples: 'nope')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class NonArrayExampleStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }

    /** @return list<int> */
    public static function checkExamples(): array
    {
        return [1, 2];
    }
}

final class DeadlineStub
{
    #[Property(runs: 3, seed: 1, generators: 'provide', timeoutMs: 5)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class GenerousDeadlineStub
{
    #[Property(runs: 3, seed: 1, generators: 'provide', timeoutMs: 60_000)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class TightBudgetStub
{
    #[Property(runs: 1000, seed: 1, generators: 'provide', budgetMs: 20)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class GenerousBudgetStub
{
    #[Property(runs: 3, seed: 1, generators: 'provide', budgetMs: 600_000)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class DeadlineExampleStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide', timeoutMs: 5)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }

    /** @return list<list<int>> */
    public static function checkExamples(): array
    {
        return [[7]];
    }
}

final class ExhaustedStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::filter(Gen::intBetween(1, 10), static fn(int $n): bool => $n > 10)];
    }
}

final class ShrinkOffStub
{
    #[Property(runs: 100, seed: 42, generators: 'provide', shrink: ShrinkMode::Off)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(0, 10_000)];
    }
}

final class ExamplesAndCorpusOnlyStub
{
    #[Property(runs: 100, seed: 42, generators: 'provide', examples: 'cases', phases: [Phase::Examples, Phase::Corpus])]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(0, 10_000)];
    }

    /** @return list<list<int>> */
    public static function cases(): array
    {
        return [[-1]];
    }
}

final class DerandomizedStub
{
    #[Property(runs: 1, generators: 'provide', derandomize: true)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(0, 1_000_000)];
    }
}

final class UnseededStub
{
    #[Property(runs: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(0, 1_000_000)];
    }
}

final class ShrinkBudgetStub
{
    #[Property(runs: 10, seed: 5, generators: 'provide', shrinkBudgetMs: 60_000)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(0, 10)];
    }
}

final class ShrinkPathStub
{
    #[Property(runs: 100, seed: 4242, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(0, 10_000)];
    }
}

final class NoEdgeCasesStub
{
    #[Property(runs: 200, seed: 5, generators: 'provide', edgeCases: EdgeCases::None)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(-1_000_000, 1_000_000)];
    }
}

final class EdgeCasesStub
{
    #[Property(runs: 200, seed: 5, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(-1_000_000, 1_000_000)];
    }
}

final class AutoStub
{
    /**
     * @param int<1, 300> $base
     * @param int<1, 86400> $cap
     */
    #[Property(runs: 30, seed: 1, auto: true)]
    public function check(int $base, int $cap, bool $flag): void {}

    /** The same shape without auto: the 0.5 error message must survive. */
    #[Property(runs: 5, seed: 1)]
    public function checkWithoutAuto(int $base): void {}
}

final class AutoPartialProviderStub
{
    /** @param int<1, 40> $attempt */
    #[Property(runs: 30, seed: 1, generators: 'provide', auto: true)]
    public function check(float $multiplier, int $attempt): void {}

    /**
     * The one parameter whose domain no psalm type can express; $attempt
     * comes from its annotation on the property itself.
     *
     * @return array<string, ArbitraryInterface>
     */
    public static function provide(): array
    {
        return ['multiplier' => Gen::floatBetween(1.0, 4.0)];
    }
}

final class AutoPartialConventionStub
{
    /** @param int<1, 40> $attempt */
    #[Property(runs: 30, seed: 1, auto: true)]
    public function check(float $multiplier, int $attempt): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function checkGenerators(): array
    {
        return ['multiplier' => Gen::floatBetween(1.0, 4.0)];
    }
}

final class AutoFullProviderStub
{
    #[Property(runs: 5, seed: 1, generators: 'provide', auto: true)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::constant(value: 7)];
    }
}

final class AutoUnreadableStub
{
    #[Property(runs: 5, seed: 1, auto: true)]
    public function check(array $anything): void {}
}

final class AutoUnknownKeyStub
{
    #[Property(runs: 5, seed: 1, generators: 'provide', auto: true)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['y' => Gen::constant(value: 7)];
    }
}

final class InstanceProviderStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class WrongArityProviderStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(int $required): array
    {
        return ['x' => Gen::intBetween($required, 10)];
    }
}

final class ValueErrorProviderStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        throw new \ValueError('bad range');
    }
}

final class NonArrayGeneratorsStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    public static function provide(): string
    {
        return 'not an array';
    }
}

final class NonArbitraryGeneratorsStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, mixed> */
    public static function provide(): array
    {
        return ['x' => 7];
    }
}

final class NonIterableExamplesStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }

    public static function checkExamples(): int
    {
        return 7;
    }
}

final class DrawGoldenStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class NoSeedShrinkPathStub
{
    #[Property(runs: 100, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(0, 10_000)];
    }
}

final class UnknownKeyStub
{
    #[Property(runs: 5, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10), 'y' => Gen::constant(value: 7)];
    }
}

final class ThrowsStub
{
    #[Property(runs: 5, seed: 1, generators: 'provide', throws: \DomainException::class)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class ThrowsNonThrowableStub
{
    #[Property(runs: 5, seed: 1, generators: 'provide', throws: \stdClass::class)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class ThrowsExceptionStub
{
    #[Property(runs: 5, seed: 1, generators: 'provide', throws: \Exception::class)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class ThrowsLogicExceptionStub
{
    #[Property(runs: 5, seed: 1, generators: 'provide', throws: \LogicException::class)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class ZeroRunsStub
{
    #[Property(runs: 0, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class NegativeMaxShrinksStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide', maxShrinks: -1)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class NegativeMaxDiscardsStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide', maxDiscards: -1)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class ZeroTimeoutStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide', timeoutMs: 0)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class ZeroBudgetStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide', budgetMs: 0)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class ZeroShrinkBudgetStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide', shrinkBudgetMs: 0)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class PathWithoutSeedStub
{
    #[Property(runs: 1, generators: 'provide', path: 'x:1')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class ZeroExhaustiveBudgetStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide', exhaustiveBudget: 0)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class NegativeFlakyReplaysStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide', flakyReplays: -1)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class NegativeSearchRunsStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide', searchRuns: -1)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class NegativeFailOnStub
{
    #[Property(runs: 1, seed: 1, generators: 'provide', failOn: -1)]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}

final class ExhaustiveStub
{
    #[Property(runs: 3, seed: 1, generators: 'provide', exhaustive: true)]
    public function check(bool $flag, int $n): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['flag' => Gen::bool(), 'n' => Gen::intBetween(0, 4)];
    }
}

final class ExhaustiveDeclinedStub
{
    #[Property(runs: 3, seed: 1, generators: 'provide', exhaustive: true, exhaustiveBudget: 5)]
    public function check(bool $flag, int $n): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['flag' => Gen::bool(), 'n' => Gen::intBetween(0, 4)];
    }
}

final class SearchStub
{
    #[Property(runs: 20, seed: 1, generators: 'provide', searchRuns: 30)]
    public function check(int $a, int $b): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['a' => Gen::intBetween(0, 1000), 'b' => Gen::intBetween(0, 1000)];
    }
}

final class FlakyStub
{
    #[Property(runs: 5, seed: 1, generators: 'provide')]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(51, 100)];
    }
}

/**
 * Generators written on the parameters, with and without auto and a provider.
 */
final class GenerateStub
{
    #[Property(runs: 10, seed: 1)]
    public function onlyAttributes(
        #[Generate(new IntArbitrary(3, 3))]
        int $x,
        #[Generate('fives')]
        int $y,
    ): void {}

    #[Property(runs: 10, seed: 1, generators: 'provide')]
    public function attributeBesideAProvider(
        int $x,
        #[Generate(new IntArbitrary(3, 3))]
        int $y,
    ): void {}

    #[Property(runs: 10, seed: 1)]
    public function attributeLeavingAParameterUncovered(
        #[Generate(new IntArbitrary(3, 3))]
        int $x,
        int $y,
    ): void {}

    /** @param int<100, 200> $y */
    #[Property(runs: 10, seed: 1, auto: true)]
    public function attributeUnderAuto(
        #[Generate(new IntArbitrary(3, 3))]
        int $x,
        int $y,
    ): void {}

    /** @return ArbitraryInterface<int> */
    public static function fives(): ArbitraryInterface
    {
        return Gen::constant(value: 5);
    }

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::constant(value: 7)];
    }
}

final class PinnedPhasesWithoutExamplesStub
{
    #[Property(runs: 10, seed: 1, generators: 'provide', phases: [Phase::Examples, Phase::Corpus])]
    public function check(int $x): void {}

    /** @return array<string, ArbitraryInterface> */
    public static function provide(): array
    {
        return ['x' => Gen::intBetween(0, 10)];
    }
}
