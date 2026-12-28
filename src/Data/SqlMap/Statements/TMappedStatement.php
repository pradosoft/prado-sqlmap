<?php

/**
 * TMappedStatement and related classes.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Statements;

use Prado\Collections\TList;
use Prado\Data\ActiveRecord\TActiveRecord;
use Prado\Data\SqlMap\Configuration\TResultMap;
use Prado\Data\SqlMap\Configuration\TResultProperty;
use Prado\Data\SqlMap\Configuration\TSqlMapInsert;
use Prado\Data\SqlMap\Configuration\TSqlMapStatement;
use Prado\Data\SqlMap\Configuration\TSqlMapSelectKey;
use Prado\Data\SqlMap\DataMapper\TLazyLoadList;
use Prado\Data\SqlMap\DataMapper\TLazyLoadObject;
use Prado\Data\SqlMap\DataMapper\TPropertyAccess;
use Prado\Data\SqlMap\DataMapper\TSqlMapExecutionException;
use Prado\Data\SqlMap\TSqlMapManager;
use Prado\Exceptions\TInvalidDataValueException;

/**
 * TMappedStatement class executes SQL mapped statements. Mapped Statements can
 * hold any SQL statement and use Parameter Maps and Result Maps for input and output.
 *
 * This class is usually instantiated during SQLMap configuration by TSqlDomBuilder.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @since 3.0
 */
class TMappedStatement extends \Prado\TComponent implements IMappedStatement
{
	/**
	 * @var TSqlMapStatement current SQL statement.
	 */
	private $_statement;

	/**
	 * @var TPreparedCommand SQL command prepareer
	 */
	private $_command;

	/**
	 * @var TSqlMapManager sqlmap used by this mapper.
	 */
	private $_manager;

	/**
	 * @var TPostSelectBinding[] post select statement queue.
	 */
	private $_selectQueue = [];

	/**
	 * @var bool true when data is mapped to a particular row.
	 */
	private $_IsRowDataFound = false;

	/**
	 * @var TSqlMapObjectCollectionTree group by object collection tree
	 */
	private $_groupBy;

	/**
	 * @var int select is to query for list.
	 */
	public const QUERY_FOR_LIST = 0;

	/**
	 * @var int select is to query for array.
	 */
	public const QUERY_FOR_ARRAY = 1;

	/**
	 * @var int select is to query for object.
	 */
	public const QUERY_FOR_OBJECT = 2;

	/**
	 * @return string Name used to identify the TMappedStatement amongst the others.
	 * This the name of the SQL statement by default.
	 */
	public function getID()
	{
		return $this->_statement->getID();
	}

	/**
	 * @return TSqlMapStatement The SQL statement used by this MappedStatement
	 */
	public function getStatement()
	{
		return $this->_statement;
	}

	/**
	 * @return TSqlMapManager The SqlMap used by this MappedStatement
	 */
	public function getManager()
	{
		return $this->_manager;
	}

	/**
	 * @return TPreparedCommand command to prepare SQL statements.
	 */
	public function getCommand()
	{
		return $this->_command;
	}

	/**
	 * Empty the group by results cache.
	 */
	protected function initialGroupByResults()
	{
		$this->_groupBy = new TSqlMapObjectCollectionTree();
	}

	/**
	 * Creates a new mapped statement.
	 * @param TSqlMapManager $sqlMap an sqlmap.
	 * @param TSqlMapStatement $statement An SQL statement.
	 */
	public function __construct(TSqlMapManager $sqlMap, TSqlMapStatement $statement)
	{
		$this->_manager = $sqlMap;
		$this->_statement = $statement;
		$this->_command = new TPreparedCommand();
		$this->initialGroupByResults();
		parent::__construct();
	}

	public function getSqlString()
	{
		$sqlText = $this->getStatement()->getSqlText();
		if ($sqlText instanceof TDynamicSql) {
			return $sqlText->createPreparedStatement(null, $this->getManager()->getDatabaseId())->getPreparedSql();
		}
		return $sqlText->getPreparedStatement()->getPreparedSql();
	}

	/**
	 * Execute SQL Query with limits.
	 * @param \Prado\Data\TDbConnection $connection database connection
	 * @param \Prado\Data\TDbCommand $command
	 * @param int $max The maximum number of rows to return.
	 * @param int $skip The number of rows to skip over.
	 * @throws TSqlMapExecutionException if execution error or false record set.
	 * @return mixed record set if applicable.
	 */
	protected function executeSQLQueryLimit($connection, $command, $max, $skip)
	{
		if ($max > -1 || $skip > -1) {
			$maxStr = $max > 0 ? ' LIMIT ' . $max : '';
			$skipStr = $skip > 0 ? ' OFFSET ' . $skip : '';
			$command->setText($command->getText() . $maxStr . $skipStr);
		}
		$connection->setActive(true);
		return $command->query();
	}

	/**
	 * Executes the SQL and returns a List of result objects.
	 * @param \Prado\Data\TDbConnection $connection database connection
	 * @param mixed $parameter The object used to set the parameters in the SQL.
	 * @param null|object $result result collection object.
	 * @param int $skip The number of rows to skip over.
	 * @param int $max The maximum number of rows to return.
	 * @param null|callable $delegate row delegate handler
	 * @return array a list of result objects
	 * @see executeQueryForList()
	 */
	public function executeQueryForList($connection, $parameter, $result = null, $skip = -1, $max = -1, $delegate = null)
	{
		$sql = $this->_command->create($this->_manager, $connection, $this->_statement, $parameter, $skip, $max);
		$outputs = $this->_command->takeOutputParameters();
		if ($outputs === null || $outputs->getStrategy() === TOutputParameters::ROW) {
			return $this->runQueryForList($connection, $parameter, $sql, $result, $delegate);
		}
		$outputs->prepare($connection);
		$list = $this->runQueryForList($connection, $parameter, $sql, $result, $delegate);
		$outputs->apply($connection, $this->_manager->getTypeHandlers(), $parameter);
		return $list;
	}

