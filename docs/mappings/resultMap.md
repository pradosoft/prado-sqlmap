[SqlMap Docs](../README.md) -> [Mappings](README.md) -> resultMap

# resultMap

A `<resultMap>` maps the columns of a SQL result set to the properties of a PHP object. It controls column-to-property name translation, PHP type coercion, null value substitution, custom type handlers, nested object graphs (via `resultMapping`), lazy-loaded associations (via `select`), one-to-many aggregation (via `groupBy`), and polymorphic mapping (via `discriminator`/`subMap`).

Statements reference a result map by ID using the `resultMap` attribute. Use a result map when column names differ from property names, when type coercion or null replacement is required, or when any of the advanced features above are needed. For simple cases where column aliases match PHP property names exactly, see [Auto-mapping with resultClass](#auto-mapping-with-resultclass).

The runtime class for result maps is [`TResultMap`](../../src/Data/SqlMap/Configuration/TResultMap.php); individual column descriptors are [`TResultProperty`](../../src/Data/SqlMap/Configuration/TResultProperty.php).

---

## Syntax

```xml
<resultMap id="account-full" class="Account" extends="account-base" groupBy="Id">

    <!-- scalar columns -->
    <result property="Id"           column="Account_Id"        type="integer" />
    <result property="FirstName"    column="Account_FirstName" type="string"  />
    <result property="LastName"     column="Account_LastName"  type="string"  />
    <result property="Email"        column="Account_Email"     nullValue=""   />
    <result property="CreatedAt"    column="Account_Created"   type="DateTimeImmutable" />

    <!-- nested result map (one-to-many, requires groupBy on parent) -->
    <result property="Orders" resultMapping="account-orders" />

    <!-- lazy-loaded association -->
    <result property="Preferences"
            column="Account_Id"
            select="GetPreferencesByAccountId"
            lazyLoad="true"
            type="TList" />

    <!-- custom type handler -->
    <result property="Status"
            column="Account_Status"
            typeHandler="AccountStatusHandler" />

    <!-- discriminator for polymorphic mapping -->
    <discriminator column="Account_Type" type="string" />
    <subMap value="premium" resultMapping="premium-account" />
    <subMap value="trial"   resultMapping="trial-account"   />

</resultMap>
```

---

## Attributes — `<resultMap>`

| Attribute | Required | Description |
|---|---|---|
| `id` | Yes | Unique identifier within the mapping file namespace. Referenced by `resultMap` attribute on statements. |
| `class` | Yes | Fully-qualified PHP class name, type alias, or `array`. An instance of this class is created for each result row. |
| `extends` | No | ID of another `<resultMap>` whose `<result>` children are prepended to this map's property list. The discriminator of the parent is not inherited. See [extends](#extends). |
| `groupBy` | No | Comma-separated list of column or property names. A property name resolves to the column of that `<result>`. Rows sharing identical values for these columns are collapsed into a single parent object; collection properties populated via `resultMapping` accumulate child rows. See [Nested result maps with groupBy](#nested-result-maps-with-groupby). |

---

## Attributes — `<result>`

| Attribute | Required | Description |
|---|---|---|
| `property` | Yes | Name of the property on the result object to set. Supports dot-notation for nested access (e.g., `Address.City`). |
| `column` | No | Column name in the result set. Required for a property that reads a column. For multi-column `select` parameters use the form `ParamName=ColumnName,…`. |
| `columnIndex` | No | Zero-based position of the column in the row. It applies when the result has no `column`, or the row has no column of that name. See [columnIndex](#columnindex). |
| `type` | No | PHP type to coerce the column value to: `string`, `integer`, `float`, `boolean`, an enum class, a `DateTimeInterface` class such as `DateTimeImmutable`, or a registered type alias. `TList` and `array` mark a collection property. Any other name leaves the value unchanged. When omitted, the property receives the value as the driver returns it. |
| `dbType` | No | Database type of the column. Among several [type handlers](../configuration/typeHandler.md#several-handlers-for-one-type) registered for the `type`, the handler with the same `dbType` applies. |
| `nullValue` | No | PHP value assigned to the property when the column value is SQL `NULL`. See [nullValue](#nullvalue). |
| `resultMapping` | No | ID of another `<resultMap>` used to map this property. Enables nested object graphs. Requires `groupBy` on the parent map for collection properties. |
| `select` | No | ID of another mapped statement. SqlMap executes that statement with the value of `column` as the parameter to populate this property. Combine with `lazyLoad="true"` to defer execution. |
| `lazyLoad` | No | `true` or `false` (default `false`). Defers execution of the `select` statement until the property is first accessed. Applies to a `TList` property, and on PHP 8.4 and later to a property that holds one object. Requires `select` to be set. See [Lazy loading](#lazy-loading). |
| `typeHandler` | No | Class name of a custom [`TSqlMapTypeHandler`](../../src/Data/SqlMap/DataMapper/TSqlMapTypeHandler.php) registered for this property. Overrides all automatic type resolution. |

---

## Auto-mapping with resultClass

When a statement's column aliases match PHP property names exactly, the `resultClass` attribute on the statement eliminates the need for a `<resultMap>` block.

```xml
<select id="GetAccount" resultClass="Account" parameterClass="integer">
    SELECT
        Account_Id       AS Id,
        Account_FirstName AS FirstName,
        Account_LastName  AS LastName,
        Account_Email     AS Email
    FROM Accounts
    WHERE Account_Id = #value#
</select>
```

SqlMap creates an `Account` instance and sets each property from the matching alias. Use `resultClass` when:

- All needed columns can be aliased to property names in the SQL.
- No type coercion beyond PHP's default casting is required.
- None of the advanced features (lazy loading, `groupBy`, discriminator, `nullValue`) are needed.

When `resultClass` is `array`, each row becomes an associative array keyed by column name or alias.

---

## extends

The `extends` attribute causes a result map to inherit all `<result>` children from a parent result map. Parent properties are applied first, then the child's own properties.

```xml
<resultMap id="lite-order-result" class="Order">
    <result property="Id"         column="Order_Id"         type="integer" />
    <result property="CardType"   column="Order_CardType"   type="string"  />
    <result property="CardNumber" column="Order_CardNumber" type="string"  />
    <result property="Street"     column="Order_Street"     type="string"  />
    <result property="City"       column="Order_City"       type="string"  />
</resultMap>

<resultMap id="order-with-lines" class="Order" extends="lite-order-result">
    <result property="LineItemsList"
            column="Order_Id"
            select="GetLineItemsForOrder"
            lazyLoad="true"
            type="TList" />
</resultMap>
```

`order-with-lines` contains all five properties from `lite-order-result` plus the lazy-loaded `LineItemsList`. Any property defined in the child with the same `property` name overrides the parent entry.

---

## Nested result maps with groupBy

A single SQL `JOIN` query can produce multiple rows per parent entity (one-to-many). The `groupBy` attribute on the parent result map collapses those rows into a single parent object and accumulates the child rows into a collection property.

**Rules:**

- `groupBy` lists one or more column or property names whose combined values identify a unique parent row.
- The child collection property must have `resultMapping` pointing to a separate `<resultMap>` for the child entity.
- The collection property type must be `TList`, `array`, or another list-compatible type.
- A child `<resultMap>` may have its own `groupBy` and nested collections. Its `groupBy` values are grouped within the parent, so the same child value under two parents gives two child objects.

**Example — Account with Orders:**

```xml
<resultMap id="Account-with-Orders" class="AccountWithOrders" groupBy="Id">
    <result property="Id"           column="Account_Id"        type="integer" />
    <result property="FirstName"    column="Account_FirstName" />
    <result property="LastName"     column="Account_LastName"  />
    <result property="EmailAddress" column="Account_Email"     />
    <result property="Orders"       resultMapping="account-orders" />
</resultMap>

<resultMap id="account-orders" class="Order">
    <result property="Id"         column="Order_Id"         type="integer" />
    <result property="Date"       column="Order_Date"       type="DateTimeImmutable"
                                  nullValue="0001-01-01 00:00:00" />
    <result property="CardExpiry" column="Order_CardExpiry" />
    <result property="CardType"   column="Order_CardType"   />
    <result property="CardNumber" column="Order_CardNumber" />
    <result property="Street"     column="Order_Street"     />
    <result property="City"       column="Order_City"       />
    <result property="Province"   column="Order_Province"   />
    <result property="PostalCode" column="Order_PostalCode" />
</resultMap>
```

The corresponding query joins the two tables:

```xml
<select id="GetAccountsWithOrders" resultMap="Account-with-Orders">
    SELECT a.*, o.*
    FROM Accounts a
    LEFT JOIN Orders o ON o.Order_AccountId = a.Account_Id
    ORDER BY a.Account_Id
</select>
```

SqlMap iterates the result set, grouping by `Id`. For each unique `Account_Id` value it creates one `AccountWithOrders` object. Each `Order_*` row is mapped via `account-orders` and appended to the parent's `Orders` collection. An account without orders has null in every `Order_*` column; it adds no element to `Orders`. The property keeps the value that the class gives it: an empty `TList` or `[]` when the class initializes it, `null` otherwise.

---

## Lazy loading

The `select` attribute on a `<result>` element names another mapped statement. SqlMap executes that statement — passing the value of `column` as the parameter — and assigns the result to the property. Setting `lazyLoad="true"` defers that execution until the property is first accessed. `fetchType="lazy"` is the same setting.

```xml
<resultMap id="order-with-lines-result" class="Order" extends="lite-order-result">
    <result property="LineItemsList"
            column="Order_Id"
            select="GetLineItemsForOrder"
            lazyLoad="true"
            type="TList" />
</resultMap>
```

**How lazy loading works:**

| Property with `lazyLoad="true"` | Result |
|---|---|
| `type` is `TList` or a `TList` subclass, or the property already holds a `TList` | The property receives a [`TObjectProxy`](../../src/Data/SqlMap/DataMapper/TObjectProxy.php) that wraps a [`TLazyLoadList`](../../src/Data/SqlMap/DataMapper/TLazyLoadList.php). |
| `type` is `array`, or the property holds an array | The `select` statement executes immediately. The property receives an array. |
| any other property, PHP 8.4 and later | The property receives a lazy object of the class of the association, created by [`TLazyLoadObject`](../../src/Data/SqlMap/DataMapper/TLazyLoadObject.php). |
| any other property, PHP before 8.4 | The `select` statement executes immediately. The property receives one object. |

**Lazy list:**

- The proxy executes the deferred `select` statement on the first method call to the list.
- Subsequent calls use the already-loaded list.
- The list is an instance of the [`listClass`](../statements/select.md#listclass) of the deferred `select` statement. Without a `listClass` the list is a `TList`.

**Lazy object:**

The `select` statement executes when code first reads or writes a property of the object. The class of the lazy object is the `type` of the result property, or else the result class of the `select` statement or of its result map.

```xml
<result property="Account"
        column="Order_AccountId"
        select="GetAccountById"
        lazyLoad="true"
        type="Account" />
```

| Condition | Result |
|---|---|
| The key column is null | The property is `null`. No query runs. |
| The key has no row | `TSqlMapExecutionException` on the first use of the object. |
| The class is unknown, abstract, internal, an interface, or an enum | The `select` statement executes immediately. |
| The result map of the `select` statement has a discriminator | The `select` statement executes immediately. |

**Multi-column parameters** — when the sub-select requires multiple columns, supply them as `column="ParamA=ColA,ParamB=ColB"`:

```xml
<result property="FavouriteLineItem"
        column="Order_ID=Order_Id,LineItem_ID=Order_FavouriteLineItem"
        select="GetSpecificLineItem" />
```

**Namespace-qualified selects** — cross-namespace references use dot notation:

```xml
<result property="LineItemsList"
        column="Order_Id"
        select="LineItem.GetLineItemsForOrder"
        lazyLoad="true"
        type="TList" />
```

Setting `lazyLoad="false"` explicitly (the default) causes the sub-select to execute immediately during the parent result-set traversal.

---

## MyBatis 3 elements

A result map may use the MyBatis 3 elements. `type` on `<resultMap>` is `class`, and `javaType` and `jdbcType` are `type` and `dbType`.

```xml
<resultMap id="blog" type="Blog">
    <id property="id" column="blog_id"/>
    <result property="title" column="blog_title"/>
    <association property="author" javaType="Author" columnPrefix="author_">
        <id property="id" column="id"/>
        <result property="username" column="username"/>
    </association>
    <collection property="posts" ofType="Post" resultMap="post"/>
</resultMap>
```

| Element | Description |
|---|---|
| `<id>` | A `<result>` whose column identifies the object. Rows with equal id columns map to one object. A result map with `<collection>` and no `<id>` compares every mapped column. |
| `<association>` | A property that holds one nested object. The nested map is inline, or named by `resultMap`. `select` and `column` load it with another statement. |
| `<collection>` | A property that holds a list of nested objects. `ofType` is the class of an element of an inline map. An uninitialized property with no child rows is `[]`. |
| `<constructor>` | `<idArg>` and `<arg>` children pass column values to the class constructor in order. |
| `<discriminator>` with `<case value="">` | Selects a result map by a column value. A case names a `resultMap`, or holds inline results with a `resultType`. An inline case extends the enclosing map. |

| Attribute | On | Description |
|---|---|---|
| `autoMapping` | `<resultMap>` | `true` also maps each column that has no `<result>` to the property of the same name. `false` maps declared results only. Without the attribute, the [`autoMappingBehavior` setting](../mybatis.md#settings) applies. |
| `columnPrefix` | `<association>`, `<collection>` | Prefix of the column names that the nested map reads. |
| `fetchType` | `<association>`, `<collection>` | `lazy` or `eager`. The MyBatis name of `lazyLoad`. |
| `notNullColumn` | `<association>`, `<collection>` | Comma-separated column names. The nested object is created only for a row in which one of these columns is not null. With a `columnPrefix`, the names omit the prefix. Without the attribute, a nested object is created when one of its mapped columns is not null. |

`<collection>` and `<id>` replace `groupBy` and `resultMapping`. The iBATIS attributes keep working.

---

## discriminator / subMap

A `<discriminator>` inside a `<resultMap>` enables polymorphic result mapping: a single query returns rows of different concrete types, determined by the value of a designated column.

The runtime classes are [`TDiscriminator`](../../src/Data/SqlMap/Configuration/TDiscriminator.php) and [`TSubMap`](../../src/Data/SqlMap/Configuration/TSubMap.php).

**How it works:**

1. SqlMap reads the discriminator column value from the current row.
2. It compares that value (as a string) against each `<subMap value="…">`.
3. When a match is found, the named `resultMapping` is used to populate the object instead of the default map. A `<subMap>` is a sibling of `<discriminator>` or a child of it.
4. When no match is found, the containing `<resultMap>` is used as the fallback.
5. Sub-maps can themselves contain discriminators, enabling multi-level hierarchies.

**Example — Document polymorphism:**

```xml
<!-- Base map: covers all document types -->
<resultMap id="document" class="Document">
    <result property="Id"    column="Document_Id"    type="integer" />
    <result property="Title" column="Document_Title" />
    <discriminator column="Document_Type" type="string" />
    <subMap value="Book"      resultMapping="book"      />
    <subMap value="Newspaper" resultMapping="newspaper" />
</resultMap>

<!-- Concrete map for books — inherits base columns -->
<resultMap id="book" class="Book" extends="document">
    <result property="PageNumber" column="Document_PageNumber" />
</resultMap>

<!-- Concrete map for newspapers — inherits base columns -->
<resultMap id="newspaper" class="Newspaper" extends="document">
    <result property="City" column="Document_City" />
</resultMap>
```

The statement uses the base map:

```xml
<statement id="GetAllDocuments" resultMap="document">
    SELECT * FROM Documents ORDER BY Document_Type, Document_Id
</statement>
```

When `Document_Type` is `"Book"`, SqlMap uses the `book` result map and creates a `Book` instance. When it is `"Newspaper"`, a `Newspaper` instance is created. Any other value falls back to a plain `Document` instance.

**Attributes — `<discriminator>`:**

| Attribute | Description |
|---|---|
| `column` | Column name in the result set whose value drives submap selection. |
| `type` | PHP type to coerce the column value to before string comparison. |
| `columnIndex` | Zero-based position of the column in the row, as for [`<result>`](#columnindex). |
| `nullValue` | Value used when the column is SQL `NULL`. |
| `typeHandler` | Custom type handler class name for the discriminator column. |

**Attributes — `<subMap>`:**

| Attribute | Description |
|---|---|
| `value` | String value compared against the discriminator column. |
| `resultMapping` | ID of the `<resultMap>` to use when `value` matches. |

---

## columnIndex

The `columnIndex` attribute is the zero-based position of a column in the row. The first column of the select list is `0`.

```xml
<resultMap id="order-by-index" class="Order">
    <result property="Id"         columnIndex="0" type="integer" />
    <result property="CardType"   columnIndex="1" />
    <result property="CardNumber" column="Order_CardNumber" columnIndex="2" />
    <result property="Street"     column="Order_Street" />
</resultMap>
```

| `<result>` | Value of the property |
|---|---|
| `column` only | The value of the named column. |
| `column` and `columnIndex`, the row has the named column | The value of the named column. |
| `column` and `columnIndex`, the row has no column of that name | The value at the position. |
| `columnIndex` only | The value at the position. |
| `columnIndex` beyond the last column | `null`, or the `nullValue`. |

The column name matches in any letter case.

---

## nullValue

The `nullValue` attribute on a `<result>` element specifies the PHP value assigned to the property when the database column contains SQL `NULL`. Without `nullValue`, a `NULL` column maps to PHP `null`.

```xml
<result property="Date"
        column="Order_Date"
        type="DateTimeImmutable"
        nullValue="0001-01-01 00:00:00" />

<result property="Email"
        column="Account_Email"
        nullValue="" />

<result property="Score"
        column="Account_Score"
        type="integer"
        nullValue="0" />
```

The value is coerced to the property's `type` before assignment. `nullValue` is also supported on `<discriminator>` elements.

---

[SqlMap Docs](../README.md) -> [Mappings](README.md) -> resultMap

## See also

- [parameterMap](parameterMap.md) — explicit parameter mapping with `dbType`, `nullValue`, and `mode` control
- [Inline Parameters](inline-parameters.md) — `#property#` and `$property$` syntax embedded directly in SQL strings
- [Statements](../statements/README.md) — `resultMap` and `resultClass` attributes on `select`, `statement`, and `procedure` tags
- [Dynamic SQL](../dynamic-sql/README.md) — conditional SQL fragments that combine with result maps
- [Configuration](../configuration/README.md) — global `typeAlias` and `typeHandler` registration referenced by result maps
