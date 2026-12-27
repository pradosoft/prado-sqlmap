[SqlMap Docs](../README.md) -> [Configuration](README.md) -> typeHandler

# typeHandler

A `typeHandler` registers a custom PHP class that converts values between PHP and database column representations for non-standard or specially handled types. The framework applies the handler wherever a result map, parameter map, or inline parameter names the handler in `typeHandler`, or has a `type` equal to the `type` of the handler.

---

## Implementing TSqlMapTypeHandler

Extend [`TSqlMapTypeHandler`](../../src/Data/SqlMap/DataMapper/TSqlMapTypeHandler.php) (in namespace `Prado\Data\SqlMap\DataMapper`) and implement three abstract methods:

| Method | Direction | Purpose |
|---|---|---|
| `getParameter($object)` | PHP → DB | Returns the value to bind as a statement parameter. |
| `getResult($string)` | DB → PHP | Converts the raw column value to a PHP value. |
| `createNewInstance($row = null)` | Result object | Creates the result object for a `resultClass`, `listClass`, or result map `class` equal to the `type` of the handler. |

### Example: OuiNonBoolHandler

Stores PHP booleans as the French strings `"OUI"` / `"NON"` in the database.

```php
namespace App\TypeHandlers;

use Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandler;

class OuiNonBoolHandler extends TSqlMapTypeHandler
{
    /**
     * Converts a PHP bool to the database string representation.
     */
    public function getParameter($object): string
    {
        return $object ? 'OUI' : 'NON';
    }

    /**
     * Converts the database string to a PHP bool.
     */
    public function getResult($string): bool
    {
        return strtoupper((string) $string) === 'OUI';
    }

    /**
     * Creates the result for a resultClass that names the type of this handler.
     */
    public function createNewInstance($row = null): bool
    {
        return false;
    }
}
```

---

## Registration in XML

### In the SqlMap config file

Register a handler inside the `<typeHandlers>` block of your `sqlMapConfig` file. The handler is then available globally across all mapped statement files.

```xml
<sqlMapConfig>
    <typeHandlers>
        <typeHandler class="App\TypeHandlers\OuiNonBoolHandler" dbType="OUINON" />
    </typeHandlers>

    <!-- ... transactionManager, sqlMaps, etc. -->
</sqlMapConfig>
```

### In a mapping file

A `<typeHandler>` element in a mapping file is not loaded. Register the handler in the config file or [programmatically](#programmatic-registration).

---

## Attributes

| Attribute | Required | Description |
|---|---|---|
| `class` | Yes, without `handler` | Fully qualified PHP class name of the `TSqlMapTypeHandler` subclass. |
| `type` | No | Name that result and parameter properties match with their `type`. The registry indexes the handler by this name. Defaults to the class name. |
| `dbType` | No | Database type label of the handler. `TSqlMapTypeHandlerRegistry::getDbTypeHandler()` finds the handler by it. Result and parameter mapping do not look up a handler by `dbType`. Defaults to `"NULL"` when omitted. |
| `handler`, `javaType`, `jdbcType` | No | MyBatis form. `handler` is the class, `javaType` is the `type`, and `jdbcType` is the `dbType`. |

A handler registered with a `type` that another handler has replaces that handler.

---

## Using a Type Handler

### In a result map

Name the handler class in the `typeHandler` attribute of a [`<result>`](../mappings/resultMap.md) element:

```xml
<resultMap id="AccountResult" class="Account">
    <result property="active" column="ACTIVE"
            typeHandler="App\TypeHandlers\OuiNonBoolHandler" />
</resultMap>
```

| Attribute of `<result>` or `<parameter>` | Handler applied |
|---|---|
| `typeHandler` names a registered `type` | The registered handler. |
| `typeHandler` names an unregistered class | A new instance of the class. |
| `type` equals a registered `type`, no `typeHandler` | The registered handler. |
| `dbType` only | None. |

### In a parameter map

Name the handler class in the `typeHandler` attribute of a [`<parameter>`](../mappings/parameterMap.md) element:

```xml
<parameterMap id="AccountParam" class="Account">
    <parameter property="active"
               typeHandler="App\TypeHandlers\OuiNonBoolHandler" />
</parameterMap>
```

### In inline parameters

Add `typeHandler=` to an inline parameter expression:

```xml
<insert id="insertAccount" parameterClass="Account">
    INSERT INTO account (active)
    VALUES (#active,typeHandler=App\TypeHandlers\OuiNonBoolHandler#)
</insert>
```

The inline syntax is `#property:dbType:nullValue,name=value#`. Only `property` is required. Each `name=value` pair sets an attribute of the parameter, such as `type` or `typeHandler`. See [Inline Parameters](../mappings/inline-parameters.md).

---

## Programmatic Registration

Register a handler at runtime through [`TSqlMapManager`](../../src/Data/SqlMap/TSqlMapManager.php):

```php
/** @var \Prado\Data\SqlMap\TSqlMapManager $manager */
$handler = new \App\TypeHandlers\OuiNonBoolHandler();
$handler->setDbType('OUINON');
$manager->getTypeHandlers()->registerTypeHandler($handler);
```

`getTypeHandlers()` returns the [`TSqlMapTypeHandlerRegistry`](../../src/Data/SqlMap/DataMapper/TSqlMapTypeHandlerRegistry.php) instance. `registerTypeHandler()` keys the handler by its `Type` property (defaults to the class name) and makes it available for all subsequent statement executions.

To retrieve a registered handler by its `dbType` label:

```php
$handler = $manager->getTypeHandlers()->getDbTypeHandler('OUINON');
```

---

[SqlMap Docs](../README.md) -> [Configuration](README.md) -> typeHandler

## See also

- [`TSqlMapTypeHandler`](../../src/Data/SqlMap/DataMapper/TSqlMapTypeHandler.php) — abstract base class with `getParameter`, `getResult`, and `createNewInstance`.
- [`TSqlMapTypeHandlerRegistry`](../../src/Data/SqlMap/DataMapper/TSqlMapTypeHandlerRegistry.php) — registry that stores handlers by type.
- [resultMap](../mappings/resultMap.md) — where `typeHandler` or `type` selects a handler during result row mapping.
- [parameterMap](../mappings/parameterMap.md) — where `typeHandler` or `type` selects a handler during parameter binding.
- [sqlMapConfig](README.md) — top-level configuration file that hosts the `<typeHandlers>` block.
