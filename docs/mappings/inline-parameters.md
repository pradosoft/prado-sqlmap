[SqlMap Docs](../README.md) -> [Mappings](README.md) -> Inline Parameters

# Inline Parameters

Inline parameters embed parameter bindings directly in SQL statement text. They are an alternative to a separate [`parameterMap`](parameterMap.md) element.

---

## `#property#` Syntax

The `#property#` form creates a PDO bound parameter. The value is passed as a prepared-statement placeholder, never interpolated into the SQL string. This form is safe from SQL injection.

| Form | Purpose | Example |
|---|---|---|
| `#property#` | Basic binding | `#EmailAddress#` |
| `#property:dbType#` | Binding with a database type name | `#Email:VarChar#` |
| `#property:dbType:nullValue#` | Binds `NULL` when the property equals `nullValue` | `#Email:VarChar:no_email@provided.com#` |
| `#property,name=value,...#` | Binding with named options | `#Email,type=string,nullValue=N/A#` |

**`dbType`** selects the PDO type of the binding:

| `dbType` | PHP value | Binding |
|---|---|---|
| omitted or empty | any | The PDO type of the PHP value: boolean, integer, string, or null. |
| a `PDO::PARAM_*` constant name, such as `PDO::PARAM_INT` | any | That PDO type. |
| `TINYINT`, `SMALLINT`, `INTEGER`, `INT`, `BIGINT`, `INT16`, `INT32`, `INT64` | an integer or an integer string | `PDO::PARAM_INT` |
| `BOOLEAN`, `BOOL`, `BIT` | a boolean | `PDO::PARAM_BOOL` |
| `CHAR`, `VARCHAR`, `LONGVARCHAR`, `NCHAR`, `NVARCHAR`, `CLOB`, `NCLOB`, `TEXT`, `STRING` | a scalar other than a boolean | `PDO::PARAM_STR` |
| `BINARY`, `VARBINARY`, `LONGVARBINARY`, `BLOB` | a string or a stream | `PDO::PARAM_LOB`. On Oracle and SQL Server a string binds without a type. |
| one of the names above | any other value | No PDO type. |
| any other name, such as `DECIMAL`, `NUMERIC`, `DATE`, or `TIMESTAMP` | any | No PDO type. |

Names match in any letter case. A value without a PDO type binds with the default of the PDO driver.

