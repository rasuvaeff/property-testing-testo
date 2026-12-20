<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\Testo\Tests\Fixture;

use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\Property;
use Testo\Assert;
use Testo\Assert\ExpectNoAssertions;
use Testo\Test;

/**
 * Fixture executed through the real Testo runner by
 * {@see \Rasuvaeff\PropertyTesting\Testo\Tests\PropertyRunnerE2ETest}: a
 * property whose runs assert nothing is risky, as a plain test without
 * assertions is, unless it declares `#[ExpectNoAssertions]`.
 */
final class AssertionFreeFixture
{
    #[Test]
    #[Property(runs: 5, seed: 1, generators: 'ints')]
    public function assertsNothing(int $x): void
    {
        $x + 1;
    }

    #[Test]
    #[Property(runs: 5, seed: 1, generators: 'ints')]
    #[ExpectNoAssertions]
    public function declaresItAssertsNothing(int $x): void
    {
        $x + 1;
    }

    #[Test]
    #[Property(runs: 5, seed: 1, generators: 'ints')]
    public function asserts(int $x): void
    {
        Assert::true($x >= 1);
    }

    #[Test]
    #[Property(runs: 5, seed: 1, generators: 'ints')]
    public function assertsOnlyOnSomeRuns(int $x): void
    {
        if ($x > 5) {
            Assert::true($x > 5);
        }
    }

    /** @return array<string, ArbitraryInterface> */
    public static function ints(): array
    {
        return ['x' => Gen::intBetween(1, 10)];
    }
}
