<?php

/**
 * TOutputParameters class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Statements;

use Prado\Data\SqlMap\Configuration\TParameterMap;
use Prado\Data\SqlMap\Configuration\TParameterProperty;
use Prado\Data\SqlMap\DataMapper\TPropertyAccess;
use Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandlerRegistry;

/**
 * TOutputParameters class.
 *
 * TOutputParameters holds the `OUT` and `INOUT` parameters of one statement
 * execution and writes their values to the parameter object after the
 * statement executes. The parameter object is an object. An array parameter
 * is a copy and receives no values.
 *
 * The strategy follows the PDO driver:
 *
 * | Strategy | Drivers | Source of the output values |
 * |---|---|---|
 * | {@see BIND} | `sqlsrv`, `ibm`, `odbc` | variables bound with `PDO::PARAM_INPUT_OUTPUT` |
 * | {@see VARIABLE} | `mysql` | session variables that replace the placeholders, read with a `SELECT` |
 * | {@see ROW} | every other driver | the first row that the statement returns |
 *
 * The `oci` driver has no output parameters. The Oracle command of PRADO
 * writes parameter values into the SQL text and binds no variable.
 * {@see TPreparedCommand} throws `sqlmap_output_parameter_unsupported`.
 *
 * With {@see ROW}, a column matches an output parameter by the `column`
 * attribute of the parameter, or else by the last segment of its property
 * name, without regard to case. When no column matches any output parameter,
 * the columns match the output parameters by position.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TOutputParameters
{
	/** Output values come from bound variables. */
	public const BIND = 'bind';
	/** Output values come from session variables. */
	public const VARIABLE = 'variable';
	/** Output values come from the first result row. */
	public const ROW = 'row';

	/** Default length of a bound output variable. */
	public const DEFAULT_SIZE = 4000;

	/** Prefix of the session variable names. */
	public const VARIABLE_PREFIX = '@sqlmap_out_';

	private string $_strategy;
	private ?TParameterMap $_parameterMap;
	/** @var TParameterProperty[] output parameters indexed by zero-based parameter position. */
	private array $_properties = [];
	/** @var array values indexed by zero-based parameter position. */
	private array $_values = [];

	/**
	 * @param string $strategy {@see BIND}, {@see VARIABLE}, or {@see ROW}.
	 * @param ?TParameterMap $parameterMap parameter map that converts the output values.
	 */
	public function __construct(string $strategy, ?TParameterMap $parameterMap = null)
	{
		$this->_strategy = $strategy;
		$this->_parameterMap = $parameterMap;
	}

	/**
	 * @param string $driverName PDO driver name.
	 * @return string the strategy of the driver.
	 */
	public static function getDriverStrategy(string $driverName): string
	{
		switch (strtolower($driverName)) {
			case 'sqlsrv':
			case 'oci':
			case 'ibm':
			case 'odbc':
				return self::BIND;
			case 'mysql':
				return self::VARIABLE;
		}
		return self::ROW;
	}

	/**
	 * @return string {@see BIND}, {@see VARIABLE}, or {@see ROW}.
	 */
	public function getStrategy(): string
	{
		return $this->_strategy;
	}

	/**
	 * @return bool whether the statement has no output parameter.
	 */
	public function getIsEmpty(): bool
	{
		return count($this->_properties) === 0;
	}

	/**
	 * @return TParameterProperty[] output parameters indexed by zero-based parameter position.
	 */
	public function getProperties(): array
	{
		return $this->_properties;
	}

	/**
	 * Adds an output parameter.
	 * @param int $index zero-based position of the parameter in the statement.
	 * @param TParameterProperty $property output parameter.
	 * @param mixed $value input value of an `INOUT` parameter.
	 */
	public function add(int $index, TParameterProperty $property, mixed $value = null): void
	{
		$this->_properties[$index] = $property;
		$this->_values[$index] = $value;
	}

	/**
	 * Returns the variable that holds the value of an output parameter, for
	 * binding by reference.
	 * @param int $index zero-based position of the parameter in the statement.
	 * @return mixed the variable.
	 */
	public function &getReference(int $index): mixed
	{
		return $this->_values[$index];
	}

	/**
	 * @param int $index zero-based position of the parameter in the statement.
	 * @return string name of the session variable of an output parameter.
	 */
	public function getVariableName(int $index): string
	{
		return self::VARIABLE_PREFIX . $index;
	}

	/**
	 * Replaces the placeholders of the output parameters with session variables.
	 * Placeholders in quoted text and in comments are left as they are.
	 * @param string $sql SQL with `?` placeholders.
	 * @param int[] $indexes zero-based positions of the output parameters.
	 * @return string SQL with a session variable in place of each output placeholder.
	 */
	public function replacePlaceholders(string $sql, array $indexes): string
	{
		$pattern = '/\'(?:[^\'\\\\]|\\\\.|\'\')*\'|"(?:[^"\\\\]|\\\\.|"")*"|`[^`]*`|--[^\n]*|#[^\n]*|\/\*.*?\*\/|\?/s';
		$position = 0;
		return preg_replace_callback($pattern, function ($match) use (&$position, $indexes) {
			if ($match[0] !== '?') {
				return $match[0];
			}
			$index = $position++;
			return in_array($index, $indexes, true) ? $this->getVariableName($index) : '?';
		}, $sql);
	}

	/**
	 * Sets the session variables of the `INOUT` parameters before the statement
	 * executes. It applies to the {@see VARIABLE} strategy.
	 * @param \Prado\Data\TDbConnection $connection database connection.
	 */
	public function prepare($connection): void
	{
		if ($this->_strategy !== self::VARIABLE) {
			return;
		}
		foreach ($this->_properties as $index => $property) {
			$command = $connection->createCommand('SET ' . $this->getVariableName($index) . ' = ?');
			$command->bindValue(1, $property->getIsInput() ? $this->_values[$index] : null);
			$command->execute();
		}
	}

	/**
	 * Writes the output values to the parameter object after the statement executes.
	 * @param \Prado\Data\TDbConnection $connection database connection.
	 * @param TSqlMapTypeHandlerRegistry $registry type handler registry.
	 * @param mixed $parameterObject parameter object of the statement.
	 * @param ?array $row first row that the statement returned, for the {@see ROW} strategy.
	 */
	public function apply($connection, TSqlMapTypeHandlerRegistry $registry, &$parameterObject, ?array $row = null): void
	{
		if ($this->getIsEmpty()) {
			return;
		}
		if ($this->_strategy === self::VARIABLE) {
			$names = array_map([$this, 'getVariableName'], array_keys($this->_properties));
			$values = $connection->createCommand('SELECT ' . implode(', ', $names))->queryRow(false);
			if (is_array($values)) {
				$this->_values = array_combine(array_keys($this->_properties), array_values($values));
			}
		} elseif ($this->_strategy === self::ROW) {
			if ($row === null) {
				return;
			}
			$this->_values = $this->readRow($row);
		}
		if (!is_object($parameterObject)) {
			return;
		}
		foreach ($this->_properties as $index => $property) {
			if (!array_key_exists($index, $this->_values)) {
				continue;
			}
			$value = $this->_values[$index];
			if ($this->_parameterMap !== null) {
				$value = $this->_parameterMap->getOutputValue($registry, $property, $value);
			}
			TPropertyAccess::set($parameterObject, $property->getProperty(), $value);
		}
	}

	/**
	 * Reads the output values from a result row.
	 * @param array $row result row.
	 * @return array values indexed by zero-based parameter position.
	 */
	protected function readRow(array $row): array
	{
		$lower = array_change_key_case($row, CASE_LOWER);
		$values = [];
		foreach ($this->_properties as $index => $property) {
			$name = (string) $property->getColumn();
			if ($name === '') {
				$path = preg_split('/[.\[]/', (string) $property->getProperty());
				$name = rtrim((string) end($path), ']');
			}
			if (array_key_exists(strtolower($name), $lower)) {
				$values[$index] = $lower[strtolower($name)];
			}
		}
		if (!$values) {
			$columns = array_values($row);
			foreach (array_keys($this->_properties) as $position => $index) {
				if (array_key_exists($position, $columns)) {
					$values[$index] = $columns[$position];
				}
			}
		}
		return $values;
	}
}
