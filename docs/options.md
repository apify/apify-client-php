# Options reference

Option objects live under the `Apify\Client\Options\` namespace. They use named constructor
arguments; every field is optional unless noted, and an unset field means "use the API default".
Pass only the arguments you need:

```php
$options = new ActorListOptions(my: true, limit: 10);
```

## Listing and pagination

### Manual offset paging with `withPagination()`
The offset-based options classes — `ListOptions`, `ActorListOptions`, `StorageListOptions`,
`StoreListOptions` and `DatasetListItemsOptions` — each expose a helper
`withPagination(?int $offset, ?int $limit): self`.

It returns a copy of the options with the given `offset` and `limit`, preserving every other field.
The `iterate()` helpers use it internally to request successive pages, but you can also call it to
page manually through `list()` results, for example Apify Store:

```php
$options = new StoreListOptions(category: 'AI_AND_ML');
for ($offset = 0; ; $offset += 100) {
    $page = $client->store()->list($options->withPagination($offset, 100));
    foreach ($page->getItems() as $item) {
        // process each Actor
    }
    if ($page->getCount() < 100) {
        break; // last page reached
    }
}
```

### `ListOptions`
Shared pagination/ordering controls used by most `list()` methods (builds, runs, tasks, schedules,
webhooks, dispatches, Actor versions).
| Field | Type | Description |
|---|---|---|
| `offset` | `?int` | Number of items to skip. |
| `limit` | `?int` | Maximum number of items to return. |
| `desc` | `?bool` | Return items newest-first. |

Supports [`withPagination($offset, $limit)`](#manual-offset-paging-with-withpagination).

### `ActorListOptions`
| Field | Type | Description |
|---|---|---|
| `offset` | `?int` | Number of Actors to skip. |
| `limit` | `?int` | Maximum number of Actors to return. |
| `desc` | `?bool` | Return Actors newest-first. |
| `my` | `?bool` | Return only Actors owned by the current user. |
| `sortBy` | `?string` | The sort field (e.g. `createdAt`, `stats.lastRunStartedAt`). |

Supports [`withPagination($offset, $limit)`](#manual-offset-paging-with-withpagination).

### `StorageListOptions`
Used when listing datasets, key-value stores, and request queues.
| Field | Type | Description |
|---|---|---|
| `offset` | `?int` | Number of items to skip. |
| `limit` | `?int` | Maximum number of items to return. |
| `desc` | `?bool` | Return items newest-first. |
| `unnamed` | `?bool` | Include unnamed storages in the result. |
| `ownership` | `?string` | Filter by ownership (e.g. `OWNED`, `ACCESSIBLE`). |

Supports [`withPagination($offset, $limit)`](#manual-offset-paging-with-withpagination).

### `RunListOptions`
Extra filters for `runs()->list()`, combined with a `ListOptions`.
| Field | Type | Description |
|---|---|---|
| `status` | `list<string>\|null` | Filter by one or more run statuses (e.g. `SUCCEEDED`, `RUNNING`); sent comma-separated. |
| `startedAfter` | `?string` | Only runs started after this ISO-8601 timestamp. Honored by `runs()` and `actor($id)->runs()`. |
| `startedBefore` | `?string` | Only runs started before this ISO-8601 timestamp. Honored by `runs()` and `actor($id)->runs()`. |
| `deployment` | `list<string>\|null` | Only Server Actor runs of these deployments (`SINGLE_TENANT`, `MULTI_TENANT_FREE_USERS`, `MULTI_TENANT_PAYING_USERS`, `MULTI_TENANT_OWNER_PAID`); sent comma-separated. The API requires `status` to hold only non-terminal statuses (`READY`, `RUNNING`, `TIMING-OUT`, `ABORTING`) when it is used. Honored by `runs()` and `actor($id)->runs()`. |

### `StoreListOptions`
For `store()->list()` / `store()->iterate()`. The Actors come in Store order, which the API has no option to change.
| Field | Type | Description |
|---|---|---|
| `offset` | `?int` | Number of Actors to skip. |
| `limit` | `?int` | Maximum number of Actors to return. When iterating, caps the total across all pages (the per-page size is `iterate()`'s separate `$chunkSize` argument). With `includeInputSchema`, each request may ask for at most 10 Actors: the `limit` of `list()`, and for `iterate()` the smaller of `limit` and `$chunkSize`. The API rejects a larger page size. |
| `category` | `?string` | Filter Actors by one or more comma-separated category IDs, such as `AI_AND_ML`. An Actor must match all of them. |
| `username` | `?string` | Filter Actors by owner username. |
| `pricingModel` | `?string` | Filter by pricing model (`FREE`, `PRICE_PER_DATASET_ITEM`, `PAY_PER_EVENT`). |
| `includeUnrunnableActors` | `?bool` | By default, the API leaves out Actors that are not safe to run automatically, such as Actors of developers who have not verified their identity. If true, those Actors are included as well. |
| `responseFormat` | `?string` | The response format (`full`, `agent`). |
| `includeInputSchema` | `?bool` | Include each Actor's compact input schema (only returned when its default build succeeded and defines input properties). The page size must then be 10 or less, see `limit`. |

Supports [`withPagination($offset, $limit)`](#manual-offset-paging-with-withpagination).

### `StoreSearchOptions`
For `store()->search()`. The API answers a search with one page, so there is no `offset`.
| Field | Type | Description |
|---|---|---|
| `search` | `string` | Required. Text to search for. It cannot be empty. |
| `limit` | `?int` | Maximum number of Actors to return, positive. The default and the maximum are 100, and the API reduces a larger value to 100. With `includeInputSchema`, the default and the maximum are 10, and the API rejects a larger value. |
| `category` | `?string` | Filter Actors by one or more comma-separated category IDs, such as `AI_AND_ML`. An Actor must match all of them. |
| `username` | `?string` | Filter Actors by owner username. |
| `pricingModel` | `?string` | Filter by pricing model (`FREE`, `PRICE_PER_DATASET_ITEM`, `PAY_PER_EVENT`). |
| `includeUnrunnableActors` | `?bool` | By default, the API leaves out Actors that are not safe to run automatically, such as Actors of developers who have not verified their identity. If true, those Actors are included as well. |
| `responseFormat` | `?string` | The response format (`full`, `agent`). |
| `includeInputSchema` | `?bool` | Include each Actor's compact input schema (only returned when its default build succeeded and defines input properties). |

### `RunIterateDatasetItemsOptions`
For `run($id)->iterateDatasetItems()`.
| Field | Type | Description |
|---|---|---|
| `offset` | `?int` | Number of dataset rows to skip from the beginning (default 0). |
| `limit` | `?int` | Maximum number of dataset rows to scan (default: no limit). Fewer items are yielded when filters drop some, more when `unwind` splits a row into several. |
| `chunkSize` | `?int` | Maximum number of dataset rows requested per API call (default 1000). |
| `clean` | `?bool` | Yield only non-empty items and skip hidden fields. |
| `fields` / `omit` | `list<string>\|null` | Field names to include / exclude. |
| `skipEmpty` | `?bool` | Skip empty items. |
| `skipHidden` | `?bool` | Skip hidden fields (those starting with `#`). |
| `unwind` | `list<string>\|null` | Field names to unwind: each array value becomes a separate item. |
| `pollIntervalSecs` | `?int` | How long to wait for the run to finish between polls, in seconds (default 5). |

