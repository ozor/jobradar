# 8. Arbeitnow as the first job source

Date: 2026-12-17

## Status

Accepted

## Context

The first feature needs one real job board to import from. The source must be legal to use through an API, free, 
and simple enough that the first spec is about the import, not about the source's quirks.

Options considered:

- Arbeitnow: a free public JSON API, no key, 300 items per page, updated hourly, newest first.
  Its terms ask not to abuse the API and to link back. Listings lean to Germany and Europe; many descriptions are in German.
- Remotive: a free public API for remote jobs. It requires attribution and limits how often it may be called (`src/Ingestion/AGENTS.md`), 
  and it covers remote roles only.
- Boards that need registration and an API key (for example Adzuna): more setup and terms to manage before the first import.
- Scraping job sites without an API (for example LinkedIn): against their terms of use.

## Decision

Arbeitnow is the first source, specified in `specs/001-ingestion/spec.md`. 
Remotive is the second source, added later as a new adapter and configuration entry through the same source port.

## Consequences

- No credentials are needed for the first feature; recorded responses are enough for tests.
- Arbeitnow publishes no rate limit, so the project sets its own polite limit in configuration.
- Items have no update time: changes are detected by comparing normalized content.
- Every vacancy keeps its original URL, which also covers the link back Arbeitnow asks for.
- The second source tests that the source port really is source-agnostic (FR-ING-05).