	/**
	 * Executes the SQL and returns a List of result objects.
	 *
	 * This method should only be called by internal developers, consider using
	 * <tt>executeQueryForList()</tt> first.
	 *
	 * @param \Prado\Data\TDbConnection $connection database connection
	 * @param mixed $parameter The object used to set the parameters in the SQL.
	 * @param \Prado\Data\TDbCommand $sql SQL string and subsititution parameters.
	 * @param object $result result collection object.
	 * @param null|callable $delegate row delegate handler
	 * @return array a list of result objects
	 * @see executeQueryForList()
	 */
	public function runQueryForList($connection, $parameter, $sql, $result, $delegate = null)
	{
		$registry = $this->getManager()->getTypeHandlers();
		$list = $result instanceof \ArrayAccess ? $result :
							$this->_statement->createInstanceOfListClass($registry);
		$connection->setActive(true);
		$reader = $sql->query();
		if ($delegate !== null) {
			foreach ($reader as $row) {
				$obj = $this->applyResultMap($row);
				$param = new TResultSetListItemParameter($obj, $parameter, $list);
				$this->raiseRowDelegate($delegate, $param);
			}
		} else {
			foreach ($reader as $row) {
				$list[] = $this->applyResultMap($row);
			}
		}

		if (!$this->_groupBy->isEmpty()) {
			$list = $this->_groupBy->collect();
			$this->initialGroupByResults();
		}

		$this->executePostSelect($connection);
		$this->onExecuteQuery($sql);

		return $list;
	}

	/**
	 * Executes the SQL and returns a generator that maps one row for each iteration.
	 * The statement executes when the iteration starts. A statement whose result
	 * map has a `groupBy` or a joined collection reads every row first, because one
	 * result object spans several rows.
	 * @param \Prado\Data\TDbConnection $connection database connection
	 * @param mixed $parameter The object used to set the parameters in the SQL.
	 * @param int $skip The number of rows to skip over.
	 * @param int $max The maximum number of rows to return.
	 * @return \Generator result objects.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function executeQueryForCursor($connection, $parameter, $skip = -1, $max = -1)
	{
		$sql = $this->_command->create($this->_manager, $connection, $this->_statement, $parameter, $skip, $max);
		$connection->setActive(true);
		$reader = $sql->query();
		foreach ($reader as $row) {
			$object = $this->applyResultMap($row);
			if ($this->_groupBy->isEmpty()) {
				$this->executePostSelect($connection);
				yield $object;
			}
		}
		if (!$this->_groupBy->isEmpty()) {
			$list = $this->_groupBy->collect();
			$this->initialGroupByResults();
			$this->executePostSelect($connection);
			yield from $list;
		}
		$this->onExecuteQuery($sql);
	}

	/**
	 * Executes the SQL and returns all rows selected in a map that is keyed on
	 * the property named in the keyProperty parameter.  The value at each key
	 * will be the value of the property specified in the valueProperty parameter.
	 * If valueProperty is null, the entire result object will be entered.
	 * @param \Prado\Data\TDbConnection $connection database connection
	 * @param mixed $parameter The object used to set the parameters in the SQL.
	 * @param string $keyProperty The property of the result object to be used as the key.
	 * @param ?string $valueProperty The property of the result object to be used as the value (or null).
	 * @param int $skip The number of rows to skip over.
	 * @param int $max The maximum number of rows to return.
	 * @param null|callable $delegate row delegate handler
	 * @return array An array of object containing the rows keyed by keyProperty.
	 */
	public function executeQueryForMap($connection, $parameter, $keyProperty, $valueProperty = null, $skip = -1, $max = -1, $delegate = null)
	{
		$sql = $this->_command->create($this->_manager, $connection, $this->_statement, $parameter, $skip, $max);
		return $this->runQueryForMap($connection, $parameter, $sql, $keyProperty, $valueProperty, $delegate);
	}

	/**
	 * Executes the SQL and returns all rows selected in a map that is keyed on
	 * the property named in the keyProperty parameter.  The value at each key
	 * will be the value of the property specified in the valueProperty parameter.
	 * If valueProperty is null, the entire result object will be entered.
	 *
	 * This method should only be called by internal developers, consider using
	 * <tt>executeQueryForMap()</tt> first.
	 *
	 * @param \Prado\Data\TDbConnection $connection database connection
	 * @param mixed $parameter The object used to set the parameters in the SQL.
	 * @param mixed $command
	 * @param string $keyProperty The property of the result object to be used as the key.
	 * @param ?string $valueProperty The property of the result object to be used as the value (or null).
	 * @param ?callable $delegate row delegate, a callback function
	 * @return array An array of object containing the rows keyed by keyProperty.
	 * @see executeQueryForMap()
	 */
	public function runQueryForMap($connection, $parameter, $command, $keyProperty, $valueProperty = null, $delegate = null)
	{
		$map = [];
		$connection->setActive(true);
		$reader = $command->query();
		if ($delegate !== null) {
			foreach ($reader as $row) {
				$obj = $this->applyResultMap($row);
				$key = TPropertyAccess::get($obj, $keyProperty);
				$value = ($valueProperty === null) ? $obj :
							TPropertyAccess::get($obj, $valueProperty);
				$param = new TResultSetMapItemParameter($key, $value, $parameter, $map);
				$this->raiseRowDelegate($delegate, $param);
			}
		} else {
			foreach ($reader as $row) {
				$obj = $this->applyResultMap($row);
				$key = TPropertyAccess::get($obj, $keyProperty);
				$map[$key] = ($valueProperty === null) ? $obj :
								TPropertyAccess::get($obj, $valueProperty);
			}
		}
		$this->onExecuteQuery($command);
		return $map;
	}

