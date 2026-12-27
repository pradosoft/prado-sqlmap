<?php

/**
 * TDynamicContext class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Scripting;

/**
 * TDynamicContext holds the state of one dynamic SQL evaluation.
 *
 * The context carries the parameter object, the named bindings, and the SQL text
 * that the {@see ISqlNode} tree produces.
 *
 * Bindings resolve names in expressions and in `#{}` parameters before the
 * parameter object does. The context defines these bindings:
 *
 * | Binding | Value |
 * |---|---|
 * | `_parameter` | the parameter object |
 * | `_databaseId` | the database id of the manager, such as `mysql` or `pgsql` |
 * | `collection`, `list` | the parameter object when it is a list array or a `Traversable` |
 * | `array` | the parameter object when it is a list array |
 *
 * `<bind>` and `<foreach>` add bindings during evaluation.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TDynamicContext
{
	public const PARAMETER_OBJECT_KEY = '_parameter';
	public const DATABASE_ID_KEY = '_databaseId';

	private mixed $_parameter;
	private array $_bindings = [];
	/** @var string[] stack of SQL buffers. The last element receives appended SQL. */
	private array $_buffers = [''];
	private int $_uniqueNumber = 0;
	private bool $_removeFirstPrepend = false;

	/**
	 * @param mixed $parameter parameter object of the statement.
	 * @param ?string $databaseId database id of the manager.
	 */
	public function __construct(mixed $parameter = null, ?string $databaseId = null)
	{
		$this->_parameter = $parameter;
		$this->_bindings[self::PARAMETER_OBJECT_KEY] = $parameter;
		$this->_bindings[self::DATABASE_ID_KEY] = $databaseId;
		if (is_array($parameter) && array_is_list($parameter)) {
			$this->_bindings['collection'] = $parameter;
			$this->_bindings['list'] = $parameter;
			$this->_bindings['array'] = $parameter;
		} elseif ($parameter instanceof \Traversable) {
			$this->_bindings['collection'] = $parameter;
			$this->_bindings['list'] = $parameter;
		}
	}

	/**
	 * @return mixed parameter object of the statement.
	 */
	public function getParameter(): mixed
	{
		return $this->_parameter;
	}

	/**
	 * @return array binding values indexed by name.
	 */
	public function getBindings(): array
	{
		return $this->_bindings;
	}

	/**
	 * @param string $name binding name.
	 * @return bool whether the binding is defined.
	 */
	public function hasBinding(string $name): bool
	{
		return array_key_exists($name, $this->_bindings);
	}

	/**
	 * @param string $name binding name.
	 * @return mixed binding value, null when the binding is not defined.
	 */
	public function getBinding(string $name): mixed
	{
		return $this->_bindings[$name] ?? null;
	}

	/**
	 * @param string $name binding name.
	 * @param mixed $value binding value.
	 */
	public function bind(string $name, mixed $value): void
	{
		$this->_bindings[$name] = $value;
	}

	/**
	 * @param string $name binding name to remove.
	 */
	public function unbind(string $name): void
	{
		unset($this->_bindings[$name]);
	}

	/**
	 * Resolves a name in an expression.
	 *
	 * | Condition | Result |
	 * |---|---|
	 * | a binding has the name | the binding value |
	 * | the parameter object is an array or an object | the property of the parameter object |
	 * | the parameter object is a scalar | the parameter object |
	 * | the parameter object is null | null |
	 *
	 * @param string $name name to resolve.
	 * @return mixed resolved value.
	 */
	public function resolve(string $name): mixed
	{
		if (array_key_exists($name, $this->_bindings)) {
			return $this->_bindings[$name];
		}
		if (is_array($this->_parameter) || is_object($this->_parameter)) {
			return TExpressionEvaluator::getProperty($this->_parameter, $name);
		}
		return $this->_parameter;
	}

	/**
	 * @return bool whether the next iBATIS conditional element that applies omits its `prepend`.
	 */
	public function getRemoveFirstPrepend(): bool
	{
		return $this->_removeFirstPrepend;
	}

	/**
	 * @param bool $value whether the next iBATIS conditional element that applies omits its `prepend`.
	 */
	public function setRemoveFirstPrepend(bool $value): void
	{
		$this->_removeFirstPrepend = $value;
	}

	/**
	 * Appends SQL text to the current buffer. A space separates appended texts
	 * that have no whitespace between them.
	 * @param string $sql SQL text.
	 */
	public function appendSql(string $sql): void
	{
		$index = count($this->_buffers) - 1;
		$buffer = $this->_buffers[$index];
		if ($buffer === '' || $sql === '' || ctype_space($buffer[-1]) || ctype_space($sql[0])) {
			$this->_buffers[$index] = $buffer . $sql;
		} else {
			$this->_buffers[$index] = $buffer . ' ' . $sql;
		}
	}

	/**
	 * @return string SQL text of the current buffer.
	 */
	public function getSql(): string
	{
		return $this->_buffers[count($this->_buffers) - 1];
	}

	/**
	 * Starts a buffer that captures the SQL of nested nodes.
	 */
	public function pushBuffer(): void
	{
		$this->_buffers[] = '';
	}

	/**
	 * Ends the buffer started by {@see pushBuffer}.
	 * @return string SQL text captured by the buffer.
	 */
	public function popBuffer(): string
	{
		return count($this->_buffers) > 1 ? array_pop($this->_buffers) : $this->_buffers[0];
	}

	/**
	 * @return int a number unique within this context, starting at 0.
	 */
	public function getUniqueNumber(): int
	{
		return $this->_uniqueNumber++;
	}
}
