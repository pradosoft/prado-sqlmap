# prado-sqlmap

SqlMap Data Mapper extension for the [PRADO PHP Framework](https://github.com/pradosoft/prado).

SqlMap maps SQL statements to PHP objects using XML configuration files. Queries, inserts, updates, and deletes are defined in XML; the gateway executes them and maps result rows to objects or arrays automatically. prado-sqlmap is a PHP port of the iBATIS DataMapper (SQL Maps 2), whose Java line continues today as [MyBatis](https://github.com/mybatis/mybatis-3). The MyBatis documentation is a useful reference for the shared concepts. See [History](#history).

## Requirements

- PHP 8.2 or later
- PRADO 4.4 or later (`pradosoft/prado`)
- PDO extension and a PDO driver for your database

## Installation

Within a PRADO Application:

```bash
composer require pradosoft/prado-sqlmap
```

Applications upgrading from the SqlMap bundled with the PRADO framework: see the [migration guide](docs/migration.md). Release notes are in the [changelog](CHANGELOG.md).

## Supported Databases

Any database with a PDO driver. The test suite covers:

| Driver | PDO DSN prefix |
|---|---|
| MySQL / MariaDB | `mysql:` |
| PostgreSQL | `pgsql:` |
| SQLite | `sqlite:` |
| Firebird | `firebird:` |
| SQL Server | `sqlsrv:` |
| Oracle | `oci:` |
| IBM DB2 | `ibm:` |

## Configuration

Register `pradosoft/prado-sqlmap` or `TSqlMapConfig` as an application module in your PRADO `application.xml` (or `application.php`).

### Pattern 1 — Shared connection (recommended)

Reference a `TDataSourceConfig` module by its `id`:

```xml
<modules>
    <module id="db" class="System.Data.TDataSourceConfig">
        <database ConnectionString="mysql:host=localhost;dbname=myapp"
                  Username="user" Password="secret"/>
    </module>

    <module id="sqlmap" class="Prado\Data\SqlMap\TSqlMapConfig"
            ConnectionID="db"
            ConfigFile="Application.SqlMap.sqlmap"/>
</modules>
```

### Pattern 2 — Inline connection

Embed the `<database>` element directly inside `TSqlMapConfig`:

```xml
<modules>
    <module id="sqlmap" class="Prado\Data\SqlMap\TSqlMapConfig"
            ConfigFile="Application.SqlMap.sqlmap">
        <database ConnectionString="sqlite:/path/to/app.db"/>
    </module>
</modules>
```

### TSqlMapConfig properties

| Property | Type | Description |
|---|---|---|
| `ConfigFile` | string | Dot-notation path to the SqlMap XML config file |
| `ConnectionID` | string | ID of a `TDataSourceConfig` module to share its connection |
| `EnableCache` | bool | Cache the parsed manager in the PRADO application cache (default `false`) |

## SqlMap XML Configuration

> For the upstream specification see the [MyBATIS 3 documentation](https://mybatis.org/mybatis-3/).

Two kinds of XML files drive SqlMap: a **config file** (`sqlmap.xml`) that wires everything together, and one or more **map files** that declare the SQL statements and their mappings.

---

### Config file (`sqlmap.xml`)

The root element is `<sqlMapConfig>`. The iBATIS form has three child sections, in any order. The [configuration reference](docs/configuration/README.md) lists the other elements.

```xml
<?xml version="1.0" encoding="utf-8"?>
<sqlMapConfig>

    <!-- 1. Global properties — substituted as ${name} in map files -->
    <properties>
        <property name="selectKey" value="SELECT LAST_INSERT_ID()"/>
        <property name="schema"    value="myapp"/>
    </properties>

    <!-- 2. Custom PHP type handlers -->
    <typeHandlers>
        <typeHandler class="App\SqlMap\BoolHandler"      type="bool"/>
        <typeHandler class="App\SqlMap\MoneyHandler"     type="float"/>
    </typeHandlers>

    <!-- 3. Map files — paths resolved relative to this config file -->
    <sqlMaps>
        <sqlMap resource="Account.xml"/>
        <sqlMap resource="Order.xml"/>
    </sqlMaps>

</sqlMapConfig>
```

#### `<typeHandler>` attributes

| Attribute | Required | Description |
|---|---|---|
| `class` | Yes | Fully-qualified PHP class name that extends `TSqlMapTypeHandler` |
| `type` | No | PHP type or class name this handler applies to (e.g. `bool`, `float`). The default is the handler class name. |
| `dbType` | No | Database column type. Several handlers may register for one `type` with different `dbType` values. A result or parameter with that `type` and the same `dbType` uses this handler. A `dbType` alone selects no handler. |

#### `<sqlMap>` attributes

| Attribute | Description |
|---|---|
| `resource` | Path to a map file, relative to the config file directory |
| `url` | A `file://` URL or a file path of a map file. Any other URL scheme is a configuration error. |

---

### Map file root: `<sqlMap>`

```xml
<sqlMap namespace="Account">
    <!-- cacheModel, alias, resultMap, parameterMap, and statement elements -->
</sqlMap>
```

| Attribute | Description |
|---|---|
| `namespace` | Optional. Qualifies the IDs in this file as `Namespace.ID` when the `useStatementNamespaces` setting is `true` (`<settings><setting name="useStatementNamespaces" value="true"/></settings>` in the config file). The default is `false`: IDs are unqualified and unique across all map files. A reference of the form `Namespace.ID` also resolves to an unqualified ID. |

All top-level elements may appear in any order and any number of times. The `<statements>` element is an optional grouping wrapper with no semantic effect — its children are equivalent to top-level elements.

---

### `<alias>` — type aliases

Declares short names for PHP class names. Used mainly when porting from .NET iBATIS (which required fully-qualified assembly names). In PHP, this is rarely needed.

```xml
<alias>
    <typeAlias alias="Account" type="App\Model\Account"/>
</alias>
```

| Attribute | Description |
|---|---|
| `alias` | Short name usable in `class`, `resultClass`, `parameterClass`, and `type` attributes |
| `type` | Fully-qualified PHP class name |

---

### `<cacheModel>` — result caching

Declares a named cache that `<select>` statements can reference.

```xml
<cacheModel id="account-cache" implementation="LRU">
    <flushInterval hours="1" minutes="30" seconds="0"/>
    <flushOnExecute statement="UpdateAccount"/>
    <flushOnExecute statement="DeleteAccount"/>
    <property name="size" value="100"/>
</cacheModel>
```

#### `<cacheModel>` attributes

| Attribute | Default | Description |
|---|---|---|
| `id` | — | Unique name for this cache model |
| `implementation` | `Basic` | Cache type: `Basic`, `LRU`, `FIFO`, or a name registered with `TSqlMapCacheModel::registerCacheType()` |
| any other attribute | — | Sets the cache property of that name, as a `<property>` child does. A name the cache lacks, such as `readOnly` or `serialize`, is accepted and ignored. |

#### Cache model child elements

| Element | Attributes | Description |
|---|---|---|
| `<flushInterval>` | `hours`, `minutes`, `seconds` | Sets the time after which a cached entry expires. All three attributes are optional and additive. `Basic` passes it to the application cache. `LRU` and `FIFO` remove an entry older than the interval when it is read. |
| `<flushOnExecute>` | `statement` | Flush this cache whenever the named statement executes (insert/update/delete). Multiple elements are allowed. |
| `<property>` | `name`, `value` | Sets a property of the cache. `size` sets `CacheSize`, the maximum entry count of `LRU` and `FIFO`. A name the cache lacks is ignored. |

#### Cache implementation types

| Type | Storage | Eviction | `size` property |
|---|---|---|---|
| `Basic` | PRADO application cache | By the application cache | Ignored |
| `LRU` | Memory of the current request | Least-recently-used | Optional, default 100 |
| `FIFO` | Memory of the current request | First-in, first-out | Optional, default 100 |

---

### `<resultMap>` — column-to-object mapping

Maps result-set columns to PHP object properties or array keys.

```xml
<resultMap id="account-result" class="App\Model\Account" extends="base-result" groupBy="id">
    <result property="id"           column="account_id"/>
    <result property="firstName"    column="account_first_name"/>
    <result property="emailAddress" column="account_email"    nullValue=""/>
    <result property="role"         column="account_role"     type="int"/>
    <result property="active"       column="account_active"   typeHandler="App\SqlMap\BoolHandler"/>
    <result property="lineItems"    column="order_id"         select="GetLineItemsForOrder" lazyLoad="true"/>
    <result property="address"                                resultMapping="address-result"/>
    <discriminator column="doc_type" type="string">
        <subMap value="Book"      resultMapping="book-result"/>
        <subMap value="Newspaper" resultMapping="newspaper-result"/>
    </discriminator>
</resultMap>
```

#### `<resultMap>` attributes

| Attribute | Description |
|---|---|
| `id` | Unique result map name |
| `class` | PHP class name (or alias) to instantiate per row. Use `array` for associative arrays or `string`/`int`/`float` for scalar results. |
| `extends` | ID of another `<resultMap>` whose `<result>` elements are inherited. Allows sharing a base mapping. |
| `groupBy` | Result property name or column name (or comma-separated list) used to collapse repeated parent rows into one object with a child list. A property name resolves to the column of its `<result>`. See [GroupBy](#groupby--nested-object-trees). |

#### `<result>` attributes

| Attribute | Description |
|---|---|
| `property` | PHP object property or array key to set. Supports dotted paths: `favouriteItem.id` sets `$obj->getFavouriteItem()->setId(...)`. |
| `column` | Result-set column name to read. Required unless `resultMapping` is used. |
| `columnIndex` | Zero-based position of the column in the row. It applies when the result has no `column`, or the row has no column of that name. |
| `type` | PHP type to coerce the value to: `string`, `int`, `float`, `bool`, an enum class, a `DateTimeInterface` class such as `DateTime`, or a class alias. |
| `dbType` | Database type. It selects among several type handlers registered for the `type`. |
| `nullValue` | Value to substitute when the column is `NULL`. The substituted value is set on the property. |
| `typeHandler` | Class name of a type handler, or the `type` of a registered type handler, to use for this column. |
| `select` | ID of a statement to execute for this property using the column value as the parameter (N+1 / association select). |
| `column` (multi) | For N+1 selects with multiple key columns: `"Key1=Column1,Key2=Column2"`. The sub-select receives an array that holds each column value under its key. |
| `resultMapping` | ID of another `<resultMap>` to use for mapping a nested object from the **same joined row** (no extra query). |
| `lazyLoad` | `true` to defer the sub-select (`select` attribute) until the property is first accessed. Applies to a property that holds a `TList`, and on PHP 8.4 and later to a property that holds one object. Default `false`. |

#### `<discriminator>` attributes

| Attribute | Description |
|---|---|
| `column` | Column whose value determines which subMap to apply |
| `type` | PHP type to coerce the discriminator value to before comparison |
| `typeHandler` | Type handler to apply to the discriminator column value |

#### `<subMap>` attributes

| Attribute | Description |
|---|---|
| `value` | Discriminator value that triggers this sub-map |
| `resultMapping` | ID of the `<resultMap>` to use when the discriminator matches |

---

### `<parameterMap>` — explicit parameter binding

Maps named positions in a `?`-placeholder statement to object properties.

```xml
<parameterMap id="account-insert-params" class="App\Model\Account" extends="base-params">
    <parameter property="firstName"    dbType="PDO::PARAM_STR"/>
    <parameter property="lastName"     dbType="PDO::PARAM_STR"/>
    <parameter property="emailAddress" dbType="PDO::PARAM_STR"  nullValue="no_email@provided.com"/>
    <parameter property="active"       dbType="PDO::PARAM_INT"  typeHandler="App\SqlMap\BoolHandler"/>
    <parameter property="id"           dbType="PDO::PARAM_INT"/>
</parameterMap>
```

#### `<parameterMap>` attributes

| Attribute | Description |
|---|---|
| `id` | Unique parameter map name |
| `class` | Expected PHP class of the parameter object (informational; not enforced) |
| `extends` | ID of another `<parameterMap>` whose `<parameter>` elements are prepended |

#### `<parameter>` attributes

| Attribute | Description |
|---|---|
| `property` | Property name on the parameter object. Supports dotted paths: `account.id`. |
| `column` | Column name. Accepted and stored, with no effect. |
| `dbType` | A `PDO::PARAM_*` constant name or a database type name such as `INTEGER`, `BOOLEAN`, `VARCHAR`, or `BLOB`, in any letter case. It sets the PDO type of the binding. Without `dbType` the PDO type follows the PHP type of the value. `jdbcType` is the same attribute. See [dbType](docs/mappings/parameterMap.md#dbtype--pdo-type-of-the-binding). |
| `type` | PHP type to coerce the property value to before binding |
| `nullValue` | If the property equals this value, bind `NULL` to the parameter instead. An int or float value matches by its string form. |
| `typeHandler` | Class name of a type handler, or the `type` of a registered type handler, to convert the value |
| `mode` | `IN`, `OUT`, or `INOUT`. An `OUT` or `INOUT` parameter receives its value from the database after the statement executes. See [mode](docs/mappings/parameterMap.md#mode--parameter-direction). |

---

### Statement elements

Six element types declare SQL statements. All share a common set of attributes; some elements add their own.

#### Common statement attributes

| Attribute | Description |
|---|---|
| `id` | Unique statement ID |
| `parameterClass` | PHP class (or alias) of the parameter, such as `int`, `string`, or `array`. Informational; not enforced. |
| `parameterMap` | ID of a `<parameterMap>` for `?`-placeholder binding. Mutually exclusive with `parameterClass` inline parameters. |
| `resultClass` | PHP class to instantiate per row without a `<resultMap>`. Alias columns in the SQL to match property names. |
| `resultMap` | ID of a `<resultMap>` for explicit column-to-property mapping |
| `listClass` | PHP collection class to populate. The class implements `ArrayAccess`, as `TList` does. The default is a PHP array. |
| `cacheModel` | ID of a `<cacheModel>`. A select statement caches its results in it. An insert, update, or delete statement flushes it. |
| `extends` | ID of another statement whose SQL is prepended to this one. The child adds clauses (e.g. `WHERE`, `ORDER BY`). |

#### `<select>`

Executes a `SELECT` query. Returns one object, a list, a map, or a paged list depending on the gateway method called.

```xml
<select id="GetAccount"
        parameterClass="int"
        resultMap="account-result"
        cacheModel="account-cache">
    SELECT * FROM accounts WHERE account_id = #value#
</select>
```

#### `<insert>`

Executes an `INSERT`. Returns the generated key when `<selectKey>` is present, otherwise `null`.

```xml
<insert id="InsertAccount" parameterClass="App\Model\Account">
    <selectKey property="id" type="post" resultClass="int">
        SELECT LAST_INSERT_ID()
    </selectKey>
    INSERT INTO accounts (first_name, last_name, email_address)
    VALUES (#firstName#, #lastName#, #emailAddress#)
</insert>
```

##### `<selectKey>` attributes

| Attribute | Description |
|---|---|
| `property` | Property on the parameter object to set with the generated key |
| `type` | `pre` — execute the key query **before** the insert (e.g. sequence `NEXTVAL`). `post` — execute **after** the insert (e.g. `LAST_INSERT_ID()`). |
| `resultClass` | PHP type of the returned key value (`int`, `string`, etc.) |

#### `<update>`

Executes an `UPDATE`. Returns the number of affected rows.

```xml
<update id="UpdateAccount" parameterClass="App\Model\Account">
    UPDATE accounts
    SET    first_name = #firstName#, last_name = #lastName#
    WHERE  account_id = #id#
</update>
```

#### `<delete>`

Executes a `DELETE`. Returns the number of affected rows.

```xml
<delete id="DeleteAccount" parameterClass="int">
    DELETE FROM accounts WHERE account_id = #value#
</delete>
```

#### `<statement>`

Generic statement element — accepts any SQL and any result type. Use when the DML type does not fit `<select>`/`<insert>`/`<update>`/`<delete>`, or for legacy compatibility. Supports all common attributes.

```xml
<statement id="GetOrders" resultMap="order-result">
    SELECT * FROM orders ORDER BY order_date DESC
</statement>
```

#### `<procedure>`

Calls a stored procedure. A `<procedure>` loads as a `<statement>`. The body is the call syntax of the database. `OUT` and `INOUT` parameters are written to the parameter object, which is an object.

```xml
<procedure id="SwapEmailAddresses" parameterClass="App\Model\EmailSwap">
    CALL ps_swap_email_address(#{first, mode=INOUT}, #{second, mode=INOUT})
</procedure>
```

---

### SQL substitution syntax

Three distinct substitution forms appear inside statement bodies.

#### `${name}` — global property substitution

Replaces `${name}` with the value of a `<property>` declared in `<properties>` of the config file. Substitution happens at parse time (startup), not at query time.

```xml
<!-- Config file: <property name="schema" value="myapp"/> -->
SELECT * FROM ${schema}.accounts WHERE account_id = #value#
```

#### `#property#` — prepared-statement parameter

Replaces `#property#` with a `?` placeholder and binds the value via PDO. This is the safe, injection-proof form for user-supplied values.

```sql
WHERE account_id = #id#
```

An inline parameter may carry modifiers separated by commas:

```sql
WHERE email = #emailAddress, dbType=PDO::PARAM_STR, nullValue=no_email@provided.com#
```

| Modifier | Description |
|---|---|
| `dbType=X` | `PDO::PARAM_*` constant name or database type name for binding, such as `PDO::PARAM_STR` or `VARCHAR` |
| `type=X` | PHP type to coerce the value to before binding |
| `nullValue=X` | Bind `NULL` when the property equals this value |
| `typeHandler=X` | Class name of a type handler, or the `type` of a registered type handler, to convert the value |

For a list or array parameter, use `#[]#` (positional) or `#propertyName[]#` (named) inside `<iterate>`.

When the parameter is a scalar (`int`, `string`, etc.) rather than an object, use the special name `value`: `#value#`.

#### `$property$` — literal string substitution

Replaces `$property$` with the raw string value of the parameter property at query time, with no quoting or escaping. Use only for trusted values such as column names or SQL fragments.

```sql
ORDER BY $sortColumn$ $sortDirection$
```

> **Warning:** `$property$` is vulnerable to SQL injection when the value comes from user input. Never use it with untrusted data.

#### CDATA

Wrap SQL containing `<`, `>`, or `&` in a CDATA section to prevent XML parsing errors:

```xml
<select id="GetFewAccounts" resultMap="account-result">
    <![CDATA[ SELECT * FROM accounts WHERE account_id < #maxId# ]]>
</select>
```

---

### `extends` — statement inheritance

A statement may extend another statement in the same map file. The child's SQL is appended to the parent's SQL.

```xml
<select id="GetAllAccounts" resultMap="account-result">
    SELECT account_id, first_name, last_name, email_address
    FROM   accounts
</select>

<!-- Adds an ORDER BY clause to the base select -->
<select id="GetAllAccountsByName" extends="GetAllAccounts" resultMap="account-result">
    ORDER BY first_name
</select>

<!-- Adds a WHERE clause -->
<select id="GetOneAccount" extends="GetAllAccounts" resultMap="account-result">
    WHERE account_id = #value#
</select>
```

`extends` also works on `<resultMap>` (inherits `<result>` elements) and `<parameterMap>` (inherits `<parameter>` elements).

---

### Dynamic SQL

Dynamic SQL tags conditionally include SQL fragments based on the parameter value at query time. They nest freely.

```xml
<select id="SearchAccounts" resultMap="account-result" parameterClass="App\Model\Account">
    SELECT account_id, first_name, last_name, email_address
    FROM   accounts
    <dynamic prepend="WHERE">
        <isGreaterThan prepend="AND" property="id" compareValue="0">
            account_id = #id#
        </isGreaterThan>
        <isNotEmpty prepend="AND" property="firstName">
            first_name = #firstName#
        </isNotEmpty>
        <isNotEmpty prepend="AND" property="lastName">
            last_name = #lastName#
        </isNotEmpty>
        <isNotNull prepend="AND" property="ids">
            account_id IN
            <iterate property="ids" open="(" close=")" conjunction=",">
                #ids[]#
            </iterate>
        </isNotNull>
    </dynamic>
    ORDER BY last_name
</select>
```

#### `<dynamic>`

A wrapper that emits its `prepend` string only when at least one child emits content. Without `<dynamic>`, each child's `prepend` is always emitted (even when that child is the first to emit content).

| Attribute | Description |
|---|---|
| `prepend` | SQL text prepended when any child emits content (e.g. `WHERE`, `AND`) |

#### Conditional tags

All conditional tags share these attributes:

| Attribute | Applies to | Description |
|---|---|---|
| `prepend` | All | SQL text prepended to this tag's content when it emits (stripped from the first tag that emits inside a `<dynamic>`) |
| `property` | Most | Property name on the parameter object to test. Omit when the parameter itself is the value being tested. |
| `compareValue` | Comparison tags | Literal value to compare against |

| Tag | Condition |
|---|---|
| `<isNull>` | Property is `null` |
| `<isNotNull>` | Property is not `null` |
| `<isEmpty>` | Property is `null`, empty string, numeric zero, or empty collection |
| `<isNotEmpty>` | Property is not `null` and not empty |
| `<isEqual>` | Property equals `compareValue` |
| `<isNotEqual>` | Property does not equal `compareValue` |
| `<isGreaterThan>` | Property is greater than `compareValue` |
| `<isGreaterEqual>` | Property is greater than or equal to `compareValue` |
| `<isLessThan>` | Property is less than `compareValue` |
| `<isLessEqual>` | Property is less than or equal to `compareValue` |
| `<isParameterPresent>` | A parameter was passed (not `null`) |
| `<isPropertyAvailable>` | The named property exists on the parameter object |

#### `<iterate>`

Iterates over an array or list property, emitting the body once per element.

```xml
<iterate property="ids" open="(" close=")" conjunction=",">
    #ids[]#
</iterate>
```

For a list parameter (not a property of an object), omit `property` and use `#[]#`:

```xml
<iterate open="(" close=")" conjunction=",">
    #[]#
</iterate>
```

| Attribute | Description |
|---|---|
| `property` | Property name holding the list/array. Omit when the parameter itself is the list. |
| `open` | SQL text emitted once before the first element (e.g. `(`) |
| `close` | SQL text emitted once after the last element (e.g. `)`) |
| `conjunction` | SQL text emitted between elements (e.g. `,`, `OR`) |

---

### N+1 select — loading associations

Use `select` on a `<result>` to load an associated object or collection with a second query.

```xml
<resultMap id="order-result" class="App\Model\Order">
    <result property="id"        column="order_id"/>
    <result property="lineItems" column="order_id"
            select="GetLineItemsForOrder" lazyLoad="true"/>
</resultMap>

<select id="GetLineItemsForOrder" parameterClass="int" resultMap="line-item-result" listClass="TList">
    SELECT * FROM line_items WHERE order_id = #value#
</select>
```

When the association requires multiple key columns, list them as `"ParameterKey=ColumnName"` pairs:

```xml
<result property="item"
        column="Order_ID=order_id,LineItem_ID=fav_item_id"
        select="GetSpecificLineItem"/>
```

The sub-select receives an array with keys `Order_ID` and `LineItem_ID`. Their values come from the columns `order_id` and `fav_item_id`.

Set `lazyLoad="true"` to defer the sub-select until the property is first accessed.

| Property | Result |
|---|---|
| Holds a `TList` | The property holds a `TObjectProxy` that loads the list on first use. The list is an instance of the `listClass` of the sub-select, or a `TList` without one. |
| Holds one object, PHP 8.4 and later | The property holds a lazy object of the class of the association. The sub-select runs on first property access. |
| Holds an array, or one object on PHP before 8.4 | The sub-select runs with the parent. |

See [Lazy loading](docs/mappings/resultMap.md#lazy-loading).

---

### Joined result mapping

Use `resultMapping` on a `<result>` to map a nested object from columns already present in the same joined row — no additional query.

```xml
<resultMap id="order-with-address" class="App\Model\Order">
    <result property="id"      column="order_id"/>
    <result property="address" resultMapping="address-result"/>
</resultMap>

<resultMap id="address-result" class="App\Model\Address">
    <result property="street"  column="addr_street"/>
    <result property="city"    column="addr_city"/>
</resultMap>
```

Alternatively, use dotted property paths in `<result property="...">` to write directly into nested objects without a separate result map. The class creates the nested object before the mapping runs, such as in its constructor:

```xml
<resultMap id="order-result" class="App\Model\Order">
    <result property="id"                    column="order_id"/>
    <result property="favouriteItem.id"      column="line_item_id"/>
    <result property="favouriteItem.code"    column="line_item_code"/>
    <result property="favouriteItem.price"   column="line_item_price"/>
</resultMap>
```

---

### GroupBy — nested object trees

`groupBy` collapses repeated parent rows from a JOIN into a single parent instance with a list child property. The value is the parent result property (or comma-separated list of properties) that identifies a unique parent row. A column name is also accepted. The list child property holds an array or a `TList` before the mapping runs.

```xml
<resultMap id="account-with-orders" class="App\Model\Account" groupBy="id">
    <result property="id"        column="account_id"/>
    <result property="firstName" column="account_first_name"/>
    <result property="orders"    resultMapping="order-result"/>
</resultMap>

<resultMap id="order-result" class="App\Model\Order">
    <result property="id"   column="order_id"/>
    <result property="date" column="order_date" type="DateTime"/>
</resultMap>

<select id="GetAccountWithOrders" resultMap="account-with-orders">
    SELECT a.account_id, a.account_first_name, o.order_id, o.order_date
    FROM   accounts a
    LEFT JOIN orders o ON a.account_id = o.account_id
</select>
```

Each distinct `account_id` value produces one `Account` object; all matching `Order` rows are collected into its `orders` property.

---

### Polymorphic result maps

`<discriminator>` selects a different result map based on a column value. The discriminator and its `<subMap>` elements appear inside the base `<resultMap>`.

```xml
<resultMap id="document-result" class="App\Model\Document">
    <result property="id"    column="doc_id"/>
    <result property="title" column="doc_title"/>
    <discriminator column="doc_type" type="string">
        <subMap value="Book"      resultMapping="book-result"/>
        <subMap value="Newspaper" resultMapping="newspaper-result"/>
    </discriminator>
</resultMap>

<resultMap id="book-result" class="App\Model\Book" extends="document-result">
    <result property="pageCount" column="doc_page_count"/>
</resultMap>

<resultMap id="newspaper-result" class="App\Model\Newspaper" extends="document-result">
    <result property="city" column="doc_city"/>
</resultMap>
```

The sub-result maps extend the base to inherit its `<result>` elements. A custom `typeHandler` on `<discriminator>` lets the handler translate the raw column value to the string that matches a `<subMap value="...">`.

---

## Gateway API

Retrieve the gateway from the module:

```php
$sqlmap = Prado::getApplication()->getModule('sqlmap')->getClient();
```

### Query methods

```php
// Single object — returns null if not found
$account = $sqlmap->queryForObject('GetAccount', $id);

// Single object into a pre-created instance
$account = $sqlmap->queryForObject('GetAccount', $id, new Account());

// List (PHP array, or an instance of the statement's listClass)
$accounts = $sqlmap->queryForList('GetAllAccounts');

// List with offset/limit
$accounts = $sqlmap->queryForList('GetAllAccounts', null, null, $skip, $max);

// Paged list (TSqlMapPagedList)
$paged = $sqlmap->queryForPagedList('GetAllAccounts', null, $pageSize);
$paged->gotoPage(2);

// Map keyed by a property
$map = $sqlmap->queryForMap('GetAllAccounts', null, 'id');

// Map keyed by one property, values from another
$map = $sqlmap->queryForMap('GetAllAccounts', null, 'id', 'emailAddress');

// Row delegate — callback fired per row; use to build custom collections.
// $statement is the mapped statement; $param is a TResultSetListItemParameter.
$accounts = $sqlmap->queryWithRowDelegate(
    'GetAllAccounts',
    function ($statement, $param) {
        $list = &$param->getList();
        $list[] = $param->getResult();
    }
);
```

### Mutation methods

```php
// Insert — returns the generated key (from <selectKey>) or null
$newId = $sqlmap->insert('InsertAccount', $account);

// Update — returns affected row count
$count = $sqlmap->update('UpdateAccount', $account);

// Delete — returns affected row count
$count = $sqlmap->delete('DeleteAccount', $id);
```

### Cache

```php
// Flush all cache models declared in the SqlMap config
$sqlmap->flushCaches();
```

## Type Handlers

A type handler controls how a PHP value is converted to and from a database column value.

Implement `TSqlMapTypeHandler`:

```php
namespace App\SqlMap;

use Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandler;

class BoolHandler extends TSqlMapTypeHandler
{
    public function getResult($value): bool  { return (bool)(int)$value; }
    public function getParameter($value): int { return $value ? 1 : 0; }
    public function createNewInstance($data = null): bool { return false; }
}
```

Register in PHP:

```php
$handler = new \App\SqlMap\BoolHandler();
$handler->setType('bool');
$sqlmap->registerTypeHandler($handler);
```

Or in `sqlmap.xml`:

```xml
<typeHandlers>
    <typeHandler class="App\SqlMap\BoolHandler" type="bool"/>
</typeHandlers>
```

A registered handler converts each result and parameter whose `type` equals the handler type. The handler type defaults to the handler class name. A `typeHandler` attribute names a handler by its class name or by its registered type.

## Development

### Setup

```bash
composer install
```

### Commands

| Command | Description |
|---|---|
| `composer fix` | Apply cs-fixer style fixes to `src/` |
| `composer stan` | PHPStan static analysis |
| `composer test` | PHPUnit unit suite (no database required) |
| `composer unittest` | Unit + SQLite, MySQL, PostgreSQL, and Firebird in one PHPUnit run |
| `composer dbtest` | Unit + SQLite, MySQL, PostgreSQL, and Firebird in one PHPUnit run |
| `composer fulltest` | Pre-commit check: `php -l` + cs-fixer fix + phpstan + unit tests |

`composer fulltest` applies the cs-fixer style fixes to `src/` as its second step.

### Running a single driver suite

```bash
vendor/bin/phpunit --testsuite db-sqlite
vendor/bin/phpunit --testsuite db-mysql
vendor/bin/phpunit --testsuite db-pgsql
vendor/bin/phpunit --testsuite db-firebird
vendor/bin/phpunit --testsuite db-sqlsrv
vendor/bin/phpunit --testsuite db-oracle
vendor/bin/phpunit --testsuite db-ibm
```

The `db-mysql` suite connects to the `prado_unitest` database of `localhost` on port 3306. The environment variables `MYSQL_HOST` and `MYSQL_PORT` select another server. CI runs the suite on MySQL and on MariaDB:

```bash
MYSQL_HOST=127.0.0.1 vendor/bin/phpunit --testsuite db-mysql
```

### Filtering to one test class or method

```bash
vendor/bin/phpunit --testsuite unit --filter TInlineParameterMapParserTest
vendor/bin/phpunit --testsuite db-sqlite --filter testQueryForObject
```

### Database test setup

Each driver suite reads its connection from its `*BaseTestConfig` class. `SQLiteBaseTestConfig` is in `tests/unit/Data/SqlMap/common.php`. The class of every other driver is in `tests/unit/Data/SqlMap/DbSpecific/<Driver>/<Driver>BaseTestConfig.php`. Set the DSN, username, and password for your driver in the matching class. SQLite requires no setup — it uses the bundled database files in `tests/unit/Data/SqlMap/sqlite/`.

The schema init scripts for each driver are in `tests/unit/Data/SqlMap/scripts/`.

### Pre-commit checklist

Run `composer fulltest` — all four steps must pass before committing:

1. `find src -name '*.php' | xargs php -l` — syntax check
2. `vendor/bin/php-cs-fixer fix src/` — style fix
3. `vendor/bin/phpstan analyse --memory-limit=512M` — static analysis
4. `vendor/bin/phpunit --testsuite unit` — unit tests

### Adding a new database driver

1. Create `tests/unit/Data/SqlMap/DbSpecific/<Driver>/`.
2. Add a `<Driver>BaseTestConfig` class in `tests/unit/Data/SqlMap/DbSpecific/<Driver>/<Driver>BaseTestConfig.php` following the existing pattern (`getConnection()`, `getSqlMapConfigFile()`, `getScriptDir()`, `getScriptRunner()`, `hasFeature()`). Require the file at the end of `tests/unit/Data/SqlMap/common.php`.
3. For each abstract base class in `tests/unit/Data/SqlMap/`, create a concrete wrapper:
   ```php
   <?php
   require_once(__DIR__ . '/../../StatementTest.php');
   class <Driver>StatementTest extends StatementTest
   {
       protected static string $configClass = '<Driver>BaseTestConfig';
   }
   ```
4. Add a `<testsuite name="db-<driver>">` entry to `phpunit.xml`.
5. Add SQL schema scripts to `tests/unit/Data/SqlMap/scripts/<driver>/`.
6. Add a SqlMap config file at `tests/unit/Data/SqlMap/maps/<driver>/sqlmap.xml`.

### Adding a new DB-dependent test method

Add the test method to the relevant abstract base class in `tests/unit/Data/SqlMap/` (e.g., `StatementTest.php`). All driver wrappers under `DbSpecific/` inherit it automatically.

## Architecture

```
src/Data/SqlMap/
├── TSqlMapConfig.php               — PRADO module; bootstraps the extension
├── TSqlMapGateway.php              — public API: queryForObject, insert, update, delete, …
├── TSqlMapManager.php              — holds parsed config, connection, type handlers
├── Configuration/                  — XML parsing and in-memory model
│   ├── TSqlMapXmlConfiguration.php
│   ├── TSqlMapXmlConfigBuilder.php
│   ├── TSqlMapXmlMappingConfiguration.php
│   ├── TSqlMapStatement.php / TSqlMapSelect.php / TSqlMapInsert.php / …
│   ├── TParameterMap.php / TParameterProperty.php
│   ├── TResultMap.php / TResultProperty.php
│   ├── TDiscriminator.php / TSubMap.php
│   ├── TSqlMapCacheModel.php / TSqlMapCacheKey.php / TSqlMapCacheTypes.php
│   ├── TSqlMapSelectKey.php
│   ├── TInlineParameterMapParser.php
│   └── TSimpleDynamicParser.php
├── DataMapper/                     — runtime helpers, type system, cache implementations
│   ├── TSqlMapTypeHandler.php / TSqlMapTypeHandlerRegistry.php
│   ├── TSqlMapFifoCache.php / TSqlMapLruCache.php / TSqlMapApplicationCache.php
│   ├── TSqlMapCache.php / TSqlMapPagedList.php
│   ├── TPropertyAccess.php / TObjectProxy.php / TLazyLoadList.php
│   └── T*Exception.php
├── Mapper/                         — MyBatis mapper interfaces
│   ├── TMapperProxy.php
│   └── TMapperStatement.php / TMapperSelect.php / TMapperInsert.php / …
├── Scripting/                      — MyBatis and iBATIS dynamic SQL
│   ├── TXmlScriptBuilder.php
│   ├── T*SqlNode.php
│   ├── TDynamicContext.php
│   └── TExpressionParser.php / TExpressionEvaluator.php
└── Statements/                     — statement execution engine
    ├── TMappedStatement.php
    ├── TSelectMappedStatement.php / TInsertMappedStatement.php / …
    ├── TCachingStatement.php
    ├── TPreparedCommand.php / TPreparedStatement.php / TPreparedStatementFactory.php
    ├── TSimpleDynamicSql.php / TStaticSql.php / TDynamicSql.php
    ├── TSqlMapObjectCollectionTree.php
    └── TPostSelectBinding.php / TResultSet*.php
```

### Execution flow

`TSqlMapGateway::queryForObject($id, $param)`
→ `TSqlMapManager::getMappedStatement($id)`
→ `TMappedStatement::executeQueryForObject($conn, $param)`
→ `TPreparedCommand::create($manager, $conn, $statement, $param)`
→ PDO execute
→ result row
→ `TResultMap` property mapping
→ returned object

## History

Clinton Begin started iBATIS in 2001, and its SQL Maps component (2002) mapped SQL kept in XML files to Java objects. iBATIS 2.0 shipped in June 2004, and the project moved to the Apache Software Foundation, where a C# edition, iBATIS.NET DataMapper, was also developed. Wei Zhuo ported iBATIS.NET DataMapper to PHP for PRADO in April 2006, and it first shipped as SQLMap in PRADO 3.1.0 (alpha, January 15, 2007). In May 2010 the iBATIS team published iBATIS 3.0 and continued development under the name MyBatis on Google Code. Apache retired iBATIS to the Apache Attic in June 2010. MyBatis moved to GitHub in November 2013 and is maintained at [mybatis/mybatis-3](https://github.com/mybatis/mybatis-3). PRADO's SqlMap stayed in the framework through PRADO 4.3 and moved to this package for PRADO 4.4 in 2026.

## Versioning

The package has its own version line, starting at 1.0.0, independent of the PRADO framework version. Version 2.0 adds the [MyBatis 3 formats and features](docs/mybatis.md): dynamic SQL, mapper interfaces, nested result maps, the `SqlSession` methods, and the [session cache, batches, and plugins](docs/session.md). The first release pairs with PRADO 4.4, the release that removes SqlMap from the framework. Point releases stay backward compatible. Changes are listed in the [changelog](CHANGELOG.md). The version is available at runtime as `TSqlMapManager::VERSION`, and `TSqlMapManager::getVersion()` reports the version that built a manager instance.

## License

BSD-3-Clause. See [LICENSE](LICENSE).

## Authors

- Wei Zhuo — original SqlMap implementation
- Fabio Bas — PRADO 4 maintenance
- Brad Anderson — extension extraction and maintenance
