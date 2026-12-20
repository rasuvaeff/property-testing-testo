<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\Testo;

use Rasuvaeff\PropertyTesting\AssumptionSkipped;
use Rasuvaeff\PropertyTesting\Runner\FailOnTrialExecutor;
use Rasuvaeff\PropertyTesting\Runner\TrialExecutor;
use Rasuvaeff\PropertyTesting\Runner\TrialOutcome;
use Testo\Assert;
use Testo\Assert\ExpectNoAssertions;
use Testo\Assert\State\Assertion\AssertionException;
use Testo\Assert\State\Expectation\ExpectationFailed;
use Testo\Codecov\Result\CoverageResult;
use Testo\Core\Context\TestInfo;
use Testo\Core\Context\TestResult;
use Testo\Core\Exception\CancelTest;
use Testo\Core\Exception\SkipTest;
use Testo\Core\Value\Status;

/**
 * Executes the property body through Testo's interceptor pipeline and folds
 * each {@see TestResult} into the engine's {@see TrialOutcome}: an
 * {@see AssumptionSkipped} failure is a discard, a per-run skip/cancel is a
 * skip (a discard the corpus does not prune on), a successful status passes,
 * and anything else — including anything the pipeline throws — is a failure.
 *
 * It also aggregates every run's result attributes. Downstream interceptors
 * attach per-run attributes to each run's TestResult — e.g. Testo's codecov
 * plugin stores its {@see CoverageResult} there. The aggregate result the
 * property reports must carry them, otherwise the property test vanishes from
 * per-test coverage and consumers like Infection never select it for mutants.
 * Two keys are combined rather than overwritten: coverage merges across runs
 * (each run reports only the lines it executed) and `duration` sums (the
 * reported time is the whole property's, not the last run's). Every other key
 * is last-write-wins.
 *
 * A body that throws never reaches Testo's `#[ExpectException]`: the terminal
 * handler turns the throw into this run's failed result before any outer
 * interceptor sees it, and the outer expectation would then judge the
 * aggregate. `Property::$throws` states the expectation where it is checked:
 * an expected class turns the failure into a pass — recorded as an assertion,
 * the way Testo's own expectation is — and a run that ends without it fails.
 *
 * It also remembers which passing runs were risky. Testo's
 * per-run assertion layer reports a run that contradicts the test's declared
 * intent — no assertion without `#[ExpectNoAssertions]`, or assertions with
 * it — as `Risky`; such a run is still a successful property check, but a
 * property is reported `Risky` as a whole when every passing run was — or,
 * under `#[ExpectNoAssertions]`, when any was: one asserting run already
 * makes the mark stale.
 *
 * @internal
 */
final class TestoTrialExecutor implements TrialExecutor
{
    private const DURATION = 'duration';

    /** @var array<non-empty-string, mixed> */
    private array $attributes = [];

    private int $runs = 0;

    private int $skipped = 0;

    private ?\Throwable $firstSkip = null;

    private int $passed = 0;

    private int $riskyPassed = 0;

    /**
     * @param \Closure(TestInfo): TestResult $next
     * @param ?class-string<\Throwable> $expectedExceptionClass
     * @param int $failOn PHP diagnostic levels that turn a run into an ErrorException.
     */
    public function __construct(
        private readonly TestInfo $info,
        private readonly \Closure $next,
        private readonly ?string $expectedExceptionClass = null,
        private readonly int $failOn = 0,
    ) {}

    #[\Override]
    public function execute(array $arguments): TrialOutcome
    {
        ++$this->runs;

        try {
            // Core's handler, around the pipeline call only: the throw it
            // raises must land in the catches below like any other failure.
            $result = FailOnTrialExecutor::guard(
                $this->failOn,
                fn(): TestResult => ($this->next)($this->info->with(arguments: array_values($arguments))),
            );
        } catch (AssumptionSkipped) {
            return TrialOutcome::discarded();
        } catch (SkipTest|CancelTest $skip) {
            // A skip raised from a lifecycle hook — `#[BeforeTest]` guarding a
            // missing dependency is the common case — never reaches the
            // terminal handler that turns a skip from the *body* into a
            // Status::Skipped result: the lifecycle interceptor runs the hooks
            // inside this closure and lets the throw travel. Folded into a
            // failure it falsified the property and shrank around the skip,
            // re-running the hook on every trial, while README promises a skip
            // from the body *or a hook* skips the run.
            return $this->skip($skip);
        } catch (\Throwable $failure) {
            // The pipeline below (a lifecycle hook, a downstream interceptor)
            // threw instead of reporting: that is this run's failure, and it
            // must reach the engine as one — escaping here would abort the
            // whole property with no counterexample.
            return $this->verdict($failure);
        }

        foreach (array_keys($result->attributes) as $key) {
            $this->attributes[$key] = $this->combine($this->attributes[$key] ?? null, $key, $result->attributes[$key]);
        }

        if ($result->failure instanceof AssumptionSkipped) {
            return TrialOutcome::discarded();
        }

        if ($result->status === Status::Skipped || $result->status === Status::Cancelled) {
            // A per-run skip or cancel asserted nothing; folding it into a pass
            // would report a green property that checked no input. It is a
            // discard — and remembered, so a property whose every run skipped
            // is reported as skipped rather than as one that gave up.
            return $this->skip($result->failure);
        }

        if ($result->status->isSuccessful()) {
            return $this->verdict(null);
        }

        if ($result->status === Status::Risky && $result->failure === null) {
            // Testo's per-run assertion layer marks an assertion-free body
            // risky. A completed body is still a successful property check;
            // the aggregate property result owns its final status.
            // Remembered as risky: a property whose every passing run was
            // risky is reported Risky as a whole.
            return $this->expectedExceptionClass === null ? $this->pass(risky: true) : $this->verdict(null);
        }

        // Failed, Error and Aborted: anything that is not a success is not
        // evidence the input passed.
        return $this->verdict($result->failure ?? new \RuntimeException(sprintf(
            'The run ended with status %s and no failure attached',
            $result->status->name,
        )));
    }