	/**
	 * Raises delegate handler.
	 * This method is invoked for each new list item. It is the responsibility
	 * of the handler to add the item to the list.
	 * @param callable $handler to be executed
	 * @param mixed $param event parameter
	 */
	protected function raiseRowDelegate($handler, $param)
	{
		if (is_string($handler) || is_object($handler) && is_callable($handler)) {
			call_user_func($handler, $this, $param);
		} elseif (is_array($handler) && is_callable($handler, true)) {
			// an array: 0 - object, 1 - method name/path
			[$object, $method] = $handler;
			if (is_string($object)) {	// static method call
				call_user_func($handler, $this, $param);
			} else {
				if (($pos = strrpos($method, '.')) !== false) {
					$object = $this->getSubProperty(substr($method, 0, $pos));
					$method = substr($method, $pos + 1);
				}
				$object->$method($this, $param);
			}
		} else {
			throw new TInvalidDataValueException('sqlmap_invalid_delegate', $this->getID(), $handler);
		}
	}

	/**
	 * Executes an SQL statement that returns a single row as an object of the
	 * type of the <tt>$result</tt> passed in as a parameter.
	 * @param \Prado\Data\TDbConnection $connection database connection
	 * @param mixed $parameter The parameter data (object, arrary, primitive) used to set the parameters in the SQL
	 * @param null|mixed $result The result object.
	 * @return object the object.
	 */
	public function executeQueryForObject($connection, $parameter, $result = null)
	{
		$sql = $this->_command->create($this->_manager, $connection, $this->_statement, $parameter);
		$outputs = $this->_command->takeOutputParameters();
		if ($outputs === null || $outputs->getStrategy() === TOutputParameters::ROW) {
			return $this->runQueryForObject($connection, $sql, $result);
		}
		$outputs->prepare($connection);
		$object = $this->runQueryForObject($connection, $sql, $result);
		$outputs->apply($connection, $this->_manager->getTypeHandlers(), $parameter);
		return $object;
	}

	/**
	 * Executes an SQL statement that returns a single row as an object of the
	 * type of the <tt>$result</tt> passed in as a parameter.
	 *
	 * This method should only be called by internal developers, consider using
	 * <tt>executeQueryForObject()</tt> first.
	 *
	 * @param \Prado\Data\TDbConnection $connection database connection
	 * @param \Prado\Data\TDbCommand $command
	 * @param object $result The result object.
	 * @return object the object.
	 * @see executeQueryForObject()
	 */
	public function runQueryForObject($connection, $command, &$result)
	{
		$object = null;
		$connection->setActive(true);
		foreach ($command->query() as $row) {
			$object = $this->applyResultMap($row, $result);
		}

		if (!$this->_groupBy->isEmpty()) {
			$list = $this->_groupBy->collect();
			$this->initialGroupByResults();
			$object = $list[0];
		}

		$this->executePostSelect($connection);
		$this->onExecuteQuery($command);

		return $object;
	}

	/**
	 * Execute an insert statement. Fill the parameter object with the output
	 * parameters if any, also could return the insert generated key.
	 * @param \Prado\Data\TDbConnection $connection database connection
	 * @param mixed $parameter The parameter object used to fill the statement.
	 * @return string the insert generated key.
	 */
	public function executeInsert($connection, $parameter)
	{
		$generatedKey = $this->getPreGeneratedSelectKey($connection, $parameter);

		$command = $this->_command->create($this->_manager, $connection, $this->_statement, $parameter);
		$this->executeCommand($connection, $command, $parameter);

		if ($generatedKey === null) {
			$generatedKey = $this->getPostGeneratedSelectKey($connection, $parameter);
		}
		if ($generatedKey === null) {
			$generatedKey = $this->getGeneratedKey($connection, $parameter);
		}

		$this->executePostSelect($connection);
		$this->onExecuteQuery($command);
		return $generatedKey;
	}

	/**
	 * Reads the key that the database generated for an insert statement.
	 * The statement uses generated keys when its `useGeneratedKeys` attribute is
	 * true, or when the attribute is absent and the `useGeneratedKeys` setting of
	 * the manager is true. The key is the last insert ID of the connection. The
	 * `keyColumn` attribute names the sequence for a driver that reads the ID
	 * from a sequence. The key is set on the `keyProperty` of the parameter object.
	 * @param \Prado\Data\TDbConnection $connection database connection
	 * @param mixed $parameter insert statement parameter.
	 * @return ?string the generated key, null when the statement does not use generated keys.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function getGeneratedKey($connection, &$parameter)
	{
		if (!$this->_statement instanceof TSqlMapInsert) {
			return null;
		}
		$use = $this->_statement->getUseGeneratedKeys() ?? $this->getManager()->getSetting('useGeneratedKeys');
		if (!$use) {
			return null;
		}
		$sequence = (string) $this->_statement->getKeyColumn();
		$generatedKey = $connection->getLastInsertID($sequence);
		$property = (string) $this->_statement->getKeyProperty();
		if ($property !== '' && (is_array($parameter) || is_object($parameter))) {
			TPropertyAccess::set($parameter, $property, $generatedKey);
		}
		return $generatedKey;
	}

	/**
	 * Gets the insert generated ID before executing an insert statement.
	 * @param \Prado\Data\TDbConnection $connection database connection
	 * @param mixed $parameter insert statement parameter.
	 * @return ?string new insert ID if pre-select key statement was executed, null otherwise.
	 */
	protected function getPreGeneratedSelectKey($connection, $parameter)
	{
		if ($this->_statement instanceof TSqlMapInsert) {
			$selectKey = $this->_statement->getSelectKey();
			if (($selectKey !== null) && !$selectKey->getIsAfter()) {
				return $this->executeSelectKey($connection, $parameter, $selectKey);
			}
		}
		return null;
	}

	/**
	 * Gets the inserted row ID after executing an insert statement.
	 * @param \Prado\Data\TDbConnection $connection database connection
	 * @param mixed $parameter insert statement parameter.
	 * @return ?string last insert ID, null otherwise.
	 */
	protected function getPostGeneratedSelectKey($connection, $parameter)
	{
		if ($this->_statement instanceof TSqlMapInsert) {
			$selectKey = $this->_statement->getSelectKey();
			if (($selectKey !== null) && $selectKey->getIsAfter()) {
				return $this->executeSelectKey($connection, $parameter, $selectKey);
			}
		}
		return null;
	}

