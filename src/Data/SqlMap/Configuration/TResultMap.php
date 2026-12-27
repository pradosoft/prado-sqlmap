<?php

/**
 * TResultMap class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Configuration;

use Prado\Collections\TMap;
use Prado\Data\SqlMap\DataMapper\TSqlMapException;
use Prado\TPropertyValue;

/**
 * TResultMap corresponds to <resultMap> mapping tag.
 *
 * A TResultMap lets you control how data is extracted from the result of a
 * query, and how the columns are mapped to object properties. A TResultMap
 * can describe the column type, a null value replacement, and complex property
 * mappings including Collections.
 *
 * The <resultMap> can contain any number of property mappings that map object
 * properties to the columns of a result element. The property mappings are
 * applied, and the columns are read, in the order that they are defined.
 * Maintaining the element order ensures consistent results between different
 * drivers and providers.
 *
 * The {@see Class setClass()} property must be a PHP class object or array instance.
 *
 * The optional {@see Extends setExtends()} attribute can be set to the ID of
 * another <resultMap> upon which to base this <resultMap>. All properties of the
 * "parent" <resultMap> will be included as part of this <resultMap>, and values
 * from the "parent" <resultMap> are set before any values specified by this <resultMap>.
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
class TResultMap extends \Prado\TComponent
{
	private $_columns;
	private $_class;
	private $_extends;
	private $_groupBy;
	private $_discriminator;
	private $_ID;
	private $_autoMapping;
	private $_constructorArgs = [];

	/**
	 * Initialize the columns collection.
	 */
	public function __construct()
	{
		$this->_columns = new TMap();
		parent::__construct();
	}

	/**
	 * @return string a unique identifier for the <resultMap>.
	 */
	public function getID()
	{
		return $this->_ID;
	}

	/**
	 * @param string $value a unique identifier for the <resultMap>.
	 */
	public function setID($value)
	{
		$this->_ID = $value;
	}

	/**
	 * @return string result class name.
	 */
	public function getClass()
	{
		return $this->_class;
	}

	/**
	 * @param string $value result class name.
	 */
	public function setClass($value)
	{
		$this->_class = $value;
	}

	/**
	 * @return TMap result columns.
	 */
	public function getColumns()
	{
		return $this->_columns;
	}

	/**
	 * @return string result map extends another result map.
	 */
	public function getExtends()
	{
		return $this->_extends;
	}

	/**
	 * @param string $value result map extends another result map.
	 */
	public function setExtends($value)
	{
		$this->_extends = $value;
	}

	/**
	 * @return string result map groups by.
	 */
	public function getGroupBy()
	{
		return $this->_groupBy;
	}

	/**
	 * @param string $value result map group by
	 */
	public function setGroupBy($value)
	{
		$this->_groupBy = $value;
	}

	/**
	 * @return TDiscriminator result class discriminator.
	 */
	public function getDiscriminator()
	{
		return $this->_discriminator;
	}

	/**
	 * @param TDiscriminator $value result class discriminator.
	 */
	public function setDiscriminator(TDiscriminator $value)
	{
		$this->_discriminator = $value;
	}

	/**
	 * Add a TResultProperty to result mapping.
	 * @param TResultProperty $property result property.
	 */
	public function addResultProperty(TResultProperty $property)
	{
		$this->_columns[$property->getProperty()] = $property;
	}

	/**
	 * @return string result class name, the same as {@see getClass}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getType()
	{
		return $this->getClass();
	}

	/**
	 * Sets the result class by its MyBatis attribute name.
	 * @param string $value result class name, the same as {@see setClass}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setType($value)
	{
		$this->setClass($value);
	}

	/**
	 * @return ?bool whether columns without a `<result>` map to the property of
	 * the same name. Null is the `autoMappingBehavior` setting of the manager.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getAutoMapping()
	{
		return $this->_autoMapping;
	}

	/**
	 * @param null|bool|string $value whether columns without a `<result>` map to
	 * the property of the same name.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setAutoMapping($value)
	{
		$this->_autoMapping = ($value === null || $value === '') ? null : TPropertyValue::ensureBoolean($value);
	}

	/**
	 * @return TResultProperty[] constructor arguments in declaration order.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getConstructorArgs()
	{
		return $this->_constructorArgs;
	}

	/**
	 * Adds a constructor argument, from an `<idArg>` or `<arg>` element of `<constructor>`.
	 * An argument with a property name is passed to the constructor by that name.
	 * An argument without one is passed by position.
	 * @param TResultProperty $property column mapping of the argument.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function addConstructorArg(TResultProperty $property)
	{
		$this->_constructorArgs[] = $property;
	}

	/**
	 * @return string[] the columns of the `<id>` results and `<idArg>` constructor arguments.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getIdColumns()
	{
		$columns = [];
		foreach ($this->_constructorArgs as $property) {
			if ($property->getIsId() && (string) $property->getColumn() !== '') {
				$columns[] = $property->getColumn();
			}
		}
		foreach ($this->_columns as $property) {
			if ($property->getIsId() && (string) $property->getColumn() !== '') {
				$columns[] = $property->getColumn();
			}
		}
		return $columns;
	}

	/**
	 * Create a new instance of the class of this result map.
	 * A result map with constructor arguments passes the mapped column values of
	 * the row to the constructor.
	 * @param \Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandlerRegistry $registry type handler registry
	 * @param ?array $row result set row, for the constructor arguments.
	 * @return mixed new result object.
	 */
	public function createInstanceOfResult($registry, $row = null)
	{
		$handler = $registry->getTypeHandler($this->getClass());
		$handlerClass = $handler !== null ? $handler::class : 'null';
		try {
			if ($handler !== null) {
				return $handler->createNewInstance();
			} elseif (count($this->_constructorArgs) > 0 && $row !== null) {
				$arguments = [];
				foreach ($this->_constructorArgs as $property) {
					$value = $property->getPropertyValue($registry, $row);
					if ((string) $property->getProperty() !== '') {
						$arguments[$property->getProperty()] = $value;
					} else {
						$arguments[] = $value;
					}
				}
				return $registry->createInstanceOf($this->getClass(), $arguments);
			} else {
				return $registry->createInstanceOf($this->getClass());
			}
		} catch (TSqlMapException) {
			throw new TSqlMapException(
				'sqlmap_unable_to_create_new_instance',
				$this->getClass(),
				$handlerClass,
				$this->getID()
			);
		}
	}

	/**
	 * Result sub-mappings using the discriminiator column.
	 * @param \Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandlerRegistry $registry type handler registry
	 * @param array $row row data.
	 * @return TResultMap result sub-map.
	 */
	public function resolveSubMap($registry, $row)
	{
		$subMap = $this;
		if (($disc = $this->getDiscriminator()) !== null) {
			$value = $disc->getMapping()->getPropertyValue($registry, $row);
			$subMap = $disc->getSubMap((string) $value);

			if ($subMap === null) {
				$subMap = $this;
			} elseif ($subMap !== $this) {
				$subMap = $subMap->resolveSubMap($registry, $row);
			}
		}
		return $subMap;
	}
}
