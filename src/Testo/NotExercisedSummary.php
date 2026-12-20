<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\Testo;

use Rasuvaeff\PropertyTesting\Event\PropertyEvent;
use Rasuvaeff\PropertyTesting\Event\PropertyNotExercised;
use Rasuvaeff\PropertyTesting\PropertyListener;
use Testo\Common\EventListenerCollector;
use Testo\Event\TestSuite\TestSuiteFinished;

/**
 * Counts the properties core reports as {@see PropertyNotExercised} — a
 * `PROPERTY_PHASES` without the random phase met a property with no examples,
 * so it passed having checked nothing — and prints one line for all of them
 * when the test suite finishes, instead of one per property.
 *
 * Testo builds an interceptor per test, so the tally lives per event
 * collector: the first interceptor of a suite registers the flush, every
 * later one shares the count.
 *
 * @internal
 */
final class NotExercisedSummary implements PropertyListener
{
    /** @var array<int, array{EventListenerCollector, self}> */
    private static array $byCollector = [];

    /** @var array<string, string> The ids counted so far, keyed by themselves: a repeated property counts once. */
    private array $propertyIds = [];

    /**
     * @param \Closure(non-empty-string): void $sink Receives the summary line.
     */
    public function __construct(
        private readonly \Closure $sink,
    ) {}

    /**
     * The tally of the suite whose listeners `$events` collects; created, with
     * its flush on {@see TestSuiteFinished}, the first time a suite asks.
     *
     * @param \Closure(non-empty-string): void $sink
     */
    public static function of(EventListenerCollector $events, \Closure $sink): self
    {
        // The entry holds the collector, so its object id is never reused
        // while the entry exists.
        $id = spl_object_id($events);

        if (isset(self::$byCollector[$id])) {
            return self::$byCollector[$id][1];
        }

        $summary = new self($sink);
        $events->addListener(TestSuiteFinished::class, $summary->flush(...));
        self::$byCollector[$id] = [$events, $summary];

        return $summary;
    }

    /**
     * The line for `$count` unexercised properties; null when there are none.
     *
     * @return non-empty-string|null
     */
    public static function line(int $count): ?string
    {
        return match (true) {
            $count < 1 => null,
            $count === 1 => '1 property not exercised: PROPERTY_PHASES excludes random and it has no examples',
            default => sprintf('%d properties not exercised: PROPERTY_PHASES excludes random and they have no examples', $count),
        };
    }

    #[\Override]
    public function onEvent(PropertyEvent $event): void
    {
        if ($event instanceof PropertyNotExercised && $event->reason === PropertyNotExercised::REASON_NO_EXAMPLES) {
            $this->propertyIds[$event->propertyId] = $event->propertyId;
        }
    }

    /**
     * Hands the line for the properties counted so far to the sink and starts over.
     */
    public function flush(): void
    {
        $line = self::line(\count($this->propertyIds));
        $this->propertyIds = [];

        if ($line !== null) {
            ($this->sink)($line);
        }
    }
}