	/**
	 * Execute the select key statement, used to obtain last insert ID.
	 * @param \Prado\Data\TDbConnection $connection database connection
	 * @param mixed $parameter insert statement parameter
	 * @param TSqlMapSelectKey $selectKey select key statement
	 * @return mixed last insert ID.
	 */
	protected function executeSelectKey($connection, $parameter, $selectKey)
	{
		$mappedStatement = $this->getManager()->getMappedStatement($selectKey->getID());
		$generatedKey = $mappedStatement->executeQueryForObject(
			$connection,
			$parameter,
			null
		);
		if (strlen($prop = $selectKey->getProperty()) > 0) {
			TPropertyAccess::set($parameter, $prop, $generatedKey);
		}
		return $generatedKey;
	}

	/**
	 * Execute an update statement. Also used for delete statement.
	 * Return the number of rows effected.
	 * @param \Prado\Data\TDbConnection $connection database connection
	 * @param mixed $parameter The object used to set the parameters in the SQL.
	 * @return int The number of rows effected.
	 */
	public function executeUpdate($connection, $parameter)
	{
		$sql = $this->_command->create($this->getManager(), $connection, $this->_statement, $parameter);
		$affectedRows = $this->executeCommand($connection, $sql, $parameter);
		$this->executePostSelect($connection);
		$this->onExecuteQuery($sql);
		return $affectedRows;
	}

	/**
	 * Executes the command of a statement that returns no result objects, and
	 * writes the values of its `OUT` and `INOUT` parameters to the parameter
	 * object. See {@see TOutputParameters}.
	 * @param \Prado\Data\TDbConnection $connection database connection
	 * @param \Prado\Data\TDbCommand $command command that {@see TPreparedCommand::create} built last.
	 * @param mixed $parameter parameter object of the statement.
	 * @return int the number of rows affected.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function executeCommand($connection, $command, &$parameter)
	{
		$outputs = $this->_command->takeOutputParameters();
		if ($outputs === null) {
			return $command->execute();
		}
		$registry = $this->getManager()->getTypeHandlers();
		$outputs->prepare($connection);
		if ($outputs->getStrategy() === TOutputParameters::ROW) {
			$reader = $command->query();
			$row = $reader->read();
			$affectedRows = $reader->getRowCount();
			$reader->close();
			$outputs->apply($connection, $registry, $parameter, is_array($row) ? $row : null);
			return $affectedRows;
		}
		$affectedRows = $command->execute();
		$outputs->apply($connection, $registry, $parameter);
		return $affectedRows;
	}

	/**
	 * Process 'select' result properties
	 * @param \Prado\Data\TDbConnection $connection database connection
	 */
	protected function executePostSelect($connection)
	{
		while (count($this->_selectQueue)) {
			$postSelect = array_shift($this->_selectQueue);
			$method = $postSelect->getMethod();
			$statement = $postSelect->getStatement();
			$property = $postSelect->getResultProperty()->getProperty();
			$keys = $postSelect->getKeys();
			$resultObject = $postSelect->getResultObject();

			if ($method == self::QUERY_FOR_LIST || $method == self::QUERY_FOR_ARRAY) {
				$values = $this->getManager()->getSqlMapGateway()->queryNested(
					'queryForList',
					$statement,
					$keys,
					fn () => $statement->executeQueryForList($connection, $keys, null)
				);

				if ($method == self::QUERY_FOR_ARRAY && is_object($values) && method_exists($values, 'toArray')) {
					$values = $values->toArray();
				}
				TPropertyAccess::set($resultObject, $property, $values);
			} elseif ($method == self::QUERY_FOR_OBJECT) {
				$value = $this->getManager()->getSqlMapGateway()->queryNested(
					'queryForObject',
					$statement,
					$keys,
					fn () => $statement->executeQueryForObject($connection, $keys, null)
				);
				TPropertyAccess::set($resultObject, $property, $value);
			}
		}
	}

	/**
	 * Raise the execute query event.
	 * @param array $sql prepared SQL statement and substitution parameters
	 */
	public function onExecuteQuery($sql)
	{
		$this->raiseEvent('OnExecuteQuery', $this, $sql);
	}

	/**
	 * Apply result mapping.
	 * The PRADO_ROWNUM column is removed from the row. TIbmCommandBuilder::applyLimitOffset()
	 * pages through a ROW_NUMBER() subquery, and its outer "SELECT *" returns that helper column.
	 * @param array $row a result set row retrieved from the database
	 * @param null|object $resultObject the result object, will create if necessary.
	 * @return ?object the result filled with data, null if not filled.
	 */
	protected function applyResultMap($row, &$resultObject = null)
	{
		if ($row === false) {
			return null;
		}
		unset($row['PRADO_ROWNUM'], $row['prado_rownum']);

		$resultMapName = $this->_statement->getResultMap();
		$resultClass = $this->_statement->getResultClass();

		$obj = null;
		if ($this->getManager()->getResultMaps()->contains($resultMapName)) {
			$obj = $this->fillResultMap($resultMapName, $row, null, $resultObject);
		} elseif ($resultClass !== null && strlen($resultClass) > 0) {
			$obj = $this->fillResultClass($resultClass, $row, $resultObject);
		} else {
			$obj = $this->fillDefaultResultMap(null, $row, $resultObject);
		}
		if (class_exists('\Prado\Data\ActiveRecord\TActiveRecord', false) && $obj instanceof TActiveRecord) {
			//Create a new clean active record.
			$obj = TActiveRecord::createRecord($obj::class, $obj);
		}
		return $obj;
	}

	/**
	 * Fill the result using ResultClass, will creates new result object if required.
	 * @param string $resultClass result object class name
	 * @param array $row a result set row retrieved from the database
	 * @param object $resultObject the result object, will create if necessary.
	 * @return object result object filled with data
	 */
	protected function fillResultClass($resultClass, $row, $resultObject)
	{
		if ($resultObject === null) {
			$registry = $this->getManager()->getTypeHandlers();
			$resultObject = $this->_statement->createInstanceOfResultClass($registry, $row);
		}

		if ($resultObject instanceof \ArrayAccess) {
			return $this->fillResultArrayList($row, $resultObject);
		} elseif (is_object($resultObject)) {
			return $this->fillResultObjectProperty($row, $resultObject);
		} else {
			return $this->fillDefaultResultMap(null, $row, $resultObject);
		}
	}

