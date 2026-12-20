<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\Testo\Tests;

use Internal\Path;
use Psr\EventDispatcher\EventDispatcherInterface;
use Rasuvaeff\PropertyTesting\AssumptionSkipped;
use Rasuvaeff\PropertyTesting\Classify;
use Rasuvaeff\PropertyTesting\CounterExample;
use Rasuvaeff\PropertyTesting\CoverageViolationException;
use Rasuvaeff\PropertyTesting\DeadlineExceededException;
use Rasuvaeff\PropertyTesting\Event\PropertyEvent;
use Rasuvaeff\PropertyTesting\Event\PropertyStarted;
use Rasuvaeff\PropertyTesting\Event\RunStarted;
use Rasuvaeff\PropertyTesting\ExampleViolationException;
use Rasuvaeff\PropertyTesting\GaveUpException;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\Property;
use Rasuvaeff\PropertyTesting\PropertyListener;
use Rasuvaeff\PropertyTesting\PropertyViolationException;
use Rasuvaeff\PropertyTesting\RegressionViolationException;
use Rasuvaeff\PropertyTesting\Runner\DeadlineExceeded;
use Rasuvaeff\PropertyTesting\Runner\FilesystemCorpus;
use Rasuvaeff\PropertyTesting\Runner\PropertyRunner;
use Rasuvaeff\PropertyTesting\Runner\RegressionFailed;
use Rasuvaeff\PropertyTesting\Runner\TimeBudgetExceeded;
use Rasuvaeff\PropertyTesting\Target;
use Rasuvaeff\PropertyTesting\Testo\PropertyInterceptor;
use Rasuvaeff\PropertyTesting\Testo\TestoTrialExecutor;
use Rasuvaeff\PropertyTesting\Testo\Tests\Support\CollectingListener;
use Rasuvaeff\PropertyTesting\Testo\Tests\Support\Env;
use Rasuvaeff\PropertyTesting\Testo\Tests\Support\RecordingCollector;
use Rasuvaeff\PropertyTesting\TimeBudgetExceededException;
use Testo\Application\Internal\MessengerHub;
use Testo\Assert;
use Testo\Assert\ExpectNoAssertions;
use Testo\Assert\State\Assertion\AssertionException;
use Testo\Assert\State\Expectation\ExpectationFailed;
use Testo\Codecov\Covers;
use Testo\Codecov\Result\CoverageResult;
use Testo\Common\Messenger;
use Testo\Core\Context\CaseInfo;
use Testo\Core\Context\Identity\SuiteIdentity;
use Testo\Core\Context\TestInfo;
use Testo\Core\Context\TestResult;
use Testo\Core\Definition\CaseDefinition;
use Testo\Core\Definition\TestDefinition;
use Testo\Core\Exception\CancelTest;
use Testo\Core\Exception\SkipTest;
use Testo\Core\Log\Level;
use Testo\Core\Log\Message;
use Testo\Core\Value\CaseInstance;
use Testo\Core\Value\Status;
use Testo\Data\DataProvider;
use Testo\ErrorHandler\WithoutErrorHandler;
use Testo\Event\TestSuite\TestSuiteFinished;
use Testo\Lifecycle\AfterTest;
use Testo\Lifecycle\BeforeTest;
use Testo\Test;

#[Test]
#[Covers(PropertyInterceptor::class)]
#[Covers(PropertyRunner::class)]
#[Covers(TestoTrialExecutor::class)]
#[Covers(DeadlineExceeded::class)]
#[Covers(TimeBudgetExceeded::class)]
#[Covers(RegressionFailed::class)]
#[Covers(CoverageViolationException::class)]
final class PropertyInterceptorTest
{
    /** @var \Closure(): void */
    private \Closure $restoreCorpusEnv;

    /**
     * Any `PROPERTY_*` exported by the developer or the CI job would otherwise
     * reach every test here, and each of them rewrites something this suite
     * asserts on: `PROPERTY_DB` makes the interceptor replay and record a
     * corpus the assertions know nothing about (a falsification becomes a
     * `RegressionViolationException`, and corpus events join the pinned event
     * order), while `PROPERTY_RUNS`, `PROPERTY_SEED`, `PROPERTY_EDGE_CASES`
     * and the rest change the counts, seeds and messages being pinned. Tests
     * that want one set it themselves, after this.
     */
    #[BeforeTest]
    public function isolateFromAnAmbientCorpus(): void
    {
        $this->restoreCorpusEnv = Env::isolateProperty();
    }

    #[AfterTest]
    public function restoreTheAmbientCorpus(): void
    {
        ($this->restoreCorpusEnv)();
    }