`#Id:INTEGER#` binds an integer. The colon separates the parts of the colon form, so a `PDO::PARAM_*` name goes in the [named options](#named-options) form: `#Id,dbType=PDO::PARAM_INT#`. A `dbType` also selects among several [type handlers](../configuration/typeHandler.md#several-handlers-for-one-type) of the `type` of the parameter.

**`nullValue`** is a sentinel: when the property equals this value at runtime, `null` is bound instead. An integer or float property value matches by its string form. In the colon form, `nullValue` may contain colons and may not contain commas.

```xml
<select id="GetAccountByEmail" parameterClass="Account" resultClass="Account">
    SELECT * FROM accounts
    WHERE email_address = #EmailAddress:VarChar:no_email@provided.com#
</select>
```

### Named options

The comma form follows the property name with `name=value` pairs. Each name is an attribute of [`<parameter>`](parameterMap.md#attributes--parameter).

| Option | Effect |
|---|---|
| `type` | PHP type that the value converts to before it binds. A null value binds as `NULL`. |
| `dbType` | PDO type of the binding, as in the table above. `jdbcType` is the same option. |
| `nullValue` | Sentinel value that binds as `NULL`. |
| `typeHandler` | Class name of a [`TSqlMapTypeHandler`](../../src/Data/SqlMap/DataMapper/TSqlMapTypeHandler.php) that converts the value. |

```xml
<select id="GetAccountByEmail" parameterClass="Account" resultClass="Account">
    SELECT * FROM accounts
    WHERE email_address = #EmailAddress,type=string,dbType=PDO::PARAM_STR,nullValue=N/A#
</select>
```

An unknown option name throws `TSqlMapUndefinedException`. The colon form and the comma form combine: `#Email:VarChar,type=string#`.

---

## Accessing Nested Properties

Dot notation traverses object graphs. Each segment resolves a getter on the preceding object.

```xml
<!-- Object graph -->
#Account.Address.City#

<!-- Array or map key access -->
#obj.Map.Id#
```

The [`TPropertyAccess`](../../src/Data/SqlMap/DataMapper/TPropertyAccess.php) helper resolves each segment in turn. A segment is an array key, an `ArrayAccess` offset, a `get*()` method, or a public property.

---

## `$property$` Syntax

The `$property$` form (dollar signs surrounding the property name) performs raw string substitution into the SQL text before the statement is prepared. The resolved value is inserted literally — it is **not** a bound parameter.

**SQL injection warning:** never use `$property$` with untrusted user input. Use this form only for SQL fragments that cannot be parameterised, such as column names, table names, `ORDER BY` expressions, or `LIKE` pattern prefixes.

```xml
<select id="GetAccountsSorted" parameterClass="map" resultClass="Account">
    SELECT * FROM accounts
    ORDER BY $sortColumn$
</select>
```

---

## `${property}` Syntax

`${property}` (dollar, brace, property name, closing brace) is identical to `$property$`. Both forms perform the same raw string substitution and carry the same SQL injection risk.

```xml
<select id="SearchAccounts" parameterClass="map" resultClass="Account">
    SELECT * FROM accounts
    WHERE last_name LIKE '${namePart}%'
</select>
```

---

## Escaping

| Literal character | Escape sequence |
|---|---|
| `#` | `##` (two consecutive hash marks) |
| `$` | `$$` (two consecutive dollar signs) |

Use these when the SQL itself must contain a hash or dollar character that is not a parameter token.

---

## Scalar Parameters

When `parameterClass` is a scalar type (`string`, `int`, `float`, `bool`), use `#value#` to reference the parameter itself.

```xml
<select id="GetAccountById" parameterClass="int" resultClass="Account">
    SELECT * FROM accounts WHERE account_id = #value#
</select>
```

`value` is the conventional name. [`TPropertyAccess`](../../src/Data/SqlMap/DataMapper/TPropertyAccess.php) returns a scalar parameter for every property name, so any name binds the scalar itself.

---

## Comparison with `parameterMap`

| Situation | Recommendation |
|---|---|
| Few parameters, straightforward types | Inline `#property#` is sufficient |
| Need `nullValue`, `dbType`, `type`, or a type handler per property | Both inline ([named options](#named-options)) and [`parameterMap`](parameterMap.md) work; inline is more compact |
| SQL written with `?` placeholders | [`parameterMap`](parameterMap.md) binds its parameters to the placeholders in order |
| Many parameters shared across multiple statements | [`parameterMap`](parameterMap.md) avoids duplication |
| Raw substitution (`ORDER BY`, table name) | `$property$` inline only; no `parameterMap` equivalent |

---

## Examples

| Scenario | SQL fragment | Notes |
|---|---|---|
| Scalar `int` parameter | `WHERE id = #value#` | `parameterClass="int"` |
| Object property | `WHERE email = #EmailAddress#` | Resolves `getEmailAddress()` |
| Nested object | `WHERE city = #Address.City#` | Dot-traversal via `TPropertyAccess` |
| Array/map key | `WHERE id = #map.AccountId#` | Key lookup on array parameter |
| Raw `ORDER BY` | `ORDER BY $sortColumn$` | Not bound; injection risk if user-supplied |
| Raw `LIKE` prefix | `WHERE name LIKE '${prefix}%'` | Brace form; same behaviour as dollar form |
| Null substitution | `#Email:VarChar:no_email@provided.com#` | Binds `null` when value equals sentinel |
| Named options | `#Score,type=integer,nullValue=-1#` | Converts to integer; binds `null` for `-1` |

---

[SqlMap Docs](../README.md) -> [Mappings](README.md) -> Inline Parameters

## See Also

- [Parameter Map](parameterMap.md) — explicit `parameterMap` element reference
- [select](../statements/select.md) — `<select>` statement tag where inline parameters appear
- [`TPropertyAccess`](../../src/Data/SqlMap/DataMapper/TPropertyAccess.php) — runtime property resolution for dot-notation
- [Dynamic SQL](../dynamic-sql/README.md) — `<dynamic>` and conditional tags that wrap inline parameters