	/**
	 * Apply the result to a TList or an array.
	 * @param array $row a result set row retrieved from the database
	 * @param object $resultObject result object, array or list
	 * @return object result filled with data.
	 */
	protected function fillResultArrayList($row, $resultObject)
	{
		if ($resultObject instanceof TList) {
			foreach ($row as $v) {
				$resultObject[] = $v;
			}
		} else {
			foreach ($row as $k => $v) {
				$resultObject[$k] = $v;
			}
		}
		return $resultObject;
	}

	/**
	 * Apply the result to an object.
	 * @param array $row a result set row retrieved from the database
	 * @param object $resultObject result object, array or list
	 * @param bool $knownOnly whether a column without a matching property is skipped.
	 * @return object result filled with data.
	 */
	protected function fillResultObjectProperty($row, $resultObject, $knownOnly = false)
	{
		$index = 0;
		$camelCase = $this->getManager()->getSetting('mapUnderscoreToCamelCase');
		$registry = $this->getManager()->getTypeHandlers();
		// Build a case-insensitive map of property names so that drivers
		// like pdo_oci that return uppercase column names (ACCOUNT_ID) and
		// pdo_pgsql that returns lowercase (account_id) can both be matched to
		// the mixed-case PHP property they correspond to (Account_Id).
		$propMap = [];
		if ($resultObject instanceof \Prado\TComponent) {
			// TComponent exposes properties via canGetProperty() / canSetProperty(),
			// which are visibility-aware and also check behavior-forwarded properties.
			// Using these APIs instead of raw method_exists() ensures infrastructure
			// methods with parameterised getters (e.g. TActiveRecord::getColumnValue($name))
			// are not mistakenly treated as zero-argument PRADO-style properties.
			foreach (get_class_methods($resultObject) as $method) {
				if (strncasecmp($method, 'set', 3) === 0 && strlen($method) > 3) {
					$propName = substr($method, 3);
					if ($resultObject->canGetProperty($propName)) {
						$propMap[strtolower($propName)] = $propName;
					}
				}
			}
		} elseif (is_object($resultObject)) {
			// For plain PHP objects, inspect setter methods and confirm there is a
			// matching getter — this covers classes with private fields + accessor pairs.
			foreach (get_class_methods($resultObject) as $method) {
				if (strncasecmp($method, 'set', 3) === 0 && strlen($method) > 3) {
					$propName = substr($method, 3);
					if (method_exists($resultObject, 'get' . $propName)) {
						$propMap[strtolower($propName)] = $propName;
					}
				}
			}
		}
		if (is_object($resultObject)) {
			// Also include public properties (covers plain objects / public AR columns).
			foreach (array_keys(get_object_vars($resultObject)) as $prop) {
				$propMap[strtolower($prop)] = $prop;
			}
		}
		foreach ($row as $k => $v) {
			// Resolve column name to actual property name via case-insensitive lookup.
			$prop = (is_string($k) && isset($propMap[strtolower($k)])) ? $propMap[strtolower($k)] : $k;
			if (is_string($k) && $prop === $k && !isset($propMap[strtolower($k)])) {
				$camel = strtolower(str_replace('_', '', $k));
				if ($camelCase && isset($propMap[$camel])) {
					$prop = $propMap[$camel];
				} elseif ($knownOnly) {
					continue;
				}
			}
			$property = new TResultProperty();
			if (is_string($k) && strlen($k) > 0) {
				$property->setColumn($k); // original column name for row value lookup
			}
			$property->setColumnIndex(++$index);
			$type = gettype(TPropertyAccess::get($resultObject, $prop));
			$property->setType($type);
			$value = $property->getPropertyValue($registry, $row);
			TPropertyAccess::set($resultObject, $prop, $value); // resolved name for property assignment
		}
		return $resultObject;
	}

	/**
	 * Fills the result object according to result mappings.
	 * @param string $resultMapName result map name.
	 * @param array $row a result set row retrieved from the database
	 * @param null|mixed $parentGroup
	 * @param null|object $resultObject result object to fill, will create new instances if required.
	 * @return object result object filled with data.
	 */
	protected function fillResultMap($resultMapName, $row, $parentGroup = null, &$resultObject = null)
	{
		$resultMap = $this->getManager()->getResultMap($resultMapName);
		$registry = $this->getManager()->getTypeHandlers();
		$resultMap = $resultMap->resolveSubMap($registry, $row);

		if ($resultObject === null) {
			$resultObject = $resultMap->createInstanceOfResult($registry, $row);
		}

		if (is_object($resultObject)) {
			$gb = $resultMap->getGroupBy();
			if ($gb !== null && strlen($gb) > 0) {
				return $this->addResultMapGroupBy($resultMap, $row, $parentGroup, $resultObject);
			} else {
				foreach ($resultMap->getColumns() as $property) {
					$this->setObjectProperty($resultMap, $property, $row, $resultObject);
				}
				$this->autoMapResult($resultMap, $row, $resultObject);
			}
		} else {
			$resultObject = $this->fillDefaultResultMap($resultMap, $row, $resultObject);
		}
		return $resultObject;
	}

