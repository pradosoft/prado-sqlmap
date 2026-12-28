<?php

/**
 * TParameterPropert class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Configuration;

/**
 * TParameterProperty corresponds to the <property> tag and defines
 * one object property for the <parameterMap>
 *
 * The {@see NullValue setNullValue()} attribute can be set to any valid
 * value (based on property type). The {@see NullValue setNullValue()} attribute
 * is used to specify an inbound null value replacement. What this means is
 * that when the value is detected in the object property, a NULL will be written
 * to the database (the opposite behavior of an inbound null value replacement).
 * This allows you to use a magic null number in your application for types that
 * do not support null values (such as int, double, float). When these types of
 * properties contain a matching null value (for example, say, -9999), a NULL
 * will be written to the database instead of the value.
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
class TParameterProperty extends \Prado\TComponent
{
	private $_typeHandler;
	private $_type;
	private $_column;
	private $_dbType;
	private $_property;
	private $_nullValue;
	private $_mode;
	private $_numericScale;
	private $_size;

	/**
	 * PDO parameter types for JDBC type names.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public const JDBC_TYPES = [
		'TINYINT' => 'PDO::PARAM_INT', 'SMALLINT' => 'PDO::PARAM_INT', 'INTEGER' => 'PDO::PARAM_INT', 'BIGINT' => 'PDO::PARAM_INT',
		'INT' => 'PDO::PARAM_INT', 'INT16' => 'PDO::PARAM_INT', 'INT32' => 'PDO::PARAM_INT', 'INT64' => 'PDO::PARAM_INT',
		'BOOLEAN' => 'PDO::PARAM_BOOL', 'BOOL' => 'PDO::PARAM_BOOL', 'BIT' => 'PDO::PARAM_BOOL',
		'BINARY' => 'PDO::PARAM_LOB', 'VARBINARY' => 'PDO::PARAM_LOB', 'LONGVARBINARY' => 'PDO::PARAM_LOB', 'BLOB' => 'PDO::PARAM_LOB',
		'CHAR' => 'PDO::PARAM_STR', 'VARCHAR' => 'PDO::PARAM_STR', 'LONGVARCHAR' => 'PDO::PARAM_STR',
		'NCHAR' => 'PDO::PARAM_STR', 'NVARCHAR' => 'PDO::PARAM_STR', 'CLOB' => 'PDO::PARAM_STR', 'NCLOB' => 'PDO::PARAM_STR',
		'TEXT' => 'PDO::PARAM_STR', 'STRING' => 'PDO::PARAM_STR',
	];

	/**
	 * @return string class name of a custom type handler.
	 */
	public function getTypeHandler()
	{
		return $this->_typeHandler;
	}

	/**
	 * @param string $value class name of a custom type handler.
	 */
	public function setTypeHandler($value)
	{
		$this->_typeHandler = $value;
	}

	/**
	 * @return string type of the parameter's property
	 */
	public function getType()
	{
		return $this->_type;
	}

	/**
	 * @param string $value type of the parameter's property
	 */
	public function setType($value)
	{
		$this->_type = $value;
	}

	/**
	 * @return string name of a parameter to be used in the SQL statement.
	 */
	public function getColumn()
	{
		return $this->_column;
	}

	/**
	 * @param string $value name of a parameter to be used in the SQL statement.
	 */
	public function setColumn($value)
	{
		$this->_column = $value;
	}

	/**
	 * @return string the database column type of the parameter to be set by this property.
	 */
	public function getDbType()
	{
		return $this->_dbType;
	}

	/**
	 * @param string $value the database column type of the parameter to be set by this property.
	 */
	public function setDbType($value)
	{
		$this->_dbType = $value;
	}

	/**
	 * @return string name of a property of the parameter object.
	 */
	public function getProperty()
	{
		return $this->_property;
	}

	/**
	 * @param string $value name of a property of the parameter object.
	 */
	public function setProperty($value)
	{
		$this->_property = $value;
	}

	/**
	 * @return mixed null value replacement
	 */
	public function getNullValue()
	{
		return $this->_nullValue;
	}

	/**
	 * The nullValue attribute is used to specify an outgoing null value replacement.
	 * @param mixed $value null value replacement.
	 */
	public function setNullValue($value)
	{
		$this->_nullValue = $value;
	}

	/**
	 * @return ?string the type of the parameter, the same as {@see getType}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getJavaType()
	{
		return $this->getType();
	}

	/**
	 * Sets the type of the parameter by its MyBatis attribute name.
	 * @param string $value the type of the parameter, the same as {@see setType}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setJavaType($value)
	{
		$this->setType($value);
	}

	/**
	 * @return ?string the database type, the same as {@see getDbType}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getJdbcType()
	{
		return $this->getDbType();
	}

	/**
	 * Sets the database type from a JDBC type name.
	 *
	 * | JDBC type | DbType |
	 * |---|---|
	 * | `TINYINT`, `SMALLINT`, `INTEGER`, `BIGINT` | `PDO::PARAM_INT` |
	 * | `BOOLEAN`, `BIT` | `PDO::PARAM_BOOL` |
	 * | `BINARY`, `VARBINARY`, `LONGVARBINARY`, `BLOB` | `PDO::PARAM_LOB` |
	 * | `CHAR`, `VARCHAR`, `LONGVARCHAR`, `NCHAR`, `NVARCHAR`, `CLOB`, `NCLOB` | `PDO::PARAM_STR` |
	 * | any other name | the name, which binds with the type of the value |
	 *
	 * @param string $value JDBC type name.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setJdbcType($value)
	{
		$this->setDbType($value);
	}

	/**
	 * Returns the PDO parameter type that binds a value of this parameter.
	 *
	 * | {@see getDbType DbType} | Value | PDO type |
	 * |---|---|---|
	 * | empty | any | null: the type follows the PHP type of the value |
	 * | a `PDO::PARAM_*` constant name | any | that constant |
	 * | a {@see JDBC_TYPES} integer name | an integer or an integer string | `PDO::PARAM_INT` |
	 * | a {@see JDBC_TYPES} boolean name | a boolean | `PDO::PARAM_BOOL` |
	 * | a {@see JDBC_TYPES} character name | a scalar | `PDO::PARAM_STR` |
	 * | a {@see JDBC_TYPES} binary name | a string or a stream | `PDO::PARAM_LOB` |
	 * | any other | any | false: the value binds without a type |
	 *
	 * Names match without regard to case.
	 * @param mixed $value the value to bind.
	 * @return null|false|int the PDO type, null to follow the value, false to bind without a type.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getPdoType($value)
	{
		$dbType = (string) $this->getDbType();
		if ($dbType === '') {
			return null;
		}
		if (strncmp($dbType, 'PDO::', 5) === 0) {
			return constant($dbType);
		}
		switch (self::JDBC_TYPES[strtoupper($dbType)] ?? null) {
			case 'PDO::PARAM_INT':
				return (is_int($value) || (is_string($value) && preg_match('/^-?\d{1,18}$/', $value))) ? \PDO::PARAM_INT : false;
			case 'PDO::PARAM_BOOL':
				return is_bool($value) ? \PDO::PARAM_BOOL : false;
			case 'PDO::PARAM_STR':
				return (is_scalar($value) && !is_bool($value)) ? \PDO::PARAM_STR : false;
			case 'PDO::PARAM_LOB':
				return (is_string($value) || is_resource($value)) ? \PDO::PARAM_LOB : false;
		}
		return false;
	}

	/**
	 * @return ?string the parameter mode.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getMode()
	{
		return $this->_mode;
	}

	/**
	 * @return bool whether the statement reads the value of the parameter. True
	 * for every mode other than `OUT`.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getIsInput()
	{
		return !in_array($this->normalizeMode(), ['OUT', 'OUTPUT'], true);
	}

	/**
	 * @return bool whether the statement writes a value to the parameter. True
	 * for the modes `OUT` and `INOUT`, and for the iBATIS.NET names `Output`
	 * and `InputOutput`.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getIsOutput()
	{
		return in_array($this->normalizeMode(), ['OUT', 'OUTPUT', 'INOUT', 'INPUTOUTPUT'], true);
	}

	/**
	 * @return string the mode in upper case letters only.
	 */
	private function normalizeMode()
	{
		return strtoupper((string) preg_replace('/[^A-Za-z]/', '', (string) $this->getMode()));
	}

	/**
	 * @return ?int length of the bound variable of an output parameter.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getSize()
	{
		return $this->_size;
	}

	/**
	 * @param int|string $value length of the bound variable of an output parameter.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setSize($value)
	{
		$this->_size = ($value === null || $value === '') ? null : (int) $value;
	}

	/**
	 * Sets the parameter mode. An `OUT` or `INOUT` parameter of a statement
	 * receives its value from the database after the statement executes.
	 * See {@see \Prado\Data\SqlMap\Statements\TOutputParameters}.
	 * @param string $value the parameter mode: `IN`, `OUT`, or `INOUT`.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setMode($value)
	{
		$this->_mode = $value;
	}

	/**
	 * @return ?string the parameter mode, the same as {@see getMode}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getDirection()
	{
		return $this->getMode();
	}

	/**
	 * Sets the parameter mode by its iBATIS attribute name.
	 * @param string $value the parameter mode, the same as {@see setMode}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setDirection($value)
	{
		$this->setMode($value);
	}

	/**
	 * @return ?int the number of decimal places of a numeric parameter.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getNumericScale()
	{
		return $this->_numericScale;
	}

	/**
	 * A float value is rounded to the numeric scale before it binds.
	 * @param int|string $value the number of decimal places of a numeric parameter.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setNumericScale($value)
	{
		$this->_numericScale = ($value === null || $value === '') ? null : (int) $value;
	}

	protected function _getZappableSleepProps(&$exprops)
	{
		parent::_getZappableSleepProps($exprops);
		$cn = __CLASS__;
		if ($this->_typeHandler === null) {
			$exprops[] = "\0$cn\0_typeHandler";
		}
		if ($this->_type === null) {
			$exprops[] = "\0$cn\0_type";
		}
		if ($this->_column === null) {
			$exprops[] = "\0$cn\0_column";
		}
		if ($this->_dbType === null) {
			$exprops[] = "\0$cn\0_dbType";
		}
		if ($this->_property === null) {
			$exprops[] = "\0$cn\0_property";
		}
		if ($this->_nullValue === null) {
			$exprops[] = "\0$cn\0_nullValue";
		}
		if ($this->_mode === null) {
			$exprops[] = "\0$cn\0_mode";
		}
		if ($this->_size === null) {
			$exprops[] = "\0$cn\0_size";
		}
		if ($this->_numericScale === null) {
			$exprops[] = "\0$cn\0_numericScale";
		}
	}
}