### `LastRunOptions`
For `actor()->lastRun()` / `task()->lastRun()`.
| Field | Type | Description |
|---|---|---|
| `status` | `?string` | Restrict to the last run with this status (e.g. `SUCCEEDED`). |
| `origin` | `?string` | Restrict to the last run started via this origin. |

## Server Actors

### `ActorServerRequestOptions`
For `actor($id)->server()->request()`.
| Field | Type | Description |
|---|---|---|
| `method` | `?string` | HTTP method (default `GET`). |
| `params` | `array<string,mixed>\|null` | Query parameters, converted as for API calls: `null` values are left out, booleans are sent as `1`/`0`, and a list is joined with commas. |
| `headers` | `array<string,string>\|null` | Additional headers, `Authorization` included. They reach the Actor's server as they are. |
| `body` | `mixed` | The request body: an array (or any other JSON-serializable value) is sent as JSON, a string as it is. |
| `compression` | `string\|HttpCompressorInterface\|null` | `'brotli'`, `'gzip'`, `'zstd'`, or a custom compressor for the request body. Unset sends the body uncompressed, since the server may not decode it. A codec without its extension throws `RuntimeException`. |
| `parentRequestId` | `?string` | The `X-Actor-Request-ID` header of the request your Server Actor is handling. It is sent as the same header, replacing one in `headers`, so the called Actor charges at the pricing tier of that request. |
| `stream` | `bool` | Leave the response body unread, so it can be consumed incrementally with `ActorServerResponse::getBodyStream()`. The connection stays open until the body is read to the end or closed. |

