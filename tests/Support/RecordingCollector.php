<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\Testo\Tests\Support;

use Testo\Common\EventListenerCollector;

final class RecordingCollector implements EventListenerCollector
{
    /** @var list<array{string, callable}> */
    public array $listeners = [];

    #[\Override]
    public function addListener(string $eventName, callable $callback, int $priority = 0): void
    {
        $this->listeners[] = [$eventName, $callback];
    }

    /**
     * Calls every listener registered for the event, without an event object:
     * the summary's flush does not read it.
     */
    public function fire(string $eventName): void
    {
        foreach ($this->listeners as [$name, $callback]) {
            if ($name === $eventName) {
                $callback();
            }
        }
    }
}
