<?php

/**
 * TMapperProxy class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Mapper;

use Prado\Data\SqlMap\Configuration\TSqlMapInsert;
use Prado\Data\SqlMap\Configuration\TSqlMapSelect;
use Prado\Data\SqlMap\Configuration\TSqlMapUpdate;
use Prado\Data\SqlMap\DataMapper\TSqlMapConfigurationException;
use Prado\Data\SqlMap\TSqlMapGateway;

/**
 * TMapperProxy executes the mapped statements of a mapper interface.
 *
 * A mapper interface declares one method for each statement of a namespace.
 * The namespace is the interface name and the statement ID is the method name.
 * The statements come from a mapper XML file with that namespace, from
 * {@see TMapperStatement} attributes on the methods, or from both.
 *
 * {@see \Prado\Data\SqlMap\TSqlMapManager::getMapper()} returns an object that
 * implements the interface and forwards each call to {@see invoke}.
 *
 * The arguments of a call become the parameter object:
 *
 * | Arguments | Parameter object |
 * |---|---|
 * | none | null |
 * | one | the argument |
 * | several | an array of the arguments indexed by parameter name, and by `param1`, `param2`, ... |
 *
 * The statement element and the return type of the method select the gateway call:
 *
 * | Statement | Return type | Call | Returns |
 * |---|---|---|---|
 * | `<insert>`, `<insertOrIgnore>`, `<upsert>` | any | `insert()` | the generated key |
 * | `<update>`, `<delete>` | `bool` | `update()` | whether a row was affected |
 * | `<update>`, `<delete>` | any other | `update()` | the number of affected rows |
 * | `<select>`, `<statement>` | `array`, `iterable`, or a class that implements `ArrayAccess` | `selectList()` | the list of result objects |
 * | `<select>`, `<statement>` | `Generator`, `Iterator`, `Traversable` | `selectCursor()` | a generator of result objects |
 * | `<select>`, `<statement>` | any other | `selectOne()` | one result object or null |
 *
 * A method with the return type `void` returns nothing.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TMapperProxy
{
	private TSqlMapGateway $_gateway;
	private string $_interface;
	/** @var array<string, string> gateway call for each method name. */
	private array $_calls = [];
	private array $_parameterNames = [];

	/**
	 * @param TSqlMapGateway $gateway gateway that executes the statements.
	 * @param string $interface mapper interface name.
	 */
	public function __construct(TSqlMapGateway $gateway, string $interface)
	{
		$this->_gateway = $gateway;
		$this->_interface = ltrim($interface, '\\');
	}

	/**
	 * @return string mapper interface name, which is the namespace of its statements.
	 */
	public function getInterface(): string
	{
		return $this->_interface;
	}

	/**
	 * @return TSqlMapGateway gateway that executes the statements.
	 */
	public function getGateway(): TSqlMapGateway
	{
		return $this->_gateway;
	}

	/**
	 * Executes the statement of a mapper method.
	 * @param string $method method name.
	 * @param array $arguments argument values indexed by parameter name.
	 * @throws \Prado\Data\SqlMap\DataMapper\TSqlMapUndefinedException if the namespace has no statement for the method.
	 * @return mixed statement result.
	 */
	public function invoke(string $method, array $arguments): mixed
	{
		$statementId = $this->_interface . '.' . $method;
		$call = $this->_calls[$method] ??= $this->resolveCall($method, $statementId);
		$parameter = $this->createParameter($arguments, $method);
		switch ($call) {
			case 'insert':
				return $this->_gateway->insert($statementId, $parameter);
			case 'update':
				return $this->_gateway->update($statementId, $parameter);
			case 'updateBool':
				return $this->_gateway->update($statementId, $parameter) > 0;
			case 'selectList':
				return $this->_gateway->selectList($statementId, $parameter);
			case 'selectCursor':
				return $this->_gateway->selectCursor($statementId, $parameter);
		}
		return $this->_gateway->selectOne($statementId, $parameter);
	}

	/**
	 * Forwards a call by method name, for a proxy used without its interface.
	 * Positional arguments take the parameter names of the interface method.
	 * @param string $method method name.
	 * @param array $arguments argument values.
	 * @return mixed statement result.
	 */
	public function __call($method, $arguments)
	{
		if (!array_is_list($arguments) || !method_exists($this->_interface, $method)) {
			return $this->invoke($method, $arguments);
		}
		$named = [];
		foreach ((new \ReflectionMethod($this->_interface, $method))->getParameters() as $index => $parameter) {
			if (array_key_exists($index, $arguments)) {
				$named[$parameter->getName()] = $arguments[$index];
			} elseif ($parameter->isDefaultValueAvailable()) {
				$named[$parameter->getName()] = $parameter->getDefaultValue();
			}
		}
		return $this->invoke($method, $named);
	}

	/**
	 * @param string $method method name.
	 * @return array<string, string> the {@see TMapperParam} names of the method,
	 * indexed by PHP parameter name. Empty when the method has no TMapperParam attribute.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function getParameterNames(string $method): array
	{
		if (!isset($this->_parameterNames[$method])) {
			$names = [];
			if (method_exists($this->_interface, $method)) {
				foreach ((new \ReflectionMethod($this->_interface, $method))->getParameters() as $parameter) {
					foreach ($parameter->getAttributes(TMapperParam::class) as $attribute) {
						$names[$parameter->getName()] = $attribute->newInstance()->getName();
					}
				}
			}
			$this->_parameterNames[$method] = $names;
		}
		return $this->_parameterNames[$method];
	}

	/**
	 * Builds the parameter object of a statement.
	 *
	 * | Arguments | Parameter object |
	 * |---|---|
	 * | none | null |
	 * | one, without a {@see TMapperParam} attribute | the argument |
	 * | otherwise | an array indexed by the TMapperParam name or else the PHP parameter name, and by `param1`, `param2`, ... |
	 * @param array $arguments argument values indexed by parameter name.
	 * @param ?string $method method name.
	 * @return mixed parameter object of the statement.
	 */
	protected function createParameter(array $arguments, ?string $method = null): mixed
	{
		$count = count($arguments);
		if ($count === 0) {
			return null;
		}
		$names = $method !== null ? $this->getParameterNames($method) : [];
		if ($names) {
			$named = [];
			foreach ($arguments as $name => $value) {
				$named[$names[$name] ?? $name] = $value;
			}
			$arguments = $named;
		} elseif ($count === 1) {
			return reset($arguments);
		}
		$parameter = $arguments;
		$index = 0;
		foreach ($arguments as $value) {
			$parameter['param' . (++$index)] ??= $value;
		}
		return $parameter;
	}

	/**
	 * Selects the gateway call for a mapper method.
	 * @param string $method method name.
	 * @param string $statementId statement ID.
	 * @return string `insert`, `update`, `updateBool`, `selectList`, `selectCursor`, or `selectOne`.
	 */
	protected function resolveCall(string $method, string $statementId): string
	{
		$statement = $this->_gateway->getSqlMapManager()->getMappedStatement($statementId)->getStatement();
		$returnType = null;
		if (method_exists($this->_interface, $method)) {
			$type = (new \ReflectionMethod($this->_interface, $method))->getReturnType();
			if ($type instanceof \ReflectionNamedType) {
				$returnType = $type->getName();
			}
		}
		if ($statement instanceof TSqlMapInsert) {
			return 'insert';
		}
		if ($statement instanceof TSqlMapUpdate) {
			return $returnType === 'bool' ? 'updateBool' : 'update';
		}
		if (!$statement instanceof TSqlMapSelect && $returnType === 'void') {
			return 'update';
		}
		switch ($returnType) {
			case 'array':
			case 'iterable':
				return 'selectList';
			case \Generator::class:
			case \Iterator::class:
			case \Traversable::class:
				return 'selectCursor';
		}
		if ($returnType !== null && is_a($returnType, \ArrayAccess::class, true)) {
			return 'selectList';
		}
		return 'selectOne';
	}

	/**
	 * Creates an object that implements a mapper interface and forwards each
	 * method call to a proxy.
	 * @param TSqlMapGateway $gateway gateway that executes the statements.
	 * @param string $interface mapper interface name.
	 * @throws TSqlMapConfigurationException if `$interface` is not an interface.
	 * @return object instance of the mapper interface.
	 */
	public static function newInstance(TSqlMapGateway $gateway, string $interface): object
	{
		$interface = ltrim($interface, '\\');
		if (!interface_exists($interface)) {
			throw new TSqlMapConfigurationException('sqlmap_mapper_interface_required', $interface);
		}
		$class = self::$_classes[$interface] ??= self::defineClass($interface);
		return new $class(new self($gateway, $interface));
	}

	/** @var array<string, string> generated class names indexed by interface name. */
	private static array $_classes = [];

	/**
	 * Defines the class that implements a mapper interface. Each method passes
	 * its arguments, indexed by parameter name, to {@see invoke}.
	 * @param string $interface mapper interface name.
	 * @return string name of the defined class.
	 */
	private static function defineClass(string $interface): string
	{
		$reflection = new \ReflectionClass($interface);
		$class = 'TMapperProxy_' . preg_replace('/\W/', '_', $interface) . '_' . substr(md5($interface), 0, 8);
		$methods = '';
		foreach ($reflection->getMethods() as $method) {
			if ($method->isStatic()) {
				throw new TSqlMapConfigurationException('sqlmap_mapper_static_method', $interface, $method->getName());
			}
			$parameters = [];
			$arguments = [];
			foreach ($method->getParameters() as $parameter) {
				$declaration = '';
				if ($parameter->hasType()) {
					$declaration .= self::renderType($parameter->getType(), $interface) . ' ';
				}
				$declaration .= ($parameter->isPassedByReference() ? '&' : '') . ($parameter->isVariadic() ? '...' : '') . '$' . $parameter->getName();
				if ($parameter->isDefaultValueAvailable()) {
					if ($parameter->isDefaultValueConstant()) {
						$constant = ltrim($parameter->getDefaultValueConstantName(), '\\');
						if (strncmp($constant, 'self::', 6) === 0) {
							$constant = $interface . substr($constant, 4);
						}
						$declaration .= ' = \\' . $constant;
					} else {
						$declaration .= ' = ' . var_export($parameter->getDefaultValue(), true);
					}
				}
				$parameters[] = $declaration;
				$arguments[] = var_export($parameter->getName(), true) . ' => $' . $parameter->getName();
			}
			$returnType = $method->hasReturnType() ? self::renderType($method->getReturnType(), $interface) : '';
			$call = '$this->_proxy->invoke(' . var_export($method->getName(), true) . ', [' . implode(', ', $arguments) . ']);';
			$methods .= "\tpublic function " . ($method->returnsReference() ? '&' : '') . $method->getName()
				. '(' . implode(', ', $parameters) . ')' . ($returnType === '' ? '' : ': ' . $returnType) . "\n\t{\n\t\t"
				. (in_array($returnType, ['void', 'never'], true) ? $call : '$result = ' . $call . ' return $result;')
				. "\n\t}\n";
		}
		$code = 'namespace ' . __NAMESPACE__ . ";\nfinal class $class implements \\$interface\n{\n"
			. "\tpublic function __construct(private TMapperProxy \$_proxy)\n\t{\n\t}\n"
			. "\tpublic function getMapperProxy(): TMapperProxy\n\t{\n\t\treturn \$this->_proxy;\n\t}\n"
			. $methods . "}\n";
		eval($code);
		return __NAMESPACE__ . '\\' . $class;
	}

	/**
	 * @param \ReflectionType $type parameter or return type.
	 * @param string $interface mapper interface name, which replaces `self`.
	 * @return string type declaration with fully qualified class names.
	 */
	private static function renderType(\ReflectionType $type, string $interface): string
	{
		if ($type instanceof \ReflectionNamedType) {
			$name = $type->getName();
			if ($name === 'self') {
				$name = '\\' . $interface;
			} elseif (!$type->isBuiltin() && $name !== 'static') {
				$name = '\\' . $name;
			}
			return ($type->allowsNull() && $name !== 'mixed' && $name !== 'null' ? '?' : '') . $name;
		}
		if ($type instanceof \ReflectionUnionType || $type instanceof \ReflectionIntersectionType) {
			$names = [];
			foreach ($type->getTypes() as $inner) {
				$name = ltrim(self::renderType($inner, $interface), '?');
				$names[] = $inner instanceof \ReflectionIntersectionType ? '(' . $name . ')' : $name;
			}
			return implode($type instanceof \ReflectionIntersectionType ? '&' : '|', $names);
		}
		return (string) $type;
	}
}