    /**
     * What one run's failure (or its absence) means to the engine once the
     * expected exception class, if any, has had its say.
     */
    private function verdict(?\Throwable $failure): TrialOutcome
    {
        if ($this->expectedExceptionClass === null) {
            return $failure instanceof \Throwable ? TrialOutcome::failed($failure) : $this->pass(risky: false);
        }

        if (!$failure instanceof \Throwable) {
            return TrialOutcome::failed(new \RuntimeException(sprintf(
                'Expected %s to be thrown, but it was not',
                $this->expectedExceptionClass,
            )));
        }

        // A failed assertion is the run's failure whatever class was
        // expected: `Assert` failures are ordinary exceptions, so a wide
        // `throws:` would otherwise match one and pass a falsified body.
        // The interceptor refuses such a class up front; this is the same
        // rule where the class was narrower than the failure's real type.
        if (!$failure instanceof $this->expectedExceptionClass || $failure instanceof AssertionException || $failure instanceof ExpectationFailed) {
            return TrialOutcome::failed($failure);
        }

        // Recorded on the test's assertion history, as Testo records its own
        // fulfilled expectation: a body whose only check is the throw would
        // otherwise come back Risky for asserting nothing. The instanceof
        // above has already proved it, so the value crosses as `mixed` —
        // the call is a record, not a proof, and Psalm 7 rejects a redundant
        // assert it can see through.
        /** @var mixed $thrown */
        $thrown = $failure;
        Assert::instanceOf($thrown, $this->expectedExceptionClass);

        // The fulfilled expectation is an assertion, so a run that throws is
        // risky exactly when the test declared it asserts nothing — the
        // verdict Testo gives its own expectation under that attribute.
        return $this->pass($this->declaresNoAssertions());
    }

    private function pass(bool $risky): TrialOutcome
    {
        ++$this->passed;

        if ($risky) {
            ++$this->riskyPassed;
        }

        return TrialOutcome::passed();
    }

    /**
     * Whether the passing runs so far make the property risky as a whole:
     * every one of them asserted nothing, or — under `#[ExpectNoAssertions]` —
     * any one of them asserted, contradicting the mark. With no passing run
     * at all — phases that skip the random one — there is no run to judge,
     * and the verdict stays the engine's.
     */
    public function passingRunsAreRisky(): bool
    {
        if ($this->passed === 0) {
            return false;
        }

        return $this->declaresNoAssertions() ? $this->riskyPassed > 0 : $this->riskyPassed === $this->passed;
    }

    private function declaresNoAssertions(): bool
    {
        return $this->info->getAttribute(ExpectNoAssertions::class) !== null;
    }

    /**
     * Records one skipped run — from the body, where the terminal handler
     * reports it as a status, or from a hook, where it arrives as a throw —
     * and reports it to the engine as a skip.
     *
     * A skip, not a plain discard: the engine counts both the same everywhere
     * but the corpus phase, where a discard means the recorded input left the
     * property's domain and the entry is pruned. A skip says nothing about the
     * input, so reporting one as a discard let a machine without the
     * dependency the body guards against delete the counterexample for every
     * machine that has it.
     */
    private function skip(?\Throwable $reported): TrialOutcome
    {
        ++$this->skipped;
        $this->firstSkip ??= $reported;

        return TrialOutcome::skipped();
    }

    /**
     * Whether every run so far was skipped or cancelled (and there was one):
     * the property as a whole is then a skipped test, not a failed one.
     */
    public function everyRunSkipped(): bool
    {
        return $this->runs > 0 && $this->skipped === $this->runs;
    }

    /**
     * What the first skipped run reported, when it reported anything.
     */
    public function firstSkip(): ?\Throwable
    {
        return $this->firstSkip;
    }

    /**
     * Folds one run's attribute value onto the carried one. Coverage merges so
     * no run's lines are lost; `duration` sums to the whole property's time;
     * everything else keeps the latest value.
     */
    private function combine(mixed $carried, string $key, mixed $value): mixed
    {
        if ($carried instanceof CoverageResult && $value instanceof CoverageResult) {
            return $carried->merge($value);
        }

        if ($key === self::DURATION && is_int($carried) && is_int($value)) {
            return $carried + $value;
        }

        return $value;
    }

    /**
     * The attributes of every executed run, merged in execution order.
     *
     * @return array<non-empty-string, mixed>
     */
    public function attributes(): array
    {
        return $this->attributes;
    }
}