## Running Actors and tasks

### `ActorStartOptions`
For `actor()->start()` / `actor()->call()`.
| Field | Type | Description |
|---|---|---|
| `build` | `?string` | Tag or number of the build to run (e.g. `latest`, `0.1.2`). |
| `memoryMbytes` | `?int` | Memory in megabytes allocated for the run. |
| `timeoutSecs` | `?int` | Deprecated: use `runTimeoutSecs`. |
| `waitForFinish` | `?int` | Max seconds to wait server-side for the run to finish (max 60). |
| `maxItems` | `?int` | Max number of dataset items to charge (pay-per-result Actors). |
| `maxTotalChargeUsd` | `?float` | Max total charge in USD (pay-per-event Actors). |
| `contentType` | `?string` | Content type of the input body (defaults to `application/json`). |
| `restartOnError` | `?bool` | Restart the run if it fails. |
| `forcePermissionLevel` | `?string` | Override the Actor's permission level (`LIMITED_PERMISSIONS`/`FULL_PERMISSIONS`). |
| `webhooks` | `array\|null` | Ad-hoc webhooks to attach to the run (base64-encoded before sending). |
| `waitForResources` | `bool\|int\|null` | Retry the start every 10s while the account lacks resources for the run (`true` = retry until it starts, `int` = stop after that many seconds). |
| `runTimeoutSecs` | `?int` | Run timeout in seconds (`0` means no timeout). Wins over the deprecated `timeoutSecs`. If neither is set, the default timeout applies. |

### `TaskStartOptions`
For `task()->start()` / `task()->call()`. Same fields as `ActorStartOptions` except it has no
`contentType` or `forcePermissionLevel`: `build`, `memoryMbytes`, `timeoutSecs` (deprecated), `waitForFinish`,
`maxItems`, `maxTotalChargeUsd`, `restartOnError`, `webhooks`, `waitForResources`, `runTimeoutSecs`.

### `ValidateInputOptions`
For `actor()->validateInput()`.
| Field | Type | Description |
|---|---|---|
| `build` | `?string` | Tag or number of the build whose input schema is used for validation. |
| `contentType` | `?string` | Content type of the input body (defaults to `application/json`). |

### `MetamorphOptions`
For `run()->metamorph()`.
| Field | Type | Description |
|---|---|---|
| `build` | `?string` | Optionally pin the target Actor's build (unset for default). |
| `contentType` | `?string` | Content type of the input body (defaults to `application/json`). |

### `RunResurrectOptions`
For `run()->resurrect()`.
| Field | Type | Description |
|---|---|---|
| `build` | `?string` | Tag or number of the build to resurrect with. |
| `memoryMbytes` | `?int` | Memory in megabytes to allocate. |
| `timeoutSecs` | `?int` | Deprecated: use `runTimeoutSecs`. |
| `maxItems` | `?int` | Max dataset items to charge (pay-per-result Actors). |
| `maxTotalChargeUsd` | `?float` | Max total charge in USD (pay-per-event Actors). |
| `restartOnError` | `?bool` | Restart the run if it fails. |
| `runTimeoutSecs` | `?int` | Run timeout in seconds. Wins over the deprecated `timeoutSecs`. If neither is set, the run keeps the timeout of the run being resurrected. |

