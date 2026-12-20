# AGENTS.md — property-testing-testo

Guidance for AI agents working on this package. Read before changing code.

## What this is

The Testo adapter of the property-testing family — a thin layer over
`rasuvaeff/property-testing-core` and a **drop-in replacement for the frozen
`rasuvaeff/property-testing` 2.x**. It ships exactly five classes:

- `Rasuvaeff\PropertyTesting\Property` — the attribute, on the same FQCN 2.x
  used (this is what makes the migration a dependency swap with zero code
  changes);
- `Rasuvaeff\PropertyTesting\Testo\PropertyInterceptor` — self-registering
  Testo interceptor: resolves the reflection conventions
  (`<method>Generators`/`<method>Examples`) and the environment table below
  into a core `PropertyDefinition`/`PropertyConfig`/`Corpus`, runs the engine,
  and maps the structured `PropertyResult` onto one Testo `TestResult`
  (printing the distribution report / discard warning via `Messenger`);
- `Rasuvaeff\PropertyTesting\Testo\TestoTrialExecutor` — executes the property
  body through Testo's pipeline and merges every run's `TestResult` attributes;
- `Rasuvaeff\PropertyTesting\Testo\VerboseListener` — `PROPERTY_VERBOSE`
  output as an engine event listener;
- `Rasuvaeff\PropertyTesting\Testo\NotExercisedSummary` — counts core's
  `PropertyNotExercised` per suite (one tally per Testo `EventListenerCollector`,
  since Testo builds an interceptor per test) and logs one summary line on
  `TestSuiteFinished`. Testo clones the event dispatcher per scope, so a
  `SessionFinished` listener registered from a test never fires — the suite is
  the widest scope an interceptor can reach.

Everything algorithmic — generators, shrinking, the runner, the corpus, the
state machine, events — lives in `rasuvaeff/property-testing-core`. Engine
invariants are documented in THAT package's AGENTS.md; do not fix engine
behaviour from here.

## Golden rules

1. **Verification is mandatory.** Never claim "done" without a fresh green
   `composer build`. "Should work" does not count.
2. **No suppressions.** No `@psalm-suppress`, no baseline. Fix the root cause.
3. **Preserve the drop-in contract.** Every public FQCN and message format
   from `rasuvaeff/property-testing` 2.8 must keep working — the E2E fixtures
   (`tests/Fixture`) and the golden-message/event-order characterization tests
   are the definition of that contract. A diff there is a behaviour change,
   not a refactor.
4. **Preserve the public contract.** Update README + tests with any API change.

## Commands

No PHP/Composer on the host — run in Docker via the `composer:2` image.

`rasuvaeff/property-testing-core` resolves from Packagist — a plain
`composer install` is enough. Only when testing an **unreleased** core change
does the sibling checkout need a temporary path repository. Run it from the
monorepo root, with the whole root mounted so the sibling package is visible
inside the container:

```bash
docker run --rm -v "$PWD":/repo -w /repo/property-testing-testo composer:2 sh -c '
    composer config repositories.core "{\"type\":\"path\",\"url\":\"../property-testing-core\",\"options\":{\"versions\":{\"rasuvaeff/property-testing-core\":\"1.0.0\"}}}"
    composer update
    composer config --unset repositories.core
    rm composer.lock
'
```

Never commit that `repositories` key or a `composer.lock`.

