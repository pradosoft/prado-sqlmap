[SqlMap Docs](../README.md) -> [Configuration](README.md) -> cacheModel

# cacheModel

A `cacheModel` defines a named cache that [`select`](../statements/select.md) statements reference to avoid repeated database round-trips. Results returned by a cached select are stored in the cache; subsequent calls with the same statement and parameters return the cached value without hitting the database. An `insert`, `update`, or `delete` statement that references the cache model flushes it when it executes.

Cache models are declared inside a [mapping file](../mappings/README.md) or the config file and are global to the [`TSqlMapManager`](../../src/Data/SqlMap/TSqlMapManager.php) instance.

## Syntax

```xml
<sqlMap namespace="Account">

    <cacheModel id="accountCache" implementation="LRU">
        <flushInterval hours="1" minutes="30" />
        <flushOnExecute statement="Account.insertAccount" />
        <flushOnExecute statement="Account.updateAccount" />
        <flushOnExecute statement="Account.deleteAccount" />
        <property name="CacheSize" value="100" />
    </cacheModel>

    <select id="selectAllAccounts"
            resultClass="Account"
            cacheModel="accountCache">
        SELECT * FROM accounts
    </select>

</sqlMap>
```

## Attributes

| Attribute | Required | Values | Description |
|---|---|---|---|
| `id` | yes | string | Unique identifier for this cache model within the SqlMap. Referenced by the `cacheModel` attribute of statements. |
| `implementation` | no | `LRU`, `FIFO`, `Basic` | Cache strategy. Defaults to `Basic` ([`TSqlMapApplicationCache`](../../src/Data/SqlMap/DataMapper/TSqlMapApplicationCache.php)). |
| `size` | no | integer | Maximum number of entries of an `LRU` or `FIFO` cache. The same as the `CacheSize` property. |
| `readOnly` | no | `true`/`false` | Accepted and ignored. |
| `serialize` | no | `true`/`false` | Accepted and ignored. |

Any other attribute sets the property of that name on the cache implementation. A name that the cache does not have is ignored.

## Implementation Types

| Value | Class | Scope | Description |
|---|---|---|---|
| `LRU` | [`TSqlMapLruCache`](../../src/Data/SqlMap/DataMapper/TSqlMapLruCache.php) | Request | Least-recently-used eviction. Keeps the most-accessed entries up to `CacheSize`. Use when a small hot set of queries dominates. |
| `FIFO` | [`TSqlMapFifoCache`](../../src/Data/SqlMap/DataMapper/TSqlMapFifoCache.php) | Request | First-in-first-out eviction. Removes the oldest entry when the cache is full. Use when access patterns are roughly uniform. |
| `Basic` | [`TSqlMapApplicationCache`](../../src/Data/SqlMap/DataMapper/TSqlMapApplicationCache.php) | Application | Delegates to the PRADO `ICache` application component. Survives across requests. Use for shared or distributed caching. |

`LRU` and `FIFO` caches are in-memory and live only for the duration of the current PHP request. All cached data is lost when the request ends.

## flushInterval

`flushInterval` sets the time-to-live for cached entries. Each attribute contributes to a combined duration in seconds. Omitting `flushInterval` means entries never expire due to time (they may still be evicted by size limits or `flushOnExecute`).

```xml
<flushInterval hours="0" minutes="30" seconds="0" />
```

| Implementation | Expiry |
|---|---|
| `Basic` | The application cache expires the entry. |
| `LRU`, `FIFO` | An entry older than the interval is removed when it is read. |

| Attribute | Unit | Multiplier |
|---|---|---|
| `hours` | hours | × 3600 |
| `minutes` | minutes | × 60 |
| `seconds` | seconds | × 1 |
| `days` | days | × 86400 |
| `duration` | seconds (raw) | overrides all others |

All attributes are additive except `duration`, which sets the interval directly and ignores the remaining attributes.

## flushOnExecute

`flushOnExecute` registers a write statement that, when executed, causes the entire cache to be flushed. Multiple elements may be declared.