### `RunChargeOptions`
For `run()->charge()` (pay-per-event Actors). `eventName` is **required**.
| Field | Type | Description |
|---|---|---|
| `eventName` | `string` | Name of the event to charge for. |
| `count` | `?int` | Number of times to charge the event (defaults to 1). |
| `idempotencyKey` | `?string` | Deduplicates the charge across retries; auto-generated if unset. Expires 3 minutes after the charge — reusing it later creates a new charge rather than deduplicating. |
| `requestId` | `?string` | ID of the Server Actor request being charged, from the `X-Actor-Request-ID` header of the incoming request. Required for runs of multi-tenant Server Actors. Runs of single-tenant Server Actors ignore it. |

## Builds

### `ActorBuildOptions`
For `actor()->build()`.
| Field | Type | Description |
|---|---|---|
| `betaPackages` | `?bool` | Use beta versions of Apify packages. |
| `tag` | `?string` | Tag to apply to the build (e.g. `latest`). |
| `useCache` | `?bool` | Whether to use the Docker build cache (default true). |
| `waitForFinish` | `?int` | Max seconds to wait server-side for the build (max 60). |

## Datasets

### `DatasetListItemsOptions`
For `dataset()->listItems()`, `iterateItems()`, and `createItemsPublicUrl()`.
| Field | Type | Description |
|---|---|---|
| `offset` | `?int` | Number of items to skip. |
| `limit` | `?int` | Maximum number of items to return. |
| `desc` | `?bool` | Return items newest-first. |
| `fields` | `list<string>\|null` | Restrict the output to these fields. |
| `outputFields` | `list<string>\|null` | Positionally rename the selected `fields` (requires `fields`). |
| `omit` | `list<string>\|null` | Exclude these fields from the output. |
| `skipEmpty` | `?bool` | Skip empty items. |
| `skipHidden` | `?bool` | Skip hidden fields (those starting with `#`). |
| `clean` | `?bool` | Return only clean (non-empty, non-hidden) items. |
| `unwind` | `list<string>\|null` | Expand these fields (each array element becomes a separate item). |
| `flatten` | `list<string>\|null` | Flatten these nested fields into dot-notation keys. |
| `view` | `?string` | Select a predefined dataset view for field selection. |
| `simplified` | `?bool` | Return simplified (flattened, cleaned) items. |
| `skipFailedPages` | `?bool` | Skip items that come from failed pages. |
| `signature` | `?string` | A pre-shared URL signature granting access without an API token. |