    public function passesEveryRunAndReportsPassed(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $calls = 0;
        $next = static function (TestInfo $info) use (&$calls): TestResult {
            ++$calls;
            $value = $info->arguments[0];

            Assert::true($value >= 1 && $value <= 10);

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        Assert::same($calls, 5);
        Assert::same($result->status, Status::Passed);
    }

    public function usesConventionMethodWhenGeneratorsNameIsOmitted(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $calls = 0;
        $next = static function (TestInfo $info) use (&$calls): TestResult {
            ++$calls;

            return new TestResult(info: $info, status: Status::Passed);
        };

        $interceptor->runTest($this->info(ConventionStub::class, 'check'), $next);

        Assert::same($calls, 3);
    }

    public function resolvesAnArrayCallableProvider(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static function (TestInfo $info): TestResult {
            Assert::same($info->arguments[0], 7);

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(ArrayCallableStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
    }

    public function resolvesAStringCallableProvider(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static function (TestInfo $info): TestResult {
            Assert::same($info->arguments[0], 7);

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(StringCallableStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
    }

    public function resolvesAnInvokableProvider(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static function (TestInfo $info): TestResult {
            Assert::same($info->arguments[0], 8);

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(InvokableCallableStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
    }

    public function resolvesCallableExamplesBeforeRandomRuns(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $seen = [];
        $next = static function (TestInfo $info) use (&$seen): TestResult {
            $seen[] = $info->arguments[0];

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(CallableExamplesStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
        Assert::same($seen, [7, 8]);
    }

    public function resolvesInvokableExamplesBeforeRandomRuns(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $seen = [];
        $next = static function (TestInfo $info) use (&$seen): TestResult {
            $seen[] = $info->arguments[0];

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(InvokableCallableExamplesStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
        Assert::same($seen, [8, 8]);
    }

    public function localGeneratorMethodWinsOverGlobalFunction(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static function (TestInfo $info): TestResult {
            Assert::same($info->arguments[0], 9);

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(GlobalFunctionCollisionStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
    }

    public function localExamplesMethodWinsOverGlobalFunction(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $seen = [];
        $next = static function (TestInfo $info) use (&$seen): TestResult {
            $seen[] = $info->arguments[0];

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(ExamplesGlobalFunctionCollisionStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
        Assert::same($seen, [41, 8]);
    }

    /**
     * A property that cannot be set up is reported as this test's error, with
     * the reason as its failure — not thrown through the pipeline, where Testo
     * would wrap it into an aborted run with the message buried in `previous`.
     */
    private function misconfiguration(string $class, string $method = 'check'): \InvalidArgumentException
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);

        $result = $interceptor->runTest($this->info($class, $method), $next);

        Assert::same($result->status, Status::Error);
        Assert::instanceOf($result->failure, \InvalidArgumentException::class);

        return $result->failure;
    }

    public function aNonCallableArrayProviderIsThisTestsErrorNotAnAbortedPipeline(): void
    {
        // `[Provider::class, 'missingMethod']` is not a callable. The attribute
        // keeps it as written — Testo instantiates the attribute before this
        // interceptor runs, and a constructor that threw would come back as
        // Status::Aborted with "Error during test execution pipeline." on top
        // and the reason buried in `previous`.
        $e = $this->misconfiguration(NonCallableArrayProviderStub::class);

        Assert::string($e->getMessage())
            ->contains('Property "check" references generators provider [')
            ->contains('SharedCallableProvider", "missingMethod"] which is not a callable');
    }

    /**
     * The attribute is a data holder; a value the engine would refuse is
     * reported by the interceptor, naming the property, instead of aborting
     * the pipeline from the attribute's constructor.
     */
    #[DataProvider('invalidAttributeValuesProvider')]
    public function anInvalidAttributeValueIsThisTestsErrorNamingTheProperty(string $stub, string $reason): void
    {
        $e = $this->misconfiguration($stub);

        Assert::same($e->getMessage(), '#[Property] on "check" cannot be set up: ' . $reason);
    }

    public static function invalidAttributeValuesProvider(): iterable
    {
        yield 'runs: 0' => [ZeroRunsStub::class, 'runs must be greater than or equal to 1'];
        yield 'maxShrinks: -1' => [NegativeMaxShrinksStub::class, 'maxShrinks must be greater than or equal to 0'];
        yield 'maxDiscards: -1' => [NegativeMaxDiscardsStub::class, 'maxDiscards must be greater than or equal to 0'];
        yield 'timeoutMs: 0' => [ZeroTimeoutStub::class, 'timeoutMs must be greater than or equal to 1 millisecond'];
        yield 'budgetMs: 0' => [ZeroBudgetStub::class, 'budgetMs must be greater than or equal to 1 millisecond'];
        yield 'shrinkBudgetMs: 0' => [ZeroShrinkBudgetStub::class, 'shrinkBudgetMs must be greater than or equal to 1 millisecond'];
        yield 'exhaustiveBudget: 0' => [ZeroExhaustiveBudgetStub::class, 'exhaustiveBudget must be greater than or equal to 1'];
        yield 'flakyReplays: -1' => [NegativeFlakyReplaysStub::class, 'flakyReplays must be greater than or equal to 0'];
        yield 'searchRuns: -1' => [NegativeSearchRunsStub::class, 'searchRuns must be greater than or equal to 0'];
        yield 'failOn: -1' => [NegativeFailOnStub::class, 'failOn must be greater than or equal to 0'];
        yield 'path without seed' => [PathWithoutSeedStub::class, 'path replays a recorded descent and requires the seed it was recorded with'];
        yield 'throws: not a Throwable' => [ThrowsNonThrowableStub::class, 'throws names "stdClass", which is not a Throwable'];
        yield 'throws: a class a failed assertion is an instance of' => [ThrowsExceptionStub::class, 'throws names "Exception", which a failed assertion is an instance of — a falsified body would pass; name the exception the body throws'];
        yield 'throws: LogicException, the assertion base' => [ThrowsLogicExceptionStub::class, 'throws names "LogicException", which a failed assertion is an instance of — a falsified body would pass; name the exception the body throws'];
    }

    public function anAttributePathWithoutAnAttributeSeedIsRefusedEvenWhenTheEnvironmentSeeds(): void
    {
        // PROPERTY_SEED replays a whole suite; the path describes one run and
        // needs the seed that run had, which only the attribute can pin.
        $restore = Env::setMany(['PROPERTY_SEED' => '7']);

        try {
            $e = $this->misconfiguration(PathWithoutSeedStub::class);

            Assert::string($e->getMessage())->contains('requires the seed it was recorded with');
        } finally {
            $restore();
        }
    }

    public function throwsPassesARunThatEndsWithTheExpectedException(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $runs = 0;
        $next = static function (TestInfo $info) use (&$runs): TestResult {
            ++$runs;

            // What Testo's terminal handler returns for a body that threw.
            return new TestResult(info: $info, status: Status::Error, failure: new \DomainException('as expected'));
        };

        $result = $interceptor->runTest($this->info(ThrowsStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
        Assert::same($runs, 5);
    }

    public function aPropertyWhoseEveryRunIsRiskyIsReportedRisky(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Risky);

        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        Assert::same($result->status, Status::Risky);
        Assert::null($result->failure);
    }

    public function aPropertyWithOneAssertingRunIsReportedPassed(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $runs = 0;
        $next = static function (TestInfo $info) use (&$runs): TestResult {
            ++$runs;

            return new TestResult(info: $info, status: $runs === 3 ? Status::Passed : Status::Risky);
        };

        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
    }

    public function oneAssertingRunUnderExpectNoAssertionsIsReportedRisky(): void
    {
        // Under the attribute a run that asserts is Risky per run; one is
        // enough to make the mark stale for the whole property.
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $runs = 0;
        $next = static function (TestInfo $info) use (&$runs): TestResult {
            ++$runs;

            return new TestResult(info: $info, status: $runs === 3 ? Status::Risky : Status::Passed);
        };
        $info = $this->info(PassingStub::class, 'check')->withAttribute(ExpectNoAssertions::class, new ExpectNoAssertions());

        $result = $interceptor->runTest($info, $next);

        Assert::same($result->status, Status::Risky);
    }

    public function expectNoAssertionsWithNoAssertingRunIsReportedPassed(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);
        $info = $this->info(PassingStub::class, 'check')->withAttribute(ExpectNoAssertions::class, new ExpectNoAssertions());

        $result = $interceptor->runTest($info, $next);

        Assert::same($result->status, Status::Passed);
    }

    public function throwsUnderExpectNoAssertionsIsReportedRisky(): void
    {
        // The fulfilled expectation is an assertion: declaring none
        // contradicts it, as Testo's own expectation under the attribute.
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Error, failure: new \DomainException('as expected'));
        $info = $this->info(ThrowsStub::class, 'check')->withAttribute(ExpectNoAssertions::class, new ExpectNoAssertions());

        $result = $interceptor->runTest($info, $next);

        Assert::same($result->status, Status::Risky);
    }

    public function throwsAcceptsASubclassOfTheExpectedException(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $subclass = new class ('narrower') extends \DomainException {};
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Error, failure: $subclass);

        $result = $interceptor->runTest($this->info(ThrowsStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
    }

    public function throwsFailsARunThatReturnsWithoutThrowing(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);

        $result = $interceptor->runTest($this->info(ThrowsStub::class, 'check'), $next);

        Assert::same($result->status, Status::Failed);
        Assert::instanceOf($result->failure, PropertyViolationException::class);
        $cause = $result->failure->getCounterExample()->failure;
        Assert::instanceOf($cause, \RuntimeException::class);
        Assert::same($cause->getMessage(), 'Expected DomainException to be thrown, but it was not');
        // The input that did not throw is a counterexample and shrinks like any other.
        Assert::same($result->failure->getCounterExample()->shrunkArguments['x'], 1);
    }

    public function throwsFailsARunThatEndsWithAnotherException(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $other = new \LogicException('not the one');
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Error, failure: $other);

        $result = $interceptor->runTest($this->info(ThrowsStub::class, 'check'), $next);

        Assert::same($result->status, Status::Failed);
        Assert::instanceOf($result->failure, PropertyViolationException::class);
        Assert::same($result->failure->getCounterExample()->failure, $other);
    }

    public function throwsPassesARunWhosePipelineThrewTheExpectedException(): void
    {
        // A hook or a downstream interceptor that throws reaches the executor
        // as a throw rather than as a result; the expectation reads the same.
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static function (TestInfo $info): TestResult {
            throw new \DomainException('from a hook');
        };

        $result = $interceptor->runTest($this->info(ThrowsStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
    }

    public function throwsLeavesASkippedRunSkipped(): void
    {
        // A skip is the environment's verdict about the run, never a pass
        // earned by throwing — and a DomainException-expecting property whose
        // every run skipped is a skipped test.
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Skipped, failure: new SkipTest('no database'));

        $result = $interceptor->runTest($this->info(ThrowsStub::class, 'check'), $next);

        Assert::same($result->status, Status::Skipped);
    }

    public function throwsLeavesAnAssumeDiscardADiscard(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $runs = 0;
        $next = static function (TestInfo $info) use (&$runs): TestResult {
            ++$runs;

            return $runs === 1
                ? new TestResult(info: $info, status: Status::Error, failure: new AssumptionSkipped('not this one'))
                : new TestResult(info: $info, status: Status::Error, failure: new \DomainException('as expected'));
        };

        $result = $interceptor->runTest($this->info(ThrowsStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
        // Five successful checks plus the one discard.
        Assert::same($runs, 6);
    }

    public function aNonStaticProviderWithoutATestCaseInstanceNamesItself(): void
    {
        // getClosure(null) on an instance method is a ValueError, which reads
        // as an internal failure rather than as the fixable mistake it is.
        $e = $this->misconfiguration(InstanceProviderStub::class);

        Assert::string($e->getMessage())->contains('"provide"');
        Assert::string($e->getMessage())->contains('is not static and has no test-case instance');
        Assert::string($e->getMessage())->contains('make it static');
    }

    public function aProviderCalledWithTheWrongArityIsThisTestsErrorNamingTheProperty(): void
    {
        $e = $this->misconfiguration(WrongArityProviderStub::class);

        Assert::string($e->getMessage())->contains('#[Property] on "check" cannot be set up: ');
        Assert::instanceOf($e->getPrevious(), \TypeError::class);
    }

    public function aProviderRaisingAValueErrorIsThisTestsErrorNamingTheProperty(): void
    {
        $e = $this->misconfiguration(ValueErrorProviderStub::class);

        Assert::same($e->getMessage(), '#[Property] on "check" cannot be set up: bad range');
        Assert::instanceOf($e->getPrevious(), \ValueError::class);
    }

    public function aNonStaticProviderRunsOnTheTestCaseInstance(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);

        $result = $interceptor->runTest(
            $this->infoWithInstance(InstanceProviderStub::class, 'check', new InstanceProviderStub()),
            $next,
        );

        Assert::same($result->status, Status::Passed);
    }

    public function generatorsThatDoNotReturnAnArrayAreRefusedByName(): void
    {
        $e = $this->misconfiguration(NonArrayGeneratorsStub::class);

        Assert::string($e->getMessage())->contains('Generators method "provide" must return an array, got string');
    }

    public function generatorsThatReturnSomethingElseThanAnArbitraryAreRefusedByKey(): void
    {
        $e = $this->misconfiguration(NonArbitraryGeneratorsStub::class);

        Assert::string($e->getMessage())->contains('must return array<string, ArbitraryInterface>, got int for key "x"');
    }

    public function examplesThatAreNotIterableAreRefusedByName(): void
    {
        $e = $this->misconfiguration(NonIterableExamplesStub::class);

        Assert::string($e->getMessage())->contains('Examples method "checkExamples" must return an iterable, got int');
    }

    public function aDataProviderCombinedWithAPropertyIsAnError(): void
    {
        // The provider's set would be overwritten by the generated arguments,
        // and every set would share one corpus entry.
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);
        $info = $this->info(PassingStub::class, 'check')->with(arguments: [7]);

        $result = $interceptor->runTest($info, $next);

        Assert::same($result->status, Status::Error);
        Assert::instanceOf($result->failure, \InvalidArgumentException::class);
        Assert::string($result->failure->getMessage())->contains('cannot be combined with a data provider');
    }

    public function aPropertyOnAFunctionBasedCaseIsAnError(): void
    {
        // Without a declaring class there are no generators/examples
        // conventions and no corpus id; running the function once without
        // arguments and passing would be the silent version of "unsupported".
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);
        $function = #[Property(runs: 1)] static function (int $value): void {};
        $info = new TestInfo(
            name: 'closureCase',
            caseInfo: new CaseInfo(
                definition: new CaseDefinition(name: 'Stub', type: 'test', file: Path::create(__FILE__)),
                suiteIdentity: new SuiteIdentity('Unit'),
            ),
            testDefinition: new TestDefinition(reflection: new \ReflectionFunction($function)),
        );

        $result = $interceptor->runTest($info, $next);

        Assert::same($result->status, Status::Error);
        Assert::instanceOf($result->failure, \InvalidArgumentException::class);
        Assert::string($result->failure->getMessage())->contains('must be methods of a test case class');
    }

    public function reportsAnUnresolvableGeneratorsProviderAsAnError(): void
    {
        Assert::string($this->misconfiguration(MissingCallableGeneratorsStub::class)->getMessage())
            ->contains('generators provider "definitelyNotACallable123"')
            ->contains('neither a method on');
    }

    public function reportsAnUnresolvableExamplesProviderAsAnError(): void
    {
        Assert::string($this->misconfiguration(MissingCallableExamplesStub::class)->getMessage())
            ->contains('examples provider "definitelyNotACallable123"')
            ->contains('neither a method on');
    }

    public function falsifiesAndShrinksToMinimalCounterexample(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        // Property fails iff x > 50; the generator always produces such values,
        // so the first run is the original counterexample and shrinking lands on
        // the smallest value in range that still fails (51).
        $next = static fn(TestInfo $info): TestResult => $info->arguments[0] > 50
            ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('x>50'))
            : new TestResult(info: $info, status: Status::Passed);

        $result = $interceptor->runTest($this->info(FalsifyingStub::class, 'check'), $next);

        Assert::same($result->status, Status::Failed);
        Assert::instanceOf($result->failure, PropertyViolationException::class);

        $counterExample = $result->failure->getCounterExample();
        Assert::same($counterExample->shrunkArguments['x'], 51);
        Assert::same($counterExample->originalArguments['x'] > 50, expected: true);
        Assert::same($counterExample->runsBeforeFailure, 0);
        // Every accepted step is a trial (rejected candidates add more).
        Assert::true($counterExample->shrinkTrials >= $counterExample->shrinkSteps);
        Assert::true($counterExample->shrinkTrials >= 1);
    }

    public function reportsTheFailureOfTheShrunkCounterexampleNotTheOriginal(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        // The failure message encodes the failing value, so the reported failure
        // reveals which run it came from. Shrinking drives x to 51, and the
        // reported failure must be that minimal run's, not the original draw's.
        $next = static fn(TestInfo $info): TestResult => $info->arguments[0] > 50
            ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('failed at ' . $info->arguments[0]))
            : new TestResult(info: $info, status: Status::Passed);

        $result = $interceptor->runTest($this->info(FalsifyingStub::class, 'check'), $next);

        Assert::instanceOf($result->failure, PropertyViolationException::class);

        $counterExample = $result->failure->getCounterExample();
        Assert::same($counterExample->shrunkArguments['x'], 51);
        Assert::true($counterExample->shrinkSteps >= 1);
        Assert::instanceOf($counterExample->failure, \RuntimeException::class);
        Assert::string($counterExample->failure->getMessage())->contains('failed at 51');
    }

    public function shrinksTheFailingParameterInAMultiParameterProperty(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        // Fails iff the SECOND parameter exceeds 50, regardless of the first.
        // Shrinking must drive `b` to its minimal failing value (51) without
        // scrambling the positional arguments (the union-operator bug fed `a`
        // into `b`'s position, so `b` never shrank).
        $next = static fn(TestInfo $info): TestResult => $info->arguments[1] > 50
            ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('b>50'))
            : new TestResult(info: $info, status: Status::Passed);

        $result = $interceptor->runTest($this->info(MultiParamFalsifyingStub::class, 'check'), $next);

        Assert::same($result->status, Status::Failed);
        Assert::instanceOf($result->failure, PropertyViolationException::class);

        $counterExample = $result->failure->getCounterExample();
        Assert::same($counterExample->shrunkArguments['b'], 51);
        Assert::same($counterExample->shrunkArguments['a'], 0);
        Assert::true($counterExample->shrinkSteps >= 1);
    }


    public function mappedGeneratorShrinksThroughTheSourceDomain(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        // Values are doubled ints; fails iff x > 50. The minimal even value that
        // still fails is 52 — reachable only by shrinking the source int (26)
        // and re-applying the mapping. Pre-2.0 map() reported the original
        // counterexample unshrunk.
        $next = static fn(TestInfo $info): TestResult => $info->arguments[0] > 50
            ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('x>50'))
            : new TestResult(info: $info, status: Status::Passed);

        $result = $interceptor->runTest($this->info(MappedFalsifyingStub::class, 'check'), $next);

        Assert::instanceOf($result->failure, PropertyViolationException::class);
        Assert::same($result->failure->getCounterExample()->shrunkArguments['x'], 52);
        // Reaching 52 requires rejecting candidates (50 and below pass), so the
        // trial count strictly exceeds the accepted steps.
        $counterExample = $result->failure->getCounterExample();
        Assert::true($counterExample->shrinkTrials > $counterExample->shrinkSteps);
    }

    public function flatMapGeneratorShrinksTheDependentValue(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        // The dependent value m lies in [0, n]; fails iff m > 3, so the minimal
        // failing value is 4 regardless of how the source n shrinks.
        $next = static fn(TestInfo $info): TestResult => $info->arguments[0] > 3
            ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('m>3'))
            : new TestResult(info: $info, status: Status::Passed);

        $result = $interceptor->runTest($this->info(FlatMapFalsifyingStub::class, 'check'), $next);

        Assert::instanceOf($result->failure, PropertyViolationException::class);
        Assert::same($result->failure->getCounterExample()->shrunkArguments['x'], 4);
    }

    public function drawnValueFalsifiesAndShrinksToItsMinimum(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        // The body draws from [51, 100] and fails for every drawn value, so the
        // minimal still-failing draw is the range's lower bound, 51.
        $next = static function (TestInfo $info): TestResult {
            $value = Gen::draw(Gen::intBetween(51, 100));

            return $value > 50
                ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('draw>50'))
                : new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(DrawFalsifyingStub::class, 'check'), $next);

        Assert::same($result->status, Status::Failed);
        Assert::instanceOf($result->failure, PropertyViolationException::class);

        $counterExample = $result->failure->getCounterExample();
        Assert::true($counterExample->originalArguments['draw#1'] > 50);
        Assert::same($counterExample->shrunkArguments['draw#1'], 51);
    }

    public function shrinksParametersAndDrawsTogether(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        // Both the parameter (from [11, 100]) and the draw (from [6, 50]) satisfy
        // the failure condition on every run; shrinking must minimise both to
        // their lower bounds independently.
        $next = static function (TestInfo $info): TestResult {
            $n = $info->arguments[0];
            $drawn = Gen::draw(Gen::intBetween(6, 50));

            return ($n > 10 && $drawn > 5)
                ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('n>10 && drawn>5'))
                : new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(ParamAndDrawFalsifyingStub::class, 'check'), $next);

        Assert::instanceOf($result->failure, PropertyViolationException::class);

        $counterExample = $result->failure->getCounterExample();
        Assert::same($counterExample->shrunkArguments['n'], 11);
        Assert::same($counterExample->shrunkArguments['draw#1'], 6);
    }

    public function acceptedPrefixShrinkTruncatesTheTape(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        // The body draws $n values and the property always fails. Shrinking
        // drives n to its minimum (2); replaying the shorter run drops the
        // now-unused tail draws from the tape, and the remaining draws shrink
        // to 0 through their own trees.
        $next = static function (TestInfo $info): TestResult {
            $n = $info->arguments[0];

            for ($i = 0; $i < $n; ++$i) {
                Gen::draw(Gen::intBetween(0, 100));
            }

            return new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('always fails'));
        };

        $result = $interceptor->runTest($this->info(DrawCountStub::class, 'check'), $next);

        Assert::instanceOf($result->failure, PropertyViolationException::class);

        $counterExample = $result->failure->getCounterExample();
        Assert::same($counterExample->shrunkArguments['n'], 2);
        Assert::same($counterExample->shrunkArguments['draw#1'], 0);
        Assert::same($counterExample->shrunkArguments['draw#2'], 0);
        Assert::false(array_key_exists('draw#3', $counterExample->shrunkArguments));
    }

    public function drawsAreReproducibleForAFixedSeed(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static function (TestInfo $info): TestResult {
            $value = Gen::draw(Gen::intBetween(51, 100));

            return $value > 50
                ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('draw>50'))
                : new TestResult(info: $info, status: Status::Passed);
        };

        $first = $interceptor->runTest($this->info(DrawFalsifyingStub::class, 'check'), $next);
        $second = $interceptor->runTest($this->info(DrawFalsifyingStub::class, 'check'), $next);

        Assert::instanceOf($first->failure, PropertyViolationException::class);
        Assert::instanceOf($second->failure, PropertyViolationException::class);
        Assert::same($first->failure->getCounterExample()->originalArguments, $second->failure->getCounterExample()->originalArguments);
        Assert::same($first->failure->getCounterExample()->shrunkArguments, $second->failure->getCounterExample()->shrunkArguments);
    }

    public function maxShrinksZeroDisablesDrawShrinking(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static function (TestInfo $info): TestResult {
            Gen::draw(Gen::intBetween(51, 100));

            return new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('always fails'));
        };

        $result = $interceptor->runTest($this->info(DrawMaxShrinksDisabledStub::class, 'check'), $next);

        Assert::instanceOf($result->failure, PropertyViolationException::class);

        $counterExample = $result->failure->getCounterExample();
        Assert::same($counterExample->shrinkSteps, 0);
        Assert::same($counterExample->shrunkArguments, $counterExample->originalArguments);
        // The cap engages before the first candidate runs, so nothing is tried.
        Assert::same($counterExample->shrinkTrials, 0);
    }

    public function examplesMayDrawValues(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $calls = 0;
        $next = static function (TestInfo $info) use (&$calls): TestResult {
            ++$calls;
            $value = Gen::draw(Gen::intBetween(1, 10));

            Assert::true($value >= 1 && $value <= 10);

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(DrawExampleStub::class, 'check'), $next);

        // One pinned example plus two random runs, all drawing successfully.
        Assert::same($calls, 3);
        Assert::same($result->status, Status::Passed);
    }

    public function flatMapCounterexampleIsReproducibleForAFixedSeed(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => $info->arguments[0] > 3
            ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('m>3'))
            : new TestResult(info: $info, status: Status::Passed);

        $first = $interceptor->runTest($this->info(FlatMapFalsifyingStub::class, 'check'), $next);
        $second = $interceptor->runTest($this->info(FlatMapFalsifyingStub::class, 'check'), $next);

        Assert::instanceOf($first->failure, PropertyViolationException::class);
        Assert::instanceOf($second->failure, PropertyViolationException::class);
        Assert::same($first->failure->getCounterExample()->originalArguments, $second->failure->getCounterExample()->originalArguments);
        Assert::same($first->failure->getCounterExample()->shrunkArguments, $second->failure->getCounterExample()->shrunkArguments);
    }

