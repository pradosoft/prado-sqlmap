[SqlMap Docs](../README.md) -> [Mappings](README.md) -> parameterMap

# parameterMap / parameter

A `parameterMap` declares an ordered list of PHP object properties and maps them, left to right, to positional `?` placeholders in a SQL statement. It gives each parameter its own database type, PHP type, null handling, and type handler. Every parameter binds as an input.

## Syntax

```xml
<parameterMap id="AccountParameterMap" class="Account">
    <parameter property="username"  dbType="PDO::PARAM_STR"  />
    <parameter property="email"     dbType="PDO::PARAM_STR"  nullValue=""    />
    <parameter property="balance"   type="float"             />
    <parameter property="active"    dbType="PDO::PARAM_INT"  nullValue="-1"  />
</parameterMap>

<insert id="insertAccount" parameterMap="AccountParameterMap">
    INSERT INTO accounts (username, email, balance, active)
    VALUES (?, ?, ?, ?)
</insert>
```

Each `<parameter>` child corresponds, in declaration order, to one `?` in the SQL string.

## Attributes — parameterMap

| Attribute | Required | Description |
|---|---|---|
| `id` | yes | Unique identifier within this mapping file. Referenced by the `parameterMap` attribute on statement tags. |
| `class` | no | PHP class name or type alias of the parameter object. The attribute is informational. SqlMap does not check the class of the supplied parameter. |
| `extends` | no | ID of another `<parameterMap>`. Its parameters come first, followed by the parameters of this map. |

## Attributes — parameter

