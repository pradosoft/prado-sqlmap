<?php

/**
 * TSqlMapGateway class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap;

use Prado\Collections\TList;
use Prado\Collections\TMap;
use Prado\Collections\TPagedList;
use Prado\Data\SqlMap\DataMapper\TSqlMapExecutionException;
use Prado\Data\SqlMap\DataMapper\TSqlMapPagedList;
use Prado\Prado;

/**
 * TSqlMapGateway class
 *
 * DataMapper client, a façade to provide access the rest of the DataMapper
 * framework. It provides three core functions:
 *
 *  # execute an update query (including insert and delete).
 *  # execute a select query for a single object
 *  # execute a select query for a list of objects
 *
 * This class should be instantiated from a TSqlMapManager instance.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @since 3.1
 * see https://github.com/mybatis/
 */
class TSqlMapGateway extends \Prado\TComponent
{
	/**
	 * @var TSqlMapManager manager
	 */
	private $_manager;

	public function __construct($manager)
	{
		$this->_manager = $manager;
		parent::__construct();
	}

	/**
	 * @return TSqlMapManager sqlmap manager.
	 */
	public function getSqlMapManager()
	{
		return $this->_manager;
	}

	/**
	 * @return \Prado\Data\TDbConnection database connection.
	 */
	public function getDbConnection()
	{
		return $this->getSqlMapManager()->getDbConnection();
	}

	/**
	 * Executes a Sql SELECT statement that returns that returns data
	 * to populate a single object instance.
	 *
	 * The parameter object is generally used to supply the input
	 * data for the WHERE clause parameter(s) of the SELECT statement.
	 *
	 * @param string $statementName The name of the sql statement to execute.
	 * @param mixed $parameter The object used to set the parameters in the SQL.
	 * @param mixed $result An object of the type to be returned.
	 * @return object A single result object populated with the result set data.
	 */
	public function queryForObject($statementName, $parameter = null, $result = null)
	{
		$statement = $this->getSqlMapManager()->getMappedStatement($statementName);
		return $statement->executeQueryForObject($this->getDbConnection(), $parameter, $result);
	}

	/**
	 * Executes a Sql SELECT statement that returns data to populate a number
	 * of result objects.
	 *
	 * The parameter object is generally used to supply the input
	 * data for the WHERE clause parameter(s) of the SELECT statement.
	 *
	 * @param string $statementName The name of the sql statement to execute.
	 * @param null|mixed $parameter The object used to set the parameters in the SQL.
	 * @param null|TList $result An Ilist object used to hold the objects,
	 * pass in null if want to return a list instead.
	 * @param int $skip The number of rows to skip over.
	 * @param int $max The maximum number of rows to return.
	 * @return array|\ArrayAccess A List of result objects.
	 */
	public function queryForList($statementName, $parameter = null, $result = null, $skip = -1, $max = -1)
	{
		$statement = $this->getSqlMapManager()->getMappedStatement($statementName);
		return $statement->executeQueryForList($this->getDbConnection(), $parameter, $result, $skip, $max);
	}

	/**
	 * Runs a query for list with a custom object that gets a chance to deal
	 * with each row as it is processed.
	 *
	 * Example: $sqlmap->queryWithRowDelegate('getAccounts', array($this, 'rowHandler'));
	 *
	 * @param string $statementName The name of the sql statement to execute.
	 * @param callable $delegate Row delegate handler, a valid callback required.
	 * @param null|mixed $parameter The object used to set the parameters in the SQL.
	 * @param null|TList $result An Ilist object used to hold the objects,
	 * pass in null if want to return a list instead.
	 * @param int $skip The number of rows to skip over.
	 * @param int $max The maximum number of rows to return.
	 * @return array|\ArrayAccess A List of result objects.
	 */
	public function queryWithRowDelegate($statementName, $delegate, $parameter = null, $result = null, $skip = -1, $max = -1)
	{
		$statement = $this->getSqlMapManager()->getMappedStatement($statementName);
		return $statement->executeQueryForList($this->getDbConnection(), $parameter, $result, $skip, $max, $delegate);
	}

	/**
	 * Executes the SQL and retuns a subset of the results in a dynamic
	 * TPagedList that can be used to automatically scroll through results
	 * from a database table.
	 * @param string $statementName The name of the sql statement to execute.
	 * @param mixed $parameter The object used to set the parameters in the SQL.
	 * @param int $pageSize The maximum number of objects to store in each page.
	 * @param int $page The number of the page to initially load into the list.
	 * @return TPagedList A PaginatedList of beans containing the rows.
	 */
	public function queryForPagedList($statementName, $parameter = null, $pageSize = 10, $page = 0)
	{
		$statement = $this->getSqlMapManager()->getMappedStatement($statementName);
		return new TSqlMapPagedList($statement, $parameter, $pageSize, null, $page);
	}

