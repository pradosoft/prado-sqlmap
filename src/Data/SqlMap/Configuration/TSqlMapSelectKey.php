<?php

/**
 * TSqlMapStatement, TSqlMapInsert, TSqlMapUpdate, TSqlMapDelete,
 * TSqlMapSelect and TSqlMapSelectKey classes file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Configuration;

use Prado\Data\SqlMap\DataMapper\TSqlMapConfigurationException;

/**
 * TSqlMapSelect corresponds to the <selectKey> element.
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
class TSqlMapSelectKey extends TSqlMapStatement
{
	private $_type = 'post';
	private $_property;

	/**
	 * @return string select generated key type, 'post' or 'pre'.
	 */
	public function getType()
	{
		return $this->_type;
	}

	/**
	 * @param string $value select generated key type, 'post' or 'pre'.
	 */
	public function setType($value)
	{
		$this->_type = strtolower($value) == 'post' ? 'post' : 'pre';
	}

	/**
	 * @return string property name for the generated key.
	 */
	public function getProperty()
	{
		return $this->_property;
	}

	/**
	 * @param string $value property name for the generated key.
	 */
	public function setProperty($value)
	{
		$this->_property = $value;
	}

	/**
	 * @return string the property of the parameter object that receives the key,
	 * the same as {@see getProperty}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getKeyProperty()
	{
		return $this->getProperty();
	}

	/**
	 * Sets the key property by its MyBatis attribute name.
	 * @param string $value the property of the parameter object that receives the
	 * key, the same as {@see setProperty}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setKeyProperty($value)
	{
		$this->setProperty($value);
	}

	/**
	 * @return string `BEFORE` when the key statement runs before the insert, `AFTER` otherwise.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getOrder()
	{
		return $this->getIsAfter() ? 'AFTER' : 'BEFORE';
	}

	/**
	 * Sets when the key statement runs by its MyBatis attribute name.
	 * `BEFORE` is the type `pre` and `AFTER` is the type `post`.
	 * @param string $value `BEFORE` or `AFTER`.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setOrder($value)
	{
		$this->setType(strtoupper((string) $value) === 'BEFORE' ? 'pre' : 'post');
	}

	/**
	 * @param mixed $value
	 * @throws TSqlMapConfigurationException extends is unsupported.
	 */
	public function setExtends($value)
	{
		throw new TSqlMapConfigurationException('sqlmap_can_not_extend_select_key');
	}

	/**
	 * @return bool true if key is generated after insert command, false otherwise.
	 */
	public function getIsAfter()
	{
		return $this->_type == 'post';
	}
}
