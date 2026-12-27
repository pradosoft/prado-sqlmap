[SqlMap Docs](../README.md) -> [Dynamic SQL](README.md) -> MyBatis Elements

# MyBatis Dynamic SQL Elements

A statement body may hold dynamic SQL elements. SqlMap evaluates them against the parameter object each time the statement executes. The classes are in [`src/Data/SqlMap/Scripting`](../../src/Data/SqlMap/Scripting).

| Element | Purpose |
|---|---|
| [`<if>`](#if) | Includes SQL when a test is true |
| [`<choose>`, `<when>`, `<otherwise>`](#choose-when-otherwise) | Includes the first alternative whose test is true |
| [`<where>`](#where) | Adds `WHERE` and removes a leading `AND` or `OR` |
| [`<set>`](#set) | Adds `SET` and removes a leading or trailing comma |
| [`<trim>`](#trim) | Adds a prefix and suffix and removes override texts |
| [`<foreach>`](#foreach) | Repeats SQL for each element of a collection |
| [`<bind>`](#bind) | Binds the value of an expression to a name |
| [`<sql>`, `<include>`](#sql-and-include) | Defines and reuses a SQL fragment |

In an XML file, write `<` in SQL text and in a `test` attribute as `&lt;`, or put the SQL in a `<![CDATA[ ]]>` section. The word operators `lt`, `lte`, `gt`, and `gte` need no escaping.

## if

```xml
<select id="findActiveBlog" resultType="Blog">
    SELECT * FROM blog WHERE state = 'ACTIVE'
    <if test="title != null">
        AND title LIKE #{title}
    </if>
    <if test="author != null and author.name != null">
        AND author_name LIKE #{author.name}
    </if>
</select>
```

| Attribute | Required | Description |
|---|---|---|
| `test` | Yes | [Expression](#expressions). The contents are included when it is true. |

## choose, when, otherwise

`<choose>` includes the contents of the first `<when>` whose `test` is true. It includes `<otherwise>` when no test is true.

```xml
<select id="findActiveBlogLike" resultType="Blog">
    SELECT * FROM blog WHERE state = 'ACTIVE'
    <choose>
        <when test="title != null">AND title LIKE #{title}</when>
        <when test="author != null">AND author_name LIKE #{author}</when>
        <otherwise>AND featured = 1</otherwise>
    </choose>
</select>
```

## where

`<where>` places `WHERE` before its contents and removes an `AND` or `OR` that starts them. It produces no SQL when its contents are empty.

```xml
<select id="findBlog" resultType="Blog">
    SELECT * FROM blog
    <where>
        <if test="state != null">state = #{state}</if>
        <if test="title != null">AND title LIKE #{title}</if>
    </where>
</select>
```

| Parameter | SQL |
|---|---|
| `state` and `title` are null | `SELECT * FROM blog` |
| only `title` is set | `SELECT * FROM blog WHERE title LIKE ?` |
| both are set | `SELECT * FROM blog WHERE state = ? AND title LIKE ?` |

## set

`<set>` places `SET` before its contents and removes a comma that starts or ends them.

```xml
<update id="updateAuthor">
    UPDATE author
    <set>
        <if test="username != null">username = #{username},</if>
        <if test="email != null">email = #{email},</if>
    </set>
    WHERE id = #{id}
</update>
```

## trim

`<trim>` is the general form of `<where>` and `<set>`.

| Attribute | Description |
|---|---|
| `prefix` | Text placed before the contents. |
| `prefixOverrides` | Texts separated by `\|`. The first one that starts the contents is removed. |
| `suffix` | Text placed after the contents. |
| `suffixOverrides` | Texts separated by `\|`. The first one that ends the contents is removed. |

Override texts match without regard to case. `<trim>` produces no SQL when its contents are empty.

```xml
<trim prefix="WHERE" prefixOverrides="AND |OR ">
    <if test="state != null">AND state = #{state}</if>
</trim>
```

## foreach

`<foreach>` repeats its contents for each element of an array or `Traversable`.

```xml
<select id="selectPostIn" resultType="Post">
    SELECT * FROM post WHERE id IN
    <foreach item="id" index="position" collection="list" open="(" separator="," close=")">
        #{id}
    </foreach>
</select>
```

| Attribute | Required | Description |
|---|---|---|
| `collection` | Yes | [Expression](#expressions) for the collection. |
| `item` | No | Name of the current element. |
| `index` | No | Name of the current position in a list, or of the current key in a map. |
| `open` | No | Text placed before the first repetition. |
| `separator` | No | Text placed between repetitions. |
| `close` | No | Text placed after the last repetition. |
| `nullable` | No | `true` produces no SQL for a null collection. `false`, the default, throws. |

A parameter object that is a list array or a `Traversable` is the collection named `list` and `collection`. A list array is also named `array`.

An empty collection produces no SQL, including `open` and `close`.

A batch insert repeats a value tuple:

```xml
<insert id="insertAuthors">
    INSERT INTO author (username, email) VALUES
    <foreach item="author" collection="authors" separator=",">
        (#{author.username}, #{author.email})
    </foreach>
</insert>
```

## bind

`<bind>` evaluates an expression and binds the value to a name. Expressions and `#{}` parameters that follow it read the name.

```xml
<select id="findBlogLike" resultType="Blog">
    <bind name="pattern" value="'%' + title + '%'"/>
    SELECT * FROM blog WHERE title LIKE #{pattern}
</select>
```

## sql and include

`<sql id="">` defines a fragment. `<include refid="">` inserts it. A fragment may hold dynamic SQL elements and other `<include>` elements.

```xml
<sql id="userColumns">${alias}.id, ${alias}.username</sql>

<select id="selectUsers" resultType="array">
    SELECT
        <include refid="userColumns"><property name="alias" value="t1"/></include>,
        <include refid="userColumns"><property name="alias" value="t2"/></include>
    FROM some_table t1 CROSS JOIN some_table t2
</select>
```

Each `<property name="" value="">` of an `<include>` replaces `${name}` in the text and attributes of the fragment when the mapping file loads.

A fragment is available to every mapping file that loads after the file that defines it. In a `<mapper>` with a namespace, `refid` resolves in that namespace. A `refid` of the form `Namespace.id` names a fragment of another mapper.

## Parameters and Substitutions

| Token | Effect |
|---|---|
| `#{expression}` | Binds a prepared statement parameter. Safe for values from any source. |
| `${expression}` | Inserts the text of the value into the SQL. |

`${}` does not escape the value. Use it for identifiers such as a column name in `ORDER BY`. Check the value against a list of allowed names when it comes from a user.

```xml
<select id="findOrdered" resultType="Blog">
    SELECT * FROM blog ORDER BY ${column} ${descending ? 'DESC' : 'ASC'}
</select>
```

A `${name}` that names a [global property](../configuration/properties.md) is replaced when the mapping file loads.

## Expressions

The `test`, `collection`, and `value` attributes and `${}` hold expressions. The language is a subset of OGNL.

| Syntax | Meaning |
|---|---|
| `name`, `user.name`, `list[0]`, `map['key']` | Property, nested property, and index access |
| `null`, `true`, `false`, `12`, `1.5`, `'text'`, `"text"` | Literals |
| `{1, 2, 3}` | List literal |
| `==` `eq`, `!=` `neq` | Equality |
| `<` `lt`, `<=` `lte`, `>` `gt`, `>=` `gte` | Comparison |
| `in`, `not in` | Membership in a list |
| `and` `&&`, `or` `\|\|`, `not` `!` | Logic |
| `+`, `-`, `*`, `/`, `%` | Arithmetic. `+` concatenates when an operand is a non-numeric string. |
| `test ? a : b` | Conditional |
| `value.method(args)`, `method(args)` | Method call on a value or on the parameter object |
| `@Class@NAME`, `@Class@method(args)` | Class constant, enum case, static property, and static method |

### Names

| Name | Value |
|---|---|
| a `<bind>` name, `<foreach>` `item` or `index` | the bound value |
| `_parameter` | the parameter object |
| `_databaseId` | the database id of the manager |
| `list`, `collection`, `array` | a list parameter object |
| any other name, array or object parameter | the property of the parameter object |
| any other name, scalar parameter | the parameter object |

A missing array key is null. A missing property of an object other than `stdClass` and `ArrayAccess` throws `TSqlMapExecutionException`.

### Truth and Equality

| Value | Truth |
|---|---|
| `null` | false |
| boolean | the value |
| integer, float | true when not zero |
| any other value | true |

`==` compares two numeric values as numbers and other scalars as strings. Null equals only null. A backed enum compares by its value.

### Methods

A method call invokes a public method of an object. Strings, arrays, and collections also accept these methods:

| Value | Methods |
|---|---|
| string | `length`, `isEmpty`, `isBlank`, `trim`, `toUpperCase`, `toLowerCase`, `contains`, `startsWith`, `endsWith`, `indexOf`, `substring`, `equals`, `equalsIgnoreCase`, `toString` |
| array, `Countable`, `Traversable` | `size`, `isEmpty`, `contains`, `containsKey`, `get` |

```xml
<if test="ids != null and ids.size() > 0">...</if>
<if test="status == @App\Model\Status@Active">...</if>
```

An expression is parsed when the mapping file loads. A syntax error is a `TSqlMapConfigurationException` that names the expression and the position.

---

[SqlMap Docs](../README.md) -> [Dynamic SQL](README.md) -> MyBatis Elements

## See Also

- [Dynamic SQL](README.md) for the iBATIS elements `<dynamic>`, `<isNull>`, and `<iterate>`
- [MyBatis 3 Compatibility](../mybatis.md)
- [Inline Parameters](../mappings/inline-parameters.md)