	/**
	 * Executes the SQL and retuns a subset of the results in a dynamic
	 * TPagedList that can be used to automatically scroll through results
	 * from a database table.
	 *
	 * Runs paged list query with row delegate
	 * Example: $sqlmap->queryForPagedListWithRowDelegate('getAccounts', array($this, 'rowHandler'));
	 *
	 * @param string $statementName The name of the sql statement to execute.
	 * @param callable $delegate Row delegate handler, a valid callback required.
	 * @param null|mixed $parameter The object used to set the parameters in the SQL.
	 * @param int $pageSize The maximum number of objects to store in each page.
	 * @param int $page The number of the page to initially load into the list.
	 * @return TPagedList A PaginatedList of beans containing the rows.
	 */
	public function queryForPagedListWithRowDelegate($statementName, $delegate, $parameter = null, $pageSize = 10, $page = 0)
	{
		$statement = $this->getSqlMapManager()->getMappedStatement($statementName);
		return new TSqlMapPagedList($statement, $parameter, $pageSize, $delegate, $page);
	}


	/**
	 * Executes the SQL and retuns all rows selected in a map that is keyed on
	 * the property named  in the keyProperty parameter.  The value at each key
	 * will be the value of the property specified in the valueProperty
	 * parameter.  If valueProperty is null, the entire result object will be
	 * entered.
	 * @param string $statementName The name of the sql statement to execute.
	 * @param null|mixed $parameter The object used to set the parameters in the SQL.
	 * @param ?string $keyProperty The property of the result object to be used as the key.
	 * @param ?string $valueProperty The property of the result object to be used as the value.
	 * @param int $skip The number of rows to skip over.
	 * @param int $max The maximum number of rows to return.
	 * @return array Array object containing the rows keyed by keyProperty.
	 */
	public function queryForMap($statementName, $parameter = null, $keyProperty = null, $valueProperty = null, $skip = -1, $max = -1)
	{
		$statement = $this->getSqlMapManager()->getMappedStatement($statementName);
		return $statement->executeQueryForMap($this->getDbConnection(), $parameter, $keyProperty, $valueProperty, $skip, $max);
	}

	/**
	 * Runs a query with a custom object that gets a chance to deal
	 * with each row as it is processed.
	 *
	 * Example: $sqlmap->queryForMapWithRowDelegate('getAccounts', array($this, 'rowHandler'));
	 *
	 * @param string $statementName The name of the sql statement to execute.
	 * @param callable $delegate Row delegate handler, a valid callback required.
	 * @param null|mixed $parameter The object used to set the parameters in the SQL.
	 * @param ?string $keyProperty The property of the result object to be used as the key.
	 * @param ?string $valueProperty The property of the result object to be used as the value.
	 * @param int $skip The number of rows to skip over.
	 * @param int $max The maximum number of rows to return.
	 * @return array Array object containing the rows keyed by keyProperty.
	 */
	public function queryForMapWithRowDelegate($statementName, $delegate, $parameter = null, $keyProperty = null, $valueProperty = null, $skip = -1, $max = -1)
	{
		$statement = $this->getSqlMapManager()->getMappedStatement($statementName);
		return $statement->executeQueryForMap($this->getDbConnection(), $parameter, $keyProperty, $valueProperty, $skip, $max, $delegate);
	}

