# JobRadar Constitution

## Core Principles

### I. Context Boundaries and Messaging

Ingestion, Enrichment, Matching and Delivery MUST NOT use each other's classes or tables. They
communicate only through asynchronous message classes in `src/Shared/Contract`; shared
framework-free primitives live in `src/Shared/Kernel`. Each context owns one PostgreSQL schema,
with no queries and no foreign keys across schemas; other contexts' data is referenced by ID.
Contexts MUST NOT depend on platform code. A message carries the vacancy ID plus only the fields
its spec names. Rationale: any context can later be extracted without rewriting the others.

Sources: AGENTS.md "Where code goes"; docs/architecture.md "Boundaries"; ADR 0002, 0003, 0007.
Enforced by Deptrac (`deptrac.contexts.yaml`).

### II. Framework-Free Domain

The Domain layer of every context and `src/Shared/Kernel` MUST be plain PHP: no Symfony and no
Doctrine classes, attributes included. ORM mapping lives in Infrastructure. Value objects check
their invariants in the constructor and throw. Rules for Application, Infrastructure and UI are
an open question in docs/architecture.md and are not yet binding.

Sources: AGENTS.md "Where code goes"; docs/architecture.md "Layers inside a context";
ADR 0007. Enforced by Deptrac (`deptrac.domain.yaml`).

### III. Test-First on Real Infrastructure and Recorded Fixtures

New behaviour MUST have a test that fails without it. Integration and functional tests run
against the real PostgreSQL, Redis and RabbitMQ from `compose.yaml`, not mocks of them. No test
calls a real job board: adapter tests run on recorded responses saved as fixture files and cover
a normal and a malformed item. Tests exercise behaviour the way a caller sees it. An existing
test MUST NOT be changed or deleted to make it pass.

Sources: AGENTS.md "Tests", "Definition of Done"; src/Ingestion/AGENTS.md "Tests".
Enforced by PHPUnit in `make test`; test-first ordering is checked in review.

### IV. Idempotent Processing

Every message handler MUST be idempotent: the same message delivered twice creates no
duplicates and repeats no side effects, and every handler has a redelivery test. Importing the
same item again updates the vacancy identified by source plus external ID; it never creates a
duplicate. Retries go through Messenger with backoff, never hand-written loops. Until the
transactional outbox is decided (Module 7), losing an event between commit and publish is an
accepted risk.

Sources: ADR 0003 "Decision"; AGENTS.md "Conventions the tools don't check yet";
src/Ingestion/AGENTS.md "Source adapter contract", "External data"; docs/architecture.md
"Open questions". Enforced by the required redelivery tests in `make test`.

### V. Untrusted External Data Stored Raw

Data from job board APIs is untrusted. The raw response MUST be stored exactly as received, with
its fetch time, and never edited; normalization reads from raw and can be re-run. Shape is
checked at the adapter boundary; a missing value stays `null` and is never guessed. One
malformed item is logged and skipped, and one failing source does not stop the others. Every
vacancy keeps its original URL and source name for attribution.

Sources: src/Ingestion/AGENTS.md "External data", "Source adapter contract". No tool enforces
this yet; adapter fixture tests (Principle III) cover it.

### VI. Deterministic Quality Gates

`make check` (its steps are defined in the Makefile) MUST be green before a task is reported
done and before a PR is merged; CI runs the same target. A check MUST NOT be weakened to get
green: no `@phpstan-ignore`, no `ignoreErrors`, no baseline, no `skip_violations`, no loosened
rule or tool config. The code is fixed instead; if the fix changes behaviour, a human decides.

Sources: AGENTS.md "Quality gates", "Definition of Done"; Makefile `check`; `.github/workflows/ci.yml`.
Enforced by `bin/guard`, PHP-CS-Fixer, PHPStan (level max), Deptrac and PHPUnit.

Operational rules (commands, file layout, coding conventions, database migrations, boundaries
for dependencies and configuration) are not repeated here: AGENTS.md is their source.

## Specification Standards

- Functional requirements MUST be written in EARS form (ubiquitous, event-driven, state-driven,
  unwanted-behaviour or optional-feature patterns), one testable statement each.
- Acceptance scenarios MUST use Given/When/Then.
- Every non-functional requirement MUST state a number and a verification method (test, metric,
  or check) that shows whether it is met.
- Every spec MUST have an Out of Scope section.
- Specs describe behaviour and data, not implementation: no class names, libraries or SQL.
- A spec or plan that settles an open question from docs/architecture.md MUST close it there in
  the same PR: move the answer into the relevant section and remove the row.

## Development Workflow

- A feature follows spec → clarify → plan → tasks → analyze before any production code is written.
- Fixes and chores need no spec; they still follow Principles I–VI.
- A new Composer package, image or action is proposed in the plan with its version and the
  registry or release page on which that version was checked; it is installed only after approval.
- A change that conflicts with an ADR stops and asks; it is not done silently.
- Work happens on a branch from `master` with Conventional Commits. A PR into `master` needs
  green CI; a human pushes, opens and merges it. Agents never push or merge.

## Governance

AGENTS.md (root and per-context), the ADRs in `docs/adr/` and docs/architecture.md remain the
source of truth. This constitution summarizes them for Spec Kit; on a conflict, the source wins 
and this document is amended to match. The constitution is corrected in the same pull request. A
rule enters the constitution as MUST only once it holds in a source document.

Amendments are made by PR, reviewed and merged by a human, and versioned with semantic
versioning: MAJOR for removing or redefining a principle, MINOR for a new principle or section
or materially expanded guidance, PATCH for clarifications and wording. Every `/speckit-plan`
includes a constitution check, and every PR review verifies compliance with Principles I–VI.

**Version**: 1.0.0 | **Ratified**: 2026-12-16 | **Last Amended**: 2026-12-16