    public function fixedSeedReproducesTheSameCounterexample(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => $info->arguments[0] > 50
            ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('x>50'))
            : new TestResult(info: $info, status: Status::Passed);

        $first = $interceptor->runTest($this->info(FalsifyingStub::class, 'check'), $next);
        $second = $interceptor->runTest($this->info(FalsifyingStub::class, 'check'), $next);

        Assert::instanceOf($first->failure, PropertyViolationException::class);
        Assert::instanceOf($second->failure, PropertyViolationException::class);
        Assert::same($first->failure->getCounterExample()->seed, $second->failure->getCounterExample()->seed);
        Assert::same($first->failure->getCounterExample()->originalArguments, $second->failure->getCounterExample()->originalArguments);
        Assert::same($first->failure->getCounterExample()->shrunkArguments, $second->failure->getCounterExample()->shrunkArguments);
    }

    public function discardedRunsBeforeFailureAreTrackedSeparately(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $calls = 0;
        $next = static function (TestInfo $info) use (&$calls): TestResult {
            ++$calls;

            if ($calls === 1) {
                return new TestResult(info: $info, status: Status::Error, failure: new AssumptionSkipped());
            }

            return new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('boom'));
        };

        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        Assert::instanceOf($result->failure, PropertyViolationException::class);

        $counterExample = $result->failure->getCounterExample();
        Assert::same($counterExample->runsBeforeFailure, 0);
        Assert::same($counterExample->discards, 1);
    }

    public function warnsAndGivesUpWhenEveryRunIsDiscarded(): void
    {
        $messenger = $this->createMessenger();
        $interceptor = new PropertyInterceptor($messenger);
        $next = static fn(TestInfo $info): TestResult => new TestResult(
            info: $info,
            status: Status::Error,
            failure: new AssumptionSkipped(),
        );

        $result = $interceptor->runTest($this->info(DiscardBudgetStub::class, 'check'), $next);
        $messages = $messenger->getMessages()->channel(Messenger::CHANNEL_STDERR);

        Assert::same($result->status, Status::Failed);
        Assert::instanceOf($result->failure, GaveUpException::class);
        Assert::same($result->failure->requiredRuns, 5);
        Assert::same($result->failure->successfulRuns, 0);
        Assert::same($result->failure->discardedRuns, 4);
        Assert::same($result->failure->attempts, 4);
        Assert::same($result->failure->maxDiscards, 3);
        Assert::same(count($messages), 1);
        Assert::string($messages[0]->content)->contains('discarded 4 of 4 attempt(s)');
    }

    public function defaultDiscardBudgetIsTenTimesTheRequiredRuns(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $calls = 0;
        $next = static function (TestInfo $info) use (&$calls): TestResult {
            ++$calls;

            return new TestResult(info: $info, status: Status::Error, failure: new AssumptionSkipped());
        };

        $result = $interceptor->runTest($this->info(DefaultDiscardBudgetStub::class, 'check'), $next);

        Assert::instanceOf($result->failure, GaveUpException::class);
        Assert::same($result->failure->maxDiscards, 10);
        Assert::same($result->failure->discardedRuns, 11);
        Assert::same($calls, 11);
    }

    public function discardsRunsViaAssumeWithoutCountingAsFailure(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $calls = 0;
        // Discard the first run, pass the rest: a discarded run is neither a
        // failure nor a check, and the surviving checks keep the property green.
        $next = static function (TestInfo $info) use (&$calls): TestResult {
            ++$calls;

            if ($calls === 1) {
                return new TestResult(info: $info, status: Status::Error, failure: new AssumptionSkipped());
            }

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
        Assert::same($calls, 6);
    }

    public function mergesCoverageAcrossRunsInsteadOfKeepingTheLast(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $calls = 0;
        $next = static function (TestInfo $info) use (&$calls): TestResult {
            ++$calls;

            return new TestResult(
                info: $info,
                status: Status::Passed,
                attributes: [CoverageResult::class => CoverageResult::fromRawData(["/run{$calls}.php" => [1 => 1]])],
            );
        };

        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        $coverage = $result->attributes[CoverageResult::class];
        Assert::instanceOf($coverage, CoverageResult::class);
        // Five runs, five distinct files: the aggregate is the union, not the
        // last run's single file.
        Assert::same(count($coverage->files), 5);
    }

    public function aNonCoverageValueUnderTheCoverageKeyFallsThroughToLastWrite(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $calls = 0;
        // The merge only runs when both sides are a CoverageResult; a later run
        // storing something else under the same key must not call merge() on it.
        $next = static function (TestInfo $info) use (&$calls): TestResult {
            ++$calls;
            $value = $calls === 5 ? 'replaced' : CoverageResult::fromRawData(["/run{$calls}.php" => [1 => 1]]);

            return new TestResult(info: $info, status: Status::Passed, attributes: [CoverageResult::class => $value]);
        };

        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        Assert::same($result->attributes[CoverageResult::class], 'replaced');
    }

    public function sumsDurationAcrossRunsInsteadOfKeepingTheLast(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => new TestResult(
            info: $info,
            status: Status::Passed,
            attributes: ['duration' => 10],
        );

        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        // Five runs at 10ms each: the reported duration is the property's total.
        Assert::same($result->attributes['duration'], 50);
    }

    public function aNonIntDurationValueFallsThroughToLastWrite(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $calls = 0;
        // duration only sums when both sides are int; a non-int under the key
        // must fall through rather than be added to the running total.
        $next = static function (TestInfo $info) use (&$calls): TestResult {
            ++$calls;

            return new TestResult(info: $info, status: Status::Passed, attributes: ['duration' => $calls === 5 ? 'x' : 10]);
        };

        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        Assert::same($result->attributes['duration'], 'x');
    }

    public function aNonIntCarriedDurationFallsThroughToLastWrite(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $calls = 0;
        // The running total must be an int too: once a non-int lands under the
        // key, the next int replaces it rather than being added to a string.
        $next = static function (TestInfo $info) use (&$calls): TestResult {
            ++$calls;

            return new TestResult(info: $info, status: Status::Passed, attributes: ['duration' => $calls === 1 ? 'x' : 10]);
        };

        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        // run1 'x' (stored), run2 combines a string carry with int → last-write
        // 10, runs 3-5 sum → 40.
        Assert::same($result->attributes['duration'], 40);
    }

    public function anAllSkippedPropertyIsASkippedTest(): void
    {
        // Every run skipped (`SkipTest` from the body or a hook): the property
        // checked nothing, and that is the test being skipped — not "narrow the
        // generators", which is what an exhausted discard budget would say.
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $skip = new SkipTest('no redis here');
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Skipped, failure: $skip);

        $result = $interceptor->runTest($this->info(DiscardBudgetStub::class, 'check'), $next);

        Assert::same($result->status, Status::Skipped);
        Assert::same($result->failure, $skip);
    }

    public function aPartlySkippedPropertyGivesUpOnTheSkipBudget(): void
    {
        // Skipped on every run but one: not a skipped test, because one run
        // checked. The skipped runs exhaust their own budget before the
        // required checks are made — that is a give-up, not a skip, and since
        // core 0.9 the counters say which budget it was, so the message can
        // name the environment instead of advising narrower generators.
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $calls = 0;
        $next = static function (TestInfo $info) use (&$calls): TestResult {
            ++$calls;

            return new TestResult(info: $info, status: $calls === 2 ? Status::Passed : Status::Skipped);
        };

        $result = $interceptor->runTest($this->info(DiscardBudgetStub::class, 'check'), $next);

        Assert::same($result->status, Status::Failed);
        Assert::instanceOf($result->failure, GaveUpException::class);
        Assert::same($result->failure->attempts, 5);
        Assert::same($result->failure->successfulRuns, 1);
        Assert::same($result->failure->skippedRuns, 4);
        Assert::same($result->failure->discardedRuns, 0);
        Assert::true($result->failure->exhaustedBySkips);
    }

    public function aRunThatEndsAbortedIsAFailureNotAPass(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Aborted);

        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        Assert::same($result->status, Status::Failed);
        Assert::instanceOf($result->failure, PropertyViolationException::class);
        Assert::string((string) $result->failure->getCounterExample()->failure?->getMessage())->contains('status Aborted');
    }

    public function aHookThatSkipsSkipsThePropertyInsteadOfFalsifyingIt(): void
    {
        // The lifecycle interceptor sits inside this closure (order PHP_INT_MAX)
        // and runs `#[BeforeTest]` before delegating, so a SkipTest it raises
        // never reaches the terminal handler that turns a skip from the body
        // into a Status::Skipped result — it arrives here as a throw. Folded
        // into a failure it falsified the property and shrank around the skip;
        // README promises a skip from the body *or a hook* skips the run.
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $skip = new SkipTest('no redis here');
        $next = static function (TestInfo $info) use ($skip): TestResult {
            throw $skip;
        };

        $result = $interceptor->runTest($this->info(DiscardBudgetStub::class, 'check'), $next);

        Assert::same($result->status, Status::Skipped);
        Assert::same($result->failure, $skip);
    }

    public function aSkippedRunIsReportedToTheEngineAsASkipNotAPlainDiscard(): void
    {
        // The engine counts both the same everywhere but the corpus phase,
        // where a discard means "the recorded input left the domain" and the
        // entry is pruned. A skip says nothing about the input, so reporting
        // one as a discard let a machine without the dependency delete the
        // counterexample for every machine that has it.
        $executor = new TestoTrialExecutor(
            $this->info(PassingStub::class, 'check'),
            static function (TestInfo $info): TestResult {
                throw new SkipTest('no redis here');
            },
        );

        $outcome = $executor->execute(['x' => 1]);

        Assert::true($outcome->isSkipped());
        Assert::true($outcome->isDiscarded());
    }

    public function failOnTurnsAMatchingDiagnosticIntoATrialFailure(): void
    {
        $executor = new TestoTrialExecutor(
            $this->info(PassingStub::class, 'check'),
            static function (TestInfo $info): TestResult {
                trigger_error('diagnostic from input', E_USER_WARNING);

                return new TestResult(info: $info, status: Status::Passed);
            },
            failOn: E_USER_WARNING,
        );

        $outcome = $executor->execute(['x' => 7]);

        Assert::true($outcome->isFailed());
        Assert::instanceOf($outcome->failure, \ErrorException::class);
        Assert::same($outcome->failure?->getMessage(), 'diagnostic from input');
        Assert::same($outcome->failure?->getSeverity(), E_USER_WARNING);
    }

    public function failOnLeavesSuppressedDiagnosticsSuppressed(): void
    {
        $executor = new TestoTrialExecutor(
            $this->info(PassingStub::class, 'check'),
            static function (TestInfo $info): TestResult {
                @trigger_error('suppressed diagnostic', E_USER_WARNING);

                return new TestResult(info: $info, status: Status::Passed);
            },
            failOn: E_USER_WARNING,
        );

        Assert::true($executor->execute(['x' => 7])->isPassed());
    }

    public function failOnDelegatesANonMatchingDiagnosticToThePreviousHandler(): void
    {
        $seen = [];
        // A legal handler may return any value; the installed one must hand PHP a bool.
        $previous = static function (int $severity, string $message) use (&$seen): int {
            $seen[] = [$severity, $message];

            return 1;
        };
        set_error_handler($previous);

        try {
            $executor = new TestoTrialExecutor(
                $this->info(PassingStub::class, 'check'),
                static function (TestInfo $info): TestResult {
                    trigger_error('not watched', E_USER_NOTICE);

                    return new TestResult(info: $info, status: Status::Passed);
                },
                failOn: E_USER_WARNING,
            );

            $outcome = $executor->execute(['x' => 7]);
        } finally {
            restore_error_handler();
        }

        Assert::true($outcome->isPassed());
        Assert::same($seen, [[E_USER_NOTICE, 'not watched']]);
    }

    /**
     * Opted out of Testo's error-handler plugin, so no handler sits below the
     * adapter's one: a non-matching diagnostic goes to PHP's own handling, which
     * records it for error_get_last(). Silenced with @ to keep it off the output.
     */
    #[WithoutErrorHandler]
    public function failOnLeavesANonMatchingDiagnosticToPhpWithoutAPreviousHandler(): void
    {
        $executor = new TestoTrialExecutor(
            $this->info(PassingStub::class, 'check'),
            static function (TestInfo $info): TestResult {
                @trigger_error('left to PHP', E_USER_NOTICE);

                return new TestResult(info: $info, status: Status::Passed);
            },
            failOn: E_USER_WARNING,
        );

        error_clear_last();
        $outcome = $executor->execute(['x' => 7]);

        Assert::true($outcome->isPassed());
        Assert::same(error_get_last()['message'] ?? null, 'left to PHP');
    }

    public function anAssumptionThrownByTheBodyDiscardsTheRun(): void
    {
        $executor = new TestoTrialExecutor(
            $this->info(PassingStub::class, 'check'),
            static function (TestInfo $info): TestResult {
                throw new AssumptionSkipped('not this input');
            },
        );

        $outcome = $executor->execute(['x' => 1]);

        Assert::true($outcome->isDiscarded());
        Assert::false($outcome->isSkipped());
        Assert::false($outcome->isFailed());
    }

    public function aRiskyRunWithoutAFailureIsASuccessfulCheck(): void
    {
        $executor = new TestoTrialExecutor(
            $this->info(PassingStub::class, 'check'),
            static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Risky),
        );

        Assert::true($executor->execute(['x' => 1])->isPassed());
    }

    /**
     * The executor's half of #61: the interceptor refuses a class the
     * assertion failure is an instance of, and the executor holds the same
     * line for one it was handed anyway — a failed `Assert` is the run's
     * failure, never the expected throw.
     */
    #[DataProvider('assertionFailureProvider')]
    public function aFailedAssertIsNeverTheExpectedThrow(\Throwable $failure): void
    {
        $executor = new TestoTrialExecutor(
            $this->info(PassingStub::class, 'check'),
            static function (TestInfo $info) use ($failure): TestResult {
                throw $failure;
            },
            \LogicException::class,
        );

        $outcome = $executor->execute(['x' => 1]);

        Assert::true($outcome->isFailed());
        Assert::same($outcome->failure, $failure);
    }

    public static function assertionFailureProvider(): iterable
    {
        yield 'an assertion' => [new AssertionException('1', 'is exactly `2`', '', 'expected `2`, got `1`', '')];
        yield 'an expectation' => [new ExpectationFailed('an exception is thrown', '', 'nothing was thrown', '')];
    }

    public function aHookThatCancelsSkipsThePropertyToo(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $cancel = new CancelTest('cancelled');
        $next = static function (TestInfo $info) use ($cancel): TestResult {
            throw $cancel;
        };

        $result = $interceptor->runTest($this->info(DiscardBudgetStub::class, 'check'), $next);

        Assert::same($result->status, Status::Skipped);
        Assert::same($result->failure, $cancel);
    }

    public function aHookThatSkipsOnlySomeRunsGivesUpOnTheSkipBudget(): void
    {
        // Not every run skipped, so this is not a skipped test: the skipped
        // runs spend the skip budget, and DiscardBudgetStub's budget of 3 runs
        // out. A hook's skip reaches the engine exactly like the body's, down
        // to which counter carries it.
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $calls = 0;
        $next = static function (TestInfo $info) use (&$calls): TestResult {
            if (++$calls !== 2) {
                throw new SkipTest('flaky environment');
            }

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(DiscardBudgetStub::class, 'check'), $next);

        Assert::same($result->status, Status::Failed);
        Assert::instanceOf($result->failure, GaveUpException::class);
        Assert::same($result->failure->attempts, 5);
        Assert::same($result->failure->successfulRuns, 1);
        Assert::same($result->failure->skippedRuns, 4);
        Assert::same($result->failure->discardedRuns, 0);
        Assert::true($result->failure->exhaustedBySkips);
    }

    public function aHookThatThrowsIsTheRunsFailureNotAnAbortedProperty(): void
    {
        // A BeforeTest hook (or any downstream interceptor) that throws must
        // reach the engine as this run's failure and be shrunk like any other.
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static function (TestInfo $info): TestResult {
            throw new \LogicException('setUp exploded');
        };

        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        Assert::same($result->status, Status::Failed);
        Assert::instanceOf($result->failure, PropertyViolationException::class);
        Assert::instanceOf($result->failure->getCounterExample()->failure, \LogicException::class);
    }

    public function anAllCancelledPropertyIsASkippedTest(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Cancelled);

        $result = $interceptor->runTest($this->info(DiscardBudgetStub::class, 'check'), $next);

        Assert::same($result->status, Status::Skipped);
        Assert::null($result->failure);
    }

    public function passesThroughWhenMethodHasNoPropertyAttribute(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $called = false;
        $next = static function (TestInfo $info) use (&$called): TestResult {
            $called = true;

            return new TestResult(info: $info, status: Status::Passed);
        };

        $interceptor->runTest($this->info(PlainStub::class, 'check'), $next);

        Assert::true($called);
    }

    public function reportsAnErrorWhenGeneratorsMethodIsMissing(): void
    {
        $this->misconfiguration(MissingGeneratorMethodStub::class);
    }

    public function reportsAnErrorWhenGeneratorMissingForAParameter(): void
    {
        $this->misconfiguration(MissingParameterGeneratorStub::class);
    }

    public function maxShrinksCapsTheNumberOfAcceptedShrinkSteps(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        // The property fails for every input, so without a cap shrinking would
        // accept one step per parameter (two). maxShrinks=1 stops after the first.
        $next = static fn(TestInfo $info): TestResult => new TestResult(
            info: $info,
            status: Status::Failed,
            failure: new \RuntimeException('always fails'),
        );

        $result = $interceptor->runTest($this->info(MaxShrinksCapStub::class, 'check'), $next);

        Assert::instanceOf($result->failure, PropertyViolationException::class);

        $counterExample = $result->failure->getCounterExample();
        Assert::same($counterExample->shrinkSteps, 1);

        // Exactly one accepted step changes exactly one parameter.
        $changed = 0;
        foreach ($counterExample->originalArguments as $name => $original) {
            if ($counterExample->shrunkArguments[$name] !== $original) {
                ++$changed;
            }
        }
        Assert::same($changed, 1);
    }

    public function maxShrinksZeroDisablesShrinking(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => new TestResult(
            info: $info,
            status: Status::Failed,
            failure: new \RuntimeException('always fails'),
        );

        $result = $interceptor->runTest($this->info(MaxShrinksDisabledStub::class, 'check'), $next);

        Assert::instanceOf($result->failure, PropertyViolationException::class);

        $counterExample = $result->failure->getCounterExample();
        Assert::same($counterExample->shrinkSteps, 0);
        Assert::same($counterExample->shrunkArguments, $counterExample->originalArguments);
        // The cap engages before the first candidate runs, so nothing is tried.
        Assert::same($counterExample->shrinkTrials, 0);
    }

    public function envPropertyRunsOverridesTheAttributeRunCount(): void
    {
        $restoreEnv = Env::set('PROPERTY_RUNS', '3');

        try {
            $interceptor = new PropertyInterceptor($this->createMessenger());
            $calls = 0;
            $next = static function (TestInfo $info) use (&$calls): TestResult {
                ++$calls;

                return new TestResult(info: $info, status: Status::Passed);
            };

            // PassingStub declares runs: 5; the env var forces 3.
            $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

            Assert::same($calls, 3);
        } finally {
            $restoreEnv();
        }
    }

    public function envPropertySeedSuppliesTheSeedWhenTheAttributeOmitsIt(): void
    {
        $restoreEnv = Env::set('PROPERTY_SEED', '777');

        try {
            $interceptor = new PropertyInterceptor($this->createMessenger());
            $next = static fn(TestInfo $info): TestResult => $info->arguments[0] > 50
                ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('x>50'))
                : new TestResult(info: $info, status: Status::Passed);

            $result = $interceptor->runTest($this->info(NoSeedFalsifyingStub::class, 'check'), $next);

            Assert::instanceOf($result->failure, PropertyViolationException::class);
            Assert::same($result->failure->getCounterExample()->seed, 777);
        } finally {
            $restoreEnv();
        }
    }

    public function attributeSeedWinsOverTheEnvironmentSeed(): void
    {
        $restoreEnv = Env::set('PROPERTY_SEED', '777');

        try {
            $interceptor = new PropertyInterceptor($this->createMessenger());
            $next = static fn(TestInfo $info): TestResult => new TestResult(
                info: $info,
                status: Status::Failed,
                failure: new \RuntimeException('always'),
            );

            // FalsifyingStub declares seed: 1, which must win over the env seed.
            $result = $interceptor->runTest($this->info(FalsifyingStub::class, 'check'), $next);

            Assert::instanceOf($result->failure, PropertyViolationException::class);
            Assert::same($result->failure->getCounterExample()->seed, 1);
        } finally {
            $restoreEnv();
        }
    }

    public function shrinkOffReportsTheCounterexampleAsGenerated(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => $info->arguments[0] >= 100
            ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('x>=100'))
            : new TestResult(info: $info, status: Status::Passed);

        $result = $interceptor->runTest($this->info(ShrinkOffStub::class, 'check'), $next);

        Assert::instanceOf($result->failure, PropertyViolationException::class);
        $example = $result->failure->getCounterExample();
        Assert::same($example->originalArguments, $example->shrunkArguments);
        Assert::same($example->shrinkSteps, 0);
    }

    public function phasesWithoutRandomNeverReachTheGenerators(): void
    {
        // The property below would be falsified by the first random draw (the
        // generator never yields -1); with only Examples and Corpus in the
        // list, that phase never happens and only the example runs.
        $dir = $this->tempStorageDir();
        $restoreEnv = Env::set('PROPERTY_DB', $dir);
        $calls = 0;
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static function (TestInfo $info) use (&$calls): TestResult {
            ++$calls;

            return $info->arguments[0] === -1
                ? new TestResult(info: $info, status: Status::Passed)
                : new TestResult(
                    info: $info,
                    status: Status::Failed,
                    failure: new \RuntimeException('would fail on any generated input'),
                );
        };

        try {
            $result = $interceptor->runTest($this->info(ExamplesAndCorpusOnlyStub::class, 'check'), $next);
        } finally {
            $restoreEnv();
            $this->cleanupDir($dir);
        }

        Assert::same($result->status, Status::Passed);
        Assert::same($calls, 1);
    }

    public function envPropertyPhasesOverridesTheAttribute(): void
    {
        // The environment dials the suite: a CI gate cuts the random phase out
        // of a property that asks for it in its attribute.
        $restoreEnv = Env::set('PROPERTY_PHASES', 'examples,corpus');

        try {
            $interceptor = new PropertyInterceptor($this->createMessenger());
            $next = static fn(TestInfo $info): TestResult => new TestResult(
                info: $info,
                status: Status::Failed,
                failure: new \RuntimeException('would fail on any input'),
            );

            $result = $interceptor->runTest($this->info(FalsifyingStub::class, 'check'), $next);

            Assert::same($result->status, Status::Passed);
        } finally {
            $restoreEnv();
        }
    }

    public function unexercisedPropertiesAreSummedUpInOneLineWhenTheSuiteFinishes(): void
    {
        // PROPERTY_PHASES without random on properties with no examples: each
        // passes having checked nothing, and the suite says so once, not once
        // per property, on the channel the other diagnostics use. A property
        // run twice (a repeat) counts once.
        $restoreEnv = Env::set('PROPERTY_PHASES', 'examples,corpus');
        $messenger = $this->createMessenger();
        $events = new RecordingCollector();
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);

        try {
            foreach ([FalsifyingStub::class, FalsifyingStub::class, UnseededStub::class, ExamplesAndCorpusOnlyStub::class] as $stub) {
                $result = (new PropertyInterceptor($messenger, events: $events))->runTest($this->info($stub, 'check'), $next);
                Assert::same($result->status, Status::Passed);
            }
        } finally {
            $restoreEnv();
        }

        Assert::same(count($messenger->getMessages()->channel(Messenger::CHANNEL_STDERR)), 0);

        $events->fire(TestSuiteFinished::class);

        $messages = $messenger->getMessages()->channel(Messenger::CHANNEL_STDERR);
        Assert::same(count($messages), 1);
        Assert::same($messages[0]->content, '2 properties not exercised: PROPERTY_PHASES excludes random and they have no examples');
        Assert::same($messages[0]->level, Level::Warning);
    }

    public function phasesPinnedWithoutRandomOnAPropertyWithoutExamplesIsThisTestsError(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);

        $result = $interceptor->runTest($this->info(PinnedPhasesWithoutExamplesStub::class, 'check'), $next);

        Assert::same($result->status, Status::Error);
        Assert::instanceOf($result->failure, \InvalidArgumentException::class);
        Assert::string($result->failure->getMessage())->contains('runs without Phase::Random but declares no examples');
    }

    /**
     * Only the engine's up-front refusal becomes this test's error: the same
     * exception class thrown by a listener still aborts the run.
     */
    #[DataProvider('listenerInvalidArgumentProvider')]
    public function anInvalidArgumentFromAListenerStillPropagates(string $stub, ?string $phases): void
    {
        $restoreEnv = Env::set('PROPERTY_PHASES', $phases);
        $listener = new class implements PropertyListener {
            #[\Override]
            public function onEvent(PropertyEvent $event): void
            {
                throw new \InvalidArgumentException('listener refused');
            }
        };
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);

        try {
            (new PropertyInterceptor($this->createMessenger(), listeners: [$listener]))->runTest($this->info($stub, 'check'), $next);
            Assert::fail('The listener exception was swallowed');
        } catch (\InvalidArgumentException $e) {
            Assert::same($e->getMessage(), 'listener refused');
        } finally {
            $restoreEnv();
        }
    }

    public static function listenerInvalidArgumentProvider(): iterable
    {
        yield 'random phase on' => [UnseededStub::class, null];
        yield 'phases from the environment' => [UnseededStub::class, 'examples,corpus'];
        yield 'pinned phases with examples' => [ExamplesAndCorpusOnlyStub::class, null];
    }

    public function envPropertyPhasesIgnoresSpacingAndCase(): void
    {
        $restoreEnv = Env::set('PROPERTY_PHASES', ' Examples , CORPUS ');

        try {
            $interceptor = new PropertyInterceptor($this->createMessenger());
            $next = static fn(TestInfo $info): TestResult => new TestResult(
                info: $info,
                status: Status::Failed,
                failure: new \RuntimeException('would fail on any input'),
            );

            $result = $interceptor->runTest($this->info(FalsifyingStub::class, 'check'), $next);

            Assert::same($result->status, Status::Passed);
        } finally {
            $restoreEnv();
        }
    }

    public function envPropertyPhasesRejectsAnUnknownStage(): void
    {
        $restoreEnv = Env::set('PROPERTY_PHASES', 'examples,rundom');

        try {
            Assert::same(
                $this->misconfiguration(PassingStub::class)->getMessage(),
                'PROPERTY_PHASES must be a comma-separated list of examples, corpus, random, shrink, got "rundom"',
            );
        } finally {
            $restoreEnv();
        }
    }

    public function derandomizeMakesAnUnseededPropertyRepeatItself(): void
    {
        // The seed is what the knob decides, and PropertyStarted reports the
        // one the engine ran with — comparing generated values would also pass
        // for a generator that ignored its seed.
        Assert::same(
            $this->resolvedSeed(DerandomizedStub::class),
            $this->resolvedSeed(DerandomizedStub::class),
        );
    }

    public function withoutDerandomizeAnUnseededPropertyDrawsAFreshSeed(): void
    {
        // The other half: without the knob the two runs draw independent seeds,
        // so the assertion above is about derandomization rather than a
        // degenerate generator.
        Assert::false($this->resolvedSeed(UnseededStub::class) === $this->resolvedSeed(UnseededStub::class));
    }

    public function envPropertyDerandomizeOverridesTheAttribute(): void
    {
        $restoreEnv = Env::set('PROPERTY_DERANDOMIZE', '1');

        try {
            Assert::same(
                $this->resolvedSeed(UnseededStub::class),
                $this->resolvedSeed(UnseededStub::class),
            );
        } finally {
            $restoreEnv();
        }
    }

    public function envPropertyDerandomizeZeroLeavesTheSuiteRandom(): void
    {
        $restoreEnv = Env::set('PROPERTY_DERANDOMIZE', '0');

        try {
            Assert::false(
                $this->resolvedSeed(UnseededStub::class) === $this->resolvedSeed(UnseededStub::class),
            );
        } finally {
            $restoreEnv();
        }
    }

    public function envPropertyPathReplaysTheRecordedDescent(): void
    {
        $failing = static fn(TestInfo $info): TestResult => $info->arguments[0] >= 100
            ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('x>=100'))
            : new TestResult(info: $info, status: Status::Passed);

        $interceptor = new PropertyInterceptor($this->createMessenger());
        $first = $interceptor->runTest($this->info(ShrinkPathStub::class, 'check'), $failing);
        Assert::instanceOf($first->failure, PropertyViolationException::class);

        $path = $first->failure->getCounterExample()->path;
        Assert::false($path === '');

        $restoreEnv = Env::set('PROPERTY_PATH', $path);

        try {
            $replayed = $interceptor->runTest($this->info(ShrinkPathStub::class, 'check'), $failing);

            Assert::instanceOf($replayed->failure, PropertyViolationException::class);
            Assert::same($replayed->failure->getCounterExample()->path, $path);
            Assert::same(
                $replayed->failure->getCounterExample()->shrunkArguments,
                $first->failure->getCounterExample()->shrunkArguments,
            );
            // A path is followed, not searched for: one body execution per
            // recorded step instead of one per candidate tried. The trial count
            // is what fails if the variable is ignored, since a deterministic
            // search reproduces the same path anyway.
            Assert::true(
                $replayed->failure->getCounterExample()->shrinkTrials
                    < $first->failure->getCounterExample()->shrinkTrials,
            );
        } finally {
            $restoreEnv();
        }
    }

    public function envPropertyPathWithoutASeedIsRefusedInsteadOfSilentlyDoingNothing(): void
    {
        // The engine refuses a path without a seed and the attribute refuses
        // its own combination, but neither sees this one: the adapter draws a
        // random seed for an unseeded property, so the engine is handed a seed
        // and stays quiet while the path describes a descent of a run that
        // never happened. AGENTS promises the engine rejects a path that would
        // be a silent no-op — here it cannot, so the adapter must.
        $restoreEnv = Env::set('PROPERTY_PATH', 'x:0');

        try {
            $e = $this->misconfiguration(NoSeedFalsifyingStub::class);

            Assert::string($e->getMessage())->contains('PROPERTY_PATH replays one recorded descent');
            Assert::string($e->getMessage())->contains('set PROPERTY_SEED too');
        } finally {
            $restoreEnv();
        }
    }

    public function envPropertyPathIsAcceptedOnceTheSeedIsPinnedByTheEnvironment(): void
    {
        // PROPERTY_SEED pins the run the path was recorded against, so the
        // replay is reproducible and the refusal above must not fire.
        $failing = static fn(TestInfo $info): TestResult => $info->arguments[0] >= 100
            ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('x>=100'))
            : new TestResult(info: $info, status: Status::Passed);

        $interceptor = new PropertyInterceptor($this->createMessenger());
        $restoreEnv = Env::setMany(['PROPERTY_SEED' => '4242', 'PROPERTY_PATH' => null]);

        try {
            $first = $interceptor->runTest($this->info(NoSeedShrinkPathStub::class, 'check'), $failing);
            Assert::instanceOf($first->failure, PropertyViolationException::class);
            $path = $first->failure->getCounterExample()->path;
            Assert::false($path === '');

            $restorePath = Env::set('PROPERTY_PATH', $path);

            try {
                $replayed = $interceptor->runTest($this->info(NoSeedShrinkPathStub::class, 'check'), $failing);

                Assert::instanceOf($replayed->failure, PropertyViolationException::class);
                Assert::same($replayed->failure->getCounterExample()->path, $path);
            } finally {
                $restorePath();
            }
        } finally {
            $restoreEnv();
        }
    }

    public function shrinkBudgetIsAcceptedByTheEngine(): void
    {
        // Generous budget: this pins the wiring, not the timing.
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);

        $result = $interceptor->runTest($this->info(ShrinkBudgetStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
    }

    public function edgeCasesOffKeepsBoundaryValuesOutOfTheRun(): void
    {
        // The knob's whole purpose: a property that cannot use the edges would
        // otherwise throw away one run in five.
        Assert::same($this->edgesSeen(NoEdgeCasesStub::class), 0);
    }

    public function byDefaultTheBoundaryValuesAreStillGenerated(): void
    {
        Assert::true($this->edgesSeen(EdgeCasesStub::class) > 10);
    }

    public function envPropertyEdgeCasesOverridesTheAttribute(): void
    {
        $restoreEnv = Env::set('PROPERTY_EDGE_CASES', 'none');

        try {
            Assert::same($this->edgesSeen(EdgeCasesStub::class), 0);
        } finally {
            $restoreEnv();
        }
    }

    public function envPropertyEdgeCasesIgnoresSpacingAndCase(): void
    {
        $restoreEnv = Env::set('PROPERTY_EDGE_CASES', '  NONE  ');

        try {
            Assert::same($this->edgesSeen(EdgeCasesStub::class), 0);
        } finally {
            $restoreEnv();
        }
    }

    public function envPropertyEdgeCasesCanTurnThemBackOn(): void
    {
        $restoreEnv = Env::set('PROPERTY_EDGE_CASES', 'mixin');

        try {
            Assert::true($this->edgesSeen(NoEdgeCasesStub::class) > 10);
        } finally {
            $restoreEnv();
        }
    }

    public function envPropertyEdgeCasesRejectsAnUnknownValue(): void
    {
        $restoreEnv = Env::set('PROPERTY_EDGE_CASES', 'sometimes');

        try {
            Assert::same($this->misconfiguration(PassingStub::class)->getMessage(), 'PROPERTY_EDGE_CASES must be one of mixin, none, got "sometimes"');
        } finally {
            $restoreEnv();
        }
    }

    /**
     * How many of $stub's runs generated an in-range boundary value.
     *
     * @param class-string $stub
     */
    private function edgesSeen(string $stub): int
    {
        $listener = new CollectingListener();
        $interceptor = new PropertyInterceptor($this->createMessenger(), listeners: [$listener]);
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);

        $interceptor->runTest($this->info($stub, 'check'), $next);

        $edges = 0;

        foreach ($listener->events as $event) {
            if ($event instanceof RunStarted && in_array($event->arguments['x'] ?? null, [0, 1, -1, -1_000_000, 1_000_000], strict: true)) {
                ++$edges;
            }
        }

        return $edges;
    }

    /**
     * The seed the engine ran $stub with, as PropertyStarted reports it — the
     * one observable that says what a seed knob decided.
     *
     * @param class-string $stub
     */
    private function resolvedSeed(string $stub): int
    {
        $listener = new CollectingListener();
        $interceptor = new PropertyInterceptor($this->createMessenger(), listeners: [$listener]);
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);

        $interceptor->runTest($this->info($stub, 'check'), $next);

        foreach ($listener->events as $event) {
            if ($event instanceof PropertyStarted) {
                return $event->seed;
            }
        }

        Assert::fail('No PropertyStarted event was recorded');
    }

    public function rejectsNonNumericPropertyRuns(): void
    {
        $restoreEnv = Env::set('PROPERTY_RUNS', 'abc');

        try {
            Assert::same($this->misconfiguration(PassingStub::class)->getMessage(), 'PROPERTY_RUNS must be a positive integer, got "abc"');
        } finally {
            $restoreEnv();
        }
    }

    public function rejectsNonNumericPropertySeed(): void
    {
        $restoreEnv = Env::set('PROPERTY_SEED', 'abc');

        try {
            Assert::same($this->misconfiguration(NoSeedFalsifyingStub::class)->getMessage(), 'PROPERTY_SEED must be an integer, got "abc"');
        } finally {
            $restoreEnv();
        }
    }

    public function reportsClassificationDistributionAfterPassingRuns(): void
    {
        $messenger = $this->createMessenger();
        $interceptor = new PropertyInterceptor($messenger);
        $next = static function (TestInfo $info): TestResult {
            Classify::label('checked');

            return new TestResult(info: $info, status: Status::Passed);
        };

        // PassingStub runs 5 times; every run records 'checked'.
        $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);
        // STDERR, like the discard warning: Testo drops a STDOUT message below
        // -v unless the whole run is one passing test, which hid the
        // distribution from every real suite.
        $messages = $messenger->getMessages()->channel(Messenger::CHANNEL_STDERR);

        Assert::same(count($messenger->getMessages()->channel(Messenger::CHANNEL_STDOUT)), 0);
        Assert::same(count($messages), 1);
        Assert::string($messages[0]->content)->contains('checked 100% (5/5)');
    }

    public function coverageRequirementMetKeepsThePropertyPassing(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static function (TestInfo $info): TestResult {
            Classify::cover(condition: true, label: 'hit', minPercent: 50.0);

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
    }

    public function coverageRequirementUnmetFailsThePassingProperty(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        // Every run passes, but the required label never occurs: the pass is
        // vacuous and must be reported as a failure.
        $next = static function (TestInfo $info): TestResult {
            Classify::cover(condition: false, label: 'never', minPercent: 10.0);

            return (new TestResult(info: $info, status: Status::Passed))
                ->withAttribute('per-run', 'kept');
        };

        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        Assert::same($result->status, Status::Failed);
        Assert::instanceOf($result->failure, CoverageViolationException::class);
        Assert::string($result->failure->getMessage())->contains('"never" 0.0% < required 10.0% (0/5)');
        Assert::same($result->getAttribute('per-run'), 'kept');
    }

    public function coverageIsExactAtTheRequiredBoundary(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $calls = 0;
        // PassingStub runs 5 times; the label occurs on exactly 2 of 5 runs
        // (40%). A requirement of exactly 40% is met (strictly-below fails).
        $next = static function (TestInfo $info) use (&$calls): TestResult {
            ++$calls;
            Classify::cover($calls <= 2, 'sometimes', 40.0);

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
    }

    public function coverageIgnoresDiscardedRunsInTheDenominator(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $calls = 0;
        // Three attempts are discarded, then all five required successful checks
        // carry the label => 100% of checks.
        $next = static function (TestInfo $info) use (&$calls): TestResult {
            ++$calls;

            if ($calls <= 3) {
                return new TestResult(info: $info, status: Status::Error, failure: new AssumptionSkipped());
            }

            Classify::cover(condition: true, label: 'hit', minPercent: 90.0);

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
        Assert::same($calls, 8);
    }

    public function coverageWithoutAnySuccessfulRunFails(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        // Every run is discarded but a requirement was registered: there is no
        // evidence the labelled case is reachable, so the property must fail.
        $next = static function (TestInfo $info): TestResult {
            Classify::cover(condition: true, label: 'unreached', minPercent: 10.0);

            return new TestResult(info: $info, status: Status::Error, failure: new AssumptionSkipped());
        };

        $result = $interceptor->runTest($this->info(DiscardBudgetStub::class, 'check'), $next);

        Assert::same($result->status, Status::Failed);
        Assert::instanceOf($result->failure, GaveUpException::class);
        Assert::same($result->failure->successfulRuns, 0);
    }

    public function falsificationWinsOverCoverage(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        // A falsified property reports the counterexample, not the coverage.
        $next = static function (TestInfo $info): TestResult {
            Classify::cover(condition: false, label: 'never', minPercent: 10.0);

            return new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('boom'));
        };

        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        Assert::instanceOf($result->failure, PropertyViolationException::class);
    }

    public function coverageRequirementsDoNotLeakIntoTheNextProperty(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        // First property falsifies with a registered requirement (which is
        // never assessed); the next property without cover() must pass.
        $failing = static function (TestInfo $info): TestResult {
            Classify::cover(condition: false, label: 'leftover', minPercent: 99.0);

            return new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('boom'));
        };
        $interceptor->runTest($this->info(FalsifyingStub::class, 'check'), $failing);

        $passing = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);
        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $passing);

        Assert::same($result->status, Status::Passed);
    }

    public function envPropertyExhaustiveTurnsEnumerationOnForTheSuite(): void
    {
        $restoreEnv = Env::set('PROPERTY_EXHAUSTIVE', '1');

        try {
            $seen = 0;
            $next = static function (TestInfo $info) use (&$seen): TestResult {
                ++$seen;

                return new TestResult(info: $info, status: Status::Passed);
            };

            // PassingStub asks for 5 runs over intBetween(1, 10): the whole domain is 10.
            $result = (new PropertyInterceptor($this->createMessenger()))->runTest($this->info(PassingStub::class, 'check'), $next);

            Assert::same($result->status, Status::Passed);
            Assert::same($seen, 10);
        } finally {
            $restoreEnv();
        }
    }

    public function envPropertySearchRunsOverridesTheAttribute(): void
    {
        $restoreEnv = Env::set('PROPERTY_SEARCH_RUNS', '7');

        try {
            $seen = 0;
            $next = static function (TestInfo $info) use (&$seen): TestResult {
                ++$seen;
                Target::maximize('x', $info->arguments[0]);

                return new TestResult(info: $info, status: Status::Passed);
            };

            // PassingStub: 5 random runs, then the 7 search runs the environment asks for.
            $result = (new PropertyInterceptor($this->createMessenger()))->runTest($this->info(PassingStub::class, 'check'), $next);

            Assert::same($result->status, Status::Passed);
            Assert::same($seen, 12);
        } finally {
            $restoreEnv();
        }
    }

    public function envPropertySearchRunsZeroSwitchesTheSearchOff(): void
    {
        $restoreEnv = Env::set('PROPERTY_SEARCH_RUNS', '0');

        try {
            $seen = 0;
            $next = static function (TestInfo $info) use (&$seen): TestResult {
                ++$seen;
                Target::maximize('sum', $info->arguments[0] + $info->arguments[1]);

                return new TestResult(info: $info, status: Status::Passed);
            };

            // SearchStub asks for 30 search runs; the environment says none.
            (new PropertyInterceptor($this->createMessenger()))->runTest($this->info(SearchStub::class, 'check'), $next);

            Assert::same($seen, 20);
        } finally {
            $restoreEnv();
        }
    }

    public function aMalformedPropertySearchRunsIsThisTestsError(): void
    {
        $restoreEnv = Env::set('PROPERTY_SEARCH_RUNS', 'many');

        try {
            $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);
            $result = (new PropertyInterceptor($this->createMessenger()))->runTest($this->info(PassingStub::class, 'check'), $next);

            Assert::same($result->status, Status::Error);
            Assert::same($result->failure?->getMessage(), 'PROPERTY_SEARCH_RUNS must be a non-negative integer, got "many"');
        } finally {
            $restoreEnv();
        }
    }

    public function verboseLogsEveryTargetImprovement(): void
    {
        $restoreEnv = Env::set('PROPERTY_VERBOSE', '1');

        try {
            $messenger = $this->createMessenger();
            $next = static function (TestInfo $info): TestResult {
                Target::maximize('sum', $info->arguments[0] + $info->arguments[1]);

                return new TestResult(info: $info, status: Status::Passed);
            };

            (new PropertyInterceptor($messenger))->runTest($this->info(SearchStub::class, 'check'), $next);
            $lines = array_filter(
                array_map(static fn($m): string => $m->content, $messenger->getMessages()->channel(Messenger::CHANNEL_STDERR)),
                static fn(string $line): bool => str_contains($line, ' target '),
            );

            Assert::true($lines !== []);
            foreach ($lines as $line) {
                Assert::true(preg_match('/^Property "check" target sum max: (-|\d+) -> \d+ \(a=\d+, b=\d+\)$/', $line) === 1, $line);
            }
        } finally {
            $restoreEnv();
        }
    }

    public function verboseLogsEveryRunsArguments(): void
    {
        $restoreEnv = Env::set('PROPERTY_VERBOSE', '1');

        try {
            $messenger = $this->createMessenger();
            $interceptor = new PropertyInterceptor($messenger);
            $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);

            // PassingStub runs 5 times.
            $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);
            $messages = $messenger->getMessages()->channel(Messenger::CHANNEL_STDERR);

            Assert::same(count($messages), 5);
            Assert::string($messages[0]->content)->contains('attempt 1: x=');
            Assert::string($messages[4]->content)->contains('attempt 5: x=');
        } finally {
            $restoreEnv();
        }
    }

    public function verboseLogsEveryAcceptedShrinkStep(): void
    {
        $restoreEnv = Env::set('PROPERTY_VERBOSE', '1');

        try {
            $messenger = $this->createMessenger();
            $interceptor = new PropertyInterceptor($messenger);
            // Fails iff x > 50; FalsifyingStub draws from [51, 100] with seed 1,
            // so shrinking descends to 51 through at least one accepted step.
            $next = static fn(TestInfo $info): TestResult => $info->arguments[0] > 50
                ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('x>50'))
                : new TestResult(info: $info, status: Status::Passed);

            $result = $interceptor->runTest($this->info(FalsifyingStub::class, 'check'), $next);

            Assert::instanceOf($result->failure, PropertyViolationException::class);
            $steps = $result->failure->getCounterExample()->shrinkSteps;

            $trace = array_values(array_filter(
                $messenger->getMessages()->channel(Messenger::CHANNEL_STDERR),
                static fn(Message $message): bool => str_contains($message->content, 'shrink step'),
            ));

            // One trace line per accepted step; the last one lands on the minimum.
            Assert::same(count($trace), $steps);
            Assert::string($trace[0]->content)->contains('shrink step 1: x=');
            Assert::string($trace[$steps - 1]->content)->contains('-> 51');
        } finally {
            $restoreEnv();
        }
    }

    public function verboseLogsTheInBodyDrawsOfEveryRun(): void
    {
        // The draws line is its own branch of the verbose trace: a run that drew
        // nothing prints only its arguments, so nothing else pins this format.
        $restoreEnv = Env::set('PROPERTY_VERBOSE', '1');

        try {
            $messenger = $this->createMessenger();
            $interceptor = new PropertyInterceptor($messenger);
            $next = static function (TestInfo $info): TestResult {
                Gen::draw(Gen::intBetween(7, 7));

                return new TestResult(info: $info, status: Status::Passed);
            };

            // PassingStub runs 5 times, and each run draws exactly once.
            $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

            $trace = array_values(array_filter(
                $messenger->getMessages()->channel(Messenger::CHANNEL_STDERR),
                static fn(Message $message): bool => str_contains($message->content, 'draws:'),
            ));

            Assert::same(count($trace), 5);
            Assert::string($trace[0]->content)->contains('attempt 1 draws: draw#1=7');
            Assert::string($trace[4]->content)->contains('attempt 5 draws: draw#1=7');
        } finally {
            $restoreEnv();
        }
    }

    public function verboseZeroDisablesTheRunLog(): void
    {
        $restoreEnv = Env::set('PROPERTY_VERBOSE', '0');

        try {
            $messenger = $this->createMessenger();
            $interceptor = new PropertyInterceptor($messenger);
            $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);

            $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

            Assert::same(count($messenger->getMessages()->channel(Messenger::CHANNEL_STDERR)), 0);
        } finally {
            $restoreEnv();
        }
    }

    public function verboseRendersEveryArgumentStyle(): void
    {
        $restoreEnv = Env::set('PROPERTY_VERBOSE', '1');

        try {
            $messenger = $this->createMessenger();
            $interceptor = new PropertyInterceptor($messenger);
            $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);

            // MixedArgumentsStub generates a string, a bool, a null, an array
            // and a datetime — one run pins every branch of the formatter.
            $interceptor->runTest($this->info(MixedArgumentsStub::class, 'check'), $next);
            $messages = $messenger->getMessages()->channel(Messenger::CHANNEL_STDERR);

            Assert::same(count($messages), 1);
            Assert::string($messages[0]->content)->contains('s="fixed"');
            Assert::string($messages[0]->content)->contains('b=false');
            Assert::string($messages[0]->content)->contains('n=null');
            Assert::string($messages[0]->content)->contains('a=[1, 2]');
            Assert::string($messages[0]->content)->contains('d=1970-01-01');
            Assert::string($messages[0]->content)->contains('i=7');
        } finally {
            $restoreEnv();
        }
    }

    public function verboseRendersStringableArgumentsViaToString(): void
    {
        $restoreEnv = Env::set('PROPERTY_VERBOSE', '1');

        try {
            $messenger = $this->createMessenger();
            $interceptor = new PropertyInterceptor($messenger);
            $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);

            $interceptor->runTest($this->info(StringableArgStub::class, 'check'), $next);
            $messages = $messenger->getMessages()->channel(Messenger::CHANNEL_STDERR);

            Assert::same(count($messages), 1);
            Assert::string($messages[0]->content)->contains('s=STRINGABLE');
        } finally {
            $restoreEnv();
        }
    }

    public function deadlineFailsAnOverlongRun(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        // The body passes but takes ~20 ms against a 5 ms deadline.
        $next = static function (TestInfo $info): TestResult {
            usleep(20_000);

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(DeadlineStub::class, 'check'), $next);

        Assert::same($result->status, Status::Failed);
        Assert::instanceOf($result->failure, DeadlineExceededException::class);
        Assert::same($result->failure->timeoutMs, 5);
        // usleep(20_000) guarantees at least ~20 ms; the upper bound kills
        // unit-conversion mutants (ns-scale values would be astronomically big).
        Assert::true($result->failure->elapsedMs >= 19.0);
        Assert::true($result->failure->elapsedMs < 60_000.0);
        Assert::true(array_key_exists('x', $result->failure->arguments));
        Assert::string($result->failure->getMessage())->contains('deadline');
    }

    public function deadlineIgnoresRunsThatFinishInTime(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $calls = 0;
        $next = static function (TestInfo $info) use (&$calls): TestResult {
            ++$calls;

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(GenerousDeadlineStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
        Assert::same($calls, 3);
    }

    public function assertionFailureWinsOverAnOverlongRun(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        // A run that is BOTH slow and failing reports the falsification — the
        // assertion failure is the actionable signal, the deadline is secondary.
        $next = static function (TestInfo $info): TestResult {
            usleep(20_000);

            return new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('boom'));
        };

        $result = $interceptor->runTest($this->info(DeadlineStub::class, 'check'), $next);

        Assert::instanceOf($result->failure, PropertyViolationException::class);
    }

    public function budgetFailsThePhaseThatOvershoots(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        // Each run takes ~5 ms against a 20 ms whole-phase budget, so the 1000
        // requested runs cannot complete.
        $next = static function (TestInfo $info): TestResult {
            usleep(5_000);

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(TightBudgetStub::class, 'check'), $next);

        Assert::same($result->status, Status::Failed);
        Assert::instanceOf($result->failure, TimeBudgetExceededException::class);
        Assert::same($result->failure->budgetMs, 20);
        Assert::same($result->failure->requiredRuns, 1000);
        Assert::true($result->failure->successfulRuns >= 1);
        Assert::true($result->failure->successfulRuns < 1000);
        Assert::true($result->failure->elapsedMs > 20.0);
        Assert::true($result->failure->elapsedMs < 60_000.0);
    }

    public function budgetLargeEnoughDoesNotInterfere(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $calls = 0;
        $next = static function (TestInfo $info) use (&$calls): TestResult {
            ++$calls;

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(GenerousBudgetStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
        Assert::same($calls, 3);
    }

    public function deadlineAppliesToExplicitExamples(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static function (TestInfo $info): TestResult {
            usleep(20_000);

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(DeadlineExampleStub::class, 'check'), $next);

        Assert::same($result->status, Status::Failed);
        Assert::instanceOf($result->failure, DeadlineExceededException::class);
        // The positional example is reported under the parameter's name.
        Assert::same($result->failure->arguments, ['x' => 7]);
    }

    public function reportsNoDistributionWhenNoLabelsRecorded(): void
    {
        $messenger = $this->createMessenger();
        $interceptor = new PropertyInterceptor($messenger);
        $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);

        $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        Assert::same(count($messenger->getMessages()->channel(Messenger::CHANNEL_STDOUT)), 0);
    }

    public function failingExampleShortCircuitsBeforeRandomRuns(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $calls = 0;
        $next = static function (TestInfo $info) use (&$calls): TestResult {
            ++$calls;

            return $info->arguments[0] >= 100
                ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('too big'))
                : new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(ConventionExampleStub::class, 'check'), $next);

        Assert::same($result->status, Status::Failed);
        Assert::instanceOf($result->failure, ExampleViolationException::class);
        Assert::same($result->failure->getIndex(), 0);
        Assert::same($result->failure->getArguments(), [100]);
        // Only the first example ran; the second example and the random runs did not.
        Assert::same($calls, 1);
    }

    public function passingExamplesRunFirstThenRandomInputs(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $seen = [];
        $next = static function (TestInfo $info) use (&$seen): TestResult {
            $seen[] = $info->arguments[0];

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(ConventionExampleStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
        // Both examples ran first, in order, before the 3 random runs.
        Assert::same($seen[0], 100);
        Assert::same($seen[1], 200);
        Assert::same(count($seen), 5);
    }

    public function attributeNamesTheExamplesMethod(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => $info->arguments[0] === 5
            ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('five'))
            : new TestResult(info: $info, status: Status::Passed);

        $result = $interceptor->runTest($this->info(NamedExampleStub::class, 'check'), $next);

        Assert::instanceOf($result->failure, ExampleViolationException::class);
        Assert::same($result->failure->getArguments(), [5]);
    }

    public function exampleFailureRendersIndexAndArguments(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => $info->arguments[0] >= 100
            ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('boom'))
            : new TestResult(info: $info, status: Status::Passed);

        $result = $interceptor->runTest($this->info(ConventionExampleStub::class, 'check'), $next);

        Assert::instanceOf($result->failure, ExampleViolationException::class);
        Assert::string($result->failure->getMessage())->contains('Explicit example #0');
        Assert::string($result->failure->getMessage())->contains('100');
        Assert::string($result->failure->getMessage())->contains('Failure:');
    }

    public function discardedExampleIsNotAFailure(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        // The first example (100) is discarded via Assume, not failed, so the
        // property proceeds and passes.
        $next = static fn(TestInfo $info): TestResult => $info->arguments[0] >= 100
            ? new TestResult(info: $info, status: Status::Error, failure: new AssumptionSkipped())
            : new TestResult(info: $info, status: Status::Passed);

        $result = $interceptor->runTest($this->info(ConventionExampleStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
    }

    public function reportsAnErrorWhenExampleArityMismatches(): void
    {
        $this->misconfiguration(BadArityExampleStub::class);
    }

    public function reportsAnErrorWhenNamedExamplesMethodMissing(): void
    {
        $this->misconfiguration(MissingExampleMethodStub::class);
    }

    public function reportsAnErrorWhenExampleIsNotAnArray(): void
    {
        $this->misconfiguration(NonArrayExampleStub::class);
    }

    public function recordsTheMinimisedFailureWhenStorageEnabled(): void
    {
        $dir = $this->tempStorageDir();
        $restoreEnv = Env::set('PROPERTY_DB', $dir);

        try {
            $interceptor = new PropertyInterceptor($this->createMessenger());
            $next = static fn(TestInfo $info): TestResult => new TestResult(
                info: $info,
                status: Status::Failed,
                failure: new \RuntimeException('always'),
            );

            $result = $interceptor->runTest($this->info(NoSeedFalsifyingStub::class, 'check'), $next);

            Assert::instanceOf($result->failure, PropertyViolationException::class);

            // The minimised input is stored as data, so the regression replays as
            // a single run rather than a whole random phase.
            $entries = (new FilesystemCorpus($dir))->recall(NoSeedFalsifyingStub::class . '::check', ['x']);
            Assert::same(count($entries), 1);
            Assert::true($entries[0]->isValues());
            Assert::same($entries[0]->arguments, $result->failure->getCounterExample()->shrunkArguments);
            Assert::same($entries[0]->seed, $result->failure->getCounterExample()->seed);
        } finally {
            $restoreEnv();
            $this->cleanupDir($dir);
        }
    }

    public function replaysARecordedInputBeforeTheRandomPhase(): void
    {
        $dir = $this->tempStorageDir();
        $restoreEnv = Env::set('PROPERTY_DB', $dir);

        try {
            (new FilesystemCorpus($dir))->remember(
                NoSeedFalsifyingStub::class . '::check',
                $this->counterExample(['x' => 77], 4242),
                ['x'],
            );

            $seen = [];
            $interceptor = new PropertyInterceptor($this->createMessenger());
            $next = static function (TestInfo $info) use (&$seen): TestResult {
                $seen[] = $info->arguments;

                return new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('always'));
            };

            $result = $interceptor->runTest($this->info(NoSeedFalsifyingStub::class, 'check'), $next);

            // The recorded input is already minimal: it runs once, verbatim, and is
            // reported without shrinking.
            Assert::instanceOf($result->failure, RegressionViolationException::class);
            Assert::same($result->failure->getArguments(), ['x' => 77]);
            Assert::same($result->failure->getSeed(), 4242);
            Assert::same($seen, [[77]]);
        } finally {
            $restoreEnv();
            $this->cleanupDir($dir);
        }
    }

    public function prunesARecordedInputWhenTheReplayNoLongerFails(): void
    {
        $dir = $this->tempStorageDir();
        $restoreEnv = Env::set('PROPERTY_DB', $dir);

        try {
            $storage = new FilesystemCorpus($dir);
            $id = NoSeedFalsifyingStub::class . '::check';
            $storage->remember($id, $this->counterExample(['x' => 77], 4242), ['x']);

            $interceptor = new PropertyInterceptor($this->createMessenger());
            $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);

            $result = $interceptor->runTest($this->info(NoSeedFalsifyingStub::class, 'check'), $next);

            Assert::same($result->status, Status::Passed);
            Assert::same($storage->recall($id, ['x']), []);
        } finally {
            $restoreEnv();
            $this->cleanupDir($dir);
        }
    }

    /**
     * A recorded input that the property now discards is out of the property's
     * domain — it can never falsify it again, so the entry goes.
     */
    public function prunesARecordedInputTheReplayDiscards(): void
    {
        $dir = $this->tempStorageDir();
        $restoreEnv = Env::set('PROPERTY_DB', $dir);

        try {
            $storage = new FilesystemCorpus($dir);
            $id = NoSeedFalsifyingStub::class . '::check';
            $storage->remember($id, $this->counterExample(['x' => 77], 4242), ['x']);

            $interceptor = new PropertyInterceptor($this->createMessenger());
            $next = static fn(TestInfo $info): TestResult => new TestResult(
                info: $info,
                status: Status::Error,
                failure: new AssumptionSkipped(),
            );

            $result = $interceptor->runTest($this->info(NoSeedFalsifyingStub::class, 'check'), $next);

            // Every random run discards too, so the property gives up — but the
            // stale entry is gone.
            Assert::instanceOf($result->failure, GaveUpException::class);
            Assert::same($storage->recall($id, ['x']), []);
        } finally {
            $restoreEnv();
            $this->cleanupDir($dir);
        }
    }

    public function replaysARecordedSeedFirst(): void
    {
        $dir = $this->tempStorageDir();
        $restoreEnv = Env::set('PROPERTY_DB', $dir);

        try {
            // A counterexample the codec cannot represent is stored as a seed; the
            // replay phase must re-run the random phase with THAT seed.
            $this->writeSeedEntry($dir, NoSeedFalsifyingStub::class . '::check', 999);

            $interceptor = new PropertyInterceptor($this->createMessenger());
            $next = static fn(TestInfo $info): TestResult => new TestResult(
                info: $info,
                status: Status::Failed,
                failure: new \RuntimeException('always'),
            );

            $result = $interceptor->runTest($this->info(NoSeedFalsifyingStub::class, 'check'), $next);

            Assert::instanceOf($result->failure, PropertyViolationException::class);
            Assert::same($result->failure->getCounterExample()->seed, 999);
        } finally {
            $restoreEnv();
            $this->cleanupDir($dir);
        }
    }

    public function prunesARecordedSeedWhenTheReplayNoLongerFails(): void
    {
        $dir = $this->tempStorageDir();
        $restoreEnv = Env::set('PROPERTY_DB', $dir);

        try {
            $id = NoSeedFalsifyingStub::class . '::check';
            $this->writeSeedEntry($dir, $id, 999);

            $interceptor = new PropertyInterceptor($this->createMessenger());
            $next = static fn(TestInfo $info): TestResult => new TestResult(info: $info, status: Status::Passed);

            $result = $interceptor->runTest($this->info(NoSeedFalsifyingStub::class, 'check'), $next);

            Assert::same($result->status, Status::Passed);
            Assert::same((new FilesystemCorpus($dir))->recall($id, ['x']), []);
        } finally {
            $restoreEnv();
            $this->cleanupDir($dir);
        }
    }

    public function attributeSeedDisablesReplay(): void
    {
        $dir = $this->tempStorageDir();
        $restoreEnv = Env::set('PROPERTY_DB', $dir);

        try {
            // FalsifyingStub pins seed:1; a stored regression must be ignored so
            // the pinned reproducibility wins.
            (new FilesystemCorpus($dir))->remember(
                FalsifyingStub::class . '::check',
                $this->counterExample(['x' => 77], 999),
                ['x'],
            );

            $interceptor = new PropertyInterceptor($this->createMessenger());
            $next = static fn(TestInfo $info): TestResult => new TestResult(
                info: $info,
                status: Status::Failed,
                failure: new \RuntimeException('always'),
            );

            $result = $interceptor->runTest($this->info(FalsifyingStub::class, 'check'), $next);

            Assert::instanceOf($result->failure, PropertyViolationException::class);
            Assert::same($result->failure->getCounterExample()->seed, 1);
        } finally {
            $restoreEnv();
            $this->cleanupDir($dir);
        }
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private function counterExample(array $arguments, int $seed): CounterExample
    {
        return new CounterExample(
            seed: $seed,
            runsBeforeFailure: 0,
            originalArguments: $arguments,
            shrunkArguments: $arguments,
        );
    }

    /**
     * Storage writes a seed entry only for counterexamples the codec cannot
     * represent; this shortcut builds one directly.
     */
    private function writeSeedEntry(string $dir, string $id, int $seed): void
    {
        file_put_contents($dir . '/' . sha1($id) . '.json', json_encode([
            'format' => FilesystemCorpus::FORMAT_VERSION,
            'property' => $id,
            'entries' => [['kind' => 'seed', 'seed' => $seed, 'epoch' => FilesystemCorpus::SEQUENCE_EPOCH]],
        ], JSON_THROW_ON_ERROR));
    }

    public function storageDisabledWritesNothingAndDoesNotCrash(): void
    {
        $restoreEnv = Env::set('PROPERTY_DB', null);

        try {
            $interceptor = new PropertyInterceptor($this->createMessenger());
            $next = static fn(TestInfo $info): TestResult => new TestResult(
                info: $info,
                status: Status::Failed,
                failure: new \RuntimeException('always'),
            );

            $result = $interceptor->runTest($this->info(NoSeedFalsifyingStub::class, 'check'), $next);

            Assert::instanceOf($result->failure, PropertyViolationException::class);
        } finally {
            $restoreEnv();
        }
    }

    /**
     * A corpus that cannot be reached used to be swallowed whole: nothing said
     * the counterexamples were going nowhere. It is a warning now, without
     * PROPERTY_VERBOSE, and the verdict is untouched. A filesystem corpus is
     * only written when a property falsifies (reading a missing document is
     * an empty corpus), so that is where an unusable directory shows; an
     * unreachable Redis already fails the read of a passing property.
     */
    #[DataProvider('unreachableCorpusProvider')]
    public function warnsOnceWhenTheCorpusIsUnavailable(string $kind, string $operation, bool $falsify): void
    {
        $file = tempnam(sys_get_temp_dir(), 'prop-db-file-');
        \assert(is_string($file));
        $db = match ($kind) {
            'uncreatable directory' => $file . '/corpus',
            'regular file' => $file,
            default => 'redis://127.0.0.1:1',
        };
        $restoreEnv = Env::set('PROPERTY_DB', $db);

        try {
            $messenger = $this->createMessenger();
            $interceptor = new PropertyInterceptor($messenger);
            $next = static fn(TestInfo $info): TestResult => $falsify
                ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('always'))
                : new TestResult(info: $info, status: Status::Passed);

            $result = $interceptor->runTest($this->info(NoSeedFalsifyingStub::class, 'check'), $next);

            if ($falsify) {
                Assert::instanceOf($result->failure, PropertyViolationException::class);
            } else {
                Assert::same($result->status, Status::Passed);
            }

            $messages = $messenger->getMessages()->channel(Messenger::CHANNEL_STDERR);
            Assert::same(count($messages), 1);
            Assert::true(preg_match(sprintf('/^Property "check" corpus unavailable \\(%s\\): /', $operation), $messages[0]->content) === 1);
            Assert::same($messages[0]->level, Level::Warning);
        } finally {
            $restoreEnv();
            @unlink($file);
        }
    }

    public static function unreachableCorpusProvider(): iterable
    {
        yield 'uncreatable directory' => ['uncreatable directory', '(recall|remember)', true];
        yield 'regular file' => ['regular file', '(recall|remember)', true];
        yield 'refused redis' => ['refused redis', 'recall', false];
    }

    public function warnsWhenARecordedSeedReplaysInconclusively(): void
    {
        $dir = $this->tempStorageDir();
        $restoreEnv = Env::set('PROPERTY_DB', $dir);

        try {
            $this->writeSeedEntry($dir, NoSeedFalsifyingStub::class . '::check', 999);

            $messenger = $this->createMessenger();
            $interceptor = new PropertyInterceptor($messenger);
            $next = static fn(TestInfo $info): TestResult => new TestResult(
                info: $info,
                status: Status::Error,
                failure: new AssumptionSkipped(),
            );

            $interceptor->runTest($this->info(NoSeedFalsifyingStub::class, 'check'), $next);

            $warnings = array_values(array_filter(
                array_map(static fn(Message $m): string => $m->content, $messenger->getMessages()->channel(Messenger::CHANNEL_STDERR)),
                static fn(string $line): bool => str_contains($line, 'replay inconclusive'),
            ));
            Assert::same($warnings, ['Property "check" replay inconclusive for corpus seed 999 (GaveUp); the entry is kept']);
        } finally {
            $restoreEnv();
            $this->cleanupDir($dir);
        }
    }

    private function tempStorageDir(): string
    {
        $dir = sys_get_temp_dir() . '/prop-db-' . bin2hex(random_bytes(6));
        mkdir($dir, 0o777, recursive: true);

        return $dir;
    }

    private function cleanupDir(string $dir): void
    {
        foreach (glob($dir . '/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($dir);
    }

    public function passedPropertyCarriesPerRunAttributesOnAggregateResult(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $run = 0;
        // Mimics downstream per-run interceptors (e.g. codecov attaching its
        // CoverageResult): every run's result carries attributes the aggregate
        // must not lose — otherwise the property test vanishes from per-test
        // coverage and Infection never selects it for mutants.
        $next = static function (TestInfo $info) use (&$run): TestResult {
            ++$run;
            $result = (new TestResult(info: $info, status: Status::Passed))
                ->withAttribute('coverage', 'run-' . $run);

            return $run === 1 ? $result->withAttribute('only-first-run', value: true) : $result;
        };

        $result = $interceptor->runTest($this->info(PassingStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
        // Merged run-by-run: last write per key wins…
        Assert::same($result->getAttribute('coverage'), 'run-5');
        // …and a key written by an earlier run only is still preserved.
        Assert::true($result->getAttribute('only-first-run'));
    }

    public function falsifiedPropertyCarriesPerRunAttributesOnAggregateResult(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => ($info->arguments[0] > 50
            ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('x>50'))
            : new TestResult(info: $info, status: Status::Passed))
            ->withAttribute('coverage', 'collected');

        $result = $interceptor->runTest($this->info(FalsifyingStub::class, 'check'), $next);

        Assert::same($result->status, Status::Failed);
        Assert::instanceOf($result->failure, PropertyViolationException::class);
        Assert::same($result->getAttribute('coverage'), 'collected');
    }

    public function failedExampleCarriesRunAttributesOnAggregateResult(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static fn(TestInfo $info): TestResult => ($info->arguments[0] >= 100
            ? new TestResult(info: $info, status: Status::Failed, failure: new \RuntimeException('too big'))
            : new TestResult(info: $info, status: Status::Passed))
            ->withAttribute('coverage', 'example-run');

        $result = $interceptor->runTest($this->info(ConventionExampleStub::class, 'check'), $next);

        Assert::same($result->status, Status::Failed);
        Assert::instanceOf($result->failure, ExampleViolationException::class);
        Assert::same($result->getAttribute('coverage'), 'example-run');
    }

    public function autoDerivesEveryGeneratorFromTheSignature(): void
    {
        // No provider anywhere: the @param annotations and the native bool are
        // the whole specification.
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static function (TestInfo $info): TestResult {
            [$base, $cap, $flag] = $info->arguments;

            Assert::true($base >= 1 && $base <= 300);
            Assert::true($cap >= 1 && $cap <= 86_400);
            Assert::true(is_bool($flag));

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(AutoStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
    }

    public function autoTreatsAnExplicitProviderAsPartialOverrides(): void
    {
        // The provider covers the type-inexpressible float range; the annotated
        // int is derived from the signature.
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static function (TestInfo $info): TestResult {
            [$multiplier, $attempt] = $info->arguments;

            Assert::true($multiplier >= 1.0 && $multiplier <= 4.0);
            Assert::true($attempt >= 1 && $attempt <= 40);

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(AutoPartialProviderStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
    }

    public function autoTreatsTheConventionMethodAsPartialOverrides(): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static function (TestInfo $info): TestResult {
            [$multiplier, $attempt] = $info->arguments;

            Assert::true($multiplier >= 1.0 && $multiplier <= 4.0);
            Assert::true($attempt >= 1 && $attempt <= 40);

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(AutoPartialConventionStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
    }

    public function autoWithAFullProviderDerivesNothing(): void
    {
        // Legal on purpose: the transitional state while a test migrates.
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static function (TestInfo $info): TestResult {
            Assert::same($info->arguments[0], 7);

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(AutoFullProviderStub::class, 'check'), $next);

        Assert::same($result->status, Status::Passed);
    }

    public function autoRejectsATypeItCannotReadNamingMethodAndParameter(): void
    {
        $e = $this->misconfiguration(AutoUnreadableStub::class);

        Assert::string($e->getMessage())->contains('AutoUnreadableStub::check()');
        Assert::string($e->getMessage())->contains('parameter $anything is typed array');
        Assert::string($e->getMessage())->contains('pass an override');
    }

    public function autoRejectsAProviderKeyThatIsNotAParameter(): void
    {
        // Merge semantics would silently replace a typoed provider entry with a
        // signature-derived generator; an unknown key must be an error instead.
        $e = $this->misconfiguration(AutoUnknownKeyStub::class);

        Assert::string($e->getMessage())->contains('Property "check"');
        Assert::string($e->getMessage())->contains('covers "y"');
        Assert::string($e->getMessage())->contains('not a parameter');
    }

    public function withoutAutoAProviderKeyThatIsNotAParameterIsRefusedToo(): void
    {
        // Ignored, a typoed key leaves its parameter without a generator and
        // the message that follows names the engine, not the provider.
        $e = $this->misconfiguration(UnknownKeyStub::class);

        Assert::string($e->getMessage())
            ->contains('Property "check"')
            ->contains('generators method "provide" covers "y"')
            ->contains('not a parameter');
    }

    public function withoutAutoAMissingProviderStillFailsWithTheEstablishedMessage(): void
    {
        // auto: false is the default and must stay byte-identical to 0.5 —
        // including the message that asks for the generators method.
        Assert::string($this->misconfiguration(AutoStub::class, 'checkWithoutAuto')->getMessage())
            ->contains('requires a generators method "checkWithoutAutoGenerators"');
    }

    #[DataProvider('generateAttributeCases')]
    public function aGenerateAttributeCoversItsParameter(string $method, \Closure $check): void
    {
        $interceptor = new PropertyInterceptor($this->createMessenger());
        $next = static function (TestInfo $info) use ($check): TestResult {
            Assert::true($check(...$info->arguments));

            return new TestResult(info: $info, status: Status::Passed);
        };

        $result = $interceptor->runTest($this->info(GenerateStub::class, $method), $next);

        Assert::same($result->status, Status::Passed);
    }

    /**
     * @return iterable<string, array{string, \Closure(mixed...): bool}>
     */
    public static function generateAttributeCases(): iterable
    {
        yield 'attributes alone, without auto or a provider' => [
            'onlyAttributes',
            static fn(mixed $x, mixed $y): bool => $x === 3 && $y === 5,
        ];
        yield 'an attribute beside a provider, without auto' => [
            'attributeBesideAProvider',
            static fn(mixed $x, mixed $y): bool => $x === 7 && $y === 3,
        ];
        yield 'an attribute under auto, the rest derived' => [
            'attributeUnderAuto',
            static fn(mixed $x, mixed $y): bool => $x === 3 && is_int($y) && $y >= 100 && $y <= 200,
        ];
    }

    public function withoutAutoAParameterNeitherAttributeNorProviderCoversIsRefused(): void
    {
        Assert::string($this->misconfiguration(GenerateStub::class, 'attributeLeavingAParameterUncovered')->getMessage())
            ->contains('GenerateStub::attributeLeavingAParameterUncovered()')
            ->contains('parameter $y has no generator; pass an override or #[Generate]');
    }

    private function info(string $class, string $method): TestInfo
    {
        $reflection = new \ReflectionMethod($class, $method);

        return new TestInfo(
            name: $method,
            caseInfo: new CaseInfo(
                definition: new CaseDefinition(name: 'Stub', type: 'test', file: Path::create(__FILE__)),
                suiteIdentity: new SuiteIdentity('Unit'),
            ),
            testDefinition: new TestDefinition(reflection: $reflection),
        );
    }

    private function infoWithInstance(string $class, string $method, object $instance): TestInfo
    {
        $reflection = new \ReflectionMethod($class, $method);

        return new TestInfo(
            name: $method,
            caseInfo: new CaseInfo(
                definition: new CaseDefinition(name: 'Stub', type: 'test', file: Path::create(__FILE__)),
                suiteIdentity: new SuiteIdentity('Unit'),
                instance: new class ($instance) implements CaseInstance {
                    public function __construct(private readonly object $instance) {}

                    #[\Override]
                    public function getInstance(): object
                    {
                        return $this->instance;
                    }

                    #[\Override]
                    public function hasInstance(): bool
                    {
                        return true;
                    }
                },
            ),
            testDefinition: new TestDefinition(reflection: $reflection),
        );
    }

    private function createMessenger(): Messenger
    {
        return new MessengerHub(new class implements EventDispatcherInterface {
            #[\Override]
            public function dispatch(object $event): object
            {
                return $event;
            }
        });
    }
}
