[prado-sqlmap](../README.md) -> [SqlMap Docs](README.md) -> Session Cache, Batches, and Plugins

# Session Cache, Batches, and Plugins

A `TSqlMapGateway` is the session of a `TSqlMapManager`, as a `SqlSession` is in MyBatis. The manager creates one gateway. This page covers the three session features of the gateway.

| Feature | MyBatis 3 | prado-sqlmap |
|---|---|---|
| [Session cache](#session-cache) | local cache of a `SqlSession` | `TSqlMapGateway`, `localCacheScope` setting, `clearCache()` |
| [Batch](#batch) | `ExecutorType.BATCH`, `flushStatements()` | `startBatch()`, `flushStatements()`, `executeBatch()` |
| [Plugins](#plugins) | `Interceptor`, `<plugins>` | `ISqlMapInterceptor`, `<plugins>`, `addInterceptor()` |

## Session Cache

The session cache is off by default. The `localCacheScope` setting `SESSION` turns it on.

With the setting `SESSION`, the gateway holds the result of each select statement that it executes. A query with the same method, statement, parameter, and arguments returns the held result. The result objects are the same instances.

```php
$a = $sqlmap->queryForObject('User.findById', 42);
$b = $sqlmap->queryForObject('User.findById', 42);   // no database round trip; $a === $b
```

| Event | Effect on the session cache |
|---|---|
| `insert()`, `update()`, `delete()` | cleared |
| `commit()`, `rollback()`, `flushCaches()` | cleared |
| a `<select flushCache="true">` executes | cleared; its result is not held |
| `clearCache()` | cleared |
| the request ends | discarded with the gateway |

The cache does not see changes that bypass the gateway. Call `clearCache()` after a `TDbCommand` of the connection or an Active Record changes data that a later query reads. Call it also after a transaction of the connection commits or rolls back without the gateway `commit()` or `rollback()`.

| Query | Cached |
|---|---|
| `queryForObject()`, `queryForList()`, `queryForMap()`, `selectOne()`, `selectList()`, `selectMap()` of a `<select>` | Yes |
| with a `$result` argument | No |
| with a row delegate | No |
| `queryForPagedList()`, `selectCursor()` | No |
| a `<statement>` or `<procedure>` | No |
| with a parameter that does not serialize, such as a closure | No |
| a nested `select` of a result map | Yes, except one that loads lazily |

The cache holds `TSqlMapGateway::LOCAL_CACHE_SIZE` (1024) results. The oldest result leaves first.

The `localCacheScope` setting controls the cache:

| Value | Behavior |
|---|---|
| `STATEMENT` (default) | The gateway holds no results. Each query reads the database. |
| `SESSION` | The gateway holds results as described. |

```xml
<settings>
    <setting name="localCacheScope" value="SESSION"/>
</settings>
```

```php
$manager->setSetting('localCacheScope', 'SESSION');
```

The default differs from MyBatis, where the scope is `SESSION`. A `SqlSession` lasts for one unit of work. A gateway lasts as long as its manager, and its cache does not see a transaction that ends on the connection.

The session cache is separate from a [`cacheModel`](configuration/cacheModel.md) and a `<cache>`. Those hold results across gateways and, with the `Basic` implementation, across requests.

## Batch

A batch queues insert, update, and delete statements and executes them together.

```php
$sqlmap->startBatch();
foreach ($users as $user) {
    $sqlmap->insert('User.insert', $user);     // queued; returns null
}
$sqlmap->update('User.touch', $groupId);       // queued; returns BATCH_UPDATE_RETURN_VALUE
$affected = $sqlmap->executeBatch();           // executes the queue and ends the batch
```

| Method | Behavior |
|---|---|
| `startBatch()` | Starts a batch. |
| `getIsBatchActive()` | Returns whether a batch is active. |
| `flushStatements()` | Executes the queue. The batch stays active. Returns a list of `TSqlMapBatchResult`. |
| `executeBatch()` | Executes the queue and ends the batch. Returns the number of rows that the update and delete statements affected. |

While a batch is active:

| Call | Behavior |
|---|---|
| `insert()` | Queues the statement and returns null. |
| `update()`, `delete()` | Queue the statement and return `TSqlMapGateway::BATCH_UPDATE_RETURN_VALUE`. |
| a query method | Executes the queue first, then the query. |
| `commit()` | Executes the queue, then commits. |
| `rollback()` | Discards the queue, then rolls back. |

The queue executes in call order.

| Rule | Detail |
|---|---|
| Prepared statement | Consecutive executions of one statement with the same SQL text share one prepared PDO statement. |
| Transaction | The queue executes in the current transaction. Without one, it executes in a transaction of its own, which rolls back when an execution fails. With a `MANAGED` [transaction manager](configuration/transactionManager.md) it opens none. |
| Failure | The exception of the failing execution is thrown. The rest of the queue is discarded. |
| Generated keys | `<selectKey>` and `useGeneratedKeys` apply when the insert executes. The key is set on the `keyProperty` of the parameter object and listed in the batch result. |

`flushStatements()` returns one `TSqlMapBatchResult` for each run of consecutive calls to the same statement:

| Method | Returns |
|---|---|
| `getStatementId()` | the statement ID |
| `getParameters()` | the parameter objects, one for each execution |
| `getUpdateCounts()` | the affected row counts, one for each execution; null for an insert statement |
| `getGeneratedKeys()` | the generated keys of an insert statement |
| `getUpdateCount()` | the sum of the affected row counts |

PDO has no driver-level batch. A batch sends one statement for each queued call.

## Plugins

A plugin is an interceptor that wraps statement execution. It implements `Prado\Data\SqlMap\Plugin\ISqlMapInterceptor`.

```php
use Prado\Data\SqlMap\Plugin\ISqlMapInterceptor;
use Prado\Data\SqlMap\Plugin\TSqlMapInvocation;

class TSlowQueryLog implements ISqlMapInterceptor
{
	private float $_threshold = 0.5;

	public function setThreshold($value)
	{
		$this->_threshold = (float) $value;
	}

	public function intercept(TSqlMapInvocation $invocation): mixed
	{
		$start = microtime(true);
		try {
			return $invocation->proceed();
		} finally {
			if (microtime(true) - $start > $this->_threshold) {
				Prado::log('Slow statement ' . $invocation->getStatementId(), TLogger::WARNING, 'SqlMap');
			}
		}
	}
}
```

### Registering a Plugin

```xml
<plugins>
    <plugin interceptor="App\SqlMap\TSlowQueryLog">
        <property name="threshold" value="0.25"/>
    </plugin>
</plugins>
```

```php
$manager->addInterceptor(new TSlowQueryLog());
```

Each `<property>` sets a property of the interceptor through its setter or public property. The `interceptor` attribute is a class name or a [type alias](configuration/typeAlias.md). The interceptors form a chain in registration order. The first registered interceptor is the outermost.

`TSqlMapConfig` serializes the interceptors with a cached manager. An interceptor holds serializable state only.

### Invocations

An interceptor receives two types of invocation.

| `getType()` | Intercepted call | `getMethod()` | `proceed()` returns |
|---|---|---|---|
| `TSqlMapInvocation::EXECUTE` | a statement method of the gateway | `queryForObject`, `queryForList`, `queryWithRowDelegate`, `queryForPagedList`, `queryForPagedListWithRowDelegate`, `queryForMap`, `queryForMapWithRowDelegate`, `selectCursor`, `insert`, `update` | the result of the method |
| `TSqlMapInvocation::PREPARE` | the creation of the database command of a statement | `prepare` | the `TDbCommand` |

`selectOne()`, `selectList()`, `selectMap()`, and `delete()` execute through `queryForList`, `queryForMap`, and `update`.

An `EXECUTE` invocation wraps the session cache and the batch queue. It runs for a query that the session cache answers and for a statement that a batch queues. A `PREPARE` invocation runs each time SQL goes to the database, including the nested `select` statements of a result map and `<selectKey>` statements.

| Method | Description |
|---|---|
| `getStatementId()`, `getStatement()` | The statement ID and its `TSqlMapStatement`. |
| `getMappedStatement()` | The mapped statement. Null for `PREPARE`. |
| `getConnection()` | The database connection. |
| `getParameter()`, `setParameter()` | The parameter object. A change applies to `EXECUTE`. |
| `getArguments()`, `getArgument()`, `setArgument()` | The other arguments by name: `result`, `skip`, `max`, `delegate`, `keyProperty`, `valueProperty`, `pageSize`, `page`. A change applies to `EXECUTE`. |
| `getSql()`, `setSql()` | The SQL text with `?` placeholders, for `PREPARE`. Null for `EXECUTE`. |
| `proceed()` | Calls the next interceptor, then the intercepted call. |

An interceptor that returns without calling `proceed()` replaces the result. For `PREPARE` it returns a `TDbCommand`.

`setSql()` keeps the number and order of the `?` placeholders. The parameters are bound by position after the SQL is set.

```php
public function intercept(TSqlMapInvocation $invocation): mixed
{
	if ($invocation->getType() === TSqlMapInvocation::PREPARE) {
		$invocation->setSql('/* ' . $invocation->getStatementId() . ' */ ' . $invocation->getSql());
	}
	return $invocation->proceed();
}
```

### Differences From MyBatis

MyBatis intercepts the methods of four internal interfaces with `@Intercepts` signatures. prado-sqlmap has the two invocation types above. An interceptor selects what it handles by `getType()`, `getMethod()`, and `getStatementId()`.

---

[prado-sqlmap](../README.md) -> [SqlMap Docs](README.md) -> Session Cache, Batches, and Plugins

## See Also

- [MyBatis 3 Compatibility](mybatis.md)
- [Cache Models](configuration/cacheModel.md)
- [Statements](statements/README.md) for the `TSqlMapGateway` API
