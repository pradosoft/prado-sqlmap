<?php

/**
 * TExpressionEvaluator class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Scripting;

use Prado\Data\SqlMap\DataMapper\TSqlMapExecutionException;
use Prado\TComponent;

/**
 * TExpressionEvaluator evaluates the syntax trees of {@see TExpressionParser}.
 *
 * Names resolve through {@see TDynamicContext::resolve()}.
 *
 * Property access on a value:
 *
 * | Value | Result of `value.name` |
 * |---|---|
 * | null | null |
 * | array, `ArrayAccess` | the element with key `name`, null when absent |
 * | object | `getName()`, `isName()`, the public property `name`, or the PRADO component property |
 * | array, `Countable` | `size` and `length` return the element count when no element has that key |
 * | `stdClass` | the property, null when absent |
 * | other object without the property | throws {@see TSqlMapExecutionException} |
 *
 * Truth of a value follows OGNL:
 *
 * | Value | Truth |
 * |---|---|
 * | null | false |
 * | boolean | the value |
 * | integer, float | true when not zero |
 * | any other value | true |
 *
 * Equality (`==`, `!=`) compares two numeric values as numbers, a boolean with the
 * truth of the other operand, a backed enum by its value, and other scalars as
 * strings. Null equals only null. The integer `0` does not equal the empty string.
 *
 * Strings, arrays, and collections accept these methods when the value has no
 * method of that name:
 *
 * | Value | Methods |
 * |---|---|
 * | string | `length`, `isEmpty`, `isBlank`, `trim`, `toUpperCase`, `toLowerCase`, `contains`, `startsWith`, `endsWith`, `indexOf`, `substring`, `equals`, `equalsIgnoreCase` |
 * | array, `Countable`, `Traversable` | `size`, `isEmpty`, `contains`, `containsKey`, `get` |
 * | any | `equals`, `toString` |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TExpressionEvaluator
{
	/** @var array<string, array> parsed syntax trees indexed by expression text. */
	private static array $_cache = [];

	/**
	 * Parses an expression. Parsed expressions are cached for the request.
	 * @param string $expression expression text.
	 * @throws \Prado\Data\SqlMap\DataMapper\TSqlMapConfigurationException if the expression has a syntax error.
	 * @return array syntax tree.
	 */
	public static function parse(string $expression): array
	{
		return self::$_cache[$expression] ??= (new TExpressionParser())->parse($expression);
	}

	/**
	 * Evaluates an expression.
	 * @param array|string $expression expression text or syntax tree.
	 * @param TDynamicContext $context evaluation context.
	 * @return mixed expression value.
	 */
	public static function evaluate(array|string $expression, TDynamicContext $context): mixed
	{
		if (is_string($expression)) {
			$expression = self::parse($expression);
		}
		return self::evaluateNode($expression, $context);
	}

	/**
	 * Evaluates an expression as a condition.
	 * @param array|string $expression expression text or syntax tree.
	 * @param TDynamicContext $context evaluation context.
	 * @return bool truth of the expression value.
	 */
	public static function evaluateBoolean(array|string $expression, TDynamicContext $context): bool
	{
		return self::isTrue(self::evaluate($expression, $context));
	}

	/**
	 * Evaluates an expression as a collection.
	 * @param array|string $expression expression text or syntax tree.
	 * @param TDynamicContext $context evaluation context.
	 * @throws TSqlMapExecutionException if the value is neither null, an array, nor a `Traversable`.
	 * @return ?iterable the collection, null when the expression value is null.
	 */
	public static function evaluateIterable(array|string $expression, TDynamicContext $context): ?iterable
	{
		$value = self::evaluate($expression, $context);
		if ($value === null || is_iterable($value)) {
			return $value;
		}
		throw new TSqlMapExecutionException('sqlmap_expression_not_iterable', get_debug_type($value));
	}

	/**
	 * @param mixed $value value to test.
	 * @return bool truth of the value.
	 */
	public static function isTrue(mixed $value): bool
	{
		if ($value === null) {
			return false;
		}
		if (is_bool($value)) {
			return $value;
		}
		if (is_int($value) || is_float($value)) {
			return $value != 0;
		}
		return true;
	}

	/**
	 * Reads a property of a value.
	 * @param mixed $target value that holds the property.
	 * @param int|string $name property name or element key.
	 * @throws TSqlMapExecutionException if an object has no such property.
	 * @return mixed property value.
	 */
	public static function getProperty(mixed $target, int|string $name): mixed
	{
		if ($target === null) {
			return null;
		}
		if (is_array($target)) {
			if (array_key_exists($name, $target)) {
				return $target[$name];
			}
			return ($name === 'size' || $name === 'length') ? count($target) : null;
		}
		if (!is_object($target)) {
			if (is_string($target) && $name === 'length') {
				return self::stringLength($target);
			}
			throw new TSqlMapExecutionException('sqlmap_expression_undefined_property', $name, get_debug_type($target));
		}
		if ($target instanceof \ArrayAccess && $target->offsetExists($name)) {
			return $target->offsetGet($name);
		}
		if (is_string($name)) {
			foreach (['get', 'is'] as $prefix) {
				$getter = $prefix . $name;
				if (method_exists($target, $getter) && is_callable([$target, $getter])) {
					return $target->{$getter}();
				}
			}
			if (array_key_exists($name, get_object_vars($target))) {
				return $target->{$name};
			}
			if ($target instanceof TComponent && $target->canGetProperty($name)) {
				return $target->{$name};
			}
			if ($target instanceof \Countable && ($name === 'size' || $name === 'length')) {
				return count($target);
			}
		}
		if ($target instanceof \ArrayAccess || $target instanceof \stdClass) {
			return null;
		}
		throw new TSqlMapExecutionException('sqlmap_expression_undefined_property', $name, $target::class);
	}

	/**
	 * Compares two values for equality by the rules of the expression language.
	 * @param mixed $left left operand.
	 * @param mixed $right right operand.
	 * @return bool whether the operands are equal.
	 */
	public static function isEqual(mixed $left, mixed $right): bool
	{
		if ($left === null || $right === null) {
			return $left === $right;
		}
		if ($left instanceof \UnitEnum && $right instanceof \UnitEnum) {
			return $left === $right;
		}
		$left = self::scalarOf($left);
		$right = self::scalarOf($right);
		if (is_bool($left) || is_bool($right)) {
			return self::isTrue($left) === self::isTrue($right);
		}
		if (is_numeric($left) && is_numeric($right)) {
			return $left == $right;
		}
		if (is_scalar($left) && is_scalar($right)) {
			return (string) $left === (string) $right;
		}
		if (is_array($left) && is_array($right)) {
			return $left == $right;
		}
		return $left === $right;
	}

	/**
	 * Evaluates a syntax tree node.
	 * @param array $node syntax tree node.
	 * @param TDynamicContext $context evaluation context.
	 * @return mixed node value.
	 */
	protected static function evaluateNode(array $node, TDynamicContext $context): mixed
	{
		switch ($node[0]) {
			case 'lit':
				return $node[1];
			case 'id':
				return $context->resolve($node[1]);
			case 'prop':
				return self::getProperty(self::evaluateNode($node[1], $context), $node[2]);
			case 'idx':
				$index = self::evaluateNode($node[2], $context);
				if (!is_int($index) && !is_string($index)) {
					$index = (string) self::scalarOf($index);
				}
				return self::getProperty(self::evaluateNode($node[1], $context), $index);
			case 'call':
				return self::callMethod(
					self::evaluateNode($node[1], $context),
					$node[2],
					self::evaluateList($node[3], $context)
				);
			case 'static':
				return self::resolveStatic(
					$node[1],
					$node[2],
					$node[3] === null ? null : self::evaluateList($node[3], $context)
				);
			case 'list':
				return self::evaluateList($node[1], $context);
			case 'and':
				return self::isTrue(self::evaluateNode($node[1], $context))
					&& self::isTrue(self::evaluateNode($node[2], $context));
			case 'or':
				return self::isTrue(self::evaluateNode($node[1], $context))
					|| self::isTrue(self::evaluateNode($node[2], $context));
			case 'tern':
				return self::isTrue(self::evaluateNode($node[1], $context))
					? self::evaluateNode($node[2], $context)
					: self::evaluateNode($node[3], $context);
			case 'un':
				$value = self::evaluateNode($node[2], $context);
				return $node[1] === '!' ? !self::isTrue($value) : -self::numberOf($value);
			case 'bin':
				return self::evaluateBinary(
					$node[1],
					self::evaluateNode($node[2], $context),
					self::evaluateNode($node[3], $context)
				);
		}
		throw new TSqlMapExecutionException('sqlmap_expression_invalid_node', (string) $node[0]);
	}

	/**
	 * @param array $nodes list of syntax tree nodes.
	 * @param TDynamicContext $context evaluation context.
	 * @return array list of node values.
	 */
	protected static function evaluateList(array $nodes, TDynamicContext $context): array
	{
		$values = [];
		foreach ($nodes as $node) {
			$values[] = self::evaluateNode($node, $context);
		}
		return $values;
	}

	/**
	 * Applies a binary operator.
	 * @param string $operator operator symbol.
	 * @param mixed $left left operand.
	 * @param mixed $right right operand.
	 * @return mixed operation result.
	 */
	protected static function evaluateBinary(string $operator, mixed $left, mixed $right): mixed
	{
		switch ($operator) {
			case '==':
				return self::isEqual($left, $right);
			case '!=':
				return !self::isEqual($left, $right);
			case '<':
				return ($order = self::compare($left, $right)) !== null && $order < 0;
			case '<=':
				return ($order = self::compare($left, $right)) !== null && $order <= 0;
			case '>':
				return ($order = self::compare($left, $right)) !== null && $order > 0;
			case '>=':
				return ($order = self::compare($left, $right)) !== null && $order >= 0;
			case 'in':
				if (is_iterable($right)) {
					foreach ($right as $item) {
						if (self::isEqual($left, $item)) {
							return true;
						}
					}
				}
				return false;
			case '+':
				$left = self::scalarOf($left);
				$right = self::scalarOf($right);
				if ((is_string($left) && !is_numeric($left)) || (is_string($right) && !is_numeric($right))) {
					return self::stringOf($left) . self::stringOf($right);
				}
				return self::numberOf($left) + self::numberOf($right);
			case '-':
				return self::numberOf($left) - self::numberOf($right);
			case '*':
				return self::numberOf($left) * self::numberOf($right);
			case '/':
				$left = self::numberOf($left);
				$right = self::numberOf($right);
				return (is_int($left) && is_int($right)) ? intdiv($left, $right) : $left / $right;
			case '%':
				$left = self::numberOf($left);
				$right = self::numberOf($right);
				return (is_int($left) && is_int($right)) ? $left % $right : fmod($left, $right);
		}
		throw new TSqlMapExecutionException('sqlmap_expression_invalid_node', $operator);
	}

	/**
	 * Orders two values.
	 * @param mixed $left left operand.
	 * @param mixed $right right operand.
	 * @return ?int negative, zero, or positive as `$left` is less than, equal to, or
	 * greater than `$right`. Null when an operand is null or the values have no order.
	 */
	public static function compare(mixed $left, mixed $right): ?int
	{
		if ($left === null || $right === null) {
			return null;
		}
		if ($left instanceof \DateTimeInterface && $right instanceof \DateTimeInterface) {
			return $left <=> $right;
		}
		$left = self::scalarOf($left);
		$right = self::scalarOf($right);
		if (is_numeric($left) && is_numeric($right)) {
			return $left + 0 <=> $right + 0;
		}
		if (is_scalar($left) && is_scalar($right)) {
			return strcmp((string) $left, (string) $right);
		}
		return null;
	}

	/**
	 * Reduces a backed enum to its value and a `Stringable` object to its string.
	 * @param mixed $value value to reduce.
	 * @return mixed the reduced value, or the value itself.
	 */
	protected static function scalarOf(mixed $value): mixed
	{
		if ($value instanceof \BackedEnum) {
			return $value->value;
		}
		if ($value instanceof \UnitEnum) {
			return $value->name;
		}
		if ($value instanceof \Stringable) {
			return (string) $value;
		}
		return $value;
	}

	/**
	 * @param mixed $value value to convert.
	 * @throws TSqlMapExecutionException if the value is not numeric.
	 * @return float|int numeric value. Null is zero.
	 */
	protected static function numberOf(mixed $value): int|float
	{
		$value = self::scalarOf($value);
		if ($value === null) {
			return 0;
		}
		if (is_int($value) || is_float($value)) {
			return $value;
		}
		if (is_bool($value)) {
			return (int) $value;
		}
		if (is_string($value) && is_numeric($value)) {
			return $value + 0;
		}
		throw new TSqlMapExecutionException('sqlmap_expression_not_numeric', get_debug_type($value));
	}

	/**
	 * @param mixed $value value to convert.
	 * @return string text of the value. Null is the empty string.
	 */
	public static function stringOf(mixed $value): string
	{
		$value = self::scalarOf($value);
		if ($value === null) {
			return '';
		}
		if (is_bool($value)) {
			return $value ? 'true' : 'false';
		}
		if (is_scalar($value)) {
			return (string) $value;
		}
		if ($value instanceof \DateTimeInterface) {
			return $value->format('Y-m-d H:i:s');
		}
		throw new TSqlMapExecutionException('sqlmap_expression_not_string', get_debug_type($value));
	}

	/**
	 * Calls a method on a value.
	 * @param mixed $target value that receives the call.
	 * @param string $method method name.
	 * @param array $arguments method arguments.
	 * @throws TSqlMapExecutionException if the value is null or has no such method.
	 * @return mixed method result.
	 */
	protected static function callMethod(mixed $target, string $method, array $arguments): mixed
	{
		if ($target === null) {
			throw new TSqlMapExecutionException('sqlmap_expression_undefined_method', $method, 'null');
		}
		if (is_object($target) && method_exists($target, $method) && is_callable([$target, $method])) {
			return $target->{$method}(...$arguments);
		}
		$name = strtolower($method);
		$argument = $arguments[0] ?? null;
		if (is_string($target) || $target instanceof \Stringable) {
			$text = (string) $target;
			switch ($name) {
				case 'length':
					return self::stringLength($text);
				case 'isempty':
					return $text === '';
				case 'isblank':
					return trim($text) === '';
				case 'trim':
					return trim($text);
				case 'touppercase':
					return function_exists('mb_strtoupper') ? mb_strtoupper($text) : strtoupper($text);
				case 'tolowercase':
					return function_exists('mb_strtolower') ? mb_strtolower($text) : strtolower($text);
				case 'contains':
					return str_contains($text, self::stringOf($argument));
				case 'startswith':
					return str_starts_with($text, self::stringOf($argument));
				case 'endswith':
					return str_ends_with($text, self::stringOf($argument));
				case 'indexof':
					$position = function_exists('mb_strpos')
						? mb_strpos($text, self::stringOf($argument))
						: strpos($text, self::stringOf($argument));
					return $position === false ? -1 : $position;
				case 'substring':
					$start = (int) self::numberOf($argument);
					$length = isset($arguments[1]) ? (int) self::numberOf($arguments[1]) - $start : null;
					return function_exists('mb_substr') ? mb_substr($text, $start, $length) : substr($text, $start, $length);
				case 'equalsignorecase':
					return strcasecmp($text, self::stringOf($argument)) === 0;
			}
		}
		if (is_array($target) || $target instanceof \Countable || $target instanceof \Traversable) {
			switch ($name) {
				case 'size':
					return is_countable($target) ? count($target) : iterator_count($target);
				case 'isempty':
					if (is_countable($target)) {
						return count($target) === 0;
					}
					foreach ($target as $item) {
						return false;
					}
					return true;
				case 'contains':
					return self::evaluateBinary('in', $argument, $target);
				case 'containskey':
					if (is_array($target)) {
						return array_key_exists($argument, $target);
					}
					return $target instanceof \ArrayAccess && $target->offsetExists($argument);
				case 'get':
					return self::getProperty($target, $argument);
			}
		}
		switch ($name) {
			case 'equals':
				return self::isEqual($target, $argument);
			case 'tostring':
				return self::stringOf($target);
		}
		throw new TSqlMapExecutionException('sqlmap_expression_undefined_method', $method, get_debug_type($target));
	}

	/**
	 * Resolves a static reference `@Class@member`.
	 *
	 * | Condition | Result |
	 * |---|---|
	 * | arguments are given | the result of the static method |
	 * | the class has the constant or enum case | the constant value or enum case |
	 * | the class has the static property | the property value |
	 *
	 * @param string $class class name.
	 * @param string $member constant, enum case, static property, or static method name.
	 * @param ?array $arguments method arguments, null for a constant or property.
	 * @throws TSqlMapExecutionException if the class has no such member.
	 * @return mixed member value.
	 */
	protected static function resolveStatic(string $class, string $member, ?array $arguments): mixed
	{
		if ($arguments !== null) {
			if (is_callable([$class, $member])) {
				return $class::{$member}(...$arguments);
			}
		} elseif (defined($class . '::' . $member)) {
			return constant($class . '::' . $member);
		} elseif ((class_exists($class) || interface_exists($class)) && property_exists($class, $member)) {
			$property = new \ReflectionProperty($class, $member);
			if ($property->isStatic() && $property->isPublic()) {
				return $property->getValue();
			}
		}
		throw new TSqlMapExecutionException('sqlmap_expression_undefined_static', $class, $member);
	}

	private static function stringLength(string $text): int
	{
		return function_exists('mb_strlen') ? mb_strlen($text) : strlen($text);
	}
}