```xml
<flushOnExecute statement="Account.insertAccount" />
<flushOnExecute statement="Account.updateAccount" />
<flushOnExecute statement="Account.deleteAccount" />
```

| Attribute | Required | Description |
|---|---|---|
| `statement` | yes | Fully-qualified statement id (`namespace.statementId` or bare id) of the insert, update, or delete statement that triggers the flush. |

When the named statement executes, the cache is cleared. The number of rows the statement modifies does not matter.

The named statement must already be loaded when the file that declares the `cacheModel` finishes loading. Declare the `cacheModel` in the mapping file that defines the statement, or in a mapping file that loads later. A `cacheModel` in the config file can only name statements that the config file itself defines, because the config file loads before every mapping file. An unknown statement throws `TSqlMapUndefinedException`.

## property size

The `property` child element sets a property of the underlying cache implementation. For `LRU` and `FIFO` caches the `CacheSize` property sets the maximum number of entries before eviction begins. The default is `100`. The name `size` means `CacheSize`. A name that the cache does not have is ignored.

```xml
<property name="CacheSize" value="200" />
```

Setting `CacheSize` to `0` in XML is treated as `100` by the implementation.

## Attaching to a select

Add the `cacheModel` attribute to a `select` statement to enable caching for it. The value must match the `id` of a `cacheModel` in scope.

```xml
<select id="selectAccountById"
        parameterClass="int"
        resultClass="Account"
        cacheModel="accountCache">
    SELECT * FROM accounts WHERE account_id = #value#
</select>
```

When the same statement is executed with the same parameter, the result is returned from the cache. The cache key is derived from the statement id, the SQL text, the parameter object, and the `$skip` and `$max` arguments.

## Attaching to a write statement

The `cacheModel` attribute on an `insert`, `update`, or `delete` statement flushes the named cache model when the statement executes. It has the same effect as a `flushOnExecute` element that names the statement. The cache model may be declared in any mapping file, in any loading order.

```xml
<update id="updateAccount"
        parameterClass="Account"
        cacheModel="accountCache">
    UPDATE accounts SET account_email = #EmailAddress# WHERE account_id = #Id#
</update>
```

## APPLICATION cache

The `Basic` implementation delegates to the PRADO application cache (`Prado::getApplication()->getCache()`). This requires that an [`ICache`](https://github.com/pradosoft/prado) component — such as `TMemCache` or `TDbCache` — is configured in the application and that [`TSqlMapApplicationCache`](../../src/Data/SqlMap/DataMapper/TSqlMapApplicationCache.php) is available.

```xml
<cacheModel id="sharedCache" implementation="Basic">
    <flushInterval hours="2" />
    <flushOnExecute statement="Product.updateProduct" />
</cacheModel>
```

`flushInterval` maps directly to the `expire` parameter passed to `ICache::set()`. Because the PRADO cache persists across requests, this implementation suits data that changes infrequently and is accessed by multiple concurrent requests or workers.

## Programmatic flush

[`TSqlMapGateway::flushCaches()`](../../src/Data/SqlMap/TSqlMapGateway.php) flushes every registered cache model at once.

```php
$gateway = $sqlMapManager->getSqlMapGateway();
$gateway->flushCaches();
```

To flush a single model, retrieve it from the manager directly:

```php
$sqlMapManager->getCacheModel('accountCache')->flush();
```

---

[SqlMap Docs](../README.md) -> [Configuration](README.md) -> cacheModel

## See also

- [`select`](../statements/select.md) — `cacheModel` attribute that attaches a cache model to a query
- [`TSqlMapGateway`](../../src/Data/SqlMap/TSqlMapGateway.php) — public API, including `flushCaches()`
- [`TSqlMapApplicationCache`](../../src/Data/SqlMap/DataMapper/TSqlMapApplicationCache.php) — PRADO `ICache`-backed implementation used by the `Basic` type
- [`TSqlMapManager`](../../src/Data/SqlMap/TSqlMapManager.php) — holds all parsed cache models and mapped statements
