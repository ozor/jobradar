# Feature Specification: Scheduled Vacancy Import from Arbeitnow

**Feature Branch**: `docs/001-ingestion-spec`

**Created**: 2026-12-17

**Status**: Draft

**Input**: User description: "Import vacancies from the Arbeitnow job board API on a schedule.
Requirements FR-ING-01, FR-ING-02, FR-ING-03, FR-ING-05, FR-ING-06, NFR-01, NFR-04 from the
project description. VacancyImported is published only for a new vacancy or a changed text."

## Context

Ingestion is the first step of the JobRadar pipeline. It brings vacancies from public job boards
into the system, keeps what each board sent, and tells the next step (Enrichment) when a vacancy
is new or its content has changed. This feature delivers the first source, Arbeitnow, and the
extension point through which later sources (Remotive first) are added.

### Arbeitnow source facts (checked 2026-12-16)

- One public endpoint, paged by a page number; no API key.
- Up to 300 items per page, newest first; the board updates hourly.
- Item fields: `slug`, `company_name`, `title`, `description` (HTML), `remote` (yes/no), `url`,
  `tags` (list of text), `job_types` (list of text), `location`, `created_at` (Unix timestamp).
- The last page is marked by an empty "next page" link.
- Terms: free public API, must not be abused, results must link back to Arbeitnow. No published
  request limit.

## Clarifications

### Session 2026-12-17

- Q: Where do source limits and the schedule live? → A: All source settings live in versioned
  configuration, one entry per source: active flag, schedules, page limit per schedule, request
  limit, retry settings. There is no stored source record in this feature; a vacancy stores the
  source name.
- Q: How are descriptions normalised? → A: Converted to plain text by fixed rules (FR-013).
- Q: Which fields does VacancyImported carry? → A: Vacancy ID, content version, title, company
  name, location, remote flag, tags, job types, normalised description, published at. No URL,
  source name or raw HTML; Delivery's spec adds what it needs.
- Q: What counts as a changed text? → A: A change in any field carried by VacancyImported
  other than the vacancy ID and the content version. Such a change updates the vacancy, gives it
  a new content version and publishes the event; a change in other fields only updates the
  vacancy.
- Q: How many pages does a run read? → A: Two schedules per source. An hourly run reads up to 3
  pages to find new vacancies; a daily run reads up to 50 pages to find changed ones. Reading 50
  pages every hour would be about 1,200 requests of about 2 MB a day, against Arbeitnow's request
  not to abuse the API.
- Q: What happens when the two schedules of a source collide? → A: A daily run that falls due
  during the hourly run starts as soon as the hourly run ends; it is never skipped. An hourly run
  that falls due during the daily run is skipped, because the daily run reads the same first
  pages.
- Q: What happens to an item whose description is empty after normalisation? → A: The item is
  malformed: no vacancy is created or updated, the raw record is kept, and the run summary counts
  it as skipped with the reason.
- Q: What does the run summary contain? → A: One logged summary per import run with the source,
  the schedule, the outcome, the duration, and the counts of pages fetched and items received,
  created, updated, unchanged and skipped, with skips grouped by reason. Every skipped item
  counts, whatever the reason.

### Session 2026-12-19

- Q: When a stored vacancy's latest fetch is malformed, which raw record is the vacancy rebuilt
  from? → A: Raw records are not linked to a vacancy. A rebuild uses the newest well-formed raw
  record with the same source and external ID; malformed raw records are kept but never used.
- Q: Which fields must an Arbeitnow item have to pass the shape check? → A: Required: `slug`,
  `url`, `title`, `company_name`, `description`. Optional, stored as missing: `location`,
  `remote`, `tags`, `job_types`, `created_at`. A wrong-typed field counts as missing when
  optional and makes the item malformed when required.
- Q: How long does the system wait between retries of a failed page request? → A: 2 s before
  the 2nd attempt, doubling for each later attempt, configurable per source. When the failed
  response carries a Retry-After value of 60 s or less, the system waits that long instead; a
  longer Retry-After ends the run as failed.