Otherwise, as usual:

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 composer build
docker run --rm -v "$PWD":/app -w /app composer:2 composer cs:fix
docker run --rm -v "$PWD":/app -w /app composer:2 composer psalm
docker run --rm -v "$PWD":/app -w /app composer:2 composer test
docker run --rm -v "$PWD":/app -w /app composer:2 composer release-check
```

Or with Make:

```bash
make build
make cs-fix
make psalm
make test
make test-coverage
make mutation
make release-check
```

`make test-coverage` and `make mutation` bootstrap `pcov` inside the
`composer:2` container because the base image has no coverage driver.
`composer.lock` is gitignored (library).

## Environment contract

The exact semantics of every supported variable. This resolution is THIS
adapter's job (`PropertyInterceptor` resolves the table into a
`PropertyConfig`/`Corpus`; the core `PropertyRunner` never reads the process
environment). The table must stay verbatim-equivalent to what
`rasuvaeff/property-testing` 2.8 did — it is part of the drop-in contract.

| Variable | Read when | Accepts | Effect | Invalid value |
|---|---|---|---|---|
| `PROPERTY_RUNS` | Always (`false`/`''` = unset) | `/^\d+\z/`, `>= 1` | Overrides every property's run count, including the attribute's | `InvalidArgumentException` |
| `PROPERTY_SEED` | Only when the attribute omits `seed` (attribute wins) | `/^-?\d+\z/` | Seeds every unseeded property; unset means `random_int(0, PHP_INT_MAX)` per property | `InvalidArgumentException` |
| `PROPERTY_VERBOSE` | Always | Any value except `''`, `'0'`, `'false'`, `'off'`, `'no'` (case-insensitive, trimmed) enables | Logs every run's arguments/draws and each accepted shrink step on Testo's `CHANNEL_STDERR`, which the terminal shows without `-v` (since 1.2.1; before, `CHANNEL_STDOUT` hid it unless `-v`) | n/a (falsy values disable) |
| `PROPERTY_DB` | Always (`false`/`''` = off, nothing written) | Directory path (created on demand) **or** `redis://host[:port][/db][?prefix=key-prefix]` (`rediss://` = TLS; core `CorpusFactory`) | Regression corpus via core's `CorpusFactory::fromDsn()` (`CorpusFromEnv` was removed in 0.7.0): a path builds a `FilesystemCorpus`, a DSN a `RedisCorpus` (ext-redis preferred, else predis). An attribute `seed` disables replay for that property | `InvalidArgumentException` — an unusable DSN, or no Redis client installed. Never a silent fall back to the filesystem |
| `PROPERTY_DB_PASSWORD` | Only with a `redis://`/`rediss://` `PROPERTY_DB` (`false`/`''` = no AUTH) | Any string | Redis `AUTH` password, read by the adapter (`EnvironmentCorpus`) — not in core's `Environment::VARIABLES` — and passed as `CorpusFactory::fromDsn(password:)`. Kept out of the DSN: never echo it in a message or trace | n/a (core rejects credentials in the DSN userinfo) |
| `PROPERTY_PHASES` | Always (`false`/`''` = unset) | Comma-separated phase names, case-insensitive: `examples`, `corpus`, `random`, `shrink` | Stages of every run, in run order — **overrides** the attribute | `InvalidArgumentException` naming the accepted values |
| `PROPERTY_DERANDOMIZE` | Always | Any value except `''`, `'0'`, `'false'`, `'off'`, `'no'` (case-insensitive, trimmed) enables | Derives every unset seed from the property id — **overrides** the attribute | n/a (falsy values disable) |
| `PROPERTY_PATH` | Only when the attribute omits `path` | A recorded `CounterExample::$path` | Replays that shrink descent instead of searching for it; needs the seed of the run that produced it | adapter rejects a path with no pinned seed — the engine cannot, because the adapter has already drawn a random one for it |
| `PROPERTY_EDGE_CASES` | Always (`false`/`''` = unset) | `mixin` or `none`, case-insensitive, trimmed | Numeric boundary bias for every run — **overrides** the attribute | `InvalidArgumentException` naming the accepted values |
| `PROPERTY_EXHAUSTIVE` | Always | Any value except `''`, `'0'`, `'false'`, `'off'`, `'no'` (case-insensitive, trimmed) enables; `''` leaves the attribute alone, the other falsy words force it off | Exhaustive mode for every property whose domain fits its `exhaustiveBudget` — **overrides** the attribute | n/a (falsy values disable) |
| `PROPERTY_SEARCH_RUNS` | Always (`false`/`''` = unset) | A canonical non-negative integer (`0`, `250`; not `+5`, `07`) | Overrides every property's `searchRuns`; `0` switches the targeted search off — **overrides** the attribute | `InvalidArgumentException` (`PROPERTY_SEARCH_RUNS must be a non-negative integer, got "…"`) |

The split is deliberate and worth stating: **the environment dials the suite,
the attribute pins the property.** `PROPERTY_RUNS`, `PROPERTY_PHASES` and
`PROPERTY_DERANDOMIZE` are CI knobs and win; `PROPERTY_SEED` and
`PROPERTY_PATH` replay one specific failure and yield to the attribute. The
same table, with the same messages, is the PHPUnit adapter's — parity is a
golden rule, and these three were added to both in the same wave.

