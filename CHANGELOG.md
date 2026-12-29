# Changelog

All notable changes to this package are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [2.0.0] - Unreleased

Adopts the formats and features of [MyBatis 3](https://mybatis.org/mybatis-3/), the successor of iBATIS. The iBATIS formats and the 1.x API keep working. See [MyBatis 3 Compatibility](docs/mybatis.md) and [Upgrading from 1.x to 2.0](docs/migration.md#upgrading-from-1x-to-20).

### Added

- Dynamic SQL: `<if>`, `<choose>`, `<when>`, `<otherwise>`, `<trim>`, `<where>`, `<set>`, `<foreach>`, and `<bind>`, with an OGNL-subset expression language. See [MyBatis elements](docs/dynamic-sql/mybatis.md). Classes are in `Prado\Data\SqlMap\Scripting`; `TDynamicSql` builds the prepared statement.
- The iBATIS dynamic tags (`<dynamic>`, `<isNull>`, `<isEqual>`, `<iterate>`, and the others in [Dynamic SQL](docs/dynamic-sql/README.md)) are evaluated. They were documented and not implemented.
- `#{property}` and `${expression}` tokens, with the `javaType`, `jdbcType`, `mode`, `numericScale`, and `typeHandler` options. The iBATIS colon form `#property:dbType:nullValue#` is parsed.
- `<mapper namespace="">` mapping files, `<sql>` fragments, and `<include>` with `<property>`. A `<mapper namespace="">` element with content inside `<mappers>` defines statements in the configuration file, qualified by its namespace.
- `<configuration>` files: `<properties resource="">`, `<settings>`, `<typeAliases>`, `<typeHandlers>` with `handler`, `<environments>` with `<dataSource>`, `<databaseIdProvider>`, and `<mappers>`.
- Settings `cacheEnabled`, `mapUnderscoreToCamelCase`, `autoMappingBehavior`, `useGeneratedKeys`, and `useStatementNamespaces`, through `TSqlMapManager::getSetting()` and `setSetting()`.
- `databaseId` on statements and `<sql>` fragments. `TSqlMapManager::getDatabaseId()` is the PDO driver name or its `<databaseIdProvider>` alias.
- Result maps: `<id>`, `<association>`, `<collection>`, `<constructor>`, `<discriminator>` with `<case>`, `autoMapping`, `columnPrefix`, and `fetchType`.
- Statements: `parameterType`, `resultType`, `useCache`, `flushCache`, `useGeneratedKeys`, `keyProperty`, `keyColumn`; `<selectKey>` with `keyProperty` and `order`; `<cache>` and `<cache-ref>`.
- `TSqlMapGateway::selectOne()`, `selectList()`, `selectMap()`, `selectCursor()`, `getMapper()`, `beginTransaction()`, `commit()`, and `rollback()`.
- Mapper interfaces: `TSqlMapGateway::getMapper()` returns an implementation of a PHP interface whose methods execute the statements of its namespace. The attributes `TMapperSelect`, `TMapperInsert`, `TMapperUpdate`, and `TMapperDelete` define statements on the methods. See [Mapper Interfaces](docs/mappers.md).
- Enum and `DateTimeInterface` parameters and result types. Built-in type aliases `map`, `hashmap`, `hashtable`, `list`, `arraylist`, `collection`, `long`, `short`, `byte`, and `object`.
- `<typeAlias>` in a mapping file, `<procedure>` as a generic statement, and a `<dataSource>` DSN built from `driver`, `host`, `port`, and `database`.
- Property paths with bracket indexes, such as `items[0].name`.
- Stored-procedure output parameters. A parameter with `mode` (or `direction`) `OUT` or `INOUT` receives its value from the database after the statement executes. `sqlsrv`, `ibm`, and `odbc` bind the parameter with `PDO::PARAM_INPUT_OUTPUT` and the new `size` attribute; `mysql` uses session variables; other drivers read the first result row. On `firebird` that row holds the `RETURNS` values of `EXECUTE PROCEDURE`. `oci` throws `sqlmap_output_parameter_unsupported`. Class `TOutputParameters`. See [mode](docs/mappings/parameterMap.md#mode--parameter-direction).
- Session cache. `TSqlMapGateway` holds the results of select statements until a write statement, `commit()`, `rollback()`, `flushCaches()`, or the new `clearCache()`. The `localCacheScope` setting is `STATEMENT` (default, off) or `SESSION` (on). See [Session Cache](docs/session.md#session-cache).
- Batch. `TSqlMapGateway::startBatch()`, `flushStatements()`, `executeBatch()`, and `getIsBatchActive()` queue write statements and execute them in one transaction with a shared prepared statement. `TSqlMapBatchResult` holds the results. See [Batch](docs/session.md#batch).
- Lazy single-object associations on PHP 8.4 and later. A result property with a `select` and `lazyLoad="true"` (or `fetchType="lazy"`) holds a lazy object of its class, which loads on first use. Class `TLazyLoadObject`. A lazy `TList` property loads without a `listClass` on its statement.
- `<package name="">` in `<typeAliases>`, `<typeHandlers>`, and `<mappers>` registers the classes of a PSR-4 namespace. `<mapper url="">` loads a mapping file from a `file://` URL or a path.
- Statement `timeout` and the `defaultStatementTimeout` setting limit execution time on `pgsql`, `mysql`, and `sqlsrv`. The `mysql` driver sets `max_execution_time` on MySQL and `max_statement_time` on MariaDB. Class `TStatementTimeout`. Verified on PostgreSQL and MySQL.
- `<transactionManager type="MANAGED">` leaves the transactions of the connection to the application. `TSqlMapManager::getTransactionManagerType()` and `setTransactionManagerType()`.
- Mapper attributes `TMapperOptions`, `TMapperParam`, `TMapperResults`, and `TMapperResult`, and the `provider` and `timeout` arguments of the statement attributes. `<provider type="" method=""/>` in a statement body; class `TProviderSqlNode`.
- `notNullColumn` on `<association>` and `<collection>`.
- `columnIndex` on a result without a `column` reads a column by its zero-based position.
- A cache model `flushInterval` applies to `LRU` and `FIFO` caches.
- Several type handlers of one `type` with different `dbType` values. A result or parameter with a `dbType` uses the handler of that `dbType`.
- The nested `select` statements of a result map use the session cache when it is on.
- Plugins. `ISqlMapInterceptor` and `TSqlMapInvocation` in `Prado\Data\SqlMap\Plugin` intercept the statement methods of the gateway and the creation of each database command. `<plugins><plugin interceptor="">` and `TSqlMapManager::addInterceptor()` register them. See [Plugins](docs/session.md#plugins).
- iBATIS forms that the documentation described and the loader rejected or ignored: `<cacheModel size="">` and `<property name="size">` set `CacheSize`; `readOnly` and `serialize` on `<cacheModel>`, `class` on `<parameterMap>`, `dbType` on `<result>`, and `remapResults` on a statement are accepted; `<subMap>` may be nested in `<discriminator>`; `groupBy` accepts result property names as well as column names.

### Changed

- `TSqlMapManager::VERSION` is `2.0.0`.
- Statement, result map, parameter map, and cache model names resolve through a namespace. A short name that two namespaces define throws `sqlmap_ambiguous_name`.
- An unknown element in a statement body throws `sqlmap_unknown_dynamic_element`.
- The `autoMappingBehavior` setting defaults to `PARTIAL`, as in MyBatis. A result map without nested result maps sets the object properties that match its undeclared columns. `NONE` restores the 1.x behavior.
- A parameter `dbType` or `jdbcType` with an integer, boolean, character, or binary type name binds with the matching PDO type when the value fits it. The names bound without a type. `TParameterProperty::setJdbcType()` keeps the name; `getPdoType()` returns the PDO type. On SQL Server a stream, or a string that is not valid UTF-8, with a binary type binds with `PDO::SQLSRV_ENCODING_BINARY` and reaches a `varbinary` column byte for byte; a string that is valid UTF-8 binds without a type, as in 1.x. On Oracle a string with a binary type binds without a type; a mapping sends bytes as hexadecimal digits. See [Binary values](docs/mappings/parameterMap.md#binary-values-on-oracle-and-sql-server).
- Cache keys include the statement ID.
- `lazyLoad` applies to a `select` property whose type is `TList`.
- `TResultMap::createInstanceOfResult()`, `TSqlMapTypeHandlerRegistry::createInstanceOf()`, and `TMappedStatement::fillResultObjectProperty()` take an added optional argument.

### Fixed

- A `groupBy` result map whose list property is null or unreadable collects into an empty array.
- A result map with `extends` keeps its own result when the parent has a result for the same property. The parent result replaced it.
- A parameter `nullValue` matches an integer or float value by its string form, so `nullValue="-1"` sends NULL for the integer `-1`.
- A null parameter with a `type` binds NULL. It was converted to the zero value of the type.
- The cache key of `queryForMap()` on a cached statement includes the parameter. Calls with different parameters shared one entry.
- A `select` result property of type `array` loads when the statement has no `listClass`.
- `TPropertyAccess::has()` returns false for an undefined property of a `TComponent`.

## [1.0.0] - 2026-10-22

First standalone release for PRADO 4.4. SqlMap moves out of the PRADO framework (`framework/Data/SqlMap`) into this package. Namespaces and class names are unchanged. The baseline is the framework copy in PRADO `master` at commit `2c7e90da` (2026-10-21), including every SqlMap fix made there through pradosoft/prado#1330. The entries below are differences from that baseline. See the [migration guide](docs/migration.md) for upgrade steps.

### Added

- `<insertOrIgnore>` and `<upsert>` mapping elements, from PRADO's Data layer renovation for 4.4 (pradosoft/prado#1088). They run through `TSqlMapGateway::insert()` as an `<insert>` does, with the driver's own conflict SQL. `<upsert>` takes `updateColumns` and `conflictColumns` attributes. Classes: `TSqlMapInsertOrIgnore`, `TSqlMapUpsert`, `TInsertOrIgnoreMappedStatement`, `TUpsertMappedStatement`. See [insertOrIgnore and upsert](docs/statements/upsert.md).
- `TSqlMapManager::VERSION` holds the package version and `TSqlMapManager::getVersion()` (the `Version` property) returns the version that built the manager, in the form of `Prado::getVersion()`. The version is serialized with the manager. `TSqlMapConfig` discards a cached manager whose version is not `VERSION` and rebuilds it, so the application cache does not need to be cleared after an upgrade.
- An `<insert>`, `<update>`, or `<delete>` statement with a `cacheModel` attribute flushes that cache model when it executes, the same as a `<flushOnExecute>` entry. The attribute was previously accepted and ignored (#5).
- `composer.json` declares `extra.prado` for PRADO 4.4: `bootstrap` (`TSqlMapConfig`), `error-messages` (`src/Data/SqlMap/DataMapper/messages.txt`), and `class-map` (`config/classes.json`). The legacy top-level `extra.bootstrap` remains for PRADO 4.3.
- `config/classes.json` maps the 59 SqlMap short class names (`TSqlMapConfig`, `TSqlMapFifoCache`, ...) to their FQNs. It replaces the SqlMap entries of the framework's `classes.php`.
- Message text for five codes that were thrown without a definition: `sqlmap_can_not_extend_select_key`, `sqlmap_configfile_invalid`, `sqlmap_must_enable_custom_paging`, `sqlmap_property_must_be_list`, `sqlmap_use_set_to_store_cache`.
- `TSqlMapException` accepts the `TException` argument forms: an optional integer error code first, and a trailing `Throwable` as the previous exception.

### Changed

- The package requires PRADO 4.4 (`"pradosoft/prado": "^4.4@dev"` until 4.4 is tagged) and therefore PHP 8.2.
- A parameter without a `dbType` binds with the type from `TDbCommand::getColumnTypeFromValue()`, which binds a null untyped on IBM DB2.
- Paging through a connection whose command builder is not an SQL builder throws `TSqlMapExecutionException` `sqlmap_limit_offset_unsupported`.
- The configuration and statement classes leave properties out of serialization through `_getZappableSleepProps()`, so `TComponent` also leaves out its default state.
- `TSqlMapException::getErrorCode()` returns the message code (for example `sqlmap_contains_no_statement`). It previously returned the translated message text.
- `messages.txt` entries are ICU MessageFormat patterns (pradosoft/prado#1437): `'{0}'` is `''{0}''`. Messages render as before.
- Active Record support is the `pradosoft/prado-activerecord` package (pradosoft/prado#1359). It is a suggested package and a development dependency for the Active Record SqlMap tests.

### Fixed

- Result mapping falls back to a case-insensitive column match when the exact column name is absent. `pdo_oci` returns upper-case names and `pdo_pgsql` returns lower-case names. This applies to `<result column>` lookups, implicit `resultClass` mapping, `groupBy` keys, and lazy-load (`select`) keys.
- IBM DB2: the `PRADO_ROWNUM` column added by the paging subquery is removed from each row before mapping.
- IBM DB2: a null parameter without a `dbType` binds as `PDO::PARAM_STR`. `pdo_ibm` rejects `PDO::PARAM_NULL`.
- Firebird: a boolean parameter binds as `0` or `1`. `pdo_firebird` binds a PHP boolean only to a `BOOLEAN` column.
- `TCachingStatement` builds cache keys from the SQL text. It previously serialized the prepared command, which threw "Serialization of 'PDOStatement' is not allowed" for any cached statement with bound parameters.
- `TCachingStatement::executeInsert()` delegates to the wrapped statement. It previously called itself until the stack overflowed.
- `TParameterProperty` and `TResultProperty` name private properties by their namespaced class, so properties at their default values are left out of the serialized form. `TResultProperty` also misspelled `_propertyName`.
- `TResultProperty::getPropertyValueType()` no longer calls a method on `null` when no reflection class is found for the type.
- A `groupBy` result map no longer adds an element to a nested collection when every column of the nested result map is null, as in a LEFT JOIN row with no match. The collection stays empty. A parent row with no nested elements is still returned, in query order (#4).
- A nested result map with its own `groupBy` groups within its parent. The same `groupBy` value under two parents previously shared one tree key, so the second parent lost the element and the first parent's element was replaced.
- `TPropertyAccess::get()` and `has()` read `ArrayAccess` objects through `offsetExists()` and `offsetGet()`. `array_key_exists()` threw a `TypeError` for these objects on PHP 8 (#6).