- Q: Which outcome values does the run summary report? → A: completed (empty "next page" link
  reached), page limit reached, failed (a page failed after all attempts, or a Retry-After
  longer than 60 s ended the run) and skipped (not started because of an overlap or an inactive
  source). A skipped run logs a summary with zero counts.

## User Scenarios & Testing *(mandatory)*

The direct user of Ingestion is the system operator; the candidate benefits indirectly through
fresh vacancies in later steps. Downstream contexts are consumers of the VacancyImported event.

### User Story 1 - Arbeitnow vacancies arrive on a schedule (Priority: P1)

Without anyone triggering it, the system regularly reads Arbeitnow and stores each vacancy it
finds, with the original link and the source name, plus the data exactly as Arbeitnow sent it.
For every vacancy seen for the first time, the next step is notified.

**Why this priority**: Without imported vacancies no other context has anything to work on. This
story alone is a usable MVP: a growing, attributed catalogue of vacancies.

**Independent Test**: Run one scheduled import against a recorded Arbeitnow response and check
the stored vacancies, the stored raw data and the published events.

**Acceptance Scenarios**:

1. **Given** Arbeitnow is an active source and no vacancies are stored, **When** the daily
   import runs against a recorded two-page response with 300 and 120 well-formed items, **Then**
   420 vacancies are stored, each with its Arbeitnow URL, the source name "Arbeitnow" and its
   external ID (the item's `slug`), and 420 VacancyImported events are published, each with
   content version 1.
2. **Given** the same run, **When** a stored vacancy is inspected, **Then** the raw item data it
   came from is available exactly as received, together with the time it was fetched.
3. **Given** the recorded response, **When** the import reads page 2 and its "next page" link is
   empty, **Then** the import requests no further page.
4. **Given** the hourly schedule has a page limit of 3 and the recorded response has 5 pages,
   **When** the hourly import runs, **Then** it requests pages 1 to 3 and no others.
5. **Given** Arbeitnow is marked inactive in configuration, **When** a scheduled time comes,
   **Then** no request is sent to Arbeitnow and nothing is stored or published.

---

### User Story 2 - Re-importing updates instead of duplicating (Priority: P1)

Arbeitnow returns the same vacancies on every run. The system recognises a vacancy it already
has by source plus external ID, updates it when its data changed, and notifies the next step only
when content carried by the event changed, so an unchanged vacancy is not processed again
downstream.

**Why this priority**: Hourly runs would otherwise multiply every vacancy and re-trigger paid LLM
enrichment for unchanged data. It is required before the import may run on a schedule.

**Independent Test**: Import the same recorded response twice, then a variant with edited items,
and count vacancies, raw records, content versions and events.

**Acceptance Scenarios**:

1. **Given** a vacancy with source "Arbeitnow" and external ID "php-dev-berlin-123" is stored
   with content version 1, **When** the next import returns the same item unchanged, **Then**
   there is still exactly one such vacancy, still at content version 1, no new raw record is
   stored for it, and no VacancyImported event is published for it.
2. **Given** the same stored vacancy, **When** the next import returns the item with a changed
   description text, **Then** the vacancy is updated to content version 2, a new raw record with
   the new fetch time is stored, and exactly one VacancyImported event with content version 2 is
   published for it.
3. **Given** the same stored vacancy, **When** the next import returns the item with only its
   `tags` changed, **Then** the vacancy is updated to content version 2 and one VacancyImported
   event is published.
4. **Given** the same stored vacancy, **When** the next import returns the item with only its
   `url` changed, **Then** the vacancy's URL is updated and a new raw record is stored, but the
   content version stays 1 and no VacancyImported event is published.
5. **Given** the same stored vacancy, **When** the next import returns the item with a
   description that differs only in HTML markup that normalises to the same text, **Then** a new
   raw record is stored, the content version stays 1 and no VacancyImported event is published.
6. **Given** an import has processed an item, **When** the same import work is delivered again
   (redelivery), **Then** no additional vacancy, raw record, content version or VacancyImported
   event appears.

---

### User Story 3 - Bad data and failures stay contained (Priority: P2)

A single broken item, a failing page or an unreachable source does not lose the rest of the
data, and the system never sends requests faster than the limit configured for the source.

**Why this priority**: External data is untrusted and the source asks not to be abused. The MVP
works without it on good days, but not reliably.

**Independent Test**: Run the import against recorded responses containing a malformed item and
a failing page, and against a source whose limit is set low; check what is stored, logged and
how requests are spaced.

**Acceptance Scenarios**:

1. **Given** a recorded page with 299 well-formed items and one item without a `url`, **When**
   the import runs, **Then** 299 vacancies are stored, the malformed item is logged with source,
   page and external ID, and the run completes.
2. **Given** a recorded item whose `location` is missing, **When** it is imported, **Then** the
   vacancy is stored with no location and the event carries no location; no value is guessed.
3. **Given** two active sources where the first does not respond, **When** their scheduled
   imports run, **Then** the second source is still imported and the failure of the first is
   logged.
4. **Given** a configured limit of 1 request per second for Arbeitnow, **When** an import reads
   five pages, **Then** no two requests to Arbeitnow start less than 1 second apart.

---

### User Story 4 - A new source is one adapter (Priority: P3)

A developer adds another job board by writing one adapter for it and one configuration entry.
Nothing outside Ingestion and no existing adapter changes.

**Why this priority**: Remotive is planned next; the extension point must exist now so the first
source does not leak into shared behaviour. No second real source is delivered here.

**Independent Test**: Register a test-only source adapter backed by fixture data with its own
configuration entry and run the import; it behaves like Arbeitnow for storage, deduplication and
events.

**Acceptance Scenarios**:

1. **Given** a test-only source adapter and its configuration entry are added, **When** its
   scheduled import runs, **Then** its vacancies are stored, attributed to that source and
   deduplicated by that source plus external ID, without any change to Arbeitnow's adapter or to
   other contexts.
2. **Given** two sources each return an item with external ID "123", **When** both are
   imported, **Then** two separate vacancies exist, one per source.

---

### Edge Cases

- The "next page" link never becomes empty (source bug): the run stops at the page limit of its
  schedule and its summary reports the outcome "page limit reached".
- More than 3 pages of new vacancies appear within one hour: the hourly run misses the older of
  them; the next daily run picks them up.
- The daily run of a source falls due while its hourly run is in progress: the daily run waits
  and starts as soon as the hourly run ends; it is never skipped.
- The hourly run of a source falls due while its daily run is in progress: the hourly run is
  skipped and logged. It loses nothing, because the daily run reads the same first pages.
- A run is still going when the next run of the same schedule falls due: the new run is skipped
  and logged. Runs of one source never overlap.
- A page returns an error or an unreadable body: the page is retried with doubling delays, or
  after the source's Retry-After value when it is 60 s or less, up to the configured number of
  attempts; after that the run for that source ends, already processed items stay, and the
  failure is logged. A Retry-After longer than 60 s ends the run as failed at once, with no
  further request. The next scheduled run starts again from page 1.
- The response is not in the expected shape at all (for example the list of items is missing):
  treated like a failing page; nothing is stored from it.
- An item without `slug`: it cannot be identified, so it is logged and skipped; nothing is stored
  for it.
- An item that has a `slug` but fails the shape check: its raw data is stored so it can be
  normalised again later, no vacancy is created or changed, and the item is logged.
- The same `slug` appears twice in one run (items shift between pages while paging, since the
  list is newest first): one vacancy results; the second occurrence counts as a re-import.
- A vacancy no longer appears in Arbeitnow: it is left as it is (archiving is out of scope).
- `created_at` is not a valid timestamp: "published at" is stored as missing; the item is not
  rejected for it.
- A description is empty after normalisation: the item is malformed. No vacancy is created or
  updated, the raw record is kept, and the run summary counts the item as skipped with the
  reason.

## Requirements *(mandatory)*

Requirements use EARS patterns. The tag in parentheses links each one to the project
requirement it implements.

### Functional Requirements

**Source configuration and schedules**

- **FR-001**: The system shall read every source's settings from versioned configuration, one
  entry per source: name, active flag, schedules with a page limit for each, request limit and
  retry settings. Changing a setting shall need no code change.
- **FR-002** (FR-ING-01): When a schedule of a source triggers, the system shall fetch that
  source's vacancies if the source is active, reading at most the page limit of that schedule.
- **FR-003** (FR-ING-01): While a source is inactive, the system shall send no request to it.
- **FR-004** (FR-ING-01): The system shall give each source two schedules: a frequent run that
  reads the newest pages to find new vacancies and a less frequent run that reads deeper to find
  changed ones.
- **FR-005** (FR-ING-01): When importing Arbeitnow, the system shall request pages in order from
  page 1 and stop after the page whose "next page" link is empty or after the page limit of the
  running schedule, whichever comes first.
- **FR-006** (FR-ING-01): While an import of a source is running, the system shall not run
  another import of the same source at the same time, whichever schedule triggers it.
- **FR-025** (FR-ING-01): When the daily run of a source falls due while its hourly run is in
  progress, the system shall start the daily run as soon as the hourly run ends.
- **FR-026** (FR-ING-01): When the hourly run of a source falls due while its daily run is in
  progress, the system shall skip the hourly run and log it.
- **FR-028** (FR-ING-01): When an import run of a source ends, the system shall log one run
  summary with the source, the schedule (hourly or daily), the outcome, the duration, and the
  counts of pages fetched and items received, created, updated, unchanged and skipped, with
  skipped items grouped by reason. Every skipped item shall be counted, whatever the reason.
  The outcome shall be one of: completed (the page with an empty "next page" link was read),
  page limit reached (the run stopped at the page limit of its schedule), failed (a page failed
  after all attempts, or a Retry-After longer than 60 seconds ended the run) or skipped (the run
  did not start because another run of the source was in progress or the source is inactive).
  When the last page read is both at the page limit and has an empty "next page" link, the
  outcome shall be completed. A skipped run shall log a summary with zero counts.

**Raw data**

- **FR-007** (FR-ING-02): When an item with an external ID is fetched and its data differs from
  the newest raw record stored with its source and external ID, well-formed or not, the system
  shall store a new raw record containing the item exactly as received (every field and value,
  including fields the system does not use), the source name, the external ID and the fetch
  time.
- **FR-008** (FR-ING-02): The system shall never modify or delete a stored raw record as part of
  importing.
- **FR-009** (FR-ING-02): The system shall be able to rebuild a vacancy's normalised fields from
  the newest well-formed raw record with the vacancy's source and external ID alone. A raw record
  is well-formed when it passes the shape check and its description is not empty after
  normalisation; a malformed raw record is kept but never used to rebuild a vacancy.

**Vacancies and deduplication**

- **FR-010** (FR-ING-03): When a fetched item has a source and external ID that no stored vacancy
  has, the system shall create a vacancy from it with content version 1.
- **FR-011** (FR-ING-03): When a fetched item has the source and external ID of a stored vacancy,
  the system shall update that vacancy and shall not create another one.
- **FR-012** (FR-ING-06): The system shall store with every vacancy the source name and the
  original vacancy URL as given by the source.
- **FR-013**: When a vacancy is created or updated, the system shall store its title, company
  name, location, remote flag, tags, job types, normalised description and published at (the
  source's creation time); a value missing in the source shall be stored as missing. The
  normalised description is plain text produced from the source HTML by these rules, in order:
  1. Block elements and line breaks (`<br>`) become line breaks.
  2. Each list item starts on its own line with "- ".
  3. All other tags are removed; the text of a link is kept and its target is dropped.
  4. HTML entities are decoded.
  5. Runs of spaces collapse to one space.
  6. At most one empty line appears in a row.
  7. Leading and trailing whitespace is trimmed.

**Content version and event to downstream contexts**

- **FR-014**: The content of a vacancy shall be the fields carried by VacancyImported except the
  vacancy ID and the content version: title, company name, location, remote flag, tags, job
  types, normalised description and published at.
- **FR-015**: When a vacancy is created, the system shall publish one VacancyImported event for
  it.
- **FR-016**: When an update changes the content of a vacancy, the system shall increase its
  content version by one and publish one VacancyImported event for it.
- **FR-017**: When an update does not change the content of a vacancy, the system shall keep its
  content version and publish no VacancyImported event.
- **FR-018**: The VacancyImported event shall carry exactly these fields: vacancy ID, content
  version, title, company name, location, remote flag, tags, job types, normalised description
  and published at. A field missing on the vacancy shall be missing in the event. The event shall
  not carry the URL, the source name or raw HTML.

**Untrusted data and failures**

- **FR-019**: If an item has no external ID, then the system shall log it with the source and
  page and skip it.
- **FR-020**: If an item with an external ID fails the shape check, then the system shall store
  its raw record, log it, leave any existing vacancy unchanged and continue with the next item.
- **FR-029**: The shape check of an Arbeitnow item shall require `slug`, `url`, `title`,
  `company_name` and `description`, each present with the expected type; `location`, `remote`,
  `tags`, `job_types` and `created_at` shall be optional. If an optional field is missing or has
  the wrong type, then the system shall store it as missing and accept the item; if a required
  field is missing or has the wrong type, then the item fails the shape check.
- **FR-027**: If an item's description is empty after normalisation, then the system shall treat
  the item as malformed: keep its raw record, create or update no vacancy, and count the item in
  the run summary as skipped with the reason.
- **FR-021**: If a page request fails or returns a body that is not the expected shape, then the
  system shall retry it up to the configured number of attempts, waiting the configured first
  delay before the 2nd attempt and twice the previous delay before each later one, and after that
  end the import of that source, keep what was already processed and log the failure.
- **FR-030**: If a failed page response carries a Retry-After value, then the system shall wait
  that long before the next attempt instead of the computed delay; if the value is longer than
  60 seconds, then the system shall send no further request and end the run as failed.
- **FR-022**: If the import of one source fails, then the system shall still import the other
  active sources.

**Extension point**

- **FR-023** (FR-ING-05): The system shall support adding a source by adding one source adapter
  and one configuration entry, with no change in other contexts and no change to other adapters.
- **FR-024** (FR-ING-05): The adapter of a source shall only fetch data and map it to the
  normalised vacancy fields; storing, deduplication, content versioning and publishing shall be
  shared by all sources.

### Non-Functional Requirements

- **NFR-001** (NFR-01): Processing the same import work twice shall create 0 additional
  vacancies, 0 additional raw records, 0 content version increases and 0 additional
  VacancyImported events. Verification: a redelivery test for every message handler of the
  feature, and a test that imports the same recorded response twice and counts all four.
- **NFR-002** (NFR-04): Requests to a source shall not exceed its configured limit. Default for
  Arbeitnow, which publishes no limit: 1 request per second. Verification: a test with a
  controlled clock that imports 5 recorded pages and asserts the spacing of request start times.
- **NFR-003**: A request to a source shall fail after 5 seconds without a connection or 30
  seconds without a response. Verification: a test against a stub that does not answer.
- **NFR-004**: Defaults for Arbeitnow: hourly run with a limit of 3 pages, daily run with a limit
  of 50 pages, 3 attempts per page, first retry delay 2 seconds (so 2 s, then 4 s). At most
  24 × 3 + 50 = 122 page requests a day without retries. Verification: a test that reads the
  configuration and asserts these values, and a test with a controlled clock that fails a page
  twice and asserts the waits of 2 s and 4 s, then a Retry-After of 30 s and asserts a wait of
  30 s, then a Retry-After of 120 s and asserts that no further request is sent and the run
  outcome is "failed".
- **NFR-005**: No automated test sends a request to a real job board. Verification: adapter and
  import tests run only on recorded responses saved as fixture files; review checks this.
- **NFR-006**: Normalising the same description twice gives the same text. Verification: tests
  of each normalisation rule in FR-013 on recorded Arbeitnow descriptions, including one with
  lists, links, entities and repeated empty lines.

### Key Entities *(include if feature involves data)*

- **Source configuration**: one versioned configuration entry per job board: name used for
  attribution (for example "Arbeitnow"), active flag, schedules with their page limits, request
  limit and retry settings. Not stored as data in this feature.
- **Raw vacancy record**: one item as a source returned it, unchanged, with source name,
  external ID and fetch time. Raw records are not linked to a vacancy; they belong to the same
  source plus external ID. There are one or more over time; only a changed item adds one, and
  a malformed item adds one too.
- **Vacancy**: the normalised vacancy. Identified inside the system by its own ID and, uniquely,
  by source name plus external ID. Holds the original URL, source name, the content fields of
  FR-014, the content version, and the time it was first and last imported. It holds no
  reference to a raw record; it is rebuilt from the newest well-formed raw record with its source
  and external ID (FR-009).
- **VacancyImported event**: the notice to downstream contexts that a vacancy is new or its
  content changed. Carries the fields of FR-018. The content version lets a consumer recognise a
  repeated or outdated event.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: Every well-formed item in a recorded Arbeitnow response becomes a stored vacancy
  after one daily run: 100% of well-formed items, 0 malformed items.
- **SC-002**: After 24 consecutive hourly runs and one daily run over the same recorded data,
  each source plus external ID pair appears exactly once and no VacancyImported event is
  published after the first run.
- **SC-003**: 100% of stored vacancies have a non-empty original URL and source name.
- **SC-004**: A new vacancy that appears within the newest 900 items of Arbeitnow is stored within
  2 hours of the source publishing it; any other changed or new vacancy within 1 day.
- **SC-005**: One malformed item or one failing source loses 0 well-formed items from other
  pages or other sources already processed.
- **SC-006**: Adding a test-only second source changes 0 files outside Ingestion and 0 lines of
  the Arbeitnow adapter.
- **SC-007**: In a recorded import, 0 pairs of consecutive requests to a source are closer than
  its configured limit allows.
- **SC-008**: With default settings, the system sends Arbeitnow at most 122 page requests a day
  when no request fails.

## Out of Scope

- Remotive or any second real source; only the extension point (FR-023, FR-024) is delivered.
- Detecting the same vacancy across different sources (FR-ING-04).
- Archiving or deactivating vacancies that disappear from a source (FR-ING-07).
- Transactional outbox for "store and publish" and the failure transport (Module 7); until then
  an event lost between storing and publishing is an accepted risk.
- Any API, UI or console view of vacancies or sources, and manual triggering of an import.
- Stored source records or changing source settings at runtime; settings are configuration.
- Enrichment, matching and delivery behaviour, including what Enrichment does with the event and
  which fields Delivery needs.
- Retention or clean-up of raw records.

## Assumptions

- Arbeitnow has no "changed since" filter and no update time per item, so a changed older
  vacancy can only be found by reading its page again. The daily run does this; the hourly run
  only looks at the newest pages.
- "Exactly as received" applies per item: each raw record holds one item's data with every field
  and value as the source returned it. Whole page responses are not kept, because every run
  would store every unchanged item again.
- "Published at" in the event is the source's creation time of the vacancy (`created_at` for
  Arbeitnow), not the time the event is sent.
- Raw records are compared as received, so a change in any item field, including markup or the
  URL, stores a new raw record even when the content version stays the same.
- Arbeitnow's `slug` is its external ID and is stable over the life of a vacancy.
- The 1 request per second default is a conservative choice for a free API with no published
  limit; it can be changed in configuration.
- The source name shown for attribution is "Arbeitnow"; the link back is the item's `url`.
- Times are stored with a time zone; `created_at` is read as a Unix timestamp in UTC.
- Retries and event publishing use the project's existing asynchronous messaging (ADR 0003);
  any missing building blocks are proposed in the plan, not decided here.
