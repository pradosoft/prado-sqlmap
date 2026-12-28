[prado-sqlmap](../README.md) -> SqlMap Docs

# SqlMap Documentation

SqlMap is a data-mapper layer that maps SQL statements defined in XML files to PHP objects. It is a PHP port of iBATIS.NET DataMapper, the C# edition of the Java iBATIS project, and provides a clean separation between SQL and application code by keeping all queries in XML mapping files rather than embedded in PHP. [MyBATIS](https://mybatis.org/mybatis-3/) is the current actively maintained successor to iBATIS. This library covers the PRADO PHP framework implementation of the SqlMap pattern.

## Contents

| Section | Description |
|---|---|
| [Migration](migration.md) | Moving from the framework-bundled SqlMap to this package, and from 1.x to 2.0 |
| [MyBatis 3 Compatibility](mybatis.md) | The MyBatis 3 file formats, elements, settings, and API that 2.0 reads, and the differences from MyBatis |
| [Mapper Interfaces](mappers.md) | PHP interfaces whose methods execute mapped statements; statement attributes |
| [Session Cache, Batches, and Plugins](session.md) | The session cache of the gateway, batched statements, and interceptors |
| [Prado Integration](integration.md) | Registering `TSqlMapConfig` as a PRADO application module, connection configuration, and caching the parsed manager |
| [Quick Start](quickstart.md) | Minimal working example: config file, mapping file, and PHP calls |
| [Configuration](configuration/README.md) | `sqlMapConfig` root file reference — properties, type aliases, type handlers, transaction manager, data source, and `sqlMaps` includes |
| [Statements](statements/README.md) | `select`, `insert`, `insertOrIgnore`, `upsert`, `update`, `delete`, `statement`, and `procedure` tags; `selectKey`; `TSqlMapGateway` PHP API |
| [Mappings](mappings/README.md) | `resultMap`, `parameterMap`, inline parameter syntax, discriminators, and sub-maps |
| [Dynamic SQL](dynamic-sql/README.md) | MyBatis elements (`if`, `choose`, `where`, `set`, `trim`, `foreach`, `bind`) with expressions; iBATIS `dynamic` and conditional tags (`isNull`, `isEqual`, `iterate`, etc.); inline substitution tokens |

## Tag Quick Reference