| Attribute | Required | Default | Description |
|---|---|---|---|
| `property` | yes | — | Property name on the parameter object. SqlMap reads this value via [`TPropertyAccess`](../../src/Data/SqlMap/DataMapper/TPropertyAccess.php). |
| `column` | no | — | Database column name. The attribute is stored and has no effect. |
| `dbType` | no | — | PDO type of the binding. See [dbType](#dbtype--pdo-type-of-the-binding). |
| `jdbcType` | no | — | The same attribute as `dbType`. |
| `type` | no | — | PHP type that the value converts to before it binds: `string`, `int`, `float`, `bool`, an enum class, or a `DateTimeInterface` class. A null value binds as `NULL`. `javaType` is the same attribute. |
| `numericScale` | no | — | Number of decimal places. A float value is rounded to this scale before it binds. |
| `nullValue` | no | — | A PHP-side sentinel value that binds as SQL `NULL`. See [nullValue](#nullvalue--mapping-php-sentinels-to-sql-null). |
| `typeHandler` | no | — | Class name of a [`TSqlMapTypeHandler`](../../src/Data/SqlMap/DataMapper/TSqlMapTypeHandler.php) that converts the value for this parameter. |
| `mode` | no | `IN` | `IN`, `OUT`, or `INOUT`. An `OUT` or `INOUT` parameter receives its value from the database. `direction` is the same attribute. See [mode](#mode--parameter-direction). |
| `size` | no | 4000 | Length of the bound variable of an `OUT` or `INOUT` parameter, for the drivers that bind output parameters. |

## Order Matters — Left-to-Right Binding

SqlMap binds each `<parameter>` element to the corresponding `?` placeholder in the SQL string by position. The first `<parameter>` binds to the first `?`, the second to the second `?`, and so on.

```xml
<parameterMap id="OrderMap" class="Order">
    <parameter property="customerId" />  <!-- binds to first ?  -->
    <parameter property="total"      />  <!-- binds to second ? -->
    <parameter property="status"     />  <!-- binds to third ?  -->
</parameterMap>

<insert id="insertOrder" parameterMap="OrderMap">
    INSERT INTO orders (customer_id, total, status) VALUES (?, ?, ?)
</insert>
```

The number of `<parameter>` elements must equal the number of `?` placeholders. A mismatch causes a runtime exception.

## mode — Parameter Direction

The `mode` attribute gives the direction of a parameter. `direction` is the same attribute.

| `mode` | Other accepted names | The statement reads the property | The statement writes the property |
|---|---|---|---|
| `IN` (default) | `Input` | Yes | No |
| `OUT` | `Output` | No. The placeholder binds NULL. | Yes |
| `INOUT` | `InputOutput` | Yes | Yes |

After the statement executes, SqlMap writes the value of each `OUT` and `INOUT` parameter to its property of the parameter object. The `type` or `typeHandler` of the parameter converts the value.

```xml
<parameterMap id="CalcTaxMap">
    <parameter property="subtotal" mode="IN" type="float" />
    <parameter property="taxRate"  mode="IN" type="float" />
    <parameter property="tax"      mode="OUT" type="float" />
</parameterMap>

<procedure id="calculateTax" parameterMap="CalcTaxMap">
    CALL sp_calc_tax(?, ?, ?)
</procedure>
```

```php
$sqlmap->update('calculateTax', $order);
echo $order->tax;
```

The inline form is `#{tax, mode=OUT, javaType=float}` or `#tax,mode=OUT,type=float#`.

| Rule | Detail |
|---|---|
| Parameter object | It is an object. An array parameter is a copy and receives no values. |
| Gateway method | `update()`, `delete()`, and `insert()` write the values with every driver. `queryForObject()` and `queryForList()` write them with the drivers that bind or use session variables. |
| Placeholder | Each `OUT` and `INOUT` parameter has a placeholder in the SQL. |

The PDO driver determines how SqlMap reads the values:

| Driver | Method | Notes |
|---|---|---|
| `sqlsrv`, `ibm`, `odbc` | The parameter binds with `PDO::PARAM_INPUT_OUTPUT`. | The `size` attribute is the length of the bound variable. The default is 4000. The [`dbType`](#dbtype--pdo-type-of-the-binding) sets the PDO type. Without a PDO type the parameter binds as a string. |
| `oci` | Not supported. The statement throws `TSqlMapExecutionException`. | The Oracle command of PRADO writes parameter values into the SQL text and binds no variable. |
| `mysql` | A session variable `@sqlmap_out_N` replaces the placeholder. SqlMap sets it before the call for `INOUT` and selects it after the call. | |
| `pgsql`, `firebird`, and others | The first row that the statement returns holds the values. | A column matches a parameter by the `column` attribute, or else by the property name, in any letter case. When no column matches, the columns match the output parameters by position. |

Firebird declares the output values of a procedure in `RETURNS`, and `EXECUTE PROCEDURE` returns them as one row. The argument list of the call holds input parameters only:

| Mapping | Firebird procedure |
|---|---|
| `INOUT` parameter | An input argument, and a `RETURNS` column for the value. |
| `OUT` parameter | An input argument that the procedure ignores, and a `RETURNS` column for the value. The placeholder binds `NULL`. |

```sql
CREATE OR ALTER PROCEDURE sp_calc_tax (p_subtotal NUMERIC(18,2), p_region VARCHAR(8), p_unused NUMERIC(18,2))
RETURNS (tax NUMERIC(18,2)) AS BEGIN tax = p_subtotal * 0.07; END
```

```xml
<procedure id="calculateTax" parameterMap="CalcTaxMap">
    EXECUTE PROCEDURE sp_calc_tax(?, ?, ?)
</procedure>
```

Firebird returns the unquoted name `tax` as `TAX`, which matches the property `tax`. A `<select>` over `SELECT tax FROM sp_calc_tax(?, ?)` with a result map reads the same values without the unused argument.

The output parameter support is verified on PostgreSQL and MySQL. The `PDO::PARAM_INPUT_OUTPUT` binding follows the PDO documentation of each driver.

A procedure also returns values through a result set. `queryForObject()` and `queryForList()` map it as for a select statement.


## dbType — PDO Type of the Binding

`dbType` and `jdbcType` are the same attribute. The name and the PHP value select the PDO type:

| `dbType` | PHP value | Binding |
|---|---|---|
| omitted or empty | any | The PDO type of the PHP value: boolean, integer, string, or null. |
| a `PDO::PARAM_*` constant name, such as `PDO::PARAM_INT` | any | That PDO type. |
| `TINYINT`, `SMALLINT`, `INTEGER`, `INT`, `BIGINT`, `INT16`, `INT32`, `INT64` | an integer or an integer string | `PDO::PARAM_INT` |
| `BOOLEAN`, `BOOL`, `BIT` | a boolean | `PDO::PARAM_BOOL` |
| `CHAR`, `VARCHAR`, `LONGVARCHAR`, `NCHAR`, `NVARCHAR`, `CLOB`, `NCLOB`, `TEXT`, `STRING` | a scalar other than a boolean | `PDO::PARAM_STR` |
| `BINARY`, `VARBINARY`, `LONGVARBINARY`, `BLOB` | a string or a stream | `PDO::PARAM_LOB`. Oracle and SQL Server differ, see [Binary values](#binary-values-on-oracle-and-sql-server). |
| one of the names above | any other value | No PDO type. |
| any other name, such as `DECIMAL`, `NUMERIC`, `DATE`, or `TIMESTAMP` | any | No PDO type. |

Names match in any letter case. A value without a PDO type binds with the default of the PDO driver.

```xml
<parameter property="userId" dbType="INTEGER" />
<parameter property="email"  jdbcType="VARCHAR" />
```

A `dbType` also selects among several [type handlers](../configuration/typeHandler.md#several-handlers-for-one-type) registered for the `type` of the parameter.

### Binary Values on Oracle and SQL Server

A binary `dbType` (a binary name or `PDO::PARAM_LOB`) binds as follows on these two drivers:

| Driver | PHP value | Binding |
|---|---|---|
| `sqlsrv` | a stream | `PDO::PARAM_LOB` with `PDO::SQLSRV_ENCODING_BINARY`. The column receives the bytes of the stream. |
| `sqlsrv` | a string that is not valid UTF-8 | `PDO::PARAM_LOB` with `PDO::SQLSRV_ENCODING_BINARY`. The column receives the bytes of the string. |
| `sqlsrv` | a string that is valid UTF-8 | No PDO type. The string is character data, as in 1.x. |
| `oci` | a string | No PDO type. The string is character data. |

**SQL Server.** `pdo_sqlsrv` sends a parameter as `varbinary` only with the binary encoding. A string of bytes that is not valid UTF-8 has no character form on a UTF-8 connection, so it binds as binary. A string that is valid UTF-8 keeps the 1.x binding, because a mapping may bind text to a `varchar` or `nvarchar` column through a binary `dbType`. SQL Server does not convert character data to `varbinary` implicitly. A mapping that stores arbitrary bytes passes a stream, which always binds as binary:

```php
$stream = fopen('php://memory', 'w+b');
fwrite($stream, $bytes);
rewind($stream);
$sqlmap->insert('InsertPicture', ['id' => 1, 'picture' => $stream]);
```

A connection whose `PDO::SQLSRV_ATTR_ENCODING` is `PDO::SQLSRV_ENCODING_SYSTEM` binds every string as character data.

**Oracle.** The Oracle command of PRADO writes each parameter value into the SQL text as a quoted literal and binds no variable. The PDO type has no effect and raw bytes do not survive inside the literal. A mapping sends binary data as hexadecimal digits. `HEXTORAW()` converts them, and a `RAW` or `BLOB` column also converts a string of hexadecimal digits implicitly. A type handler encodes the bytes:

```php
class HexBinaryHandler extends TSqlMapTypeHandler
{
    public function getParameter($object)
    {
        return $object === null ? null : bin2hex($object);
    }

    public function getResult($string)
    {
        return $string;
    }

    public function createNewInstance($row = null)
    {
        return null;
    }
}
```

```xml
<insert id="InsertPicture">
    INSERT INTO pictures (id, picture)
    VALUES (#{id}, HEXTORAW(#{picture,jdbcType=BLOB,typeHandler=HexBinaryHandler}))
</insert>
```

An Oracle string literal holds 4000 bytes, or 32767 bytes with `MAX_STRING_SIZE=EXTENDED`. A value bound this way is limited to 2000 bytes, or 16383 bytes.

## nullValue — Mapping PHP Sentinels to SQL NULL

The `nullValue` attribute defines a PHP-side sentinel that SqlMap binds as SQL `NULL`.

```xml
<parameter property="middleName" dbType="PDO::PARAM_STR" nullValue="" />
<parameter property="score"      dbType="PDO::PARAM_INT" nullValue="-1" />
```

- An empty string `""` in `middleName` is sent as `NULL`.
- A score of `-1` is sent as `NULL`.

An integer or float property value matches `nullValue` by its string form. The sentinel applies to parameters only. A `NULL` that a query returns converts through the `nullValue` of a [`<result>`](resultMap.md#nullvalue).

## Inline Parameters vs parameterMap

Use inline parameters (e.g., `#property#`) for most `SELECT`, `INSERT`, `UPDATE`, and `DELETE` statements. They are concise and co-located with the SQL.

Use a `parameterMap` when:

- The SQL is written with `?` placeholders.
- The SQL driver requires explicit `dbType` values that differ per property.
- A custom `typeHandler` must be applied to specific parameters.
- The same parameter map is reused across multiple statements.

Full inline parameter syntax is documented in [inline-parameters.md](inline-parameters.md).

## Stored Procedure Example — Input Parameters

The following example calls a stored procedure that accepts a user ID and returns one row with the account balance and a status code. The SQL text is the call syntax of the database.

```xml
<parameterMap id="BalanceLookupMap" class="BalanceLookup">
    <parameter property="userId" dbType="PDO::PARAM_INT" />
</parameterMap>

<resultMap id="BalanceResult" class="BalanceResult">
    <result property="balance"    column="balance"     type="float" />
    <result property="statusCode" column="status_code" type="integer" />
</resultMap>

<procedure id="getAccountBalance" parameterMap="BalanceLookupMap" resultMap="BalanceResult">
    CALL sp_get_balance(?)
</procedure>
```

PHP usage:

```php
$lookup = new BalanceLookup();
$lookup->userId = 42;

$result = $gateway->queryForObject('getAccountBalance', $lookup);

echo $result->balance;    // from the result set of the stored procedure
echo $result->statusCode; // from the result set of the stored procedure
```

The parameter object is unchanged after execution.

---

[SqlMap Docs](../README.md) -> [Mappings](README.md) -> parameterMap

## See also

- [inline-parameters.md](inline-parameters.md) — `#property#` and `$property$` syntax embedded directly in SQL strings
- [resultMap.md](resultMap.md) — mapping SQL result columns back to PHP object properties
- [Statements](../statements/README.md) — `select`, `insert`, `update`, `delete`, and `procedure` statement tags that reference `parameterMap`
