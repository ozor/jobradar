# Copilot instructions

The project rules are in [AGENTS.md](../AGENTS.md) at the repository root.
Read it before suggesting or changing code. If anything here disagrees with
it, AGENTS.md wins.

Key rules for reviews and completions (a subset of AGENTS.md):

- Contexts (`src/Ingestion`, `src/Enrichment`, `src/Matching`, `src/Delivery`)
  never use each other's classes; they talk only through `src/Shared/Contract`.
- Domain code uses no Symfony or Doctrine classes, attributes included.
- Money and salaries: `Brick\Money\Money` or `Brick\Math\BigDecimal`, never
  `float`.
- No `@phpstan-ignore`, no baseline, no `skip_violations`: fix the code.
- New behaviour comes with a test. Existing tests are not changed to make
  them pass.
- Everything runs in Docker through the Makefile; `make check` must be green.
