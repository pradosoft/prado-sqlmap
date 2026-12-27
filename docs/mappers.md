[prado-sqlmap](../README.md) -> [SqlMap Docs](README.md) -> Mapper Interfaces

# Mapper Interfaces

A mapper interface declares one PHP method for each mapped statement of a namespace. `TSqlMapGateway::getMapper()` returns an object that implements the interface. Calling a method executes the statement.

```php
namespace App\Mapper;

interface UserMapper
{
	public function findById(int $id): ?User;

	public function findByRole(string $role, bool $active = true): array;

	public function insert(User $user): mixed;

	public function deleteById(int $id): bool;
}
```

```php
$users = $sqlmap->getMapper(\App\Mapper\UserMapper::class);
$user = $users->findById(42);
```

The namespace of the statements is the interface name. The statement ID is the method name. The call `$users->findById(42)` executes the statement `App\Mapper\UserMapper.findById`.

## Defining the Statements

### In a Mapper File

```xml
<mapper namespace="App\Mapper\UserMapper">

    <select id="findById" resultType="App\Model\User">
        SELECT * FROM users WHERE id = #{id}
    </select>

    <select id="findByRole" resultType="App\Model\User">
        SELECT * FROM users WHERE role = #{role} AND active = #{active}
    </select>

</mapper>
```

### Statement Attributes

The attributes `TMapperSelect`, `TMapperInsert`, `TMapperUpdate`, and `TMapperDelete` in `Prado\Data\SqlMap\Mapper` define a statement on the method.

```php
use Prado\Data\SqlMap\Mapper\TMapperInsert;
use Prado\Data\SqlMap\Mapper\TMapperSelect;

interface UserMapper
{
	#[TMapperSelect('SELECT * FROM users WHERE id = #{id}', resultType: User::class)]
	public function findById(int $id): ?User;

	#[TMapperInsert('INSERT INTO users (name) VALUES (#{name})', useGeneratedKeys: true, keyProperty: 'id')]
	public function insert(User $user): mixed;
}
```

| Argument | Statement attribute |
|---|---|
| first argument | the SQL text. An array of strings is joined with spaces. |
| `resultMap`, `resultType`, `parameterType` | the attribute of the same name |
| `useCache`, `flushCache` | the attribute of the same name |
| `useGeneratedKeys`, `keyProperty`, `keyColumn` | the attribute of the same name |
| `databaseId` | the attribute of the same name. The attribute may repeat on one method with different ids. |

SQL text is literal. `<` and `&` need no escaping. Text that starts with `<script>` is a statement body with [dynamic SQL elements](dynamic-sql/mybatis.md):

```php
#[TMapperSelect('<script>
	SELECT * FROM users
	<where>
		<if test="name != null">name = #{name}</if>
		<if test="role != null">AND role = #{role}</if>
	</where>
</script>', resultType: User::class)]
public function search(?string $name, ?string $role): array;
```

An interface may define some statements with attributes and others in a mapper file with the same namespace.

## Registering a Mapper

| Statements defined in | Registration |
|---|---|
| a mapper file | none. The file loads through the configuration. |
| attributes | `getMapper()` registers the interface on first use. `<mapper class="App\Mapper\UserMapper"/>` in `<mappers>` and `TSqlMapManager::addMapper()` register it earlier. |

Register an interface with attributes in the configuration file when `TSqlMapConfig` caches the manager, so the cached manager holds its statements.

## Arguments

| Arguments of the call | Parameter object |
|---|---|
| none | null |
| one | the argument |
| several | an array of the arguments indexed by parameter name, and by `param1`, `param2`, ... |

```php
public function findByRole(string $role, bool $active = true): array;
// #{role} and #{active} read the array ['role' => ..., 'active' => ..., 'param1' => ..., 'param2' => ...]
```

A single scalar argument is the value of every name in the statement, so `#{id}` reads `findById(int $id)`.

## Return Types

The statement element and the return type of the method select the gateway call.

| Statement | Return type | Returns |
|---|---|---|
| `<insert>`, `<insertOrIgnore>`, `<upsert>` | any | the generated key |
| `<update>`, `<delete>` | `bool` | whether a row was affected |
| `<update>`, `<delete>` | any other | the number of affected rows |
| `<select>` | `array`, `iterable`, or a class that implements `ArrayAccess` | the list of result objects |
| `<select>` | `Generator`, `Iterator`, `Traversable` | a generator that maps one row for each iteration |
| `<select>` | any other | one result object or null |
| `<statement>`, `<procedure>` | `void` | nothing. The statement runs as an update. |

A select method that returns one object throws `TSqlMapExecutionException` when the statement returns several rows.

## Implementation

`TMapperProxy::newInstance()` defines one class for each interface at run time. Each method of the class passes its arguments to `TMapperProxy::invoke()`. The object also has a `getMapperProxy()` method that returns its `TMapperProxy`.

A mapper interface declares instance methods only. A static method is a configuration error.

---

[prado-sqlmap](../README.md) -> [SqlMap Docs](README.md) -> Mapper Interfaces

## See Also

- [MyBatis 3 Compatibility](mybatis.md)
- [Statements](statements/README.md) for the `TSqlMapGateway` API
