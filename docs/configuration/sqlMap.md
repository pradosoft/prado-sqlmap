[SqlMap Docs](../README.md) -> [Configuration](README.md) -> sqlMap (file reference)

# sqlMap (file reference)

The `sqlMap` element serves two distinct roles:

1. **File reference** — a `<sqlMap>` child of `<sqlMaps>` inside [`sqlMapConfig`](README.md), pointing to a mapping file.
2. **Mapping file root** — the root element of every mapping file, wrapping all statement, result map, parameter map, and cache model declarations.

Both roles are covered on this page.

---

## File Reference Syntax

Inside the config file, one or more `<sqlMap>` elements appear inside a `<sqlMaps>` wrapper:

```xml
<sqlMapConfig>

    <transactionManager>
        <dataSource driver="sqlite" database=":memory:" />
    </transactionManager>

    <sqlMaps>
        <sqlMap resource="maps/Account.xml" />
        <sqlMap resource="maps/Order.xml" />
        <sqlMap resource="maps/LineItem.xml" />
    </sqlMaps>

</sqlMapConfig>
```

Each `<sqlMap>` instructs [`TSqlMapXmlConfiguration`](../../src/Data/SqlMap/Configuration/TSqlMapXmlConfiguration.php) to parse that file and register its statements, result maps, parameter maps, and cache models into the shared [`TSqlMapManager`](../../src/Data/SqlMap/TSqlMapManager.php).

### Attributes

| Attribute  | Required | Description |
|------------|----------|-------------|
| `resource` | One of `resource`, `class`, or `url` | Path to the mapping XML file. Resolved relative to the config file's directory, then relative to the current working directory. `${token}` substitutions from [`properties`](properties.md) are applied before path resolution. |
| `class`    | One of `resource`, `class`, or `url` | Name of a [mapper interface](../mappers.md). Its statement attributes are registered. |
| `url`      | One of `resource`, `class`, or `url` | A `file://` URL or a file path of a mapping XML file. A relative path resolves as `resource` does. `${token}` substitutions apply. |

`resource` is a filesystem path. There is no PRADO namespace form. When an element has several of these attributes, `resource` applies first, then `class`, then `url`.

| `url` | Result |
|---|---|
| `file:///var/app/maps/Account.xml` | Loads `/var/app/maps/Account.xml`. |
| `maps/Account.xml` | Loads the file, as `resource` does. |
| any other scheme, such as `https://` | `TSqlMapConfigurationException`. |

A `<mapper>` child of `<mappers>` takes the same three attributes.

### package

A `<package name="">` child of `<mappers>` registers every interface of a namespace and of its sub-namespaces as a [mapper interface](../mappers.md).

```xml
<mappers>
    <mapper url="file:///var/app/maps/Account.xml" />
    <package name="App\Mapper" />
</mappers>
```

| Rule | Detail |
|---|---|
| Namespace | It resolves through the PSR-4 prefixes of the Composer class loaders. A dot may replace the backslash: `App.Mapper`. |
| Unresolved namespace | `TSqlMapConfigurationException`. |
| Class or enum of the namespace | Not registered. |

---

## Loading Order

Mapping files are loaded in the order they appear in `<sqlMaps>`. This matters for:

