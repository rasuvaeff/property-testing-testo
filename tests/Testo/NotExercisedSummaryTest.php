<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\Testo\Tests;

use Rasuvaeff\PropertyTesting\Event\PropertyNotExercised;
use Rasuvaeff\PropertyTesting\Event\PropertyStarted;
use Rasuvaeff\PropertyTesting\Testo\NotExercisedSummary;
use Rasuvaeff\PropertyTesting\Testo\Tests\Support\RecordingCollector;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Event\TestSuite\TestSuiteFinished;
use Testo\Test;

#[Test]
#[Covers(NotExercisedSummary::class)]
final class NotExercisedSummaryTest
{
    #[DataProvider('lineProvider')]
    public function wordsTheLineForTheCount(int $count, ?string $expected): void
    {
        Assert::same(NotExercisedSummary::line($count), $expected);
    }

    public static function lineProvider(): iterable
    {
        yield 'none' => [0, null];
        yield 'negative' => [-1, null];
        yield 'one' => [1, '1 property not exercised: PROPERTY_PHASES excludes random and it has no examples'];
        yield 'two' => [2, '2 properties not exercised: PROPERTY_PHASES excludes random and they have no examples'];
    }

    public function countsOnlyNotExercisedEventsAndPrintsOneLinePerFlush(): void
    {
        $lines = [];
        $summary = new NotExercisedSummary(static function (string $line) use (&$lines): void {
            $lines[] = $line;
        });

        $summary->onEvent(new PropertyNotExercised('A::a', PropertyNotExercised::REASON_NO_EXAMPLES));
        $summary->onEvent(new PropertyNotExercised('A::b', 'some-future-reason'));
        $summary->onEvent(new PropertyStarted('A::c', 1, 1));
        $summary->onEvent(new PropertyNotExercised('A::d', PropertyNotExercised::REASON_NO_EXAMPLES));
        $summary->onEvent(new PropertyNotExercised('A::d', PropertyNotExercised::REASON_NO_EXAMPLES));
        $summary->flush();
        $summary->flush();
        $summary->onEvent(new PropertyNotExercised('A::e', PropertyNotExercised::REASON_NO_EXAMPLES));
        $summary->flush();

        Assert::same($lines, [
            '2 properties not exercised: PROPERTY_PHASES excludes random and they have no examples',
            '1 property not exercised: PROPERTY_PHASES excludes random and it has no examples',
        ]);
    }

    public function oneTallyAndOneFlushListenerPerCollector(): void
    {
        $lines = [];
        $sink = static function (string $line) use (&$lines): void {
            $lines[] = $line;
        };
        $events = new RecordingCollector();
        $other = new RecordingCollector();

        $first = NotExercisedSummary::of($events, $sink);
        $second = NotExercisedSummary::of($events, $sink);
        $foreign = NotExercisedSummary::of($other, $sink);

        Assert::same($first, $second);
        Assert::true($first !== $foreign);
        Assert::same(count($events->listeners), 1);
        Assert::same($events->listeners[0][0], TestSuiteFinished::class);

        $first->onEvent(new PropertyNotExercised('A::a', PropertyNotExercised::REASON_NO_EXAMPLES));
        $events->fire(TestSuiteFinished::class);

        Assert::same($lines, ['1 property not exercised: PROPERTY_PHASES excludes random and it has no examples']);
    }
}