**Why this suite has no regression corpus in CI.** The monorepo rule wires
`PROPERTY_DB` plus a cache restore/save pair into `build.yml` for every package
that consumes a `rasuvaeff/property-testing-*` adapter. This package is the
adapter, and its Unit suite holds no `#[Property]` method of its own: the
`#[Property]` fixtures under `tests/Fixture` are executed in nested
applications, and the tests that exercise the corpus point `PROPERTY_DB` at
their own temporary directory. A workflow-level `PROPERTY_DB` would record
nothing and would reach every other test — a falsification would come back as a
`RegressionViolationException` and the pinned event orders would grow corpus
events. The lifecycle hooks that call `Env::isolateProperty()` per test keep
the suite hermetic against a developer who exported any `PROPERTY_*`; do not add
the CI steps on top. Isolating only `PROPERTY_DB` is not enough — this suite
asserts on seeds, run counts and printed messages, and an exported
`PROPERTY_RUNS=7` alone reddened 76 tests with no hint of the cause.

**Diagnostics print in a fixed order: the discard warning, the
discarded-examples warning, the distribution, the tables, the exhaustive line,
the search report.** Both adapters emit the same lines for the same run, and a
log that merges the two streams must not show them in different orders. Since
core 1.5 the wording and the order live in the engine
(`Runner\DiagnosticLines`, `Runner\TraceListener`); this adapter only maps a
`DiagnosticLevel` onto `Messenger::CHANNEL_STDERR` and a log level. Do not
re-implement a line here — change it in core, where both adapters pick it up.
The variable table above is resolved by core's `Runner\Environment`
(`fromVariables()` + `config()`); the adapter reads `getenv()` and keeps only
the seed draw and the path-without-seed message, which are its own.

**Both lines go to `Messenger::CHANNEL_STDERR`.** Testo's terminal renderer
writes that channel through as-is; every other channel streams only at
`Verbosity::Verbose`, rescued at normal verbosity solely when the whole run
holds one passing test. The distribution used to go to `CHANNEL_STDOUT` and so
vanished from any real suite — and specifically from the red run, which is when
`Classify::when()` / `label()` are read. Do not move it back for the sake of a
tidier stdout.

One asymmetry the code makes explicit: this adapter normally draws the seed
itself, so `PropertyConfig::$seed` is never null — except under
derandomization, where it must be, because deriving a seed from the property
id is something only the engine can do (only it knows the id).

`maxDiscards` has no env override: unset means `runs * 10`, saturating to
`PHP_INT_MAX` when `runs > PHP_INT_MAX / 10`.

Note the asymmetry the tests pin: an **attribute** `seed` disables corpus
replay (`PropertyDefinition::$replayRegressions = false`), the **env**
`PROPERTY_SEED` does not — this cannot be derived from `config->seed` alone.

## Invariants & gotchas

- **Aggregate results must carry per-run `TestResult` attributes.** Downstream
  interceptors attach per-run attributes to each `$next()` result — Testo
  codecov's `CoverageResult` among them (`InterceptorOptions::ORDER_COVERAGE`,
  inside this interceptor's `ORDER_ASSERTIONS - 200`; the innermost of all is
  the lifecycle interceptor at `PHP_INT_MAX`, which is why a hook runs inside
  `$next()` on every trial). `TestoTrialExecutor` merges every executed run's attributes
  (last write per key wins) and the interceptor puts that aggregate on the one
  `TestResult` it returns. Dropping that merge makes property tests vanish
  from per-test coverage, and Infection then never runs them against mutants.
  The merge covers shrink trials and passing examples too.
- **A skip from a lifecycle hook arrives as a throw, not as a status.** The
  lifecycle interceptor is innermost (`PHP_INT_MAX`), so it runs `#[BeforeTest]`
  inside `$next()` and lets a `SkipTest` travel outward; only a skip from the
  *body* reaches the terminal handler that turns it into `Status::Skipped`.
  `TestoTrialExecutor` therefore catches `SkipTest`/`CancelTest` itself and
  folds them into the same discard-and-remember path as the status. Folded into
  a failure instead, the engine falsified the property and shrank around the
  skip, re-running the hook on every trial — while `README.md` promises a skip
  from the body *or a hook* skips the run.
- **`VerboseListener` is exception-hardened by design.** User listeners abort
  the run on exception (engine policy); the built-in verbose output swallows
  its own errors so a trace bug cannot fail every `PROPERTY_VERBOSE` consumer.
  Its line formats are pinned by `GoldenMessagesTest`.
- **Characterizations are the contract.** `EventOrderTest` pins the exact
  event sequence per outcome; `GoldenMessagesTest` pins failure messages and
  verbose output; `PropertyRunnerE2ETest`/`StatefulE2ETest` drive real
  `#[Property]` fixtures through the actual Testo runner. An extra, missing or
  reordered event / changed message is an observable behaviour change — update
  those tests in the same commit, never loosen them.