- **`extends` on result maps and parameter maps** — a result map that extends another must be loaded after the parent, or the parent must appear earlier in the same file. When an `extends` target is not yet registered, the parser searches the current document before raising an error; cross-file `extends` requires the parent file to be listed first.
- **Statement `extends`** — the parent statement must be in the same mapping file.
- **`flushOnExecute`** — the named statement must be in the same file as the `cacheModel` or in a file listed earlier.
- **Uniqueness** — statement, result map, and parameter map IDs are registered globally (see [namespace](#namespace) below).

| Duplicate ID | Result |
|---|---|
| Statement | [`TSqlMapDuplicateException`](../../src/Data/SqlMap/DataMapper/TSqlMapDuplicateException.php) |
| Result map | The first definition is kept. The later one is ignored. |
| Parameter map | `TSqlMapDuplicateException`. In a file with qualified IDs the later one is ignored. |

---

## The sqlMap Root Element

Every mapping file starts with `<sqlMap>` as its root:

```xml
<?xml version="1.0" encoding="UTF-8" ?>
<sqlMap namespace="Account">

    <alias>
        <typeAlias alias="Account" type="App\Domain\Account" />
    </alias>

    <resultMap id="AccountResult" class="Account">
        <result property="id"       column="account_id" />
        <result property="username" column="username" />
    </resultMap>

    <parameterMap id="AccountInsert" class="Account">
        <parameter property="username" dbType="VARCHAR" />
    </parameterMap>

    <select id="getById" parameterClass="int" resultMap="AccountResult">
        SELECT account_id, username FROM accounts WHERE account_id = #value#
    </select>

    <cacheModel id="accountCache" implementation="LRU" size="50">
        <flushInterval hours="1" />
    </cacheModel>

</sqlMap>
```

### Root Element Attributes

| Attribute   | Required | Description |
|-------------|----------|-------------|
| `namespace` | No       | Logical name for this mapping file. Used as a qualifier prefix when referencing statements across files (see [namespace](#namespace) below). |

### Child Sections

| Element | Doc page | Purpose |
|---------|----------|---------|
| `alias` / `typeAlias` | [typeAlias.md](typeAlias.md) | Short aliases for fully-qualified PHP class names. An alias is global to the manager. |
| `resultMap` | [resultMap.md](../mappings/resultMap.md) | Maps result-set columns to PHP object properties. |
| `parameterMap` | [parameterMap.md](../mappings/parameterMap.md) | Maps PHP object properties to ordered `?` SQL parameters. |
| `select` | [select.md](../statements/select.md) | SQL `SELECT` statement. |
| `insert` | [insert.md](../statements/insert.md) | SQL `INSERT` statement, with optional `selectKey` for generated keys. |
| `update` | [update.md](../statements/update.md) | SQL `UPDATE` statement. |
| `delete` | [delete.md](../statements/delete.md) | SQL `DELETE` statement. |
| `statement` | [statement](../statements/README.md#statement) | Generic SQL statement for any DML or DDL not covered by the specific types. |
| `procedure` | [procedure](../statements/README.md#procedure) | Stored procedure call. |
| `cacheModel` | [cacheModel.md](cacheModel.md) | Named cache configuration referenced by `cacheModel` on statements. |

A `<typeHandler>` element in a mapping file is not loaded. Register type handlers in the config file. See [typeHandler](typeHandler.md).

---

## namespace

The `namespace` attribute assigns a logical name to the mapping file. Its purpose is to qualify statement and result-map IDs when making cross-file references, avoiding ID collisions across large configurations.

A reference of the form `Namespace.id` resolves to the statement, result map, parameter map, or cache model registered as `Namespace.id`. When no such ID is registered, it resolves to the one registered as `id`. The `id` attribute may carry the prefix:

```xml
<!-- LineItem.xml -->
<sqlMap namespace="LineItem">

    <select id="LineItem.GetLineItemsForOrder" parameterClass="int" resultMap="LineItem">
        SELECT * FROM line_items WHERE order_id = #value#
    </select>

</sqlMap>
```

Another file then references the fully-qualified ID:

```xml
<!-- Order.xml -->
<sqlMap namespace="Order">

    <resultMap id="OrderWithLines" class="Order" extends="lite-order-result">
        <result property="lineItems" column="order_id"
                select="LineItem.GetLineItemsForOrder" type="TList" />
    </resultMap>

</sqlMap>
```

| Condition | Registered ID |
|---|---|
| `<sqlMap namespace="X">`, default settings | The `id` attribute as written. |
| `<sqlMap namespace="X">` with the setting `useStatementNamespaces` set to `true` | `X.id`. An `id` that contains a `.` is unchanged. |
| `<mapper namespace="X">` | `X.id`. An `id` that contains a `.` is unchanged. |
| No `namespace` | The `id` attribute as written. |

The name `X.id` resolves to the ID `id` when a `<sqlMap namespace="X">` file registers its IDs as written. A name with a namespace that no mapping file declares does not resolve. A name without a namespace resolves to the single ID of the form `Namespace.name`. It throws `TSqlMapConfigurationException` when more than one ID has that form. See [Namespaces](../mybatis.md#namespaces) and [Settings](../mybatis.md#settings).

Unqualified IDs must be unique across all loaded mapping files.

---

[SqlMap Docs](../README.md) -> [Configuration](README.md) -> sqlMap (file reference)

## See Also

- [sqlMapConfig](README.md) — top-level configuration file; the `<sqlMaps>` wrapper lives here
- [resultMap](../mappings/resultMap.md) — cross-file result map references and `extends`
- [cacheModel](cacheModel.md) — cache model declarations inside mapping files
- [typeAlias](typeAlias.md) — type aliases inside `<alias>`
- [TSqlMapXmlConfiguration](../../src/Data/SqlMap/Configuration/TSqlMapXmlConfiguration.php) — parses config and dispatches mapping file loading
- [TSqlMapManager](../../src/Data/SqlMap/TSqlMapManager.php) — holds all registered statements, result maps, and parameter maps
