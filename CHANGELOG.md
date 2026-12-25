# Changelog

## 0.17.0

- Synced with Apify OpenAPI spec `v2-2026-12-18T135643Z`.
- Added `isListed()`, `getListedAt()`, and `getDelistedAt()` to `Actor` (apify/apify-client-js#1296).
- Added `paginateRequestPages()` to `RequestQueueClient`, which yields one page of requests per API call, as `paginateRequests()` does in the reference client.
- Fixed the `RunListOptions` docs: `startedAfter` and `startedBefore` apply to all runs and Actor runs, not task runs.

## 0.16.0

- Synced with Apify OpenAPI spec `v2-2026-12-11T143942Z`: the `dataRetentionDays` description changed.
- Added `runTimeoutSecs` to `ActorStartOptions`, `TaskStartOptions`, and `RunResurrectOptions`, the name the reference client uses for the run timeout. `timeoutSecs` of these options is deprecated and still works, and `runTimeoutSecs` wins when both are set.
- **Breaking:** `schedule()->getLog()` returns `ScheduleLogEntry` objects (`getMessage()`, `getLevel()`, `getCreatedAt()`) instead of arrays, as the reference client types it.
- Documented the `maxMonthlyUsageUsd` and `dataRetentionDays` fields of `updateLimits()`.

## 0.15.0

- Synced with Apify OpenAPI spec `v2-2026-12-03T122505Z`: the API dropped the Store `allowsAgenticUsers` filter.
- **Breaking:** `StoreListOptions` loses `search`, `sortBy`, and `allowsAgenticUsers`. `store()->list()` and `iterate()` browse the Store in Store order.
- Added `store()->search()` with `StoreSearchOptions` and `StoreSearchResult`. It returns the Actors that match a query best as one page of at most 100, since the API ignores `offset` for a search. It rejects an empty query and a limit that is not positive.
- `versions()->create()` and `version()->update()` use the `long` timeout tier by default, since a version can carry its source files.
- Documented the Store `category` filter, the `search` page limit, and the `limit` of at most 10 with `includeInputSchema`.
- Documented that a signed public URL of a dataset or key-value store grants access to all items or keys, and that the options only set the default response.
- Added the `headers` argument of `ApifyClient`, which sends headers with every request (apify/apify-client-js#1058).
- Added `keyValueStore()->streamRecord()`, which reads a record as a stream, and the `$timeoutSecs` argument of `task()->publish()` and `unpublish()`.
- `streamRecord()`, `dataset()->streamItems()`, and `log()->stream()` take `$timeoutSecs` and retry opening the stream like any request.
- `call()` of an Actor and of a task redirects the run log, to the standard error stream by default (new `$log` argument, as in the reference client).
- Added `run()->redirectLog()` and the `$timeoutSecs` argument of `run()->getStreamedLog()`.
- **Breaking:** `log()->stream()` returns `null` for a missing log of a client with an ID.
- A client-wide `Authorization` header is sent as `X-Apify-Authorization` to an Actor server, so the Actor never receives it.
- Corrected the description of `includeUnrunnableActors` and documented the constructor arguments, the transport contract, and the other public methods that the docs missed.
- Raised PHPStan to level 9 and added an integration test for `user($id)->get()`.

## 0.14.1

- Synced with Apify OpenAPI spec `v2-2026-11-18T151559Z`: `UserClient::get()` returns only `plan.availableProxyGroups`, `effectivePlatformFeatures` and `isPaying` for a proxy password.
- Documented that `RunClient::metamorph()` and `RunClient::charge()` need the run's own token.
- Documented that Apify Console shows an API token only once, and that a schedule's `uiState` can be `null`.
- Added a `metamorph()` integration test and a unit test for a user fetched with a proxy password.

## 0.14.0

- Synced with Apify OpenAPI spec `v2-2026-11-09T143926Z`: `zstd` is a documented `Content-Encoding`.
- Added `ZstdHttpCompressor` and `compression: 'zstd'`. Needs the PECL `zstd` extension.
- **Breaking:** `compression: 'brotli'`, `'gzip'`, or `'zstd'`, and the three compressor classes, throw `RuntimeException` without their extension (PECL, or `zlib` for gzip), instead of sending bodies uncompressed.
- Added an optional `SetRecordOptions` parameter to `KeyValueStoreClient::setRecordJson()`.
- Added `ActorServerRequestOptions::$parentRequestId`, sent as the `X-Actor-Request-ID` header.
- Shortened the documentation and code comments, and removed outdated ones.

## 0.13.0

- Synced with Apify OpenAPI spec `v2-2026-11-06T140128Z`: `ActorVersion::getActorPath()` and `Actor::getStandbyUrl()`.
- Added `ActorClient::server()` for Server Actors (formerly Actor Standby): `request()`, `getUrl()` and `getOpenApiSpec()`.
- Added `NoRedirectHttpClientInterface`, implemented by `GuzzleHttpClient` and needed by `request()`.
- **Breaking:** `PaginationList::getCount()` of a dataset items page is the scanned rows, or the items returned when larger.
- Offset iterators, dataset items included, step by the page's `count`, so Store and dataset filters neither repeat nor skip entries.
- Documented the page size of iteration without `$chunkSize`.

## 0.12.0

- Synced with Apify OpenAPI spec `v2-2026-11-01T214220Z`. Response models return the new fields as
  received (`toArray()`/`get()`), including the `RunStandby` deployment of Server Actor runs and a
  `null` schedule `uiState`.
- Added a `deployment` filter to `RunListOptions` (Actor Standby deployments; honoured by `runs()` and
  `actor($id)->runs()`) and an `includeInputSchema` option to `StoreListOptions`.
- `UserClient::monthlyUsage()`, `limits()` and `updateLimits()` now work for any user ID, not only `me()`,
  as the spec documents the by-ID endpoints; they no longer throw `LogicException`.
- Added `RunClient::iterateDatasetItems()` with `RunIterateDatasetItemsOptions`: lazily reads a run's
  default dataset while the run is still producing items and returns once the run has finished and the
  dataset is drained.
- **Breaking:** the `short` and `medium` timeout tiers now default to 5 and 30 seconds, as in the
  reference client, instead of the overall `timeoutSecs`. The `long` tier and `timeoutMaxSecs` still
  default to `timeoutSecs` (360 seconds). Configure `timeoutShortSecs`/`timeoutMediumSecs` or pass a
  per-call `$timeoutSecs` for a call that needs longer.
- A request that asks the API to hold its response with `waitForFinish` (`RunClient::get()`,
  `BuildClient::get()`, `ActorClient::defaultBuild()` and the `waitForFinish` option of `ActorClient::start()`/
  `build()` and `TaskClient::start()`) now gets that hold, at most 60 seconds, on top of its tier timeout.
- **Breaking:** the URL fields of response models that the spec declares as `format: uri` are returned in the
  WHATWG URL serialization (trailing slash for an empty path, lowercased scheme and host, default port
  dropped, punycode host with the optional `intl` extension, percent-encoded unsafe characters), e.g.
  `ActorRun::getContainerUrl()` returns `https://abc.runs.apify.net/`.
- **Breaking:** `ScheduleClient::getLog()` returns the list of invocation entries (`message`, `level`,
  `createdAt`) the endpoint responds with, instead of the raw JSON text, and uses the `medium` tier.
- **Breaking:** `DatasetClient::createItemsPublicUrl()` and `KeyValueStoreClient::createKeysPublicUrl()` throw
  `InvalidArgumentException` for an `expiresInSecs` of zero or less before sending any request; leave it out
  for a URL that never expires. `createItemsPublicUrl()`, `createKeysPublicUrl()` and `getRecordPublicUrl()`
  take a trailing `$timeoutSecs` for the request that fetches the storage (default `long` tier).
- `DatasetClient::pushItems()` no longer retries a request that timed out, since the API may already have stored
  the items.
- Aligned the default timeout tier of individual methods with the reference client: `short` for
  `ActorClient::validateInput()`, `BuildClient::abort()`, the Actor version and env-var collection calls, the
  storage collections' `getOrCreate()`, the schedule and webhook `create()`, and the request-queue `listHead()`,
  `addRequest()`, `batchDeleteRequests()` and `deleteRequestLock()`; `long` for the key-value store `update()`
  and `recordExists()`; `medium` for `DatasetClient::pushItems()`.
- `RunClient::waitForFinish()`, `BuildClient::waitForFinish()`, and `call()` on Actors and tasks take an
  optional `$timeoutSecs`; polls and the start request of `call()` have no request timeout by default.
- Documented that `KeyValueStoreClient::getRecord()` never parses a record and that `setRecord()` sends its
  value as given, also under `application/json`.

## 0.11.1

- Synced with Apify OpenAPI spec `v2-2026-10-26T112451Z`. The spec now documents the full Actor
  definition on a build (`title`, `description`, `meta`, `output`, `storages.datasets`,
  `storages.keyValueStore`, `webServerSchema`, `webServerMcpPath`); `Build::get('actorDefinition')` and
  `Build::toArray()` already return these fields as received, so no client code changes were required.

## 0.11.0

- Synced with Apify OpenAPI spec `v2-2026-10-20T121847Z`; `StoreListOptions::$pricingModel` no longer
  lists the removed `FLAT_PRICE_PER_MONTH` value.
- Added a `requestId` option to `RunChargeOptions`, sent as `requestId` in the `charge()` request body:
  the ID of the Server Actor request being charged, required for multi-tenant Server Actor runs.
- Fixed a successful response whose body fails to parse as JSON being retried: it now throws
  `InvalidResponseBodyException` on the first attempt, since the body arrived in full and a retry would
  return the same bytes.
- `Psr18HttpClient` now reads the response body inside `send()`, so a body cut off mid-transfer is
  retried as a `TransportException` instead of surfacing as a raw `RuntimeException`.
- `RunClient::charge()` now defaults to the short request timeout tier, like the reference client
  (previously medium).

## 0.10.0

- Synced with Apify OpenAPI spec `v2-2026-10-19T133704Z` (realigned Actor, version, env var and
  schedule request schemas; no client code changes required, since those bodies were already passed
  through untyped).
- Added `DatasetClient::streamItems()`, returning a stream over a dataset items export instead of
  buffering it fully in memory, matching the reference client's streamed export.
- Added a `$contentEncoding` parameter to `KeyValueStoreClient::setRecord()`, so an already-compressed
  value (gzip, br, ...) is uploaded as is instead of being compressed a second time.
- Added `ApifyClientException`, a common base class for every error the client throws for a failed API
  interaction. `ApifyApiException` (and its status subclasses) now extend it.
- Added `InvalidResponseBodyException` (extends `ApifyClientException`), thrown instead of a raw
  `JsonException` when a successful response body fails to parse as JSON. For an endpoint whose body
  is decoded as JSON, this is now retried with the same backoff as a retryable status code, matching
  the reference client.

## 0.9.0

- Synced with Apify OpenAPI spec `v2-2026-10-08T073338Z`.
- Added a `waitForResources` option to `ActorStartOptions`/`TaskStartOptions` (`ActorClient`/
  `TaskClient` `start()`/`call()`): retries a run start the API rejects for lack of account memory or a
  concurrent-run slot (`actor-memory-limit-exceeded`/`concurrent-runs-limit-exceeded`) every 10
  seconds. `true` retries until the run starts; an `int` bounds the retrying in seconds and then throws
  the last error. In `call()`, time spent retrying does not count toward `$waitSecs`.
- Fixed the offset/limit lazy iterators (`iterate()` on the Actor/build/run/task/schedule/webhook/store
  collections, and `DatasetClient::iterateItems()`) to stop only once a page returns nothing, instead of
  capping at the `total` the first page reported. A collection that grows while being iterated (e.g. a
  dataset a run keeps writing to) is no longer cut off at its starting size; with no explicit `limit`,
  iteration now always ends with one extra request that finds nothing left.
  **Breaking:** this costs one extra request per unbounded iteration that previously ended exactly on a
  full last page.
  `ActorEnvVarCollectionClient`/`ActorVersionCollectionClient::iterate()` no longer accept
  a `$chunkSize`, and `ActorVersionCollectionClient::list()`/`iterate()` no longer accept a `ListOptions`
  argument: both endpoints ignore pagination and always return everything in one response, so paging
  them generically could duplicate items after the fix above; `iterate()` on both now makes exactly one
  request instead, matching the reference client.
- `RunClient::waitForFinish()`/`BuildClient::waitForFinish()` now give up and throw a
  `NotFoundException` after the run/build keeps 404ing for 3 seconds, instead of polling 404s for the
  rest of the (by default effectively indefinite) wait budget. A successful poll in between resets this
  grace window.
- Added a `$chunkSize` parameter to `KeyValueStoreClient::iterateKeys()`, capping how many keys are
  requested per page independently of the total `limit`, matching the offset/limit collection
  iterators.

## 0.8.0

- Added `InvalidRequestException` (400), `UnauthorizedException` (401), `ForbiddenException` (403),
  `NotFoundException` (404), `ConflictException` (409) and `RateLimitException` (429), plus
  `ServerException` for any 5xx, all extending the existing `ApifyApiException`. The client now
  throws the subclass matching the response's HTTP status, so a `catch` can branch on `instanceof`
  instead of comparing status codes; any other status still throws a plain `ApifyApiException`,
  matching the reference client's `ApifyApiError` subclasses.
- A 404 is now swallowed (resolving to `null`/no-op) regardless of its machine-readable `type`,
  matching the reference client. Previously only `record-not-found`, `record-or-token-not-found`,
  and every HEAD request were swallowed; a 404 with any other `type` incorrectly propagated as an
  error.
- `get()`/`delete()` on a resource client obtained without an ID — `RunClient::dataset()`,
  `keyValueStore()`, `requestQueue()`, `log()`, and `BuildClient::log()` — now throw instead of
  resolving to `null`/no-op on a 404, since the response cannot tell a missing parent (run/build)
  apart from a missing sub-resource. `DatasetClient::getStatistics()`, `TaskClient::getInput()`,
  `ScheduleClient::getLog()`, and `BuildClient::getOpenApiDefinition()` likewise now always throw on
  a 404 instead of returning `null`, since these fixed sub-paths can only 404 because the parent
  resource is gone. `getRecord()`, `getRequest()`, `recordExists()`, and `lastRun()` are unaffected.
- `ActorClient::version()`, `ActorClient::build()`, and `ActorVersionClient::envVar()` now reject an
  empty-string identifier with an `InvalidArgumentException` instead of silently addressing the whole
  collection.
- Fixed `ResourceContext::toSafeId()` (used to build a resource's URL from its id) to replace every
  `/` in the id, not just the first — an id with more than one `/` could previously leave a literal
  `/` in the built URL path.
- Resource ids and URL path segments built from caller input (record keys, request ids) are now
  rejected up front with an `InvalidArgumentException` when empty or `.`/`..`, instead of being
  percent-encoded and sent as-is: a URL parser resolves such dot-segments from the decoded path, so a
  literal `.`/`..` segment can still collapse to a different endpoint even without a `/` in the
  string. Matches the reference client's path-sanitization fix.
- Added timeout tiers: the `ApifyClient` constructor takes optional `timeoutShortSecs`,
  `timeoutMediumSecs`, `timeoutLongSecs`, and `timeoutMaxSecs` options, and every method that sends a
  request takes an optional trailing `$timeoutSecs` (a number of seconds, a tier name, or
  `'noTimeout'` for no timeout at all) that overrides the tier for that call — metadata reads/writes
  use `short`, listing/batch/trigger calls use `medium`, downloads/uploads/streaming use `long`. Every
  tier defaults to the existing `timeoutSecs`, so a client built without the new options sends every
  request with exactly the timeout it always has. A request-queue client's own `timeoutSecs`
  (`requestQueue(id, options)`) continues to cap every tier and per-call override for that client.
- Added a `compression` option to the `ApifyClient` constructor: `'brotli'`, `'gzip'`, or a custom
  `HttpCompressorInterface` (new `BrotliHttpCompressor`/`GzipHttpCompressor` implementations let the
  compression quality be configured too). Left unset, the client keeps its existing best-effort
  choice (brotli when available, falling back to gzip).
- Request-body compression is now skipped for a `Content-Type` that already carries its own
  compression (`image/*`, `audio/*`, `video/*`, common archive/office/package formats, web fonts),
  while raw formats under those prefixes (e.g. `image/bmp`, `audio/wav`) and `+json`/`+xml` structured
  suffixes are still compressed, matching the reference client.
- `ApifyClient`'s `$baseUrl`/`$publicBaseUrl` now accept a URL that already ends with the `/v2` API
  version path without doubling it into `.../v2/v2`, matching the reference client.
- `RequestQueueClient::batchAddRequests()` now serializes each request to JSON once up front instead
  of re-encoding it for the size check, the chunk split, and the request body, matching the reference
  client's performance fix. The per-item size check now accounts for both brackets a single-item
  batch body needs (matching the reference's exact accounting), so a request that fits only as the
  sole member of its own batch is no longer rejected by one byte.
- `ScheduleClient::getLog()` is no longer nullable (`string`, not `?string`): it always throws instead
  of returning `null` when the schedule itself is gone, and otherwise always returns a string.

## 0.7.0

- Bumped `Version::API_SPEC_VERSION` to the Apify OpenAPI spec `v2-2026-10-01T153946Z`.
- Added `Build::getImageDigest()`, exposing the built Docker image's manifest digest (`null` if
  unavailable), per the spec's new `imageDigest` field.
- Removed the stale "contact Apify support to raise these limits" sentence from
  `TaskClient::publish()`'s doc comment and `docs/tasks.md`, matching the spec's updated
  description. Behavior is unchanged.
- `ActorClient::start()`/`call()`/`validateInput()` and `RunClient::metamorph()` now send a `string`
  `$input` as raw bytes instead of JSON-encoding it, so it can be paired with a non-default
  `$options->contentType` (matching the reference client's raw-bytes Actor input support). A
  JSON-serializable array continues to be encoded to JSON as before.
- Added an optional `?DownloadItemsFormat $format` parameter to `DatasetClient::createItemsPublicUrl()`,
  selecting the output format served by the generated URL (defaults to `json`), matching the reference
  client's `createItemsPublicUrl({ format })`.
- Fixed `DatasetClient::iterateItems()` to advance and terminate by the number of rows the API
  scanned (the `X-Apify-Pagination-Count` response header), not by the number of items a page
  returns, falling back to the item count when a response omits the header. This matches the
  reference client exactly: `skipEmpty`/`clean`/`unwind` can make a page's item count land on
  either side of the scanned count, so the previous item-count-based advancement could repeat or
  skip items across pages.

## 0.6.2

- Bumped `Version::API_SPEC_VERSION` to the Apify OpenAPI spec `v2-2026-09-28T115051Z`. No public
  interface changes.
- Updated the `TaskClient::publish()` doc comment and `docs/tasks.md` to reflect the new published-task
  limits (up to 10 published tasks per Actor, 100 per account; previously documented as "fewer than
  50 per Actor"), matching the spec's corrected description. Behavior is unchanged: the client already
  surfaces the API's rejection as-is when a task can't be published.
- The `idempotency-key` header on `RunClient::charge()` is now a required parameter in the spec (was
  optional). No client change needed: this client already always sends an idempotency key, generating
  one automatically when the caller doesn't supply one.
- Documented that the charge idempotency key expires 3 minutes after the charge (a later request
  reusing it creates a new charge rather than deduplicating), per the spec's updated description.
  `RunChargeOptions::$idempotencyKey` and `docs/options.md`.

## 0.6.1

- Bumped `Version::API_SPEC_VERSION` to the Apify OpenAPI spec `v2-2026-09-10T091137Z`. This
  version formally documents the `X-Apify-Pagination-*` response headers (including the
  previously-undocumented `X-Apify-Pagination-Desc`) on all offset-paginated list endpoints and
  the `offset`/`limit`/`desc` query parameters on the webhook dispatches list; this client already
  implemented all of those.
- `DatasetClient::listItems()` now prefers the `X-Apify-Pagination-Desc` response header over the
  requested `desc` option when reporting `PaginationList::isDesc()`, matching the reference JS
  client's `_createPaginationList` and the header newly documented in the spec above.

## 0.6.0

- Synced to Apify OpenAPI spec `v2-2026-09-02T154542Z`.
- Added `Task::getDescription()` getter, exposing the task's human-readable description
  (matching the reference JS client's `Task.description`).

## 0.5.3

- Bumped `Version::API_SPEC_VERSION` to the Apify OpenAPI spec `v2-2026-08-27T071624Z`.
- Bumped `Version::CLIENT_VERSION` to `0.5.3`.

## 0.5.2

- Bumped `Version::API_SPEC_VERSION` to the Apify OpenAPI spec `v2-2026-08-14T072928Z`. This
  version formally adds `Task.isPublic`/`publicConfig` and the `TaskPublicConfig` schema to the
  spec; this client already implemented them in `0.4.0`, ahead of the spec, for parity with the
  reference JS client. No client code or public interface change.

## 0.5.1

- Corrected the write-permission wording on `TaskClient::publish()`/`unpublish()`: the OpenAPI spec
  states that both `isPublic` and `publicConfig` require write permission to the task's Actor, not
  (as `unpublish()`'s docblock previously claimed) permission to the task alone. `publish()`'s
  docblock now also states the Actor's fewer-than-50-published-tasks limit.
- `docs/tasks.md` updated to match.

## 0.5.0

Breaking: `RequestQueueClient` methods that previously returned a raw `array<string,mixed>` (or, for
`batchDeleteRequests`, accepted an untyped `mixed` argument) now use typed models, matching the
OpenAPI-documented response schemas and the reference client's typed result interfaces:

- `listAndLockHead()` now returns `LockedRequestQueueHead` (was `array`).
- `prolongRequestLock()` now returns `RequestLockInfo` (was `array`).
- `unlockRequests()` now returns `UnlockRequestsResult` (was `array`).
- `listRequests()` now returns `RequestQueueRequestsPage` (was `array`).
- `batchDeleteRequests()` now takes `list<RequestQueueRequest>` and returns `BatchDeleteResult` (was
  `mixed $requests` / `array`).
- `RequestQueueHead` and the new `LockedRequestQueueHead` gained the previously-missing
  `getQueueModifiedAt()` getter (the field is present in the OpenAPI spec and the reference client,
  but was not yet exposed by this client).
- `RequestQueueRequest` gained `getRetryCount()`/`getLockExpiresAt()` getters, populated on requests
  returned by `listHead()`/`listAndLockHead()`/`listRequests()`.
- `batchDeleteRequests()` now throws `InvalidArgumentException` up front for an empty or
  over-25-request input, or for any entry missing a non-empty `id`/`uniqueKey`, matching
  `batchAddRequests()`'s and the reference client's validation.
- Integration tests: every "create a resource, then `iterate()` the collection and assert it is
  present" test now retries the iterate-and-check pass with a bounded backoff (via a new
  `IntegrationTestCase::assertEventuallyIterated()` helper) instead of asserting after a single pass.
  Apify's list/pagination endpoints are eventually consistent, and this suite runs concurrently with
  other language clients against the same shared test account, so a resource created immediately
  before an `iterate()` call could occasionally not yet be reflected in the listing; this was causing
  intermittent CI failures unrelated to any client defect. No test's assertion was weakened - each
  still fails if the resource never appears within the timeout.

## 0.4.0

- Synced to Apify OpenAPI spec `v2-2026-08-05T133145Z` (additive nullability/response/description
  changes only; no client code changes required beyond the version constant).
- Added `TaskClient::publish()` and `TaskClient::unpublish()` convenience methods (mirroring the
  reference JS client), plus `Task::isPublic()` and `Task::getPublicConfig()` getters.
- Removed the duplicated "official, but experimental, AI-generated" disclaimer from
  `docs/README.md` and the `ApifyClient` class docblock; it is now stated only once, in the
  top-level `README.md`.

## 0.3.4

- Synced to Apify OpenAPI spec `v2-2026-07-13T092445Z` (adds `402`/`408` error responses to the
  synchronous run and run-resurrect endpoints; relaxes store/run/build/webhook stats counters to
  optional). No public interface or code changes.

## 0.3.3

- Added `failOnEmptyTestSuite="true"` to `phpunit.xml.dist` so a suite matching zero tests fails
  instead of passing green.
- Replaced magic literals with named constants: `HttpClientCore::attemptTimeout()` now scales the
  per-attempt timeout by a dedicated `TIMEOUT_BACKOFF_FACTOR` constant, and `Json::decode()` uses a
  named `MAX_JSON_DEPTH` constant.
- Corrected the `RunClient::get()` and `BuildClient::get()` doc comments to explain that the
  `waitForFinishSecs` value is clamped client-side to the request-timeout budget and additionally
  capped at 60s by the server.
- Reworded the docs namespace table so the `Options` row no longer implies its example list is
  exhaustive.

## 0.3.2

- Fixed `RunClient::metamorph()` to normalize a slash-form `targetActorId` (e.g. `username/actor-name`)
  to the URL-safe `username~actor-name` form before sending it, matching the reference JS client.
- Documented the expected `YYYY-MM-DD` date format for `me()->monthlyUsage()` in the docs.
- Expanded the docs namespace table with the commonly-used option classes so their `use` namespace
  is discoverable.

## 0.3.1

- Fixed `KeyValueStoreClient::iterateKeys()` so a `limit` of `0` (like `null`) iterates the whole
  store instead of stopping after a single page; a positive `limit` still caps the total keys
  yielded across all pages.
- Documented the `bool $forefront` parameter on the request-queue `addRequest`/`updateRequest`/
  `prolongRequestLock`/`deleteRequestLock` methods and the `?bool $gracefully` parameter on
  `run()->abort()`, and added behavior descriptions for `recordExists`, `setRecordJson`,
  `deleteRecord`, `getRecordPublicUrl`, `createKeysPublicUrl`, and `createItemsPublicUrl`.
- Corrected the README error-handling description so the "4xx are thrown" rule notes its exception:
  a 404 on a single-resource fetch returns `null` from `get()` and is a no-op for `delete()`.
- Added the optional `baseUrl` argument to the README configuration snippet and documented that
  `paginateRequests()` yields `RequestQueueRequest` instances.
- Fixed `RequestQueueClient::paginateRequests()` so a `limit` of `0` (like `null`) iterates all
  requests instead of yielding a single page, matching `iterateKeys` and the offset paginator.
- Documented that combining item-dropping dataset filters (`skipEmpty`, and `clean` which implies
  it) with multi-page `iterateItems()` can repeat or skip items, mirroring the reference JS client's
  offset advancement.

## 0.3.0

- Added lazy iteration helpers matching the reference client, which iterates every collection: an
  `iterate()` generator on the Actor, Actor-version, Actor-env-var, build, run, dataset,
  key-value-store, request-queue, schedule, task, webhook (account-wide and nested) and
  webhook-dispatch collections; `DatasetClient::iterateItems()` for dataset items; and
  `KeyValueStoreClient::iterateKeys()` for store keys (cursor-based). Each fetches pages on demand.
- Iteration `limit` semantics: for the offset/limit iterators, the options' `limit` now caps the
  total number of items yielded across all pages (unset = all) and the per-page size is a separate
  `$chunkSize` argument. `StoreCollectionClient::iterate()` follows the same rule (previously its
  `limit` was used as the page size); `StoreListOptions::withOffset()` is replaced by
  `withPagination()`.
- `KeyValueStoreClient::iterateKeys()` follows the store's cursor pagination
  (`exclusiveStartKey`/`nextExclusiveStartKey`) and stops on the total-item cap or an untruncated page.
- Documented every new iteration method with runnable examples and clarified the request-queue
  method list, the key-value-store record snippet, and when `TransportException` surfaces versus
  `ApifyApiException`.

## 0.2.2

- `batchAddRequests` now validates every request's individual payload size up front, before any
  HTTP call, so an oversized request anywhere in a large batch is rejected without POSTing earlier
  chunks (previously later chunks could partially mutate the queue before the error was raised).

## 0.2.1

- Synced to Apify OpenAPI spec `v2-2026-07-10T105921Z`. No public interface changes.

## 0.2.0

- Synced to Apify OpenAPI spec `v2-2026-07-08T143931Z`. No public interface changes.
- Request bodies larger than 1024 bytes are now compressed before being sent, using brotli
  (`Content-Encoding: br`) when the PECL `brotli` extension is available and gzip
  (`Content-Encoding: gzip`) as a fallback. Matches the reference client's request compression.
- The `User-Agent` OS token now reports the short lowercase platform identifier (e.g. `linux`,
  `darwin`, `win32`), matching the reference JS client's `os.platform()` token, instead of the
  upper-cased `PHP_OS_FAMILY` value.
- Both request-compression codecs are now covered by deterministic tests: the brotli path (its
  preference over gzip and its output) and the gzip fallback are each exercised regardless of whether
  the host PHP build has the PECL `brotli` extension loaded. No behavior change.

## 0.1.1

- Synced to Apify OpenAPI spec `v2-2026-07-07T132551Z`. No public interface changes.
- `origin` is now a spec-declared query parameter on the last-run endpoints; corrected the
  `LastRunOptions` doc comment accordingly (behavior unchanged). Kept parity with the reference
  client, which does not expose `waitForFinish` on `lastRun`.

## 0.1.0

- Initial PHP client for the Apify API (spec `v2-2026-07-02T131926Z`).
- Resource clients for Actors, Actor versions and environment variables, builds, runs, datasets,
  key-value stores, request queues, tasks, schedules, webhooks, webhook dispatches, the Apify Store,
  users, and logs.
- Convenience helpers consistent with the JS reference client: `actor()->call()`/`start()`,
  `validateInput()`, `defaultBuild()`, `lastRun()`, run `abort`/`metamorph`/`reboot`/`resurrect`/
  `charge`/`waitForFinish`, dataset `listItems`/`downloadItems`/`pushItems`/public URLs, key-value
  store records and public URLs, request queue batch add with retries, lazy request/store iteration,
  and log streaming. `lastRun(status, origin)` filters propagate to the run's nested dataset,
  key-value store, request queue, and log accessors, so they resolve the same run.
- `batchAddRequests` requires a non-empty `uniqueKey` per request, splits batches by both the 25-request
  count limit and the ~9 MiB payload-size limit, and retries only the requests the API reports
  unprocessed in a successful response (previously it hard-coded an empty unprocessed list and could
  mis-correlate requests). Consistent with the reference client, a failed batch call reports that
  chunk's not-yet-processed requests as unprocessed rather than throwing.
- `datasets()->getOrCreate()` and `keyValueStores()->getOrCreate()` accept an optional `schema`.
- `requestQueue($id, RequestQueueClientOptions)` accepts `clientKey` and `timeoutSecs`; `paginateRequests()`
  accepts `PaginateRequestsOptions` (`limit`, `maxPageLimit`, `exclusiveStartId`, `cursor`, `filter`).
- Replaceable HTTP transport (`HttpClientInterface`) with a default Guzzle implementation and a
  PSR-18 adapter; automatic retries with exponential backoff and jitter, growing per-attempt
  timeouts, and HMAC-SHA256 storage URL signing.
- Public `Version::CLIENT_VERSION` and `Version::API_SPEC_VERSION` constants.
- Integration test suite, documentation with runnable examples, and CI workflows for integration
  tests and publishing.
