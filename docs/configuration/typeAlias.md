[SqlMap Docs](../README.md) -> [Configuration](README.md) -> typeAlias

# typeAlias

A `typeAlias` declaration binds a short name to a fully-qualified PHP class name. Once defined, the alias can be used wherever a class name is accepted: `resultClass`, `parameterClass`, and `type` attributes on result/parameter properties.

## Syntax

In a config file (`sqlMapConfig`):

```xml
<sqlMapConfig>
    <typeAlias alias="Account" type="App\Domain\Account" />
</sqlMapConfig>
```

In a mapping file (`sqlMap` root element). The `alias` wrapper is optional:

```xml
<sqlMap namespace="Account">
    <alias>
        <typeAlias alias="Account" type="App\Domain\Account" />
    </alias>
</sqlMap>
```

## Attributes

| Attribute | Required | Description |
|-----------|----------|-------------|
| `alias`   | no       | Short name used in mapping attributes. Case-insensitive when resolved. Defaults to the class name without its namespace. |
| `type`    | yes      | Fully-qualified PHP class name (FQN) that the alias resolves to. |

## package

A `<package name="">` child of `<typeAliases>` registers each class and enum of a namespace and of its sub-namespaces. The alias is the short class name.

```xml
<sqlMapConfig>
    <typeAliases>
        <package name="App\Model" />
    </typeAliases>
</sqlMapConfig>
```

| Rule | Detail |
|---|---|
| Alias | `App\Model\Account` registers as `Account`. `App\Model\Billing\Invoice` registers as `Invoice`. |
| Namespace | It resolves through the PSR-4 prefixes of the Composer class loaders. A dot may replace the backslash: `App.Model`. |
| Unresolved namespace | `TSqlMapConfigurationException`. |
| Interface or trait | Not registered. |

## Built-in Aliases

Every manager defines the following aliases. A user-defined alias of the same name takes precedence. A class of the same name also takes precedence.

| Alias(es)            | Resolved type  |
|----------------------|----------------|
| `map`, `hashmap`, `hashtable`, `list`, `arraylist`, `collection` | `array` |
| `long`, `short`, `byte` | `integer`   |
| `object`             | `stdClass`     |

The type names `string`, `int`, `integer`, `float`, `double`, `decimal`, `bool`, `boolean`, and `array` are PHP types and need no alias.

## Scope

An alias is global to the manager. Every mapping file reads an alias that the config file or any mapping file declares.

| Condition | Result |
|---|---|
| Alias declared in the config file | Available to every mapping file. |
| Alias declared in a mapping file | Available to every mapping file. |
| Same alias declared more than once | The last declaration loaded applies to every file. |

The config file loads first. Mapping files load in the order the config file lists them.

## Example

Define an alias for a domain class globally, then use it in a mapping file.

**sqlmap-config.xml**

```xml
<sqlMapConfig>
    <typeAlias alias="Account" type="App\Domain\Account" />

    <sqlMaps>
        <sqlMap resource="maps/Account.xml" />
    </sqlMaps>
</sqlMapConfig>
```

**maps/Account.xml**

```xml
<sqlMap namespace="Account">

    <resultMap id="AccountResult" class="Account">
        <result property="id"       column="account_id" />
        <result property="username" column="username" />
        <result property="email"    column="email" />
    </resultMap>

    <select id="getById" parameterClass="int" resultClass="Account">
        SELECT account_id, username, email
        FROM   accounts
        WHERE  account_id = #value#
    </select>

</sqlMap>
```

`resultClass="Account"` resolves to `App\Domain\Account` through the alias registered in the config file.

---

[SqlMap Docs](../README.md) -> [Configuration](README.md) -> typeAlias

## See also

- [sqlMapConfig](README.md) — top-level configuration file and global alias registration
- [typeHandler](typeHandler.md) — register custom type-conversion handlers
- [resultMap](../mappings/resultMap.md) — map result columns to object properties using class aliases
