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

use Prado\TPropertyValue;
use Prado\Data\SqlMap\TSqlMapManager;
use Prado\Data\SqlMap\Statements\TStaticSql;
use Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandlerRegistry;

/**
 * TSqlMapStatement class corresponds to <statement> element.
 *
 * Mapped Statements can hold any SQL statement and can use Parameter Maps
 * and Result Maps for input and output.
 *
 * The <statement> element is a general "catch all" element that can be used
 * for any type of SQL statement. Generally it is a good idea to use one of the
 * more specific statement-type elements. The more specific elements provided
 * better error-checking and even more functionality. (For example, the insert
 * statement can return a database-generated key.)
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
class TSqlMapStatement extends \Prado\TComponent
{
	private $_parameterMapName;
	private $_parameterMap;
	private $_parameterClassName;
	private $_resultMapName;
	private $_resultMap;
	private $_resultClassName;
	private $_cacheModelName;
	private $_SQL;
	private $_listClass;
	private $_extendStatement;
	private $_cache;
	private $_ID;
	private $_options = [];

	/**
	 * @return string name for this statement, unique to each sql map manager.
	 */
	public function getID()
	{
		return $this->_ID;
	}

	/**
	 * @param string $value name for this statement, which must be unique for each sql map manager.
	 */
	public function setID($value)
	{
		$this->_ID = $value;
	}

	/**
	 * @return string name of a parameter map.
	 */
	public function getParameterMap()
	{
		return $this->_parameterMapName;
	}

	/**
	 * A Parameter Map defines an ordered list of values that match up with
	 * the "?" placeholders of a standard, parameterized query statement.
	 * @param string $value parameter map name.
	 */
	public function setParameterMap($value)
	{
		$this->_parameterMapName = $value;
	}

	/**
	 * @return string parameter class name.
	 */
	public function getParameterClass()
	{
		return $this->_parameterClassName;
	}

	/**
	 * If a {@see ParameterMap setParameterMap()} property is not specified,
	 * you may specify a ParameterClass instead and use inline parameters.
	 * The value of the parameterClass attribute can be any existing PHP class name.
	 * @param string $value parameter class name.
	 */
	public function setParameterClass($value)
	{
		$this->_parameterClassName = $value;
	}

	/**
	 * @return string result map name.
	 */
	public function getResultMap()
	{
		return $this->_resultMapName;
	}

	/**
	 * A Result Map lets you control how data is extracted from the result of a
	 * query, and how the columns are mapped to object properties.
	 * @param string $value result map name.
	 */
	public function setResultMap($value)
	{
		$this->_resultMapName = $value;
	}

	/**
	 * @return string result class name.
	 */
	public function getResultClass()
	{
		return $this->_resultClassName;
	}

	/**
	 * If a {@see ResultMap setResultMap()} is not specified, you may specify a
	 * ResultClass instead. The value of the ResultClass property can be the
	 * name of a PHP class or primitives like integer, string, or array. The
	 * class specified will be automatically mapped to the columns in the
	 * result, based on the result metadata.
	 * @param string $value result class name.
	 */
	public function setResultClass($value)
	{
		$this->_resultClassName = $value;
	}

	/**
	 * @return string cache mode name.
	 */
	public function getCacheModel()
	{
		return $this->_cacheModelName;
	}

	/**
	 * @param string $value cache mode name.
	 */
	public function setCacheModel($value)
	{
		$this->_cacheModelName = $value;
	}

	/**
	 * @return TSqlMapCacheModel cache implementation instance for this statement.
	 */
	public function getCache()
	{
		return $this->_cache;
	}

	/**
	 * @param TSqlMapCacheModel $value cache implementation instance for this statement.
	 */
	public function setCache($value)
	{
		$this->_cache = $value;
	}

	/**
	 * @return TStaticSql sql text container.
	 */
	public function getSqlText()
	{
		return $this->_SQL;
	}

	/**
	 * @param TStaticSql $value sql text container.
	 */
	public function setSqlText($value)
	{
		$this->_SQL = $value;
	}

	/**
	 * @return string name of a PHP class that implements \ArrayAccess.
	 */
	public function getListClass()
	{
		return $this->_listClass;
	}

	/**
	 * An \ArrayAccess class can be specified to handle the type of objects in the collection.
	 * @param string $value name of a PHP class that implements \ArrayAccess.
	 */
	public function setListClass($value)
	{
		$this->_listClass = $value;
	}

	/**
	 * @return string another statement element name.
	 */
	public function getExtends()
	{
		return $this->_extendStatement;
	}

	/**
	 * @param string $value name of another statement element to extend.
	 */
	public function setExtends($value)
	{
		$this->_extendStatement = $value;
	}

	/**
	 * @return string parameter class name, the same as {@see getParameterClass}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getParameterType()
	{
		return $this->getParameterClass();
	}

	/**
	 * Sets the parameter class by its MyBatis attribute name.
	 * @param string $value parameter class name, the same as {@see setParameterClass}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setParameterType($value)
	{
		$this->setParameterClass($value);
	}

	/**
	 * @return string result class name, the same as {@see getResultClass}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getResultType()
	{
		return $this->getResultClass();
	}

	/**
	 * Sets the result class by its MyBatis attribute name.
	 * @param string $value result class name, the same as {@see setResultClass}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setResultType($value)
	{
		$this->setResultClass($value);
	}

	/**
	 * @return ?string the database id this statement is defined for, null for every database.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getDatabaseId()
	{
		return $this->_options['databaseId'] ?? null;
	}

	/**
	 * A statement with a database id loads only when the id equals
	 * {@see \Prado\Data\SqlMap\TSqlMapManager::getDatabaseId()}. It replaces a
	 * statement of the same ID that has no database id.
	 * @param string $value the database id this statement is defined for.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setDatabaseId($value)
	{
		$this->setOption('databaseId', $value);
	}

	/**
	 * @return ?bool whether a select statement uses the `<cache>` of its mapper.
	 * Null is the default, which is true.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getUseCache()
	{
		return $this->_options['useCache'] ?? null;
	}

	/**
	 * @param bool|string $value whether a select statement uses the `<cache>` of its mapper.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setUseCache($value)
	{
		$this->setOption('useCache', TPropertyValue::ensureBoolean($value));
	}

	/**
	 * @return ?bool whether an insert, update, or delete statement flushes the
	 * `<cache>` of its mapper. Null is the default, which is true.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getFlushCache()
	{
		return $this->_options['flushCache'] ?? null;
	}

	/**
	 * @param bool|string $value whether an insert, update, or delete statement
	 * flushes the `<cache>` of its mapper.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setFlushCache($value)
	{
		$this->setOption('flushCache', TPropertyValue::ensureBoolean($value));
	}

	/**
	 * @return ?bool whether an insert statement returns the key generated by the
	 * database. Null is the `useGeneratedKeys` setting of the manager.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getUseGeneratedKeys()
	{
		return $this->_options['useGeneratedKeys'] ?? null;
	}

	/**
	 * An insert statement that uses generated keys reads the last insert ID of
	 * the connection after it executes. The ID is the return value of the insert
	 * and is set on {@see getKeyProperty KeyProperty} of the parameter object.
	 * @param bool|string $value whether an insert statement returns the key generated by the database.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setUseGeneratedKeys($value)
	{
		$this->setOption('useGeneratedKeys', TPropertyValue::ensureBoolean($value));
	}

	/**
	 * @return ?string the property of the parameter object that receives the generated key.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getKeyProperty()
	{
		return $this->_options['keyProperty'] ?? null;
	}

	/**
	 * @param string $value the property of the parameter object that receives the generated key.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setKeyProperty($value)
	{
		$this->setOption('keyProperty', $value);
	}

	/**
	 * @return ?string the key column, or the sequence name for a driver that reads
	 * the generated key from a sequence.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getKeyColumn()
	{
		return $this->_options['keyColumn'] ?? null;
	}

	/**
	 * @param string $value the key column, or the sequence name for a driver that
	 * reads the generated key from a sequence.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setKeyColumn($value)
	{
		$this->setOption('keyColumn', $value);
	}

	/**
	 * Reads a MyBatis statement attribute that this package stores without effect:
	 * `timeout`, `fetchSize`, `statementType`, `resultSetType`, `resultOrdered`,
	 * `resultSets`, `lang`.
	 * @param string $name attribute name.
	 * @return ?string attribute value, null when the attribute is not set.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getOption($name)
	{
		return $this->_options[$name] ?? null;
	}

	/**
	 * @param string $name attribute name.
	 * @param mixed $value attribute value. Null and the empty string remove the attribute.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setOption($name, $value)
	{
		if ($value === null || $value === '') {
			unset($this->_options[$name]);
		} else {
			$this->_options[$name] = $value;
		}
	}

	/**
	 * @return ?string the iBATIS `remapResults` attribute. It is stored and has no effect.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getRemapResults()
	{
		return $this->getOption('remapResults');
	}

	/**
	 * @param string $value the iBATIS `remapResults` attribute. It is stored and has no effect.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setRemapResults($value)
	{
		$this->setOption('remapResults', $value);
	}

	/**
	 * @return ?string the `timeout` attribute: the execution time limit in seconds.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getTimeout()
	{
		return $this->getOption('timeout');
	}

	/**
	 * @param string $value the `timeout` attribute: the execution time limit in seconds.
	 * See {@see \Prado\Data\SqlMap\Statements\TStatementTimeout}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setTimeout($value)
	{
		$this->setOption('timeout', $value);
	}

	/**
	 * @return ?string the `fetchSize` attribute. It is stored for MyBatis mapper files and has no effect.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getFetchSize()
	{
		return $this->getOption('fetchSize');
	}

	/**
	 * @param string $value the `fetchSize` attribute. It is stored for MyBatis mapper files and has no effect.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setFetchSize($value)
	{
		$this->setOption('fetchSize', $value);
	}

	/**
	 * @return ?string the `statementType` attribute. It is stored for MyBatis mapper files and has no effect.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getStatementType()
	{
		return $this->getOption('statementType');
	}

	/**
	 * @param string $value the `statementType` attribute. It is stored for MyBatis mapper files and has no effect.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setStatementType($value)
	{
		$this->setOption('statementType', $value);
	}

	/**
	 * @return ?string the `resultSetType` attribute. It is stored for MyBatis mapper files and has no effect.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getResultSetType()
	{
		return $this->getOption('resultSetType');
	}

	/**
	 * @param string $value the `resultSetType` attribute. It is stored for MyBatis mapper files and has no effect.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setResultSetType($value)
	{
		$this->setOption('resultSetType', $value);
	}

	/**
	 * @return ?string the `resultOrdered` attribute. It is stored for MyBatis mapper files and has no effect.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getResultOrdered()
	{
		return $this->getOption('resultOrdered');
	}

	/**
	 * @param string $value the `resultOrdered` attribute. It is stored for MyBatis mapper files and has no effect.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setResultOrdered($value)
	{
		$this->setOption('resultOrdered', $value);
	}

	/**
	 * @return ?string the `resultSets` attribute. It is stored for MyBatis mapper files and has no effect.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getResultSets()
	{
		return $this->getOption('resultSets');
	}

	/**
	 * @param string $value the `resultSets` attribute. It is stored for MyBatis mapper files and has no effect.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setResultSets($value)
	{
		$this->setOption('resultSets', $value);
	}

	/**
	 * @return ?string the `lang` attribute. It is stored for MyBatis mapper files and has no effect.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getLang()
	{
		return $this->getOption('lang');
	}

	/**
	 * @param string $value the `lang` attribute. It is stored for MyBatis mapper files and has no effect.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setLang($value)
	{
		$this->setOption('lang', $value);
	}

	/**
	 * @return TResultMap the result map corresponding to the
	 * {@see ResultMap getResultMap()} property.
	 */
	public function resultMap()
	{
		return $this->_resultMap;
	}

	/**
	 * @return TParameterMap the parameter map corresponding to the
	 * {@see ParameterMap getParameterMap()} property.
	 */
	public function parameterMap()
	{
		return $this->_parameterMap;
	}

	/**
	 * @param TParameterMap $map parameter extracted from the sql text.
	 */
	public function setInlineParameterMap($map)
	{
		$this->_parameterMap = $map;
	}

	/**
	 * @param TSqlMapManager $manager initialize the statement, sets the result and parameter maps.
	 */
	public function initialize($manager)
	{
		if ($this->_resultMapName !== null && strlen($this->_resultMapName) > 0) {
			$this->_resultMap = $manager->getResultMap($this->_resultMapName);
			$this->_resultMapName = $this->_resultMap->getID();
		}
		if ($this->_parameterMapName !== null && strlen($this->_parameterMapName) > 0) {
			$this->_parameterMap = $manager->getParameterMap($this->_parameterMapName);
			$this->_parameterMapName = $this->_parameterMap->getID();
		}
	}

	/**
	 * @param TSqlMapTypeHandlerRegistry $registry type handler registry
	 * @return array|\ArrayAccess new instance of list class.
	 */
	public function createInstanceOfListClass($registry)
	{
		$type = $this->getListClass();
		if ($type !== null && strlen($type) > 0) {
			return $this->createInstanceOf($registry, $type);
		}
		return [];
	}

	/**
	 * Create a new instance of a given type.
	 * @param TSqlMapTypeHandlerRegistry $registry type handler registry
	 * @param string $type result class name.
	 * @param array $row result data.
	 * @return mixed result object.
	 */
	protected function createInstanceOf($registry, $type, $row = null)
	{
		$handler = $registry->getTypeHandler($type);
		if ($handler !== null) {
			return $handler->createNewInstance($row);
		} else {
			return $registry->createInstanceOf($type);
		}
	}

	/**
	 * Create a new instance of result class.
	 * @param TSqlMapTypeHandlerRegistry $registry type handler registry
	 * @param array $row result data.
	 * @return mixed result object.
	 */
	public function createInstanceOfResultClass($registry, $row)
	{
		if (strlen($type = $this->getResultClass()) > 0) {
			return $this->createInstanceOf($registry, $type, $row);
		}
	}

	protected function _getZappableSleepProps(&$exprops)
	{
		parent::_getZappableSleepProps($exprops);
		$cn = __CLASS__;
		$exprops[] = "\0$cn\0_resultMap";
		if (!$this->_parameterMapName) {
			$exprops[] = "\0$cn\0_parameterMapName";
		}
		if (!$this->_parameterMap) {
			$exprops[] = "\0$cn\0_parameterMap";
		}
		if (!$this->_parameterClassName) {
			$exprops[] = "\0$cn\0_parameterClassName";
		}
		if (!$this->_resultMapName) {
			$exprops[] = "\0$cn\0_resultMapName";
		}
		if (!$this->_resultClassName) {
			$exprops[] = "\0$cn\0_resultClassName";
		}
		if (!$this->_cacheModelName) {
			$exprops[] = "\0$cn\0_cacheModelName";
		}
		if (!$this->_SQL) {
			$exprops[] = "\0$cn\0_SQL";
		}
		if (!$this->_listClass) {
			$exprops[] = "\0$cn\0_listClass";
		}
		if (!$this->_extendStatement) {
			$exprops[] = "\0$cn\0_extendStatement";
		}
		if (!$this->_cache) {
			$exprops[] = "\0$cn\0_cache";
		}
		if (!$this->_options) {
			$exprops[] = "\0$cn\0_options";
		}
	}
}
