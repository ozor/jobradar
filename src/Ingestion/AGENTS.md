# AGENTS.md: Ingestion context

These rules add to the root `AGENTS.md`; on a conflict, ask.

Ingestion imports vacancies from public job board APIs (Arbeitnow, Remotive),
keeps the raw responses, normalizes them into vacancies, removes duplicates
and publishes `VacancyImported`. Its tables live in the `ingestion` schema.

## Spec first

- Behavior, entities and the `VacancyImported` payload come from the
  Ingestion spec in `specs/` (Module 2). It doesn't exist yet. Until it
  does, stop and ask before adding an entity, an event field beyond the
  vacancy ID, or a source. Only these three wait for the spec; other code in
  the context follows the rules below without asking.
- `VacancyImported` is published only for a new vacancy or a changed text.
  An unchanged vacancy publishes nothing, so it is not enriched again.
- Open in the spec, don't decide in code: which fields `VacancyImported`
  carries and how descriptions are normalized.

## Source adapter contract

- One adapter per source, in `src/Ingestion/Infrastructure`, implementing
  the source port (an interface in `src/Ingestion/Application`).
- A new source is a new adapter plus its config. Nothing outside Ingestion
  changes, and no other adapter changes.
- An adapter only fetches and maps: it returns raw payloads with their fetch
  time and maps them to normalized fields. Saving, deduplication and
  publishing events belong to Application, never to an adapter.
- A vacancy is identified by source plus the source's external ID. Importing
  the same item again updates the vacancy; it never creates a duplicate.
- Every vacancy keeps the original URL and the source name for attribution.
- Request limits and other terms of a source are data, not code. Whether
  they live in `Source` or in config, the spec decides. Remotive requires
  attribution and limits how often it may be called.

## External data

- Store the raw response exactly as received, with the time it was fetched.
  Never edit or "clean" it: normalization reads from raw and can be re-run.
- External data is untrusted. Check its shape at the adapter boundary. A
  missing value stays `null`; never guess it.
- One malformed item is logged and skipped; it does not fail the import. One
  failing source does not stop the others.
- No hand-written retry loops. Retries go through Messenger with backoff
  (ADR 0003); the failure transport comes in Module 7.
- `symfony/http-client` and `symfony/rate-limiter` are not installed yet.
  Propose them in the plan, as the root rules say.

## Tests

- No test calls a real job board. Adapter tests run on recorded responses
  saved as fixture files.
- Each adapter has tests for mapping a normal item and a malformed item.
- The import use case has a test that importing the same item twice leaves
  one vacancy.