Supports [`withPagination($offset, $limit)`](#manual-offset-paging-with-withpagination).

`createItemsPublicUrl()` also takes a separate `?DownloadItemsFormat $format` parameter (not a
`DatasetListItemsOptions` field), selecting the output format served by the generated URL — defaults
to `json` when omitted.

### `DatasetDownloadOptions`
For `dataset()->downloadItems()` (export formatting on top of the filtering above).
| Field | Type | Description |
|---|---|---|
| `items` | `?DatasetListItemsOptions` | The shared filtering/projection options. |
| `attachment` | `?bool` | Set `Content-Disposition: attachment` on the response. |
| `bom` | `?bool` | Prepend a UTF-8 BOM (useful for Excel-compatible CSV). |
| `delimiter` | `?string` | The CSV field delimiter (default `,`). |
| `skipHeaderRow` | `?bool` | Omit the CSV header row. |
| `xmlRoot` | `?string` | Name of the root XML element (default `items`). |
| `xmlRow` | `?string` | Name of the per-item XML element (default `item`). |
| `feedTitle` | `?string` | Title used for RSS/Atom feed exports. |
| `feedDescription` | `?string` | Description used for RSS/Atom feed exports. |

`DownloadItemsFormat` is an enum selecting the export format: `JSON`, `JSONL`, `CSV`, `HTML`, `XML`,
`RSS`, `XLSX`.

## Key-value stores

### `ListKeysOptions`
For `keyValueStore()->listKeys()` and `createKeysPublicUrl()`.
| Field | Type | Description |
|---|---|---|
| `limit` | `?int` | Maximum number of keys to return. |
| `exclusiveStartKey` | `?string` | List keys after this one (for pagination). |
| `prefix` | `?string` | Restrict the listing to keys with this prefix. |
| `collection` | `?string` | Restrict the listing to a named collection of keys. |
| `signature` | `?string` | A pre-shared URL signature granting access without an API token. |

### `GetRecordOptions`
For `keyValueStore()->getRecord()` and `streamRecord()`.
| Field | Type | Description |
|---|---|---|
| `attachment` | `?bool` | Controls `Content-Disposition: attachment` (default `true`; pass `null` to omit). |
| `signature` | `?string` | A pre-shared URL signature granting access without an API token. |

### `SetRecordOptions`
For `keyValueStore()->setRecord()`.
| Field | Type | Description |
|---|---|---|
| `timeoutSecs` | `?int` | Per-request timeout for the upload (capped at the client's overall request timeout). |
| `doNotRetryTimeouts` | `bool` | If `true`, do not retry the upload on request timeout (default `false`). |

`setRecord()` also takes a trailing `?string $contentEncoding = null` parameter, which is not a field of
`SetRecordOptions`. Set it to the encoding already applied to `$value`, for example `'gzip'` or `'zstd'`, and the
bytes are uploaded as they are, without further compression.

## Request queues

### `RequestQueueClientOptions`
Passed to `requestQueue($id, ...)` to configure a specific queue client.
| Field | Type | Description |
|---|---|---|
| `clientKey` | `?string` | A stable client key (required to operate on locks the same client took). |
| `timeoutSecs` | `?float` | Per-request timeout for this queue's calls. |

### `ListRequestsOptions`
For `requestQueue()->listRequests()`.
| Field | Type | Description |
|---|---|---|
| `limit` | `?int` | Maximum number of requests to return. |
| `exclusiveStartId` | `?string` | List requests after this ID. |
| `cursor` | `?string` | An opaque pagination cursor (alternative to `exclusiveStartId`). |
| `filter` | `list<string>\|null` | Restrict to `locked` and/or `pending` requests. |

### `PaginateRequestsOptions`
For `requestQueue()->paginateRequests()` and `requestQueue()->paginateRequestPages()` (lazy iteration across pages).
| Field | Type | Description |
|---|---|---|
| `limit` | `?int` | Maximum total number of requests to iterate across all pages (`null` for no bound). |
| `maxPageLimit` | `?int` | Maximum number of requests fetched per page. |
| `exclusiveStartId` | `?string` | Start after this request ID (first page only; mutually exclusive with `cursor`). |
| `cursor` | `?string` | An opaque pagination cursor (mutually exclusive with `exclusiveStartId`). |
| `filter` | `list<string>\|null` | Restrict to `locked` and/or `pending` requests. |

### `BatchAddRequestsOptions`
For `requestQueue()->batchAddRequests()` (retry policy for unprocessed requests).
| Field | Type | Description |
|---|---|---|
| `maxUnprocessedRequestsRetries` | `int` | Max retries for requests the API reports unprocessed (default from the client; clamped to ≥ 0). |
| `minDelayBetweenUnprocessedRequestsRetriesMillis` | `int` | Minimum delay between those retries, in milliseconds (clamped to ≥ 0). |

## Logs

### `LogOptions`
For `log()->get()` / `log()->stream()`.
| Field | Type | Description |
|---|---|---|
| `raw` | `?bool` | Return the unprocessed log content (no platform post-processing). |
| `download` | `?bool` | Set `Content-Disposition` so the log is served as a download. |