	/**
	 * ResultMap with GroupBy property. Save object collection graph in a tree
	 * and collect the result later. A nested result map without row data, such as
	 * the right side of a LEFT JOIN with no match, adds no element to the collection.
	 * The tree key of a nested element is prefixed with its parent key, so equal
	 * `groupBy` values under different parents are separate elements.
	 * @param TResultMap $resultMap result mapping details.
	 * @param array $row a result set row retrieved from the database
	 * @param mixed $parent tree key of the parent element, null or '' for a root
	 * @param object $resultObject the result object
	 * @return object result object.
	 */
	protected function addResultMapGroupBy($resultMap, $row, $parent, &$resultObject)
	{
		$group = $this->getResultMapGroupKey($resultMap, $row);

		if (empty($parent)) {
			$rootObject = ['object' => $resultObject, 'property' => null];
			$this->_groupBy->add(null, $group, $rootObject);
			$parentKey = $group;
		} else {
			$parentKey = $parent;
		}

		foreach ($resultMap->getColumns() as $property) {
			//set properties.
			$this->setObjectProperty($resultMap, $property, $row, $resultObject);
			$nested = $property->getResultMapping();

			//nested property
			if ($this->getManager()->getResultMaps()->contains($nested)) {
				if (!$this->isCollectionProperty($property, $resultObject)) {
					continue;
				}
				if ($property->getIsCollection()) {
					$this->initCollectionProperty($property, $resultObject);
				}
				$nestedMap = $this->getManager()->getResultMap($nested);
				$nestedRow = $property->getNestedRow($row);
				if (!$property->acceptsNestedRow($nestedRow) || !$this->hasResultMapRowData($nestedMap, $nestedRow)) {
					continue;
				}
				$groupKey = $parentKey . '.' . $property->getProperty() . ':' . $this->getResultMapGroupKey($nestedMap, $nestedRow);

				//add the node reference first
				if (empty($parent)) {
					$this->_groupBy->add($group, $groupKey, '');
				}

				//get the nested result mapping value
				$value = $this->fillResultMap($nested, $nestedRow, $groupKey);

				//add it to the object tree graph
				$groupObject = ['object' => $value, 'property' => $property->getProperty()];
				if (empty($parent)) {
					$this->_groupBy->add($group, $groupKey, $groupObject);
				} else {
					$this->_groupBy->add($parent, $groupKey, $groupObject);
				}
			}
		}
		$this->autoMapResult($resultMap, $row, $resultObject);
		return $resultObject;
	}

	/**
	 * Checks whether a row holds a value for any column of a result map.
	 * A LEFT JOIN row without a matching right-side row is null in every column
	 * of the nested result map. Column names match case-insensitively when no
	 * exact match exists. The columns of constructor arguments count as columns
	 * of the result map.
	 * @param TResultMap $resultMap result mapping details.
	 * @param array $row a result set row retrieved from the database
	 * @return bool true if a mapped column is not null or the map has no column mappings.
	 * @since 4.4.0
	 */
	protected function hasResultMapRowData($resultMap, $row)
	{
		$hasColumns = false;
		$properties = $resultMap->getConstructorArgs();
		foreach ($resultMap->getColumns() as $property) {
			$properties[] = $property;
		}
		foreach ($properties as $property) {
			$column = $property->getColumn();
			if ($column === null || $column === '') {
				continue;
			}
			$hasColumns = true;
			$index = $property->getColumnIndex();
			if (($index > 0 && isset($row[$index])) || isset($row[$column])) {
				return true;
			}
			$columnLower = strtolower($column);
			foreach ($row as $key => $value) {
				if ($value !== null && strtolower((string) $key) === $columnLower) {
					return true;
				}
			}
		}
		return !$hasColumns;
	}

	/**
	 * Gets the result 'group by' grouping key for each row.
	 * The key is built from the `groupBy` columns of the result map, which may be
	 * a comma separated list, or else from its `<id>` columns. A result map with
	 * neither uses a hash of the whole row.
	 * @param TResultMap $resultMap result mapping details.
	 * @param array $row a result set row retrieved from the database
	 * @return string grouping key.
	 */
	protected function getResultMapGroupKey($resultMap, $row)
	{
		$groupBy = $resultMap->getGroupBy();
		if ($groupBy === null || $groupBy === '') {
			$groupBy = implode(',', $resultMap->getIdColumns());
			if ($groupBy === '') {
				$groupBy = null;
			}
		} else {
			$names = [];
			foreach (explode(',', $groupBy) as $name) {
				$names[] = $this->getGroupByColumn($resultMap, $row, trim($name));
			}
			$groupBy = implode(',', $names);
		}
		if ($groupBy !== null && strpos($groupBy, ',') !== false) {
			$rowLower = array_change_key_case($row, CASE_LOWER);
			$values = [];
			foreach (explode(',', $groupBy) as $column) {
				$column = trim($column);
				$values[] = (string) ($row[$column] ?? $rowLower[strtolower($column)] ?? '');
			}
			return $resultMap->getID() . implode("\x1f", $values);
		}
		if ($groupBy !== null && isset($row[$groupBy])) {
			return $resultMap->getID() . $row[$groupBy];
		}
		if ($groupBy !== null) {
			// Case-insensitive fallback for drivers that fold column-name case
			// (pdo_oci uppercases, pdo_pgsql lowercases).
			$groupByLower = strtolower((string) $groupBy);
			foreach ($row as $key => $val) {
				if (strtolower((string) $key) === $groupByLower) {
					return $resultMap->getID() . $val;
				}
			}
		}
		return $resultMap->getID() . crc32(serialize($row));
	}

	/**
	 * Resolves a `groupBy` name to a column of the row.
	 *
	 * | Name | Column |
	 * |---|---|
	 * | a column of the row, in any letter case | the name |
	 * | the property of a result of the map | the column of that result |
	 * | any other | the name |
	 * @param TResultMap $resultMap result mapping details.
	 * @param array $row a result set row retrieved from the database
	 * @param string $name column name or result property name.
	 * @return string column name.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function getGroupByColumn($resultMap, $row, $name)
	{
		if (array_key_exists($name, $row) || array_key_exists(strtolower($name), array_change_key_case($row, CASE_LOWER))) {
			return $name;
		}
		$columns = $resultMap->getColumns();
		if ($columns->contains($name) && (string) $columns[$name]->getColumn() !== '') {
			return (string) $columns[$name]->getColumn();
		}
		return $name;
	}

	/**
	 * Fill the result map using default settings. If <tt>$resultMap</tt> is null
	 * the result object returned will be guessed from <tt>$resultObject</tt>.
	 * @param TResultMap $resultMap result mapping details.
	 * @param array $row a result set row retrieved from the database
	 * @param object $resultObject the result object
	 * @return mixed the result object filled with data.
	 */
	protected function fillDefaultResultMap($resultMap, $row, $resultObject)
	{
		if ($resultObject === null) {
			$resultObject = '';
		}

		if ($resultMap !== null) {
			$result = $this->fillArrayResultMap($resultMap, $row, $resultObject);
		} else {
			$result = $row;
		}

		//if scalar result types
		if (count($result) == 1 && ($type = gettype($resultObject)) != 'array') {
			return $this->getScalarResult($result, $type);
		} else {
			return $result;
		}
	}

