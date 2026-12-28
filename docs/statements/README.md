[SqlMap Docs](../README.md) -> Statements

# Statements

SqlMap supports seven statement types for executing SQL: [`select`](select.md), [`insert`](insert.md), [`insertOrIgnore` and `upsert`](upsert.md), [`update`](update.md), [`delete`](delete.md), and [`statement`](#statement) (generic). The [`selectKey`](insert.md#selectkey) element appears only as a child of `insert`, `insertOrIgnore`, or `upsert` and retrieves generated key values before or after the insert executes.

All statement elements share a common set of attributes, and all are defined inside a [mapping file](../mappings/README.md) as children of the root `<sqlMap>` element.

---

## Common Attributes

| Attribute | Type | Required | Description |
|---|---|---|---|
| `id` | string | yes | Unique identifier within the namespace; used to look up the statement via [`TSqlMapGateway`](../../src/Data/SqlMap/TSqlMapGateway.php). |
| `parameterClass` | string | no | Fully qualified PHP class name (or primitive alias) of the parameter object. Shorthand when no explicit `parameterMap` is needed. |
| `parameterMap` | string | no | Reference to a named [`<parameterMap>`](../mappings/parameterMap.md); takes precedence over `parameterClass` when both are present. |
| `resultClass` | string | no | PHP class name (or primitive alias) of each result row object. Shorthand when no explicit `resultMap` is needed. |
| `resultMap` | string | no | Reference to a named [`<resultMap>`](../mappings/resultMap.md) for full column-to-property control. |
| `listClass` | string | no | PHP class that implements `ArrayAccess` to collect multi-row results; defaults to a plain PHP array. |
| `cacheModel` | string | no | Reference to a named [`<cacheModel>`](../configuration/cacheModel.md) A `select` caches its results in it. An `insert`, `insertOrIgnore`, `upsert`, `update`, or `delete` flushes it. No effect on `statement` and `procedure`. |
| `extends` | string | no | `id` of another statement in the same mapping file whose SQL body this statement inherits and can append to. See [Extends](#extends). |
| `remapResults` | bool | no | Accepted and has no effect. Result columns are read from each row on every execution. |

---

## Statement Types

| Type | [`TSqlMapGateway`](../../src/Data/SqlMap/TSqlMapGateway.php) methods | Key feature |
|---|---|---|
| [`select`](select.md) | `queryForObject`, `queryForList`, `queryForMap`, `queryForPagedList` | Reads rows; result mapping applied; supports caching. |
| [`insert`](insert.md) | `insert` | Writes one row; optional `<selectKey>` child returns the generated key. |
| [`insertOrIgnore`](upsert.md) | `insert` | Writes one row unless it conflicts with an existing key. |
| [`upsert`](upsert.md) | `insert` | Writes one row, or updates the row it conflicts with. |
| [`update`](update.md) | `update` | Modifies rows; returns affected-row count. |
| [`delete`](delete.md) | `delete` | Removes rows; returns affected-row count. |
| [`statement`](#statement) | `queryForObject`, `queryForList`, `insert`, `update`, `delete` | Generic; use when the DML type is variable or unknown at mapping time. |
| [`procedure`](#procedure) | same as `statement` | Calls a stored procedure. `OUT` and `INOUT` parameters are written to the parameter object. |

---

## Extends

The `extends` attribute lets one statement inherit the SQL body of another and append additional clauses. This avoids duplicating shared SQL fragments.

```xml
<!-- Base statement — not called directly -->
<select id="selectAccountBase"
        parameterClass="Account"
        resultMap="account-result">
    SELECT acc_id, acc_first_name, acc_last_name, acc_email
    FROM   accounts
</select>

<!-- Adds a WHERE clause -->
<select id="selectAccountById"
        extends="selectAccountBase"
        parameterClass="Account"
        resultMap="account-result">
    WHERE acc_id = #id#
</select>

<!-- Adds a different WHERE clause -->
<select id="selectAccountByEmail"
        extends="selectAccountBase"
        parameterClass="Account"
        resultMap="account-result">
    WHERE acc_email = #emailAddress#
</select>
```

`selectAccountById` and `selectAccountByEmail` each prepend the SQL from `selectAccountBase` before their own body. The base statement itself may also be executed standalone if it carries its own `id`.

| Rule | Detail |
|---|---|
| Inherited | The SQL body of the parent. |
| Not inherited | Attributes such as `resultMap`, `resultClass`, `parameterClass`, and `cacheModel`. Each statement declares its own. |
| Parent location | The same mapping file. |

---

## statement

The `<statement>` element holds any SQL. It takes the [common attributes](#common-attributes) and runs through any gateway method. A `cacheModel` attribute on a `<statement>` has no effect.

```xml
<statement id="truncateLog">
    DELETE FROM audit_log
</statement>
```

---

## procedure

The `<procedure>` element calls a stored procedure. It loads as a [`<statement>`](#statement). Its SQL is the call syntax of the database. A parameter with `mode` (or `direction`) `OUT` or `INOUT` receives its value from the database after the call. See [mode](../mappings/parameterMap.md#mode--parameter-direction).

```xml
<parameterMap id="swapEmailsParam" class="object">
    <parameter property="email1" column="email1" mode="INOUT"/>
    <parameter property="email2" column="email2" mode="INOUT"/>
</parameterMap>

<procedure id="swapAccountEmails"
           parameterMap="swapEmailsParam">
    CALL swap_emails(?, ?)
</procedure>
```

Call through the gateway with any method appropriate to the procedure's return behavior (`queryForObject`, `queryForList`, `insert`, etc.).

## MyBatis 3 Attributes and Methods

Statements accept the MyBatis 3 attributes `parameterType`, `resultType`, `databaseId`, `useCache`, `flushCache`, `useGeneratedKeys`, `keyProperty`, and `keyColumn`. See [Statement Attributes](../mybatis.md#statement-attributes).

`TSqlMapGateway` adds `selectOne()`, `selectList()`, `selectMap()`, `selectCursor()`, `getMapper()`, `beginTransaction()`, `commit()`, `rollback()`, `clearCache()`, `startBatch()`, `flushStatements()`, and `executeBatch()`. See [API](../mybatis.md#api), [Mapper Interfaces](../mappers.md), and [Session Cache, Batches, and Plugins](../session.md).

A statement name is its ID, or `Namespace.id` for a statement of a `<mapper namespace="">` file. See [Namespaces](../mybatis.md#namespaces).

---

## Individual Statement Pages

- [select](select.md)
- [insert and selectKey](insert.md)
- [update](update.md)
- [delete](delete.md)
- [statement](#statement)

---

[SqlMap Docs](../README.md) -> Statements

## See Also

- [Mapping Files](../mappings/README.md) — `resultMap`, `parameterMap`, and the root `<sqlMap>` element
- [Dynamic SQL](../dynamic-sql/README.md) — conditional and iterative SQL fragments inside statements
- [Configuration](../configuration/README.md) — `cacheModel`, `typeAlias`, and the top-level config file
