<?php

/**
 * TResultProperty class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Configuration;

use Prado\Collections\TList;
use Prado\Data\SqlMap\DataMapper\TPropertyAccess;
use Prado\Prado;
use Prado\TComponentReflection;
use Prado\TPropertyValue;

/**
 * TResultProperty corresponds a <property> tags inside a <resultMap> tag.
 *
 * The {@see NullValue setNullValue()} attribute can be set to any valid
 * value (based on property type). The {@see NullValue setNullValue()} attribute
 * is used to specify an outgoing null value replacement. What this means is
 * that when a null value is detected in the result, the corresponding value of
 * the {@see NullValue getNullValue()} will be used instead.
 *
 * The {@see Select setSelect()} property is used to describe a relationship
 * between objects and to automatically load complex (i.e. user defined)
 * property types. The value of the {@see Select setSelect()} property must be
 * the name of another mapped statement. The value of the database
 * {@see Column setColumn()} that is defined in the same property element as
 * this statement attribute will be passed to the related mapped statement as
 * the parameter. The {@see LazyLoad setLayLoad()} attribute can be specified
 * with the {@see Select setSelect()} .
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
class TResultProperty extends \Prado\TComponent
{
	private $_nullValue;
	private $_propertyName;
	private $_columnName;
	private $_columnIndex = -1;
	private $_notNullColumn;
	private $_nestedResultMapName;
	private $_nestedResultMap;
	private $_valueType;
	private $_typeHandler;
	private $_isLazyLoad = false;
	private $_select;
	private $_isId = false;
	private $_isCollection = false;
	private $_columnPrefix;
	private $_jdbcType;

	public const LIST_TYPE = 0;
	public const ARRAY_TYPE = 1;

	/**
	 * Initializes a result property.
	 *
	 * The optional result map parameter is retained for backward compatibility.
	 * @param ?TResultMap $resultMap legacy containing result map.
	 * @phpstan-ignore constructor.unusedParameter (kept for callers that pass the containing result map)
	 */
	public function __construct($resultMap = null)
	{
		parent::__construct();
	}

	/**
	 * @return mixed null value replacement.
	 */
	public function getNullValue()
	{
		return $this->_nullValue;
	}

	/**
	 * @param mixed $value null value replacement.
	 */
	public function setNullValue($value)
	{
		$this->_nullValue = $value;
	}

	/**
	 * @return string name of a property of the result object that will be set to.
	 */
	public function getProperty()
	{
		return $this->_propertyName;
	}

	/**
	 * @param string $value name of a property of the result object that will be set to.
	 */
	public function setProperty($value)
	{
		$this->_propertyName = $value;
	}

	/**
	 * @return string name of the column in the result set from which the value
	 * will be used to populate the property.
	 */
	public function getColumn()
	{
		return $this->_columnName;
	}

	/**
	 * @param string $value name of the column in the result set from which the value
	 * will be used to populate the property.
	 */
	public function setColumn($value)
	{
		$this->_columnName = $value;
	}

	/**
	 * @return int index of the column in the ResultSet from which the value will
	 * be used to populate the object property
	 */
	public function getColumnIndex()
	{
		return $this->_columnIndex;
	}

	/**
	 * @param int $value index of the column in the ResultSet from which the value will
	 * be used to populate the object property
	 */
	public function setColumnIndex($value)
	{
		$this->_columnIndex = TPropertyValue::ensureInteger($value);
	}

	/**
	 * @return string ID of another <resultMap> used to fill the property.
	 */
	public function getResultMapping()
	{
		return $this->_nestedResultMapName;
	}

	/**
	 * @param string $value ID of another <resultMap> used to fill the property.
	 */
	public function setResultMapping($value)
	{
		$this->_nestedResultMapName = $value;
	}

	/**
	 * @return TResultMap nested result map.
	 */
	public function getNestedResultMap()
	{
		return $this->_nestedResultMap;
	}

	/**
	 * @param TResultMap $value nested result map.
	 */
	public function setNestedResultMap($value)
	{
		$this->_nestedResultMap = $value;
	}

	/**
	 * @return string property type of the object property to be set.
	 */
	public function getType()
	{
		return $this->_valueType;
	}

	/**
	 * @param string $value property type of the object property to be set.
	 */
	public function setType($value)
	{
		$this->_valueType = $value;
	}

	/**
	 * @return string custom type handler class name (may use namespace).
	 */
	public function getTypeHandler()
	{
		return $this->_typeHandler;
	}

	/**
	 * @param string $value custom type handler class name (may use namespace).
	 */
	public function setTypeHandler($value)
	{
		$this->_typeHandler = $value;
	}

	/**
	 * @return string name of another mapped statement
	 */
	public function getSelect()
	{
		return $this->_select;
	}

	/**
	 * The select property is used to describe a relationship between objects
	 * and to automatically load complex (i.e. user defined) property types.
	 * @param string $value name of another mapped statement.
	 */
	public function setSelect($value)
	{
		$this->_select = $value;
	}

	/**
	 * @return bool indicate whether or not the select statement's results should be lazy loaded
	 */
	public function getLazyLoad()
	{
		return $this->_isLazyLoad;
	}

	/**
	 * @param bool $value indicate whether or not the select statement's results should be lazy loaded
	 */
	public function setLazyLoad($value)
	{
		$this->_isLazyLoad = TPropertyValue::ensureBoolean($value);
	}

	/**
	 * @return ?string the type of the property, the same as {@see getType}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getJavaType()
	{
		return $this->getType();
	}

	/**
	 * Sets the type of the property by its MyBatis attribute name.
	 * @param string $value the type of the property, the same as {@see setType}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setJavaType($value)
	{
		$this->setType($value);
	}

	/**
	 * @return ?string the JDBC type of the column.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getJdbcType()
	{
		return $this->_jdbcType;
	}

	/**
	 * @return ?string the `dbType` attribute, the same as {@see getJdbcType JdbcType}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getDbType()
	{
		return $this->getJdbcType();
	}

	/**
	 * @param string $value the `dbType` attribute, the same as {@see setJdbcType JdbcType}. It is stored and has no effect.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setDbType($value)
	{
		$this->setJdbcType($value);
	}

	/**
	 * The JDBC type is stored for MyBatis mapper files. Result values convert by {@see getType Type}.
	 * @param string $value the JDBC type of the column.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setJdbcType($value)
	{
		$this->_jdbcType = $value;
	}

	/**
	 * @return ?string name of the nested result map, the same as {@see getResultMapping}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getResultMap()
	{
		return $this->getResultMapping();
	}

	/**
	 * Sets the nested result map by its MyBatis attribute name.
	 * @param string $value name of the nested result map, the same as {@see setResultMapping}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setResultMap($value)
	{
		$this->setResultMapping($value);
	}

	/**
	 * @return bool whether the column identifies the result object, as an `<id>` or `<idArg>` element does.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getIsId()
	{
		return $this->_isId;
	}

	/**
	 * The id columns of a result map group the rows of a joined `<collection>` into one result object.
	 * @param bool|string $value whether the column identifies the result object.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setIsId($value)
	{
		$this->_isId = TPropertyValue::ensureBoolean($value);
	}

	/**
	 * @return bool whether the property holds a collection, as a `<collection>` element declares.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getIsCollection()
	{
		return $this->_isCollection;
	}

	/**
	 * @param bool|string $value whether the property holds a collection.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setIsCollection($value)
	{
		$this->_isCollection = TPropertyValue::ensureBoolean($value);
	}

	/**
	 * @return ?string prefix of the columns that the nested result map reads.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getColumnPrefix()
	{
		return $this->_columnPrefix;
	}

	/**
	 * A nested result map with a column prefix reads the column `prefix + column`
	 * for each of its `column` attributes.
	 * @param string $value prefix of the columns that the nested result map reads.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setColumnPrefix($value)
	{
		$this->_columnPrefix = $value;
	}

	/**
	 * @return string `lazy` when the property loads on first access, `eager` otherwise.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getFetchType()
	{
		return $this->getLazyLoad() ? 'lazy' : 'eager';
	}

	/**
	 * Sets {@see setLazyLoad LazyLoad} by its MyBatis attribute name.
	 * @param string $value `lazy` or `eager`.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setFetchType($value)
	{
		$this->setLazyLoad(strtolower((string) $value) === 'lazy');
	}

	/**
	 * @return ?string the columns of the MyBatis `notNullColumn` attribute, comma separated.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getNotNullColumn()
	{
		return $this->_notNullColumn;
	}

	/**
	 * @param string $value columns, comma separated. The nested result map of
	 * this property creates an object only for a row in which one of these
	 * columns is not null. The {@see getColumnPrefix ColumnPrefix} applies to the names.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setNotNullColumn($value)
	{
		$this->_notNullColumn = ($value === null || $value === '') ? null : (string) $value;
	}

	/**
	 * Checks the `notNullColumn` rule against a nested row.
	 * @param array $nestedRow the row of {@see getNestedRow}.
	 * @return bool false when the property has a `notNullColumn` and every one
	 * of its columns is null or absent in the row; true otherwise.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function acceptsNestedRow($nestedRow)
	{
		if ($this->_notNullColumn === null) {
			return true;
		}
		$lower = array_change_key_case($nestedRow, CASE_LOWER);
		foreach (explode(',', $this->_notNullColumn) as $column) {
			if (($lower[strtolower(trim($column))] ?? null) !== null) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Returns the row that the nested result map of this property reads.
	 * @param array $row result set row.
	 * @return array the row, or with a {@see getColumnPrefix ColumnPrefix} the
	 * columns that start with the prefix, indexed by the column name without it.
	 * The prefix matches without regard to case.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getNestedRow($row)
	{
		$prefix = (string) $this->_columnPrefix;
		if ($prefix === '') {
			return $row;
		}
		$length = strlen($prefix);
		$nested = [];
		foreach ($row as $key => $value) {
			if (is_string($key) && strncasecmp($key, $prefix, $length) === 0) {
				$nested[substr($key, $length)] = $value;
			}
		}
		return $nested;
	}

	/**
	 * Gets the value for the current property, converts to applicable type if necessary.
	 * @param \Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandlerRegistry $registry type handler registry
	 * @param array $row result row
	 * @return mixed property value.
	 */
	public function getPropertyValue($registry, $row)
	{
		$value = null;
		$index = $this->getColumnIndex();
		$name = (string) $this->getColumn();
		$found = false;
		if (isset($row[$name])) {
			$value = $this->getTypedValue($registry, $row[$name]);
		} else {
			// Case-insensitive fallback for drivers that return column names in a
			// different case than the SQL source (e.g. pdo_oci returns ACCOUNT_ID
			// and pdo_pgsql returns account_id when the query says Account_Id).
			$nameLower = strtolower((string) $name);
			foreach ($row as $key => $val) {
				if (strtolower((string) $key) === $nameLower) {
					$value = $this->getTypedValue($registry, $val);
					$found = true;
					break;
				}
			}
			// The zero-based column position applies when the row has no column of the name.
			if (!$found && $index >= 0 && ($name === null || $name === '' || !array_key_exists($name, $row))) {
				$values = array_values($row);
				if (isset($values[$index])) {
					$value = $this->getTypedValue($registry, $values[$index]);
				}
			}
		}
		if (($value === null) && ($this->getNullValue() !== null)) {
			$value = $this->getTypedValue($registry, $this->getNullValue());
		}
		return $value;
	}

	/**
	 * @param \Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandlerRegistry $registry type handler registry
	 * @param mixed $value raw property value
	 * @return mixed property value casted to specific type.
	 */
	protected function getTypedValue($registry, $value)
	{
		if (($handler = $this->createTypeHandler($registry)) !== null) {
			return $handler->getResult($value);
		} else {
			return $registry->convertToType($this->getType(), $value);
		}
	}

	/**
	 * Create type handler from {@see Type setType()} or {@see TypeHandler setTypeHandler}.
	 * @param \Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandlerRegistry $registry type handler registry
	 * @return \Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandler type handler.
	 */
	protected function createTypeHandler($registry)
	{
		$type = $this->getTypeHandler() ? $this->getTypeHandler() : $this->getType();
		$handler = $registry->getTypeHandler($type, $this->getDbType());
		if ($handler === null && $this->getTypeHandler()) {
			$handler = Prado::createComponent($type);
		}
		return $handler;
	}

	/**
	 * Determines if the type is an instance of \ArrayAccess, TList or an array.
	 * @return int TResultProperty::LIST_TYPE or TResultProperty::ARRAY_TYPE
	 */
	protected function getPropertyValueType()
	{
		if (class_exists($type = $this->getType(), false)) { //NO force autoloading
			if (is_a($type, TList::class, true)) {
				return self::LIST_TYPE;
			}
			$class = TComponentReflection::getReflectionClassByType($type);
			if ($class?->implementsInterface('ArrayAccess')) {
				return self::ARRAY_TYPE;
			}
		}
		if (strtolower($type) == 'array') {
			return self::ARRAY_TYPE;
		}
		return self::LIST_TYPE;
	}

	/**
	 * Returns true if the result property {@see Type getType()} is of TList type
	 * or that the actual result object is an instance of TList.
	 * @param object $target result object
	 * @return bool true if the result object is an instance of TList
	 */
	public function instanceOfListType($target)
	{
		if ($this->getType() === null) {
			return  TPropertyAccess::get($target, $this->getProperty()) instanceof TList;
		}
		return $this->getPropertyValueType() == self::LIST_TYPE;
	}

	/**
	 * Returns true if the result property {@see Type getType()} is of \ArrayAccess
	 * or that the actual result object is an array or implements \ArrayAccess
	 * @param object $target result object
	 * @return bool true if the result object is an instance of \ArrayAccess or is an array.
	 */
	public function instanceOfArrayType($target)
	{
		if ($this->getType() === null) {
			$prop = TPropertyAccess::get($target, $this->getProperty());
			if (is_object($prop)) {
				return $prop instanceof \ArrayAccess;
			}
			return is_array($prop);
		}
		return $this->getPropertyValueType() == self::ARRAY_TYPE;
	}

	protected function _getZappableSleepProps(&$exprops)
	{
		parent::_getZappableSleepProps($exprops);
		$cn = __CLASS__;
		if ($this->_nullValue === null) {
			$exprops[] = "\0$cn\0_nullValue";
		}
		if ($this->_propertyName === null) {
			$exprops[] = "\0$cn\0_propertyName";
		}
		if ($this->_columnName === null) {
			$exprops[] = "\0$cn\0_columnName";
		}
		if ($this->_columnIndex == -1) {
			$exprops[] = "\0$cn\0_columnIndex";
		}
		if ($this->_notNullColumn === null) {
			$exprops[] = "\0$cn\0_notNullColumn";
		}
		if ($this->_nestedResultMapName === null) {
			$exprops[] = "\0$cn\0_nestedResultMapName";
		}
		if ($this->_nestedResultMap === null) {
			$exprops[] = "\0$cn\0_nestedResultMap";
		}
		if ($this->_valueType === null) {
			$exprops[] = "\0$cn\0_valueType";
		}
		if ($this->_typeHandler === null) {
			$exprops[] = "\0$cn\0_typeHandler";
		}
		if ($this->_isLazyLoad === false) {
			$exprops[] = "\0$cn\0_isLazyLoad";
		}
		if ($this->_select === null) {
			$exprops[] = "\0$cn\0_select";
		}
		if ($this->_isId === false) {
			$exprops[] = "\0$cn\0_isId";
		}
		if ($this->_isCollection === false) {
			$exprops[] = "\0$cn\0_isCollection";
		}
		if ($this->_columnPrefix === null) {
			$exprops[] = "\0$cn\0_columnPrefix";
		}
		if ($this->_jdbcType === null) {
			$exprops[] = "\0$cn\0_jdbcType";
		}
	}
}