	/**
	 * Retrieve the result map as an array.
	 * @param TResultMap $resultMap result mapping details.
	 * @param array $row a result set row retrieved from the database
	 * @param object $resultObject the result object
	 * @return array array list of result objects.
	 */
	protected function fillArrayResultMap($resultMap, $row, $resultObject)
	{
		$result = [];
		$registry = $this->getManager()->getTypeHandlers();
		foreach ($resultMap->getColumns() as $column) {
			if (($column->getType() === null)
				&& ($resultObject !== null) && !is_object($resultObject)) {
				$column->setType(gettype($resultObject));
			}
			$result[$column->getProperty()] = $column->getPropertyValue($registry, $row);
		}
		return $result;
	}

	/**
	 * Converts the first array value to scalar value of given type.
	 * @param array $result list of results
	 * @param string $type scalar type.
	 * @return mixed scalar value.
	 */
	protected function getScalarResult($result, $type)
	{
		$scalar = array_shift($result);
		settype($scalar, $type);
		return $scalar;
	}

	/**
	 * Set a property of the result object with appropriate value.
	 * @param TResultMap $resultMap result mapping details.
	 * @param TResultProperty $property the result property to fill.
	 * @param array $row a result set row retrieved from the database
	 * @param object $resultObject the result object
	 * @phpstan-impure
	 */
	protected function setObjectProperty($resultMap, $property, $row, &$resultObject)
	{
		$select = $property->getSelect();
		$key = $property->getProperty();
		$nested = $property->getNestedResultMap();
		$registry = $this->getManager()->getTypeHandlers();
		if ($key === '') {
			$resultObject = $property->getPropertyValue($registry, $row);
		} elseif (($select === null || strlen($select) == 0) && ($nested === null)) {
			$value = $property->getPropertyValue($registry, $row);

			$this->_IsRowDataFound = $this->_IsRowDataFound || ($value != null);
			if (is_array($resultObject) || is_object($resultObject)) {
				TPropertyAccess::set($resultObject, $key, $value);
			} else {
				$resultObject = $value;
			}
		} elseif ($nested !== null) {
			if ($this->isCollectionProperty($property, $resultObject)) {
				if (strlen((string) $resultMap->getGroupBy()) <= 0) {
					throw new TSqlMapExecutionException(
						'sqlmap_non_groupby_array_list_type',
						$resultMap->getID(),
						$resultObject::class,
						$key
					);
				}
			} else {
				$nestedRow = $property->getNestedRow($row);
				$nested = $nested->resolveSubMap($registry, $nestedRow);
				$obj = null;
				// Constructor arguments come from the row, so a row without data creates no instance.
				if ($property->acceptsNestedRow($nestedRow) && (count($nested->getConstructorArgs()) === 0 || $this->hasResultMapRowData($nested, $nestedRow))) {
					$obj = $nested->createInstanceOfResult($registry, $nestedRow);
					if (!$this->fillPropertyWithResultMap($nested, $nestedRow, $obj)) {
						$obj = null;
					} else {
						$this->autoMapResult($nested, $nestedRow, $obj);
					}
				}
				TPropertyAccess::set($resultObject, $key, $obj);
			}
		} else { //'select' ResultProperty
			$this->enquequePostSelect($select, $resultMap, $property, $row, $resultObject);
		}
	}

	/**
	 * Add nested result property to post select queue.
	 * @param string $select post select statement ID
	 * @param TResultMap $resultMap current result mapping details.
	 * @param TResultProperty $property current result property.
	 * @param array $row a result set row retrieved from the database
	 * @param object $resultObject the result object
	 */
	protected function enquequePostSelect($select, $resultMap, $property, $row, $resultObject)
	{
		$statement = $this->getManager()->getMappedStatement($select);
		$key = $this->getPostSelectKeys($resultMap, $property, $row);
		$postSelect = new TPostSelectBinding();
		$postSelect->setStatement($statement);
		$postSelect->setResultObject($resultObject);
		$postSelect->setResultProperty($property);
		$postSelect->setKeys($key);

		$isLazy = false;
		if ($this->isListProperty($property, $resultObject)) {
			$values = null;
			if ($property->getLazyLoad()) {
				$isLazy = true;
				$values = TLazyLoadList::newInstance(
					$statement,
					$key,
					$resultObject,
					$property->getProperty()
				);
				TPropertyAccess::set($resultObject, $property->getProperty(), $values);
			} else {
				$postSelect->setMethod(self::QUERY_FOR_LIST);
			}
		} elseif ($this->isCollectionProperty($property, $resultObject)) {
			$postSelect->setMethod(self::QUERY_FOR_ARRAY);
		} else {
			$postSelect->setMethod(self::QUERY_FOR_OBJECT);
			if ($property->getLazyLoad()) {
				$lazy = null;
				if ($key !== null && $key !== [] && (!is_array($key) || array_filter($key, fn ($value) => $value !== null))) {
					$lazy = TLazyLoadObject::newInstance($statement, $key, $property->getType());
					$isLazy = $lazy !== null;
				} else {
					// An association without a key has no object.
					$isLazy = true;
				}
				if ($isLazy) {
					TPropertyAccess::set($resultObject, $property->getProperty(), $lazy);
				}
			}
		}

		if (!$isLazy) {
			$this->_selectQueue[] = $postSelect;
		}
	}

