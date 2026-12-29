[prado-sqlmap](../README.md) -> [SqlMap Docs](README.md) -> MyBatis 3 Compatibility

# MyBatis 3 Compatibility

SqlMap began as a PHP port of iBATIS.NET. [MyBatis 3](https://mybatis.org/mybatis-3/) is the maintained successor of iBATIS. prado-sqlmap 2.0 reads the MyBatis 3 mapper and configuration file formats alongside the iBATIS format of 1.x. A mapping file may use either format, and one configuration may load files of both.

This page maps each MyBatis 3 feature to its prado-sqlmap form.

## File Formats

| MyBatis 3 | iBATIS (1.x) | Notes |
|---|---|---|
| `<configuration>` root | `<sqlMapConfig>` root | The root element name is not checked. Both sets of child elements load from either root. |
| `<mapper namespace="">` root | `<sqlMap>` root | A `<mapper>` namespace qualifies the IDs of the file. See [Namespaces](#namespaces). |
| `<mappers><mapper resource=""/>` | `<sqlMaps><sqlMap resource=""/>` | |
| `<mappers><mapper class=""/>` | | Registers a [mapper interface](mappers.md). |
| `#{property}` | `#property#` | Both bind a prepared statement parameter. |
| `${expression}` | `$property$` | Both insert text into the SQL. |
| `parameterType`, `resultType` | `parameterClass`, `resultClass` | |
| `<resultMap type="">` | `<resultMap class="">` | |
| `javaType`, `jdbcType` | `type`, `dbType` | `jdbcType` names translate to PDO parameter types. See [inline parameters](mappings/inline-parameters.md). |

## Configuration Elements

| Element | Support |
|---|---|
| `<properties resource="">`, `<property>` | Supported. The resource is a `name=value` properties file. |
| `<settings>` | Supported for the settings in [Settings](#settings). An unknown setting is a configuration error. |
| `<typeAliases>`, `<typeAlias>`, `<package name="">` | Supported. A package registers each class of a PSR-4 namespace under its short name. |
| `<typeHandlers>`, `<typeHandler handler="" javaType="" jdbcType="">`, `<package name="">` | Supported. A package registers each concrete `TSqlMapTypeHandler` of a PSR-4 namespace. |
| `<environments>`, `<environment>`, `<dataSource>` | Supported. The data source takes a PDO `dsn`. `<transactionManager type="MANAGED">` leaves transactions to the application. See [transactionManager](configuration/transactionManager.md). |
| `<databaseIdProvider>` | Supported. Each `<property>` maps a PDO driver name to a database id. |
| `<mappers>` | `resource`, `class`, `url`, and `<package name="">` are supported. A `url` is a `file://` URL or a file path. A package registers each interface of a PSR-4 namespace. A `<mapper namespace="">` element with content defines its statements in place, and its namespace qualifies their IDs. |
| `<plugins>`, `<plugin interceptor="">` | Supported. See [Plugins](session.md#plugins). |
| `<objectFactory>`, `<objectWrapperFactory>`, `<reflectorFactory>` | Not supported. |

### Settings

| Setting | Values | Default | Effect |
|---|---|---|---|
| `cacheEnabled` | `true`, `false` | `true` | `false` disables the `<cache>` element of every mapper. |
| `mapUnderscoreToCamelCase` | `true`, `false` | `false` | Automatic mapping matches column `user_name` to property `userName`. |
| `autoMappingBehavior` | `NONE`, `PARTIAL`, `FULL` | `PARTIAL` | Which result maps map columns that have no `<result>`: none, those without nested result maps, or all. |
| `useGeneratedKeys` | `true`, `false` | `false` | Every insert statement returns the last insert ID. |
| `useStatementNamespaces` | `true`, `false` | `false` | A `<sqlMap namespace="">` root qualifies its IDs as a `<mapper>` root does. |
| `localCacheScope` | `SESSION`, `STATEMENT` | `STATEMENT` | `SESSION`: the gateway holds the results of select statements. `STATEMENT`: it holds none. The MyBatis default is `SESSION`. |
| `defaultStatementTimeout` | seconds | none | The time limit of a statement without a `timeout` attribute. |

Automatic mapping applies to a result object. A result map whose class is `array` maps its declared results only. The `autoMapping` attribute of a `<resultMap>` overrides the setting for that map.

## Mapper Elements

| Element | Support |
|---|---|
| `<select>`, `<insert>`, `<update>`, `<delete>` | Supported. |
| `<sql>`, `<include>` with `<property>` | Supported. |
| `<resultMap>` with `<id>`, `<result>`, `<association>`, `<collection>`, `<constructor>`, `<discriminator>`, `<case>` | Supported. See [resultMap](mappings/resultMap.md#mybatis-3-elements). |
| `<parameterMap>` | Supported. |
| `<selectKey keyProperty="" resultType="" order="BEFORE\|AFTER">` | Supported. |
| `<cache>`, `<cache-ref>` | Supported with `eviction` `LRU` and `FIFO`. `SOFT` and `WEAK` load as `LRU`. `readOnly` and `blocking` are not supported. |
| `<if>`, `<choose>`, `<when>`, `<otherwise>`, `<trim>`, `<where>`, `<set>`, `<foreach>`, `<bind>` | Supported. See [Dynamic SQL](dynamic-sql/mybatis.md). |
| `<script>` | Supported in [mapper attributes](mappers.md#statement-attributes). |

### Statement Attributes

| Attribute | Support |
|---|---|
| `id`, `parameterType`, `parameterMap`, `resultType`, `resultMap` | Supported. |
| `databaseId` | Supported. See [Database Ids](#database-ids). |
| `useCache`, `flushCache` | Supported for the `<cache>` of the mapper. `flushCache` on a `<select>` has no effect. |
| `useGeneratedKeys`, `keyProperty`, `keyColumn` | Supported on insert statements. `keyColumn` names the sequence for a driver that reads the last insert ID from a sequence. |
| `timeout` | Supported on `pgsql`, `mysql`, and `sqlsrv`. See [Timeout](#timeout). |
| `fetchSize`, `statementType`, `resultSetType`, `resultOrdered`, `resultSets`, `lang` | Read and stored. They have no effect. |

A statement with `statementType="CALLABLE"` runs as a prepared statement. A parameter with `mode=OUT` or `mode=INOUT` receives its value after the statement executes. See [mode](mappings/parameterMap.md#mode--parameter-direction).

## Timeout

The `timeout` attribute of a statement is its execution time limit in seconds. The `defaultStatementTimeout` setting applies to a statement without the attribute.

| Driver | Limit |
|---|---|
| `pgsql` | `SET statement_timeout` |
| `mysql` on MySQL | `SET SESSION max_execution_time`. MySQL applies it to `SELECT` statements. |
| `mysql` on MariaDB | `SET SESSION max_statement_time`. MariaDB applies it to every statement. |
| `sqlsrv` | the query timeout attribute of the statement |
| other drivers | none |

The database ends a statement that exceeds the limit, and the command throws `TDbException`. SqlMap restores the default limit of the session after the statement. The limit is verified on PostgreSQL and MySQL.

SqlMap reads the server version of a `mysql` connection. A version text that contains `MariaDB` selects `max_statement_time`.

| Server | Error number | `SELECT SLEEP(n)` without a table |
|---|---|---|
| MySQL | 3024 | `SLEEP()` ends at the limit and returns 1. The statement reports no error. |
| MariaDB | 1969 | `SLEEP()` ends at the limit and returns 1. The statement reports no error. |

## Namespaces

A `<mapper namespace="Blog">` root registers each statement, result map, parameter map, and `<sql>` fragment under the ID `Blog.id`. References inside the file resolve in the same namespace. A reference that contains a `.` is already qualified.

`TSqlMapGateway` and `TSqlMapManager` accept either form of a statement name:

| Name | Resolves to |
|---|---|
| `Blog.selectBlog` | that statement |
| `selectBlog` | the one statement with that short name; an error when two namespaces define it |

A `<sqlMap namespace="Account">` root registers its IDs as written, as in 1.x, unless the `useStatementNamespaces` setting is `true`. The name `Account.id` resolves to the ID `id` of such a file. A name with a namespace that no mapping file declares does not resolve.

## Database Ids

`TSqlMapManager::getDatabaseId()` is the PDO driver name of the connection: `mysql`, `pgsql`, `sqlite`, `sqlsrv`, `oci`, `firebird`, or `ibm`. A `<databaseIdProvider>` replaces driver names with other ids.

A statement or `<sql>` fragment with a `databaseId` attribute loads only for that database. It replaces an element of the same ID that has no `databaseId`.

```xml
<select id="now" databaseId="mysql">SELECT NOW()</select>
<select id="now" databaseId="oci">SELECT SYSDATE FROM DUAL</select>
<select id="now">SELECT CURRENT_TIMESTAMP</select>
```

Expressions read the id as `_databaseId`.

MyBatis requires a `<databaseIdProvider>` before `databaseId` applies. prado-sqlmap uses the driver name without one.

## API

`TSqlMapGateway` has the MyBatis `SqlSession` methods beside the iBATIS methods.

| MyBatis `SqlSession` | `TSqlMapGateway` | Returns |
|---|---|---|
| `selectOne(statement, parameter)` | `selectOne($statement, $parameter)` | One result object or null. Throws when the statement returns several. |
| `selectList(statement, parameter, RowBounds)` | `selectList($statement, $parameter, $offset, $limit)` | A list of result objects. |
| `selectMap(statement, parameter, mapKey)` | `selectMap($statement, $parameter, $mapKey)` | Result objects indexed by a property. |
| `selectCursor(statement, parameter)` | `selectCursor($statement, $parameter)` | A `Generator` that maps one row for each iteration. |
| `insert(statement, parameter)` | `insert($statement, $parameter)` | The generated key. MyBatis returns the affected row count. |
| `update`, `delete` | `update()`, `delete()` | The affected row count. |
| `commit()`, `rollback()` | `beginTransaction()`, `commit()`, `rollback()` | |
| `clearCache()` | `clearCache()` | |
| `flushStatements()` | `startBatch()`, `flushStatements()`, `executeBatch()` | A list of `TSqlMapBatchResult`; `executeBatch()` returns the affected row count. |
| `getMapper(Class)` | `getMapper($interface)` | An instance of the [mapper interface](mappers.md). |

## Types

| Type | Parameter binding | Result conversion (`javaType`) |
|---|---|---|
| Backed enum | Binds the case value. | The case with the column value, or null. |
| Unit enum | Binds the case name. | The case with the column value as its name, or null. |
| `DateTimeInterface` | Binds `Y-m-d H:i:s`. | A new instance of the class. `DateTimeInterface` creates a `DateTimeImmutable`. |

Built-in type aliases: `map`, `hashmap`, `hashtable`, `list`, `arraylist`, and `collection` are `array`. `long`, `short`, and `byte` are `integer`. `object` is `stdClass`. A class with one of these names takes the place of the alias.

## Differences From MyBatis

| Topic | MyBatis 3 | prado-sqlmap |
|---|---|---|
| Expression language | OGNL | The subset in [Expressions](dynamic-sql/mybatis.md#expressions). |
| `0 == ''` in an expression | true | false |
| `insert()` return value | affected row count | generated key |
| `databaseId` without a provider | not applied | the PDO driver name applies |
| Second-level cache scope | a namespace | a namespace, stored in a [cache model](configuration/cacheModel.md) |
| First-level (session) cache | per `SqlSession`, on by default | per `TSqlMapGateway`, off by default. See [Session Cache](session.md#session-cache). |
| Lazy loading | proxies of the parent object | `fetchType="lazy"` on a property with a `select` statement: a `TList` collection, or on PHP 8.4 a single object. See [Lazy loading](mappings/resultMap.md#lazy-loading). |
| Batch executor | `ExecutorType.BATCH` | `startBatch()`; one prepared statement for consecutive executions, one statement sent for each. See [Batch](session.md#batch). |
| Plugins | `@Intercepts` signatures on four interfaces | `EXECUTE` and `PREPARE` invocations. See [Plugins](session.md#plugins). |
| Stored-procedure output parameters | JDBC `CallableStatement` | by driver: bound variables, session variables, or the result row |
| Multiple result sets | supported | not supported |
| Annotations | `@Select`, `@Insert`, `@Update`, `@Delete`, `@Options`, `@Param`, `@Results`, `@Result`, `@One`, `@Many`, `@SelectProvider`, ... | The attributes `TMapperSelect`, `TMapperInsert`, `TMapperUpdate`, `TMapperDelete`, `TMapperOptions`, `TMapperParam`, `TMapperResults`, and `TMapperResult`, and the `provider` argument. See [Mapper Interfaces](mappers.md). |

---

[prado-sqlmap](../README.md) -> [SqlMap Docs](README.md) -> MyBatis 3 Compatibility

## See Also

- [Dynamic SQL](dynamic-sql/mybatis.md) for the MyBatis dynamic SQL elements and expressions
- [Mapper Interfaces](mappers.md) for `getMapper()` and statement attributes
- [Migration](migration.md#upgrading-from-1x-to-20) for the changes from 1.x