	/**
	 * Executes a select statement that returns at most one row.
	 * @param string $statementName The name of the sql statement to execute.
	 * @param mixed $parameter The object used to set the parameters in the SQL.
	 * @throws TSqlMapExecutionException if the statement returns more than one result object.
	 * @return mixed the result object, null when the statement returns no row.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function selectOne($statementName, $parameter = null)
	{
		$list = $this->queryForList($statementName, $parameter);
		$count = count($list);
		if ($count > 1) {
			throw new TSqlMapExecutionException('sqlmap_too_many_results', $statementName, $count);
		}
		return $count === 1 ? $list[0] : null;
	}

	/**
	 * Executes a select statement and returns its result objects.
	 * @param string $statementName The name of the sql statement to execute.
	 * @param mixed $parameter The object used to set the parameters in the SQL.
	 * @param int $offset The number of rows to skip over.
	 * @param int $limit The maximum number of rows to return, -1 for no limit.
	 * @return array|\ArrayAccess A List of result objects.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function selectList($statementName, $parameter = null, $offset = 0, $limit = -1)
	{
		return $this->queryForList($statementName, $parameter, null, $offset > 0 ? $offset : -1, $limit);
	}

	/**
	 * Executes a select statement and returns its result objects in an array
	 * indexed by one of their properties.
	 * @param string $statementName The name of the sql statement to execute.
	 * @param mixed $parameter The object used to set the parameters in the SQL.
	 * @param string $mapKey The property of the result object to be used as the key.
	 * @param int $offset The number of rows to skip over.
	 * @param int $limit The maximum number of rows to return, -1 for no limit.
	 * @return array result objects indexed by `$mapKey`.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function selectMap($statementName, $parameter, $mapKey, $offset = 0, $limit = -1)
	{
		return $this->queryForMap($statementName, $parameter, $mapKey, null, $offset > 0 ? $offset : -1, $limit);
	}

	/**
	 * Executes a select statement and returns a generator that maps one row for
	 * each iteration. The statement executes when the iteration starts. A cursor
	 * does not read from or write to a cache model.
	 * @param string $statementName The name of the sql statement to execute.
	 * @param mixed $parameter The object used to set the parameters in the SQL.
	 * @param int $offset The number of rows to skip over.
	 * @param int $limit The maximum number of rows to return, -1 for no limit.
	 * @return \Generator result objects.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function selectCursor($statementName, $parameter = null, $offset = 0, $limit = -1)
	{
		$statement = $this->getSqlMapManager()->getMappedStatement($statementName);
		$skip = $offset > 0 ? $offset : -1;
		if (method_exists($statement, 'executeQueryForCursor')) {
			return $statement->executeQueryForCursor($this->getDbConnection(), $parameter, $skip, $limit);
		}
		return (function () use ($statement, $parameter, $skip, $limit) {
			yield from $statement->executeQueryForList($this->getDbConnection(), $parameter, null, $skip, $limit);
		})();
	}

	/**
	 * Returns an object that implements a mapper interface.
	 * @param string $interface mapper interface name.
	 * @return object instance of the mapper interface.
	 * @see TSqlMapManager::getMapper()
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getMapper($interface)
	{
		return $this->getSqlMapManager()->getMapper($interface);
	}

	/**
	 * Starts a transaction on the database connection.
	 * @return \Prado\Data\IDataTransaction the transaction.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function beginTransaction()
	{
		$connection = $this->getDbConnection();
		$connection->setActive(true);
		return $connection->beginTransaction();
	}

	/**
	 * Commits the current transaction of the database connection.
	 * @return bool whether a transaction was active.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function commit()
	{
		$transaction = $this->getDbConnection()->getCurrentTransaction();
		if ($transaction !== null && $transaction->getActive()) {
			$transaction->commit();
			return true;
		}
		return false;
	}

	/**
	 * Rolls back the current transaction of the database connection.
	 * @return bool whether a transaction was active.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function rollback()
	{
		$transaction = $this->getDbConnection()->getCurrentTransaction();
		if ($transaction !== null && $transaction->getActive()) {
			$transaction->rollback();
			return true;
		}
		return false;
	}

	/**
	 * Executes a Sql INSERT statement.
	 *
	 * Insert is a bit different from other update methods, as it provides
	 * facilities for returning the primary key of the newly inserted row
	 * (rather than the effected rows),
	 *
	 * The parameter object is generally used to supply the input data for the
	 * INSERT values.
	 *
	 * @param string $statementName The name of the statement to execute.
	 * @param ?string $parameter The parameter object.
	 * @return mixed The primary key of the newly inserted row.
	 * This might be automatically generated by the RDBMS,
	 * or selected from a sequence table or other source.
	 */
	public function insert($statementName, $parameter = null)
	{
		$statement = $this->getSqlMapManager()->getMappedStatement($statementName);
		return $statement->executeInsert($this->getDbConnection(), $parameter);
	}

	/**
	 * Executes a Sql UPDATE statement.
	 *
	 * Update can also be used for any other update statement type, such as
	 * inserts and deletes.  Update returns the number of rows effected.
	 *
	 * The parameter object is generally used to supply the input data for the
	 * UPDATE values as well as the WHERE clause parameter(s).
	 *
	 * @param string $statementName The name of the statement to execute.
	 * @param mixed $parameter The parameter object.
	 * @return int The number of rows effected.
	 */
	public function update($statementName, $parameter = null)
	{
		$statement = $this->getSqlMapManager()->getMappedStatement($statementName);
		return $statement->executeUpdate($this->getDbConnection(), $parameter);
	}

	/**
	 * Executes a Sql DELETE statement.  Delete returns the number of rows effected.
	 * @param string $statementName The name of the statement to execute.
	 * @param mixed $parameter The parameter object.
	 * @return int The number of rows effected.
	 */
	public function delete($statementName, $parameter = null)
	{
		return $this->update($statementName, $parameter);
	}

	/**
	 * Flushes all cached objects that belong to this SqlMap
	 */
	public function flushCaches()
	{
		$this->getSqlMapManager()->flushCacheModels();
	}

	/**
	 * @param \Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandler $typeHandler new type handler.
	 */
	public function registerTypeHandler($typeHandler)
	{
		$this->getSqlMapManager()->getTypeHandlers()->registerTypeHandler($typeHandler);
	}
}
