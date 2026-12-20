# Changelog

## 1.7.0 — 2026-12-20

- **Added:** properties that `PROPERTY_PHASES` leaves with nothing to check
  (random excluded, no examples) are counted from core's
  `PropertyNotExercised` event, and each suite ends with one warning on
  `CHANNEL_STDERR`: `N properties not exercised: PROPERTY_PHASES excludes
  random and they have no examples` (#102).
- **Changed:** requires `rasuvaeff/property-testing-core` `^1.10`. Phases pinned
  in the attribute without `Phase::Random` on a property with no examples are
  refused by core and reported as `Status::Error` of that test.

## 1.6.1 — 2026-12-20

- **Tests:** the suite passes against `property-testing-core` 1.9 and 1.10
  alike. The phases-without-random test gives its property one example (1.10
  rejects such a property without examples), and the unusable filesystem
  corpus datasets accept the `recall` operation, which 1.10 reports instead of
  `remember`. No source change.

## 1.6.0 — 2026-12-20

- **Added:** corpus failures are reported. Every run registers core's
  `Runner\DiagnosticListener`, so an unusable `PROPERTY_DB` — a directory that
  cannot be created or written, a path that is a regular file, an unreachable
  Redis — prints `Property "…" corpus unavailable (<operation>): <reason>` on
  Testo's `CHANNEL_STDERR` at `Level::Warning` (shown at normal verbosity), without `PROPERTY_VERBOSE`; it used to be silent.
  The verdict is unchanged. A directory corpus is written only when a property
  falsifies, so a broken directory shows on that run. A corpus seed replay that
  neither reproduces nor passes prints `replay inconclusive for corpus seed N`
  and keeps the entry. Fixes #99.
- **Changed:** requires `rasuvaeff/property-testing-core` `^1.9` (inconclusive
  corpus replays no longer fail the property; see core's 1.9.0 changelog).

## 1.5.0 — 2026-12-20

- **Changed:** a `#[Property]` whose every passing run recorded no assertion
  is reported `Status::Risky` instead of `Passed`, like a plain Testo test
  without assertions. `Risky` is not a failure, so suites stay green.
  `#[ExpectNoAssertions]` declares a body that checks by throwing and keeps it
  `Passed`; with that attribute, a property that asserts on any run (or passes
  through `throws:`) is `Risky`. Before, the per-run verdict was folded into a
  pass and `#[ExpectNoAssertions]` had no effect. Fixes #97.
- **Docs:** README (EN/RU) and `llms.txt` no longer say `#[ExpectException]`
  is refused on a property — it is evaluated per run since 1.2.0; `failOn` is
  documented in `llms.txt`; the 2.8 seed promise is narrowed to the core's
  epoch policy.
- **Internal:** Infection runs only the Unit suite.

## 1.4.1 — 2026-11-27

- **Fixed:** `PROPERTY_DB_PASSWORD` is read and passed to core's
  `CorpusFactory::fromDsn()` as the Redis `AUTH` password, as core's
  documentation promised since 0.10.0. Before, the variable was ignored, so a
  shared Redis corpus behind `requirepass` could not be used: credentials in
  the DSN are rejected and every command failed with `NOAUTH`. Unset or empty
  means no `AUTH`; the password is never echoed. Fixes #92.

## 1.4.0 — 2026-11-22

- **Changed:** PHP 8.2 is supported: the `php` constraint is widened to
  `8.2 - 8.6`, the same lower bound as `testo/testo` (#90). Requires
  `rasuvaeff/property-testing-core` `^1.6`, the first core release on 8.2.
  CI runs PHP 8.2, and `Prefer lowest` runs on it.

## 1.3.1 — 2026-11-21

- **Changed:** PHP 8.6 is supported: the `php` constraint is widened to
  `8.3 - 8.6` (#88). CI runs PHP 8.6 as a regular matrix entry; the
  backward-compatibility job runs on PHP 8.5.

## 1.3.0 — 2026-11-21

- **Changed:** the diagnostics, the `PROPERTY_VERBOSE` trace, the `PROPERTY_*`
  resolution and the `failOn` handler come from `rasuvaeff/property-testing-core`
  1.5 (`DiagnosticLines`, `TraceListener`, `Environment`, `FailOnTrialExecutor`,
  `RunStatistics::of()`) instead of a copy kept in step with the PHPUnit adapter
  by hand (#83). Texts, channels and order are unchanged, with one exception: a
  share on an exact half is rounded up on the exact ratio, so `23/40` now reads
  58% under PHP 8.4+, where the float ratio printed 57% (PHP 8.3 already printed
  58%).
- **Added:** a warning when the body discarded an explicit example with
  `Assume::that()` — the example passes but checked nothing
  (rasuvaeff/property-testing-core#188).
- deps: `rasuvaeff/property-testing-core` `^1.2` → `^1.5`.

## 1.2.1 — 2026-11-20

- **Fixed:** the `PROPERTY_VERBOSE` trace went to Testo's `CHANNEL_STDOUT`, which the terminal renderer shows only with `-v` — observed in a real run on Testo 0.10.59: without `-v`, no trace line for a passing or a failing property. It is now on `CHANNEL_STDERR`, like the distribution report and the discard warning, and shows at normal verbosity (#84).
- **Fixed:** an exception the engine throws out of `PropertyRunner::run()` (any `PropertyTestingException`) is reported as an error of that test, its message intact and the attributes of the runs that completed kept, instead of aborting Testo's pipeline with an opaque `PipelineFailure`. With core 1.4 this is `GenerationErrorException` — a generator that threw while drawing an input — whose message carries the seed and attempt that reproduce it (rasuvaeff/property-testing-core#185). Other exceptions out of a listener still abort the run, as before.
- **Docs:** the `AGENTS.md` environment contract lists `PROPERTY_EXHAUSTIVE` and `PROPERTY_SEARCH_RUNS` (#85).
- deps: `vimeo/psalm` `^6.16` → `^7.0`. Psalm 7 flags the `Assert::instanceOf()` that records a fulfilled `throws:` on the assertion history as a redundant condition (the `instanceof` guard above it has already proved it), so the value crosses to the assert as `mixed` — the call is a record, not a proof.
- test: the `failOn` fallback for a run with no previous error handler is covered by a test opted out of Testo's error-handler plugin with `#[WithoutErrorHandler]`, so the 100% MSI gate holds on testo 0.10.57+ without ignoring the `FalseValue` mutant in `TestoTrialExecutor::execute` (php-testo/testo#429).
- **Changed:** `composer mutation` now runs Infection with `--with-uncovered`, so code the tests execute but do not name in `#[Covers]` is mutated and counted in the MSI (421 mutants instead of 396; overall MSI stays 100%). The infection config gains the shared template entries (ignore of parameter defaults in signatures, `PublicVisibility`/`ProtectedVisibility` off). Tests added for the setup-error `TypeError`/`ValueError` path, a thrown `AssumptionSkipped`, a risky run without a failure, `failOn` delegation to a previous error handler, and the `TargetImproved` verbose line. No `src/` changes.

## 1.2.0 — 2026-10-08

- **Changed:** Testo assertion and test-double expectations now run for every generated property input, so an unmet expectation identifies and shrinks the failing input. `#[ExpectException]` is evaluated per run. (#66)
- **Added:** `#[Property(failOn: ...)]` converts selected PHP warnings, notices and deprecations into `ErrorException` failures for the generated input; the failure shrinks with that input, while `@` suppression remains effective. (#67)

## 1.1.0 — 2026-10-02

- **Added:** generators written on the property's parameters with core's
  `#[Generate]` (#68). Without `auto`, the attributes alone are enough
  when they cover every parameter — no generators method needed — and they may
  share the parameters with a provider; under `auto: true` they sit between
  the provider and the `@param` type. Requires `rasuvaeff/property-testing-core`
  `^1.2`.
- **Changed:** without `auto`, a parameter neither the provider nor
  `#[Generate]` covers is refused naming the method and the parameter, instead
  of the engine's `No generator for parameter "x"`.

## 1.0.0 — 2026-09-20

The stability release, in step with `rasuvaeff/property-testing-core` 1.0.0.
The adapter's surface is that of 0.12.0, unchanged: `#[Property]` with its
knobs, `PropertyInterceptor`, `TestoTrialExecutor`, `VerboseListener`, the
environment table and the drop-in contract with the frozen
`rasuvaeff/property-testing` 2.8. A project on `^0.12` upgrades by widening
the constraint to `^1.0`.

- Requires `rasuvaeff/property-testing-core` `^1.0` (compatibility policy
  §8: a caret on the engine's current major).
- **Docs:** the footnotes that dated a behaviour to a core 0.x release
  (`since core 0.9`, `under core 0.9 …`) are gone from the READMEs and
  `llms.txt` — every 1.0 install has the current behaviour.

## 0.12.0 — 2026-09-20

- **Added:** the core 0.12 knobs on `#[Property]` — `exhaustive` /
  `exhaustiveBudget` (walk the parameter domain instead of sampling it),
  `flakyReplays` (re-execute the minimised counterexample; a passing replay
  is reported as flaky) and `searchRuns` (targeted search after the random
  phase for a body that calls `Target::maximize()`/`minimize()`); the
  interceptor refuses an out-of-range value by name like the other knobs.
- **Added:** `PROPERTY_EXHAUSTIVE` (a flag) and `PROPERTY_SEARCH_RUNS` (a
  non-negative integer, `0` switches the search off) dial the suite, the way
  `PROPERTY_DERANDOMIZE` and `PROPERTY_RUNS` do.
- **Added:** the interceptor reports every `Classify::tabulate()` table with
  its pairwise intersections, whether exhaustive mode walked the domain (or
  why it sampled, as a warning), and the search report, beside the
  distribution line; `PROPERTY_VERBOSE` logs every `TargetImproved` event.
- Requires `rasuvaeff/property-testing-core` `^0.12`; the
  `tests/Support/CoreCompat` shim that spanned the 0.9–0.11 lines is gone.

## 0.11.2 — 2026-09-19

- **Fixed.** A wide `throws:` swallowed a failed assertion: Testo's
  `AssertionException` and `ExpectationFailed` extend `\LogicException`, so
  `throws: \LogicException::class` — or `\Exception`, `\Throwable` —
  matched a failing `Assert` in the body and the property passed on a
  falsified body, the T-1 of 0.11.0 on the new knob. The interceptor
  refuses such a class when the property is set up, naming why; the
  executor never takes an assertion failure for the expected throw,
  whatever class was named (#61). `testo/assert` is a direct requirement,
  as the executor now reads its types.

## 0.11.1 — 2026-09-19

- **Changed.** Accepts `rasuvaeff/property-testing-core` `^0.11` alongside `^0.9`/`^0.10`. Nothing in 0.11.0 reaches this package: the release is additive (the `PropertyTestingException` marker, `AssumptionSkipped` promoted to `@api`, `Gen::stringOf()` defaults, docblock reading in `Gen::forClass()`), and the suite is green against it unchanged.

## 0.11.0 — 2026-09-18

- `#[Property]` combined with Testo's `#[ExpectException]` is refused as an
  error of the test (`cannot be combined with #[ExpectException]; use throws:
  instead`), the way a data provider already was. The expectation interceptor
  runs outside the property and sees only the aggregate
  `PropertyViolationException` — a `RuntimeException` — so
  `#[ExpectException(\RuntimeException::class)]` was satisfied by any
  falsification, a failed assertion included, and the test came back green
  (#56).
- `#[Property(throws: SomeException::class)]`, appended as the last
  parameter: the exception class every run must throw, with the PHPUnit
  adapter's `PropertyCheck::throws()` semantics — throwing it (or a subclass)
  passes the run, returning normally fails it with `Expected <class> to be
  thrown, but it was not` and shrinks the input, another class is that run's
  failure; a skip and an `Assume::that()` discard keep their meaning. The
  matching throw is recorded as an assertion, so a body that only throws is
  not reported as risky (#57).
- A generators key that is not a parameter of the property is refused with or
  without `auto: true`; it used to be ignored silently without `auto`. A
  provider shared by two properties of different arity is therefore refused —
  give each property its own (#58).
- The attribute is a data holder and the interceptor validates it. Testo
  instantiates `#[Property]` before the interceptor runs, so `runs: 0`, a
  negative cap, `path` without `seed` or `generators: [Cls::class, 'missing']`
  used to abort the pipeline (`Error during test execution pipeline.`, reason
  in `previous`); they are now the test's own error, `#[Property] on
  "<method>" cannot be set up: …`. `Property::$generators`/`$examples`
  accordingly accept — and keep as written — a non-callable array, which
  widens their type from `\Closure|string|null` to
  `\Closure|array|string|null`; the attribute constructor no longer throws.
- `PropertyInterceptor::__construct(listeners:)` is documented (README ×2,
  `llms.txt`) with the `testo.php` plugin recipe for attaching a
  `PropertyListener`, which the suite now executes end to end.
- The environment table says what core 0.10 does: `PROPERTY_VERBOSE` and
  `PROPERTY_DERANDOMIZE` are off for `false`/`off`/`no` as well as `''`/`0`
  (README ×2, `llms.txt`); the package `AGENTS.md` had it since 0.10.0.
- `examples/` are a Testo suite of their own: `vendor/bin/testo
  --suite=Examples` runs them (no documented command did before), the
  stateful example carries `#[ExpectNoAssertions]` instead of coming back
  risky, and `property_test.php` demonstrates `throws:`.
- `testo/testo` is required as `^0.10.39`; the `|| ^1.0` half promised
  compatibility with a major that has not been released.

## 0.10.0 — 2026-09-12

- Accepts `rasuvaeff/property-testing-core` `^0.10` alongside `^0.9`.
- Documentation catches up with core 0.9 and 0.10, from the family's 1.0
  review: a partly skipped property spends a **separate** budget rather than
  counting against `maxDiscards` (README ×2), `maxDiscards` caps both budgets
  when set and leaves them different when unset (attribute table ×2), and the
  two flag variables are off for `false`/`off`/`no` as well as `0`
  (`AGENTS.md`).
- `AGENTS.md` no longer routes the corpus through `CorpusFromEnv::resolve()`,
  a class this package removed in 0.7.0; it is core's `CorpusFactory::fromDsn()`.
- `psalm.xml` no longer enables `ext-redis` and `composer-require-checker.json`
  no longer whitelists `Predis\Client` and `Redis`. Both were left over from
  0.6, when this package parsed the DSN itself; neither `src/` file has
  mentioned Redis since.
- `composer rector` is green again: the anonymous `CaseInstance` stub in the
  interceptor's suite is a `readonly` class, as `ReadOnlyAnonymousClassRector`
  asks. It had been red since the stub was introduced, which is `composer
  release-check` red — `composer build` does not run rector.
- Three characterizations resolve the engine's own spelling instead of pinning
  the one core 0.9 uses, so they stay exact while this package's constraint
  spans two core lines: the exception a bounded-attempt generator gives up with
  (`GenerationExhausted` in 0.9, `GenerationExhaustedException` from 0.10) and
  the counterexample field counting `Assume::that()` discards (`skips` in 0.9,
  `discards` from 0.10, where `skips` becomes the environmental count). The new
  `Tests\Support\CoreCompat` provokes the exception rather than naming it — a
  literal for either spelling is a reference to a class the other engine does
  not have — and reads the field through `CounterExample::toArray()`. It is
  temporary by construction and goes away when the constraint narrows again.

## 0.9.0 — 2026-09-05

- The `Classify` distribution line is written to `Messenger::CHANNEL_STDERR`
  instead of `CHANNEL_STDOUT`, so it survives a run that contains a failure.
  Testo's terminal renderer writes the stderr channel through as-is and streams
  every other channel only at `-v`, rescuing a stdout message at normal
  verbosity solely when the whole run holds one passing test — so in a real
  suite the distribution was never shown, and specifically not on the red run,
  which is when `Classify::when()` and `Classify::label()` are read at all. The
  level stays `Info`; only the channel decides visibility. The PHPUnit adapter
  already printed both lines unconditionally.
- Requires `rasuvaeff/property-testing-core` `^0.9`, where an environmental skip
  no longer spends the discard budget: a machine missing a dependency is no
  longer told to narrow generators that were never at fault. The excessive-
  discard warning printed here reads the engine's discard counter, so it stops
  firing on such a machine without a change of its own.

## 0.8.0 — 2026-09-04

- A skipped run — from the body or from a lifecycle hook — is reported to the
  engine as `TrialOutcome::skipped()` rather than as a plain discard, so a
  recorded regression whose replay only skipped is kept instead of pruned. A
  machine without the dependency the body guards against used to delete the
  counterexample for every machine that has it. Requires
  `rasuvaeff/property-testing-core` ^0.8.
- A `SkipTest` or `CancelTest` raised from a **lifecycle hook** now skips the
  property, the way `README.md` has always described it. The lifecycle
  interceptor is innermost, so a hook's throw never reached the handler that
  turns a skip from the body into a status: the engine took it as a
  falsification and shrank around the skip, re-running the hook on every trial.
- `PROPERTY_PATH` without a pinned seed is refused instead of doing nothing.
  The adapter draws a random seed for an unseeded property, so the engine's own
  "a path needs a seed" check never fired and the path silently described a
  descent of a run that never happened.
- An attribute argument PHP rejects with a `TypeError` or `ValueError` —
  `generators: [Provider::class, 'missingMethod']` is not a callable — is
  reported as this test's error with the reason in the message, instead of
  escaping the pipeline and coming back as `Status::Aborted` with the reason
  buried in `previous`. A generators or examples provider that is not static
  and has no test-case instance to run on says so by name.

## 0.7.3 — 2026-09-04

- Allows `rasuvaeff/property-testing-core` `^0.7`.
- Tests are isolated from a `PROPERTY_DB` exported for the whole run: the suite
  no longer replays or records an ambient corpus behind the assertions.

## 0.7.2 — 2026-09-03

- Repair the interceptor benchmark fixture so it runs through a configured
  nested Testo pipeline and compares the current implementation with a
  baseline.

## 0.7.1 — 2026-09-03

- Allows `rasuvaeff/property-testing-core` `^0.6` beside `^0.5`: the 0.6 line changes nothing the adapter calls (the corpus and environment parsing it delegates keep their API), and its `SEQUENCE_EPOCH` bump only fences off seed entries recorded under 0.5.

## 0.7.0 — 2026-09-02

- Requires `rasuvaeff/property-testing-core` `^0.5`. The corpus resolution
  and the `PROPERTY_*` parsing now come from the engine (`CorpusFactory`,
  `EnvironmentOverrides`); the adapter's own `CorpusFromEnv`, `RedisDsn` and
  `LazyPhpRedisCorpusClient` (all `@internal`) are gone. `PROPERTY_RUNS` /
  `PROPERTY_SEED` past the integer range are refused instead of saturating.
- The `PROPERTY_DB` Redis DSN has the IANA shape:
  `redis://host[:port][/db][?prefix=key-prefix]`, `rediss://` for TLS. The
  path is the database index; the pre-0.7 form with the key prefix in the
  path (`redis://host/suite-a:`) is refused with the new spelling in the
  message.
- A property whose every run skipped (`SkipTest` from the body or a hook) is
  reported as a skipped test carrying the first skip, instead of giving up
  after `maxDiscards` with the advice to narrow the generators. Partly
  skipped runs stay discards.
- A misconfigured property — a missing generators method, an unresolvable
  provider, a bad `PROPERTY_RUNS`, an unknown phase or edge-case mode — is
  reported as `Status::Error` with the exception as its failure, instead of
  being thrown through the pipeline and surfacing as an aborted run with the
  message buried in `previous`.
- `#[Property]` combined with a data provider, and `#[Property]` on a
  function-based case, are refused as errors instead of silently overwriting
  the provider's arguments or running the function once without any.
- A throw from a lifecycle hook or a downstream interceptor is the run's
  failure (shrunk like any other) instead of aborting the property without a
  counterexample; a run that ends `Aborted` or `Risky` is a failure, no
  longer a pass.
- README: what the adapter combines with — hooks run per generated input,
  `#[ExpectException]` does not see the body, `PROPERTY_PATH` is for one test.

## 0.6.2 — 2026-08-20

- Coverage is now merged across runs instead of kept from the last one. Each
  trial opens its own coverage window, so last-write-wins dropped every line a
  random input executed only sometimes, and made per-property coverage depend
  on the seed. The aggregate now merges each run's `CoverageResult`, and sums
  `duration` so the reported time is the whole property's rather than the last
  trial's.
- A per-run `Skipped`/`Cancelled` status is now a discard, not a silent pass. A
  property whose body threw `SkipTest` on every run reported green having
  asserted nothing; it now gives up like an all-discarded property.
- `PROPERTY_DB` with credentials in its userinfo (`redis://user:pass@host`) is
  rejected instead of silently dropped — `parse_url` would discard them and the
  connection would go without AUTH. The error never echoes the DSN.
- The resolved corpus is memoized per `PROPERTY_DB` value, so a suite sharing a
  Redis corpus builds one client (and opens one connection) rather than one per
  property.

## 0.6.1 — 2026-08-20

- `PROPERTY_DB` with a non-`redis` URI scheme is now a configuration error
  instead of a directory named after the scheme. Only an exact `redis://`
  prefix was recognised, so a `rediss://` typo — or any other scheme — fell
  through to `FilesystemCorpus` and silently wrote the corpus to a directory
  nobody reads, exactly the "silent fall back to the filesystem" the design
  forbids. Scheme matching is now case-insensitive (`Redis://` is a shared
  corpus) and the error names the scheme but not the DSN, which may carry
  credentials. A path with no scheme is unchanged.

## 0.6.0 — 2026-08-16

- Added `#[Property(auto: true)]`: a generator is derived from the property's
  own signature for every parameter the provider does not cover, via core
  0.4's `Gen::forParameters()` (`@param` psalm type over native type; a type
  it cannot read throws naming the method and the parameter). The provider —
  explicit or the `<testMethod>Generators` convention — becomes the overrides
  and may be partial; a full provider stays legal; with `auto` a provider key
  that is not a parameter of the property is an error. Strictly opt-in — it
  will never become the default — and deliberately without a `PROPERTY_AUTO`
  environment variable. `auto: false` behavior is unchanged.
- Requires `rasuvaeff/property-testing-core` `^0.4`.

## 0.5.0 — 2026-08-15

- `#[Property]` `generators` and `examples` now accept reusable callable
  providers: array callables, `Class::method` strings, invokable objects, and
  (on PHP 8.5) inline closures and first-class callables. Local provider
  methods keep precedence over global function names, and the existing
  convention remains the default.
- The public provider properties now expose `Closure|string|null` so callable
  providers can be retained without executing them while the attribute is
  constructed.

## 0.4.0 — 2026-08-15

- `PROPERTY_DB` now also takes a `redis://host[:port][/key-prefix]` DSN, which
  builds core 0.3's `RedisCorpus`. Until now that class existed and no suite
  could reach it: the engine reads no environment by design, and this adapter
  hardcoded the filesystem corpus — so a corpus shared between CI and
  developers was available only to harnesses that construct the runner
  themselves. A directory keeps meaning exactly what it meant. `ext-redis` is
  preferred when loaded, `predis/predis` otherwise, and neither installed is an
  error rather than a silent fall back to the filesystem.

## 0.3.0 — 2026-08-15

- Added `edgeCases` to `#[Property]` and `PROPERTY_EDGE_CASES` (`mixin` or
  `none`) to the environment, reaching core 0.3's switch for the numeric
  boundary bias. Turning it off stops a property that cannot use `0`, `±1` or a
  range's ends from spending one run in five on a value it discards. The
  variable overrides the attribute, like every other CI-facing knob, and an
  unknown value throws rather than silently keeping the bias it was told to
  drop.
- The falsification message ends with the shrink path, and this package's
  golden pins that message whole again — the transitional tolerance that let
  core ship the line is gone. Both READMEs say how to replay a descent with
  the path beside the seed.
- **Requires `rasuvaeff/property-testing-core` `^0.3`.**

## 0.2.0 — 2026-08-14

- Added the 0.2 run knobs to `#[Property]` and to the environment: `shrink`
  and `shrinkBudgetMs` (report a counterexample as generated, or bound the
  descent), `phases` (`PROPERTY_PHASES`), `derandomize`
  (`PROPERTY_DERANDOMIZE`) and `path` (`PROPERTY_PATH`, replaying a recorded
  shrink descent instead of searching for it again). Precedence follows one
  rule, now stated in the README: the environment dials the suite and wins for
  `PROPERTY_RUNS`/`PROPERTY_PHASES`/`PROPERTY_DERANDOMIZE`, while the attribute
  pins the property and wins for `seed`/`path`. A `path` without a `seed` is
  rejected by the attribute itself, so the error names the attribute rather
  than the config built from it.
- **Requires `rasuvaeff/property-testing-core` `^0.2`.** The knobs above are
  0.2 engine fields; there is no version of this adapter that offers them
  against core 0.1.

## 0.1.0 — 2026-08-09

- Initial release: the Testo adapter extracted from `rasuvaeff/property-testing`
  2.8.1 as a drop-in replacement — the `#[Property]` attribute keeps its FQCN
  (`Rasuvaeff\PropertyTesting\Property`), the interceptor, trial executor and
  verbose listener move to the `Rasuvaeff\PropertyTesting\Testo` namespace.
- The engine (generators, shrinking, runner, regression corpus, events, state
  machine) now comes from `rasuvaeff/property-testing-core`.
- Behaviour preserved from 2.8: reflection conventions
  (`<method>Generators`/`<method>Examples`), the
  `PROPERTY_RUNS`/`PROPERTY_SEED`/`PROPERTY_VERBOSE`/`PROPERTY_DB` environment
  contract, counterexample message formats, corpus format and replay
  semantics, seed determinism, and Testo coverage-attribute aggregation.
