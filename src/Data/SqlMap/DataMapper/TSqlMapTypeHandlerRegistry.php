<?php

/**
 * TSqlMapTypeHandlerRegistry, and abstract TSqlMapTypeHandler classes file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\DataMapper;

use Prado\Prado;

/**
 * TTypeHandlerFactory provides type handler classes to convert database field type
 * to PHP types and vice versa.
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
class TSqlMapTypeHandlerRegistry
{
	private $_typeHandlers = [];
	private $_dbTypeHandlers = [];
	private $_typeAliases = [];
	private $_classKinds = [];
	/** @var array<string, bool> whether a class has the name of a built-in type alias. */
	private $_aliasClasses = [];

	/**
	 * Type aliases that every registry defines. A class with the name of an
	 * alias takes the place of the alias.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public const BUILTIN_TYPE_ALIASES = [
		'map' => 'array', 'hashmap' => 'array', 'hashtable' => 'array', 'list' => 'array', 'arraylist' => 'array', 'collection' => 'array',
		'long' => 'integer', 'short' => 'integer', 'byte' => 'integer',
		'object' => 'stdClass',
	];

	/**
	 * @param string $dbType database field type
	 * @return null|TSqlMapTypeHandler type handler for give database field type.
	 */
	public function getDbTypeHandler($dbType = 'NULL')
	{
		foreach ($this->_typeHandlers as $handler) {
			if ($handler->getDbType() === $dbType) {
				return $handler;
			}
		}
		return null;
	}

	/**
	 * Finds the type handler of a type.
	 *
	 * | Registered handlers of the type | `$dbType` | Result |
	 * |---|---|---|
	 * | one with that `dbType`, in any letter case | given | that handler |
	 * | none with that `dbType` | given | the handler registered last for the type |
	 * | any | null | the handler registered last for the type |
	 * @param ?string $class type of the handler, a type alias, or the handler class name
	 * @param ?string $dbType database type of the result or parameter. It selects among the handlers of one type.
	 * @return null|TSqlMapTypeHandler type handler, null when $class is null or unregistered
	 */
	public function getTypeHandler($class, $dbType = null)
	{
		if ($class !== null && $dbType !== null && $dbType !== '' && $this->_dbTypeHandlers) {
			$key = strtolower((string) $dbType);
			$handler = $this->_dbTypeHandlers[$class][$key] ?? $this->_dbTypeHandlers[$this->resolveTypeAlias($class)][$key] ?? null;
			if ($handler !== null) {
				return $handler;
			}
		}
		if ($class !== null && isset($this->_typeHandlers[$class])) {
			return $this->_typeHandlers[$class];
		}
		if ($class !== null && $this->_typeAliases && isset($this->_typeHandlers[$type = $this->resolveTypeAlias($class)])) {
			return $this->_typeHandlers[$type];
		}
		return null;
	}

	/**
	 * @param TSqlMapTypeHandler $handler registers a new type handler
	 */
	public function registerTypeHandler(TSqlMapTypeHandler $handler)
	{
		$this->_typeHandlers[$handler->getType()] = $handler;
		$dbType = (string) $handler->getDbType();
		if ($dbType !== '' && $dbType !== 'NULL') {
			$this->_dbTypeHandlers[$handler->getType()][strtolower($dbType)] = $handler;
		}
	}

	/**
	 * Registers a short name for a type, as a `<typeAlias alias="" type="">` element does.
	 * Alias names match without regard to case.
	 * @param string $alias short name.
	 * @param string $type class name or built-in type name.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function registerTypeAlias($alias, $type)
	{
		$this->_typeAliases[strtolower((string) $alias)] = (string) $type;
	}

	/**
	 * @return array<string, string> type names indexed by lower-case alias.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getTypeAliases()
	{
		return $this->_typeAliases + self::BUILTIN_TYPE_ALIASES;
	}

	/**
	 * Resolves a type alias.
	 *
	 * | Alias | Type |
	 * |---|---|
	 * | an alias of {@see registerTypeAlias} | the registered type |
	 * | the name of a class, as `Collection` | the class |
	 * | `map`, `hashmap`, `hashtable`, `list`, `arraylist`, `collection` | `array` |
	 * | `long`, `short`, `byte` | `integer` |
	 * | `object` | `stdClass` |
	 *
	 * @param ?string $type alias or type name.
	 * @return ?string the type of the alias, or `$type` when it is not an alias.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function resolveTypeAlias($type)
	{
		if ($type === null || $type === '') {
			return $type;
		}
		$key = strtolower((string) $type);
		if (isset($this->_typeAliases[$key])) {
			return $this->_typeAliases[$key];
		}
		if (isset(self::BUILTIN_TYPE_ALIASES[$key])) {
			$isClass = $this->_aliasClasses[$key] ??= class_exists((string) $type);
			return $isClass ? $type : self::BUILTIN_TYPE_ALIASES[$key];
		}
		return $type;
	}

	/**
	 * Creates a new instance of a particular class (for PHP primative types,
	 * their corresponding default value for given type is used).
	 * @param string $type PHP type name or type alias
	 * @param array $arguments constructor arguments. String keys pass an argument by name.
	 * @throws TSqlMapException if class name is not found.
	 * @return mixed new instance of the type
	 */
	public function createInstanceOf($type = '', $arguments = [])
	{
		$type = $this->resolveTypeAlias($type);
		if ($type !== null && strlen($type) > 0) {
			switch (strtolower($type)) {
				case 'string': return '';
				case 'array': return [];
				case 'float': case 'double': case 'decimal': return 0.0;
				case 'integer': case 'int': return 0;
				case 'bool': case 'boolean': return false;
			}

			if (class_exists('Prado', false)) {
				return Prado::createComponent($type, ...$arguments);
			} elseif (class_exists($type, false)) { //NO auto loading
				return new $type(...$arguments);
			} else {
				throw new TSqlMapException('sqlmap_unable_to_find_class', $type);
			}
		}
	}

	/**
	 * Converts the value to given type.
	 *
	 * | Type | Conversion |
	 * |---|---|
	 * | `integer`, `int`, `float`, `double`, `decimal`, `boolean`, `bool`, `string` | PHP's settype() |
	 * | a backed enum class | the case with that value, null when no case has it |
	 * | a unit enum class | the case with that name, null when no case has it |
	 * | `DateTimeInterface` or a class that implements it | a new instance for the date text; `DateTimeImmutable` for the interface |
	 * | any other type | the value |
	 *
	 * A null value stays null for an enum or date type.
	 * @param string $type PHP type name, class name, or type alias.
	 * @param mixed $value value to be casted
	 * @return mixed type casted value.
	 */
	public function convertToType($type, $value)
	{
		if ($type === null) {
			return $value;
		}
		$type = $this->resolveTypeAlias($type);
		switch (strtolower($type)) {
			case 'integer': case 'int':
				$type = 'integer';
				break;
			case 'float': case 'double': case 'decimal':
				$type = 'float';
				break;
			case 'boolean': case 'bool':
				$type = 'boolean';
				break;
			case 'string':
				$type = 'string';
				break;
			default:
				return $this->convertToClassType($type, $value);
		}
		settype($value, $type);
		return $value;
	}

	/**
	 * Converts a scalar value to an enum case or a date object.
	 * @param string $type class name.
	 * @param mixed $value value to convert.
	 * @return mixed the enum case or date object, or the value for any other class.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function convertToClassType($type, $value)
	{
		if ($value === null || is_object($value) || is_array($value)) {
			return $value;
		}
		$kind = $this->_classKinds[$type] ??= $this->getClassKind($type);
		switch ($kind) {
			case 'int-enum':
				return is_numeric($value) ? $type::tryFrom((int) $value) : null;
			case 'string-enum':
				return $type::tryFrom((string) $value);
			case 'unit-enum':
				return defined($type . '::' . $value) ? constant($type . '::' . $value) : null;
			case 'date':
				$class = interface_exists($type, false) ? \DateTimeImmutable::class : $type;
				return $value === '' ? null : new $class(is_int($value) ? '@' . $value : (string) $value);
		}
		return $value;
	}

	/**
	 * @param string $type class name.
	 * @return string `int-enum`, `string-enum`, `unit-enum`, `date`, or the empty
	 * string for any other type. A class without a namespace is not autoloaded.
	 */
	private function getClassKind($type)
	{
		$autoload = strpos($type, '\\') !== false;
		if (enum_exists($type, $autoload)) {
			$backing = (new \ReflectionEnum($type))->getBackingType();
			if ($backing === null) {
				return 'unit-enum';
			}
			return (string) $backing === 'int' ? 'int-enum' : 'string-enum';
		}
		if ((class_exists($type, $autoload) || interface_exists($type, $autoload)) && is_a($type, \DateTimeInterface::class, true)) {
			return 'date';
		}
		return '';
	}
}
