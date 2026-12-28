[prado-sqlmap](../README.md) -> [SqlMap Docs](README.md) -> Migration

# Migration guide

SqlMap shipped inside the PRADO framework from PRADO 3.1. PRADO 4.4 extracts it into this package. The class names and namespaces are unchanged, so most applications need only add the dependency.

## Install the package

```sh
composer require pradosoft/prado-sqlmap
```

PRADO reads the package's `extra.prado` section and registers its class map and error messages system-wide. Existing module definitions keep working without changes.

## What is unchanged

- **Namespaces**: every class keeps its `Prado\Data\SqlMap\...` namespace, for example `Prado\Data\SqlMap\TSqlMapConfig` and `Prado\Data\SqlMap\DataMapper\TSqlMapFifoCache`.
- **Short names** still resolve. `config/classes.json` maps them to their FQNs, so `<module class="TSqlMapConfig">` and `Prado::createComponent('TSqlMapFifoCache')` work as before.
- **Module configuration**: `TSqlMapConfig` properties (`ConfigFile`, `ConnectionID`, `EnableCache`) and the inline `<database>` element are unchanged.
- **XML formats**: `sqlMapConfig` and mapping files use the same elements and attributes.
- **API**: `TSqlMapGateway` methods and their arguments are unchanged.
- **Error codes**: existing `sqlmap_*` codes keep their text.

## What changed

### `TSqlMapException::getErrorCode()` returns the code

`getErrorCode()` returns the message code, matching other PRADO exceptions. It previously returned the translated message.

```php
try {
	$gateway->queryForObject('missing');
} catch (TSqlMapUndefinedException $e) {
	$e->getErrorCode(); // before: "Unable to find SQLMap statement 'missing'."
	                    // after:  "sqlmap_contains_no_statement"
	$e->getMessage();   // unchanged: "Unable to find SQLMap statement 'missing'."
}
```

Code that compares `getErrorCode()` with message text must compare `getMessage()` instead.

### Column names match regardless of case

When a row has no column with the exact mapped name, a case-insensitive match is used. Oracle (`pdo_oci`) and PostgreSQL (`pdo_pgsql`) results now fill properties that previously stayed empty. Queries that alias columns to work around the folding continue to work.

### Driver-specific parameter binding

| Driver | Value | Before | After |
|---|---|---|---|
| Firebird | PHP `bool` | bound as boolean; rejected by integer columns | bound as `0` or `1` |
| IBM DB2 | `null` without `dbType` | bound as `PDO::PARAM_NULL`; rejected by `pdo_ibm` | bound as `PDO::PARAM_STR` (SQL `NULL`) |

### Cached statements

Statements with a `cacheModel` build their cache key from the SQL text. Cached statements with bound parameters previously failed with "Serialization of 'PDOStatement' is not allowed" and now cache as configured. Keys for statements without parameters differ from before, so earlier entries are not reused.

### Serialized managers

With `EnableCache="true"`, `TSqlMapConfig` stores the parsed `TSqlMapManager` in the application cache. The serialized form of several classes differs from the framework copy. `TSqlMapConfig` detects this: a cached manager that reports a `Version` other than `TSqlMapManager::VERSION` (the framework copy reports none) is discarded and the manager is rebuilt from the config files on the next request. No cache clearing is needed.

## Upgrading from 1.x to 2.0

2.0 reads the [MyBatis 3](mybatis.md) file formats and adds dynamic SQL, mapper interfaces, and the `SqlSession` methods. 1.x configuration files, mapping files, and `TSqlMapGateway` calls keep working. The changes below affect existing applications.

| Change | 1.x | 2.0 | Action |
|---|---|---|---|
| iBATIS dynamic tags (`<dynamic>`, `<isNull>`, `<isEqual>`, `<iterate>`, ...) | The tag text was sent to the database as SQL. | The tags are evaluated. | Review statements that contain these tags. |
| Unknown element in a statement body | Sent as SQL text. | `TSqlMapConfigurationException` `sqlmap_unknown_dynamic_element`. | Put literal `<` text in a CDATA section. |
| `#{name}` and `${name}` in SQL | Literal text, except `${name}` of a global property. | A bound parameter and a text substitution. | Write a literal `${` as `\${`. |
| Statement and map names | One global name space. | Names of a `<mapper namespace="">` file are qualified. A short name resolves when it is unambiguous. | None for `<sqlMap>` files. |
| Cache keys | Built from the SQL and parameters. | Also include the statement ID. | None. Earlier entries are not reused. |
| `lazyLoad="true"` | Applied to every `select` property. | Applies to a property whose type is `TList`. Other properties load at once. | None. |
| Result map columns without a `<result>` | Ignored. | The `autoMappingBehavior` setting is `PARTIAL`. A result map without nested result maps also sets the object property that has the name of the column. Array results are unchanged. | Set `autoMappingBehavior` to `NONE`, or `autoMapping="false"` on a result map, for the 1.x behavior. |
| Result map `extends` | A parent result replaced the result of the same property in the extending map. | The result of the extending map applies. Parent results come first. | Review maps that redefine a parent property. |
| Parameter `nullValue` | Matched a string value only. | Also matches an integer or float value by its string form. | |
| Null parameter with a `type` | Bound the zero value of the type (`''`, `0`, `false`). | Binds NULL. | |
| Parameter `dbType` names | `dbType="INTEGER"` bound the value without a PDO type. | Integer names bind `PDO::PARAM_INT` for an integer value, boolean names `PDO::PARAM_BOOL` for a boolean, character names `PDO::PARAM_STR`, and binary names `PDO::PARAM_LOB`. Other names and other values bind without a type. | |
| `flushInterval` on `LRU` and `FIFO` | Ignored. | Entries expire. | |
| `lazyLoad="true"` on a single-object `select` property | Loaded with its parent. | On PHP 8.4 and later the property holds a lazy object. | Set `lazyLoad="false"` for the 1.x behavior. |
| `<isEmpty>` | Not evaluated. | Null, `''`, `0`, and an empty array or `Countable` are empty. | |
| `<typeAlias>` in a mapping file | Ignored. | Registered globally. An alias whose type contains a comma, an iBATIS.NET assembly-qualified name, is skipped. | |
| `<procedure>` and parameter `mode` | Not loaded. `mode` had no effect. | Loads as a `<statement>`. `OUT` and `INOUT` parameters are written to the parameter object. | |
| Repeated queries | Each call queried the database. | The gateway holds the results of select statements until a write statement, `commit()`, `rollback()`, or `clearCache()`. A repeated query returns the same objects. See [Session Cache](session.md#session-cache). | Call `clearCache()` after changing data outside the gateway, or set `localCacheScope` to `STATEMENT` for the 1.x behavior. |
| `TSqlMapManager::VERSION` | `1.0.0` | `2.0.0`. A cached manager of 1.x is discarded and rebuilt. | None. |
| Subclass overrides | | `TResultMap::createInstanceOfResult()`, `TSqlMapTypeHandlerRegistry::createInstanceOf()`, and `TMappedStatement::fillResultObjectProperty()` take an added optional argument. | Add the argument to an override. |

The mapper interfaces define classes at run time with `eval()`. An application that does not call `getMapper()` runs no generated code.

Expressions in `test`, `collection`, `value`, and `${}` may call public methods of the parameter object and static methods by `@Class@method()`. Mapping files are code. Load them from trusted locations only.

## Verifying the move

After installing the package:

1. Confirm `class="TSqlMapConfig"` module definitions still resolve.
2. Replace any comparison of `TSqlMapException::getErrorCode()` with message text.
3. Run the application's own tests against its mapped statements.
