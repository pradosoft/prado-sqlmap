[SqlMap Docs](../README.md) -> Configuration

# Configuration

`sqlMapConfig` is the root configuration file that wires together properties, type aliases, type handlers, a transaction manager, cache models, and `sqlMap` file references. It is parsed by [`TSqlMapXmlConfiguration`](../../src/Data/SqlMap/Configuration/TSqlMapXmlConfiguration.php) and consumed by [`TSqlMapManager`](../../src/Data/SqlMap/TSqlMapManager.php).

## `sqlMapConfig` — Root Element

`sqlMapConfig` has no attributes. All configuration is expressed through its child elements.

| Element | Required | Description |
|---|---|---|
| [`properties`](properties.md) | No | Loads external `.properties` files; values become `${key}` substitution tokens throughout the config. |
| [`typeAlias`](typeAlias.md) | No | Defines a short name for a fully qualified PHP class. |
| [`typeHandler`](typeHandler.md) | No | Registers a custom [`TSqlMapTypeHandler`](../../src/Data/SqlMap/DataMapper/TSqlMapTypeHandler.php) for a PHP or database type. |
| [`transactionManager`](transactionManager.md) | No | Optional wrapper of the `dataSource` element. Its `type` selects who manages transactions. The `dataSource` supplies the connection when the manager has none. |
| [`sqlMap`](sqlMap.md) | No | Includes a SQL mapping file that contains statements, result maps, and parameter maps. The config file may also declare these elements itself. |
| [`cacheModel`](cacheModel.md) | No | Defines a named cache model that statements can reference for result caching. |

## Child Elements Overview

| Element | Doc page | Purpose |
|---|---|---|
| `properties` / `property` | [properties.md](properties.md) | Token substitution from `.properties` files or inline `property` declarations. |
| `typeAlias` | [typeAlias.md](typeAlias.md) | Short alias for a fully qualified class name. |
| `typeHandler` | [typeHandler.md](typeHandler.md) | Custom type conversion between PHP values and database columns. |
| `transactionManager` / `dataSource` | [transactionManager.md](transactionManager.md) | Transaction management and database connection. |
| `sqlMap` | [sqlMap.md](sqlMap.md) | Reference to an XML mapping file by `resource` or `url`. |
| `cacheModel` | [cacheModel.md](cacheModel.md) | Named cache model with flush rules and type configuration. |
| `settings`, `environments`, `databaseIdProvider`, `mappers` | [MyBatis 3 Compatibility](../mybatis.md#configuration-elements) | MyBatis 3 configuration elements. |

## MyBatis 3 Format

A configuration file may use the MyBatis 3 `<configuration>` format. Both formats load through `TSqlMapConfig` and `TSqlMapManager::configureXml()`.

```xml
<configuration>
    <properties resource="db.properties"/>
    <settings>
        <setting name="mapUnderscoreToCamelCase" value="true"/>
    </settings>
    <typeAliases>
        <typeAlias alias="User" type="App\Model\User"/>
    </typeAliases>
    <environments default="production">
        <environment id="production">
            <dataSource type="POOLED">
                <property name="dsn" value="${db.dsn}"/>
                <property name="username" value="${db.user}"/>
                <property name="password" value="${db.password}"/>
            </dataSource>
        </environment>
    </environments>
    <mappers>
        <mapper resource="maps/UserMapper.xml"/>
        <mapper class="App\Mapper\AuditMapper"/>
    </mappers>
</configuration>
```

| Rule | Detail |
|---|---|
| Environment | The `default` environment of `<environments>` supplies the connection. A connection given to the manager, such as the `ConnectionID` of `TSqlMapConfig`, takes precedence. |
| Data source | `dsn`, `url`, or `connectionString` is a PDO DSN. Without one, `driver`, `host`, `port`, and `database` build the DSN. |
| Type alias | An alias is global. Every mapping file reads it, including an alias that a mapping file declares. A `<typeAlias>` without `alias` uses the short class name. |
| Package | `<package name="">` registers the classes of a namespace: under [`<typeAliases>`](typeAlias.md#package) as aliases, under [`<typeHandlers>`](typeHandler.md#package) as type handlers, and under [`<mappers>`](sqlMap.md#package) as mapper interfaces. |
| Settings | See [Settings](../mybatis.md#settings). |

## Full Example

A complete `sqlMapConfig` file showing all sections:

```xml
<?xml version="1.0" encoding="UTF-8" ?>
<sqlMapConfig>

    <!-- Load external token values -->
    <properties resource="database.properties" />

    <!-- Short aliases for domain classes -->
    <typeAlias alias="Person" type="Application\Model\Person" />
    <typeAlias alias="Account" type="Application\Model\Account" />

    <!-- Custom type handlers -->
    <typeHandler class="Application\Handler\BooleanHandler"
                 dbType="CHAR" />

    <!-- Data source -->
    <transactionManager>
        <dataSource driver="${db.driver}"
                    host="${db.host}"
                    dbname="${db.name}"
                    username="${db.user}"
                    password="${db.pass}" />
    </transactionManager>

    <!-- Cache models -->
    <cacheModel id="personCache" implementation="LRU" size="100" />

    <!-- SQL mapping files -->
    <sqlMaps>
        <sqlMap resource="maps/Person.xml" />
        <sqlMap resource="maps/Account.xml" />
    </sqlMaps>

</sqlMapConfig>
```

The `${db.driver}` tokens are resolved from the file loaded by `<properties resource="database.properties" />`. Each `sqlMap` `resource` path is relative to the config file's directory.

A statement in `maps/Person.xml` names the cache model with `cacheModel="personCache"`. A `cacheModel` with `<flushOnExecute>` children belongs in the mapping file that defines the named statements. See [flushOnExecute](cacheModel.md#flushonexecute).

---

[SqlMap Docs](../README.md) -> Configuration

## See Also

- [transactionManager](transactionManager.md) — database connection and PDO configuration
- [sqlMap](sqlMap.md) — referencing SQL mapping files
- [cacheModel](cacheModel.md) — result caching with flush rules
- [TSqlMapConfig](../../src/Data/SqlMap/TSqlMapConfig.php) — the PRADO module that bootstraps SqlMap from this file
