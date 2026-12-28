[SqlMap Docs](../README.md) -> [Configuration](README.md) -> transactionManager

# transactionManager / dataSource

The `<dataSource>` element configures the PDO database connection of a [`TSqlMapManager`](../../src/Data/SqlMap/TSqlMapManager.php) that is created without a connection, as in CLI scripts, standalone tools, and unit tests. The `<transactionManager>` element is an optional wrapper of `<dataSource>`. Its `type` attribute selects who manages transactions.

## Syntax

```xml
<sqlMapConfig>

    <transactionManager>
        <dataSource driver="mysql"
                    host="127.0.0.1"
                    port="3306"
                    database="mydb"
                    username="dbuser"
                    password="secret"
                    charset="utf8mb4" />
    </transactionManager>

    <sqlMaps>
        <sqlMap resource="maps/Account.xml" />
    </sqlMaps>

</sqlMapConfig>
```

For SQLite, omit `host`, `port`, `username`, `password`, and `charset`; set `database` to the file path:

```xml
<transactionManager>
    <dataSource driver="sqlite"
                database="/var/data/myapp.db" />
</transactionManager>
```

## Attributes

### `<transactionManager>`

| Attribute | Required | Description |
|-----------|----------|-------------|
| `type`    | no       | Who manages transactions. Names match in any letter case. See the table below. |

| `type` | Transactions |
|---|---|
| `MANAGED` or `EXTERNAL` | The application manages them. |
| any other name, such as `JDBC` or `PDO` | The gateway manages them. |
| no `<transactionManager>` element, or no `type` | The gateway manages them. |

With `MANAGED` or `EXTERNAL`, [`TSqlMapGateway`](../../src/Data/SqlMap/TSqlMapGateway.php) leaves the transaction of the connection to the application:

| Gateway method | Effect with `MANAGED` or `EXTERNAL` |
|---|---|
| `beginTransaction()` | Begins no connection transaction. |
| `commit()` | Flushes a batch and clears the session cache. Commits no connection transaction. |
| `rollback()` | Clears the session cache. Rolls back no connection transaction. |
| A batch flush | Opens no transaction of its own. |

```xml
<transactionManager type="MANAGED">
    <dataSource driver="sqlite" database="/var/data/myapp.db" />
</transactionManager>
```

`TSqlMapManager::getTransactionManagerType()` returns the type in upper case. `TSqlMapManager::setTransactionManagerType()` sets it. The default is `JDBC`.

The element does not create the connection. The `<dataSource>` does. A `<dataSource>` is read wherever it appears in the config file.

### `<dataSource>`

| Attribute  | Required              | Description |
|------------|-----------------------|-------------|
| `dsn`, `url`, or `connectionString` | no        | A complete PDO data source name. When present, `driver`, `host`, `port`, and `database` are not used. |
| `driver`   | yes, without a DSN    | PDO driver name. See [PDO driver names](#pdo-driver-names) below. |
| `host`     | no (not SQLite)       | Hostname or IP address of the database server. |
| `port`     | no                    | TCP port. When omitted, the driver default is used. |
| `database` or `dbname` | yes, without a DSN | Database name, or file path for SQLite. |
| `username` | no (not SQLite)       | Database user name. |
| `password` | no                    | Database password. |
| `charset`  | no                    | Sets the `Charset` property of the connection. |

Each value may also be a `<property name="" value="">` child of `<dataSource>`. Names match without regard to case. A `<dataSource>` without a DSN, or without both `driver` and `database`, throws `TSqlMapConfigurationException`.

| Condition | Connection |
|---|---|
| The manager already has a connection | That connection. `<dataSource>` is ignored. |
| The manager has no connection | The last `<dataSource>` of the config file. |

## PDO Driver Names

| `driver` value | Database              |
|----------------|-----------------------|
| `sqlite`       | SQLite (file or `:memory:`) |
| `mysql`        | MySQL / MariaDB       |
| `pgsql`        | PostgreSQL            |
| `sqlsrv`       | Microsoft SQL Server  |
| `oci`          | Oracle                |
| `firebird`     | Firebird              |
| `ibm`          | IBM DB2               |

## Preferred Alternative in a PRADO Application

Inside a running PRADO application, use the `ConnectionID` property of [`TSqlMapConfig`](../../src/Data/SqlMap/TSqlMapConfig.php) instead. Point it to a [`TDataSourceConfig`](../integration.md) module already configured in the application config:

```xml
<!-- application.xml -->
<modules>
    <module id="db" class="Prado\Data\TDataSourceConfig">
        <database ConnectionString="pgsql:host=127.0.0.1;dbname=myapp"
                  Username="dbuser"
                  Password="secret" />
    </module>

    <module id="sqlmap"
            class="Prado\Data\SqlMap\TSqlMapConfig"
            ConnectionID="db"
            ConfigFile="protected/sqlmap/sqlmap-config.xml" />
</modules>
```

This approach lets the application connection pool manage the PDO connection and keeps credentials in the application config rather than the SqlMap config file. See [Integrating with a PRADO Application](../integration.md) for full details.

## Notes

- Use `<dataSource>` for CLI scripts, standalone data-import tools, and unit tests where no `TApplication` is booted.
- Inline `<database>` credentials are loaded at config-parse time. In production, prefer environment variables or PRADO's `<parameters>` substitution to avoid storing plaintext passwords in source control.
- [`TSqlMapConfig`](../../src/Data/SqlMap/TSqlMapConfig.php) always gives its manager a connection, from `ConnectionID` or from its `<database>` element. A `<dataSource>` in the SqlMap config file is ignored under `TSqlMapConfig`.

---

[SqlMap Docs](../README.md) -> [Configuration](README.md) -> transactionManager

## See also

- [sqlMapConfig](README.md) — top-level config file structure and all child elements
- [Integrating with a PRADO Application](../integration.md) — using `ConnectionID` and `TDataSourceConfig`
- [sqlMaps / sqlMap](sqlMap.md) — loading mapping files from the config