- **`tests/Fixture` is excluded from the Unit suite** (`testo.php`
  `FinderConfig(exclude: ['tests/Fixture'])`): the fixtures fail on purpose
  and are executed in a nested application via
  `Testo\Testing\Helper\TestRunner::runTest()`. Fixtures must be PSR-4
  one-class-per-file — `runTest` autoloads the class before running the nested
  app, so a combined file fails to load.
- Generators/examples methods must be **public static** (public when the body
  needs `$this`): their only call site is reflection, so Rector's
  `RemoveUnusedPrivateMethodRector` deletes private ones. The rector config
  additionally skips the dead-code rules on `tests/`.
- Code: `declare(strict_types=1)`, `final readonly class`, `#[\Override]`,
  explicit types.
- **PHP 8.2 is the floor, kept for parity with `testo/testo`** (#90, core
  1.6.0). That makes this package an exception to the monorepo's PHP 8.3 style
  rules: no typed class constants (`private const X`, not
  `private const int X`), no `new readonly class`, no 8.3+ built-ins
  (`json_validate()`, `mb_str_pad()`, `Randomizer::getFloat()`…). `rector.php`
  uses the `php82` set and `.php-cs-fixer.php` `@PHP82Migration` for this
  reason — do not "restore" them from `templates/`. The PHP 8.2 CI job is the
  only place psalm sees an 8.3-only call, since psalm checks built-ins against
  the PHP it runs on. `#[\Override]` stays: 8.2 ignores an unknown attribute.
- `examples/` is part of the public contract: the scripts are `#[Property]`
  test cases in the `Examples` suite of `testo.php`
  (`vendor/bin/testo --suite=Examples`), and each also runs as a plain PHP
  script (`php examples/<name>.php`, which `bin/package-audit` does). Keep
  both ways runnable and update `examples/README.md` when usage changes.
- **The attribute is a data holder; the interceptor validates.** Testo
  instantiates `#[Property]` at `ORDER_ATTRIBUTES`, long before
  `PropertyInterceptor` runs, so a constructor that throws comes back as
  `Status::Aborted` with `Error during test execution pipeline.` on top and
  the reason buried in `previous`. Every refusal — out-of-range values, a
  non-callable array provider, `path` without `seed`, a non-Throwable
  `throws` — lives in `PropertyInterceptor` and names the property.
  `#[ExpectException]` is supported: the property interceptor wraps Testo's
  assertion layer, so the expectation runs inside each generated run.
- **`throws:` is checked by `TestoTrialExecutor`, on the returned result and
  on a throw alike.** A body that throws never reaches Testo's
  `#[ExpectException]` (the terminal handler turns the throw into the run's
  result first; the per-run expectation judges it). `throws:` is an adapter
  alternative when the expected exception belongs to the property contract.
  A matching throw is recorded through `Assert::instanceOf()` so the aggregate
  is not `Risky` for a body that asserts nothing else — `throws:` with
  `#[ExpectNoAssertions]` therefore comes out `Risky`, as Testo's own
  expectation would.
- **The aggregate is `Risky` when every passing run was.** Testo's per-run
  assertion layer marks a run `Risky` when its assertions contradict the
  declared intent (none without `#[ExpectNoAssertions]`, some with it);
  `TestoTrialExecutor` counts passing and risky runs, and `mapResult()` turns a
  passing property into `Status::Risky` when every passing run was risky —
  or, under `#[ExpectNoAssertions]`, when any was (one asserting run makes
  the mark stale).
  No passing run at all (phases without Random) keeps `Passed`. Pinned
  end-to-end by `AssertionFreeFixture`.
- **CI workflows are SHA-pinned.** Every `uses:` in `.github/workflows/*.yml`
  references a 40-char commit SHA with a `# vN` trailing comment
  (e.g. `actions/checkout@<sha> # v4`). Never revert to floating `@vN` tags.
  Updates go through Dependabot, which bumps the SHA and preserves the comment.
  Workflows also carry `permissions: { contents: read }` at workflow level and
  `persist-credentials: false` on every `actions/checkout` step. Verify with
  `zizmor --persona=auditor .github/` — must report no `unpinned-uses`,
  `excessive-permissions`, or `artipacked` findings.

## When you finish

- Update `README.md` **and `README.ru.md`** (both languages, same commit;
  and `examples/` if usage changed); update `CHANGELOG.md` when releasing.
- Re-run `composer build`; if the change affects public API or release safety,
  also run `make release-check`. Paste the output.