	/**
	 * Finds in the post select property the SQL statement primary selection keys.
	 * @param TResultMap $resultMap result mapping details
	 * @param TResultProperty $property result property
	 * @param array $row current row data.
	 * @return array list of primary key values.
	 */
	protected function getPostSelectKeys($resultMap, $property, $row)
	{
		$value = trim((string) $property->getColumn(), "{} \t\n\r");
		if (is_int(strpos($value, ',', 0)) || is_int(strpos($value, '=', 0))) {
			$keys = [];
			// Build a lowercase key map for case-insensitive column lookup (e.g.
			// pdo_oci returns ORDER_ID and pdo_pgsql returns order_id when the
			// query alias is Order_Id).
			$rowLower = [];
			foreach ($row as $k => $v) {
				$rowLower[strtolower((string) $k)] = $v;
			}
			foreach (explode(',', $value) as $entry) {
				$pair = explode('=', $entry);
				$colName = trim($pair[1]);
				if (array_key_exists($colName, $row)) {
					$keys[trim($pair[0])] = $row[$colName];
				} else {
					// Case-insensitive fallback.
					$keys[trim($pair[0])] = $rowLower[strtolower($colName)] ?? null;
				}
			}
			return $keys;
		} else {
			$registry = $this->getManager()->getTypeHandlers();
			return $property->getPropertyValue($registry, $row);
		}
	}

	/**
	 * @param TResultProperty $property result property.
	 * @param mixed $resultObject object that holds the property.
	 * @return bool whether the property holds a `TList`. False when the current
	 * value of the property cannot be read.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function isListProperty($property, $resultObject)
	{
		try {
			return $property->instanceOfListType($resultObject);
		} catch (\Prado\Data\SqlMap\DataMapper\TInvalidPropertyException) {
			return false;
		}
	}

	/**
	 * @param TResultProperty $property result property.
	 * @param mixed $resultObject object that holds the property.
	 * @return bool whether the property holds a list or an array of nested
	 * objects. True for the property of a `<collection>` element.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function isCollectionProperty($property, $resultObject)
	{
		if ($property->getIsCollection()) {
			return true;
		}
		if ($this->isListProperty($property, $resultObject)) {
			return true;
		}
		try {
			return $property->instanceOfArrayType($resultObject);
		} catch (\Prado\Data\SqlMap\DataMapper\TInvalidPropertyException) {
			return false;
		}
	}

	/**
	 * Sets the property of a `<collection>` element to an empty array when it has
	 * no value, so a result object without nested rows holds an empty collection.
	 * @param TResultProperty $property result property.
	 * @param object $resultObject object that holds the property.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function initCollectionProperty($property, &$resultObject)
	{
		try {
			$value = TPropertyAccess::get($resultObject, $property->getProperty());
		} catch (\Prado\Data\SqlMap\DataMapper\TInvalidPropertyException) {
			$value = null;
		}
		if ($value === null) {
			TPropertyAccess::set($resultObject, $property->getProperty(), []);
		}
	}

	/**
	 * @param TResultMap $resultMap result map.
	 * @return bool whether columns without a result property map to the
	 * property of the same name.
	 *
	 * | `autoMapping` of the result map | `autoMappingBehavior` setting | Result |
	 * |---|---|---|
	 * | true or false | any | the attribute value |
	 * | not set | `NONE` | false |
	 * | not set | `PARTIAL` | true when the result map has no nested result map |
	 * | not set | `FULL` | true |
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function isAutoMapping($resultMap)
	{
		if (($autoMapping = $resultMap->getAutoMapping()) !== null) {
			return $autoMapping;
		}
		switch ($this->getManager()->getSetting('autoMappingBehavior')) {
			case 'FULL':
				return true;
			case 'PARTIAL':
				foreach ($resultMap->getColumns() as $property) {
					if ((string) $property->getResultMapping() !== '') {
						return false;
					}
				}
				return true;
		}
		return false;
	}

	/**
	 * Maps the columns of a row that the result map does not name to the
	 * properties of the same name. Names match without regard to case. With the
	 * `mapUnderscoreToCamelCase` setting, column `user_name` matches property `userName`.
	 * @param TResultMap $resultMap result map.
	 * @param array $row a result set row retrieved from the database
	 * @param object $resultObject the result object
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function autoMapResult($resultMap, $row, &$resultObject)
	{
		if (!is_object($resultObject) || !$this->isAutoMapping($resultMap)) {
			return;
		}
		$mapped = [];
		foreach ($resultMap->getConstructorArgs() as $property) {
			$mapped[strtolower((string) $property->getColumn())] = true;
		}
		foreach ($resultMap->getColumns() as $property) {
			$mapped[strtolower((string) $property->getColumn())] = true;
			$mapped[strtolower((string) $property->getProperty())] = true;
		}
		$unmapped = [];
		foreach ($row as $column => $value) {
			if (is_string($column) && !isset($mapped[strtolower($column)])) {
				$unmapped[$column] = $value;
			}
		}
		if ($unmapped) {
			$this->fillResultObjectProperty($unmapped, $resultObject, true);
		}
	}

	/**
	 * Fills the property with result mapping results.
	 * @param TResultMap $resultMap nested result mapping details.
	 * @param array $row a result set row retrieved from the database
	 * @param object $resultObject the result object
	 * @return bool true if the data was found, false otherwise.
	 */
	protected function fillPropertyWithResultMap($resultMap, $row, &$resultObject)
	{
		$dataFound = false;
		foreach ($resultMap->getColumns() as $property) {
			$this->_IsRowDataFound = false;
			$this->setObjectProperty($resultMap, $property, $row, $resultObject);
			if ($this->_IsRowDataFound) {
				$dataFound = true;
			}
		}
		$this->_IsRowDataFound = $dataFound;
		return $dataFound;
	}

	public function __wakeup()
	{
		if (null === $this->_selectQueue) {
			$this->_selectQueue = [];
		}
		parent::__wakeup();
	}

	protected function _getZappableSleepProps(&$exprops)
	{
		parent::_getZappableSleepProps($exprops);
		$cn = __CLASS__;
		if (!count($this->_selectQueue)) {
			$exprops[] = "\0$cn\0_selectQueue";
		}
		if (null === $this->_groupBy) {
			$exprops[] = "\0$cn\0_groupBy";
		}
		if (!$this->_IsRowDataFound) {
			$exprops[] = "\0$cn\0_IsRowDataFound";
		}
	}
}