| Tag | Parent context | Purpose | Doc |
|---|---|---|---|
| `sqlMapConfig` | *(root)* | Root element of the SqlMap config file | [Configuration](configuration/README.md) |
| `properties` | `sqlMapConfig` | Loads an external `.properties` file for `${key}` substitution | [properties](configuration/properties.md) |
| `property` | `properties`, `cacheModel` | Declares a single key/value property or cache property | [properties](configuration/properties.md) |
| `typeAlias` | `sqlMapConfig`, `sqlMap` | Defines a short name for a fully-qualified class name | [typeAlias](configuration/typeAlias.md) |
| `typeHandler` | `sqlMapConfig`, `typeHandlers` | Registers a custom `TSqlMapTypeHandler` for a PHP type | [typeHandler](configuration/typeHandler.md) |
| `transactionManager` | `sqlMapConfig` | Wraps `dataSource`. Its `type` selects who manages transactions: the gateway or the application. | [transactionManager](configuration/transactionManager.md) |
| `dataSource` | `transactionManager`, `environment` | Supplies DSN, username, password, and driver attributes for a manager created without a connection | [transactionManager](configuration/transactionManager.md) |
| `sqlMaps` | `sqlMapConfig` | Container for one or more `sqlMap` resource includes | [sqlMap](configuration/sqlMap.md) |
| `sqlMap` | `sqlMaps` | References a single XML mapping file via the `resource` or `url` attribute | [sqlMap](configuration/sqlMap.md) |
| `cacheModel` | `sqlMap`, `sqlMapConfig` | Declares a named cache model (implementation, cache properties, flush rules) | [cacheModel](configuration/cacheModel.md) |
| `flushInterval` | `cacheModel` | Sets the expiry time of cached entries of `Basic`, `LRU`, and `FIFO` caches. | [cacheModel](configuration/cacheModel.md) |
| `flushOnExecute` | `cacheModel` | Flushes the cache when a named statement executes | [cacheModel](configuration/cacheModel.md) |
| `sqlMap` | *(root, mapping file)* | Root element of a mapping file; holds all statement and map definitions | [sqlMap](configuration/sqlMap.md) |
| `alias` / `typeAlias` | `sqlMap` | Short-name alias, global to the manager | [typeAlias](configuration/typeAlias.md) |
| `resultMap` | `sqlMap` | Maps result-set columns to object properties | [resultMap](mappings/resultMap.md) |
| `result` | `resultMap` | Maps a single column to a single property | [resultMap](mappings/resultMap.md) |
| `discriminator` | `resultMap` | Selects a concrete `subMap` based on a column value | [resultMap](mappings/resultMap.md) |
| `subMap` | `resultMap`, `discriminator` | Associates a discriminator value with an alternate `resultMap` | [resultMap](mappings/resultMap.md) |
| `parameterMap` | `sqlMap` | Maps ordered or named parameters to statement placeholders | [parameterMap](mappings/parameterMap.md) |
| `parameter` | `parameterMap` | Declares one parameter: property, PHP type, db type, null value, and type handler | [parameterMap](mappings/parameterMap.md) |
| `select` | `sqlMap` | Mapped `SELECT` statement; returns one object or a list | [select](statements/select.md) |
| `insert` | `sqlMap` | Mapped `INSERT` statement; optionally returns a generated key | [insert](statements/insert.md) |
| `insertOrIgnore` | `sqlMap` | Mapped `INSERT` that skips a conflicting row | [insertOrIgnore and upsert](statements/upsert.md) |
| `upsert` | `sqlMap` | Mapped `INSERT` that updates a conflicting row | [insertOrIgnore and upsert](statements/upsert.md) |
| `selectKey` | `insert`, `insertOrIgnore`, `upsert` | Executes a query to retrieve the generated primary key | [selectKey](statements/selectKey.md) |
| `update` | `sqlMap` | Mapped `UPDATE` statement; returns affected-row count | [update](statements/update.md) |
| `delete` | `sqlMap` | Mapped `DELETE` statement; returns affected-row count | [delete](statements/delete.md) |
| `statement` | `sqlMap` | Generic mapped statement for any SQL that does not fit a specific DML tag | [Statements](statements/README.md) |
| `procedure` | `sqlMap` | Mapped stored-procedure call. Loads as a `statement`; `OUT` and `INOUT` parameters are written to the parameter object. | [Statements](statements/README.md#procedure) |
| `dynamic` | statement body | Wraps conditional child elements; strips its own `prepend` when all children are empty | [dynamic](dynamic-sql/dynamic.md) |
| `isParameterPresent` | `dynamic`, statement body | Includes content when the parameter object is not `null` | [Conditional tags](dynamic-sql/conditionals.md) |
| `isNotParameterPresent` | `dynamic`, statement body | Includes content when the parameter object is `null` | [Conditional tags](dynamic-sql/conditionals.md) |
| `isPropertyAvailable` | `dynamic`, statement body | Includes content when the named property exists on the parameter | [Conditional tags](dynamic-sql/conditionals.md) |
| `isNotPropertyAvailable` | `dynamic`, statement body | Includes content when the named property does not exist on the parameter | [Conditional tags](dynamic-sql/conditionals.md) |
| `isNull` | `dynamic`, statement body | Includes content when the property value is `null` | [Conditional tags](dynamic-sql/conditionals.md) |
| `isNotNull` | `dynamic`, statement body | Includes content when the property value is not `null` | [Conditional tags](dynamic-sql/conditionals.md) |
| `isEmpty` | `dynamic`, statement body | Includes content when the property value is empty (`null`, `""`, numeric zero, empty collection) | [Conditional tags](dynamic-sql/conditionals.md) |
| `isNotEmpty` | `dynamic`, statement body | Includes content when the property value is not empty | [Conditional tags](dynamic-sql/conditionals.md) |
| `isEqual` | `dynamic`, statement body | Includes content when the property value equals `compareValue` | [Conditional tags](dynamic-sql/conditionals.md) |
| `isNotEqual` | `dynamic`, statement body | Includes content when the property value does not equal `compareValue` | [Conditional tags](dynamic-sql/conditionals.md) |
| `isGreaterThan` | `dynamic`, statement body | Includes content when the property value is greater than `compareValue` | [Conditional tags](dynamic-sql/conditionals.md) |
| `isGreaterEqual` | `dynamic`, statement body | Includes content when the property value is greater than or equal to `compareValue` | [Conditional tags](dynamic-sql/conditionals.md) |
| `isLessThan` | `dynamic`, statement body | Includes content when the property value is less than `compareValue` | [Conditional tags](dynamic-sql/conditionals.md) |
| `isLessEqual` | `dynamic`, statement body | Includes content when the property value is less than or equal to `compareValue` | [Conditional tags](dynamic-sql/conditionals.md) |
| `iterate` | `dynamic`, statement body | Iterates over a list or array property, repeating enclosed SQL for each element | [iterate](dynamic-sql/iterate.md) |

---

[prado-sqlmap](../README.md) -> SqlMap Docs

## See Also

- [Prado Integration](integration.md) — module registration, `TSqlMapConfig`, connection wiring
- [Configuration Reference](configuration/README.md) — full `sqlMapConfig` XML reference
- [Statements Reference](statements/README.md) — `TSqlMapGateway` PHP API and all DML tags
