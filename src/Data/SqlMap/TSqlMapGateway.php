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
use Prado\Data\SqlMap\Configuration\TSqlMapSelect;
use Prado\Data\SqlMap\DataMapper\TSqlMapPagedList;
use Prado\Data\SqlMap\Plugin\TSqlMapInvocation;
use Prado\Data\SqlMap\Statements\TSqlMapBatchResult;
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
	 * The value that {@see update} and {@see delete} return while a batch is
	 * active, as in MyBatis.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public const BATCH_UPDATE_RETURN_VALUE = -2147482646;

	/**
	 * The most results that the session cache holds. The oldest result leaves first.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public const LOCAL_CACHE_SIZE = 1024;

	/**
	 * @var TSqlMapManager manager
	 */
	private $_manager;

	/**
	 * @var array results of select statements indexed by cache key.
	 */
	private $_localCache = [];

	/**
	 * @var ?array queued statement executions of the active batch, null without a batch.
	 */
	private $_batch;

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
		return $this->query('queryForObject', $statementName, $parameter, ['result' => $result], function ($statement, $parameter, $arguments) {
			return $statement->executeQueryForObject($this->getDbConnection(), $parameter, $arguments['result']);
		}, $result === null);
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
		return $this->query('queryForList', $statementName, $parameter, ['result' => $result, 'skip' => $skip, 'max' => $max], function ($statement, $parameter, $arguments) {
			return $statement->executeQueryForList($this->getDbConnection(), $parameter, $arguments['result'], $arguments['skip'], $arguments['max']);
		}, $result === null);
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
		return $this->query('queryWithRowDelegate', $statementName, $parameter, ['delegate' => $delegate, 'result' => $result, 'skip' => $skip, 'max' => $max], function ($statement, $parameter, $arguments) {
			return $statement->executeQueryForList($this->getDbConnection(), $parameter, $arguments['result'], $arguments['skip'], $arguments['max'], $arguments['delegate']);
		}, false);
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
		return $this->query('queryForPagedList', $statementName, $parameter, ['pageSize' => $pageSize, 'page' => $page], function ($statement, $parameter, $arguments) {
			return new TSqlMapPagedList($statement, $parameter, $arguments['pageSize'], null, $arguments['page']);
		}, false);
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
		return $this->query('queryForPagedListWithRowDelegate', $statementName, $parameter, ['delegate' => $delegate, 'pageSize' => $pageSize, 'page' => $page], function ($statement, $parameter, $arguments) {
			return new TSqlMapPagedList($statement, $parameter, $arguments['pageSize'], $arguments['delegate'], $arguments['page']);
		}, false);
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
		return $this->query('queryForMap', $statementName, $parameter, ['keyProperty' => $keyProperty, 'valueProperty' => $valueProperty, 'skip' => $skip, 'max' => $max], function ($statement, $parameter, $arguments) {
			return $statement->executeQueryForMap($this->getDbConnection(), $parameter, $arguments['keyProperty'], $arguments['valueProperty'], $arguments['skip'], $arguments['max']);
		});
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
		return $this->query('queryForMapWithRowDelegate', $statementName, $parameter, ['delegate' => $delegate, 'keyProperty' => $keyProperty, 'valueProperty' => $valueProperty, 'skip' => $skip, 'max' => $max], function ($statement, $parameter, $arguments) {
			return $statement->executeQueryForMap($this->getDbConnection(), $parameter, $arguments['keyProperty'], $arguments['valueProperty'], $arguments['skip'], $arguments['max'], $arguments['delegate']);
		}, false);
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
		return $this->query('selectCursor', $statementName, $parameter, ['skip' => $offset > 0 ? $offset : -1, 'max' => $limit], function ($statement, $parameter, $arguments) {
			if (method_exists($statement, 'executeQueryForCursor')) {
				return $statement->executeQueryForCursor($this->getDbConnection(), $parameter, $arguments['skip'], $arguments['max']);
			}
			return (function () use ($statement, $parameter, $arguments) {
				yield from $statement->executeQueryForList($this->getDbConnection(), $parameter, null, $arguments['skip'], $arguments['max']);
			})();
		}, false);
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
		if ($this->getSqlMapManager()->getIsTransactionManaged()) {
			return $connection->getCurrentTransaction();
		}
		return $connection->beginTransaction();
	}

	/**
	 * Commits the current transaction of the database connection.
	 * @return bool whether a transaction was active.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function commit()
	{
		if ($this->_batch !== null) {
			$this->flushStatements();
		}
		$this->clearCache();
		if ($this->getSqlMapManager()->getIsTransactionManaged()) {
			return false;
		}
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
		if ($this->_batch !== null) {
			$this->_batch = [];
		}
		$this->clearCache();
		if ($this->getSqlMapManager()->getIsTransactionManaged()) {
			return false;
		}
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
		return $this->invoke('insert', $statementName, $parameter, [], function ($statement, $parameter) {
			$this->clearCache();
			if ($this->_batch !== null) {
				$this->_batch[] = [true, $statement, $parameter];
				return null;
			}
			return $statement->executeInsert($this->getDbConnection(), $parameter);
		});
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
		return $this->invoke('update', $statementName, $parameter, [], function ($statement, $parameter) {
			$this->clearCache();
			if ($this->_batch !== null) {
				$this->_batch[] = [false, $statement, $parameter];
				return self::BATCH_UPDATE_RETURN_VALUE;
			}
			return $statement->executeUpdate($this->getDbConnection(), $parameter);
		});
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
		$this->clearCache();
		$this->getSqlMapManager()->flushCacheModels();
	}

	/**
	 * Runs a statement method through the interceptors of the manager.
	 * @param string $method gateway method name.
	 * @param string $statementName statement name.
	 * @param mixed $parameter parameter object.
	 * @param array $arguments further arguments of the method, indexed by name.
	 * @param callable $target the method body. It receives the mapped statement,
	 * the parameter object, and the arguments.
	 * @return mixed the result of the method.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function invoke($method, $statementName, $parameter, array $arguments, callable $target)
	{
		$manager = $this->getSqlMapManager();
		$statement = $manager->getMappedStatement($statementName);
		$interceptors = $manager->getInterceptors();
		if (!$interceptors) {
			return $target($statement, $parameter, $arguments);
		}
		$invocation = new TSqlMapInvocation(
			TSqlMapInvocation::EXECUTE,
			$method,
			$statement->getStatement(),
			$statement,
			$parameter,
			$arguments,
			$this->getDbConnection(),
			$interceptors,
			fn (TSqlMapInvocation $invocation) => $target($statement, $invocation->getParameter(), $invocation->getArguments())
		);
		return $invocation->proceed();
	}

	/**
	 * Runs a query method: through the interceptors, after the queued
	 * statements of an active batch, and through the session cache.
	 * @param string $method gateway method name.
	 * @param string $statementName statement name.
	 * @param mixed $parameter parameter object.
	 * @param array $arguments further arguments of the method, indexed by name.
	 * @param callable $execute the query. It receives the mapped statement, the
	 * parameter object, and the arguments.
	 * @param bool $cacheable whether the session cache may hold the result.
	 * @return mixed the query result.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function query($method, $statementName, $parameter, array $arguments, callable $execute, $cacheable = true)
	{
		return $this->invoke($method, $statementName, $parameter, $arguments, function ($statement, $parameter, $arguments) use ($method, $execute, $cacheable) {
			if ($this->_batch) {
				$this->flushStatements();
			}
			$key = $cacheable ? $this->getLocalCacheKey($method, $statement, $parameter, $arguments) : null;
			if ($key !== null && array_key_exists($key, $this->_localCache)) {
				return $this->_localCache[$key];
			}
			$result = $execute($statement, $parameter, $arguments);
			if ($key !== null) {
				if (count($this->_localCache) >= self::LOCAL_CACHE_SIZE) {
					array_shift($this->_localCache);
				}
				$this->_localCache[$key] = $result;
			}
			return $result;
		});
	}

	/**
	 * Returns the session cache key of a query.
	 *
	 * | Condition | Key |
	 * |---|---|
	 * | the `localCacheScope` setting is not `SESSION` | null |
	 * | the statement is not a `<select>` | null |
	 * | the select has `flushCache="true"` | null; the session cache is cleared |
	 * | the parameter or an argument does not serialize | null |
	 * | otherwise | a hash of the method, statement ID, parameter, and arguments |
	 * @param string $method gateway method name.
	 * @param \Prado\Data\SqlMap\Statements\IMappedStatement $statement mapped statement.
	 * @param mixed $parameter parameter object.
	 * @param array $arguments further arguments of the method.
	 * @return ?string the cache key, null when the result is not cached.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function getLocalCacheKey($method, $statement, $parameter, array $arguments)
	{
		if ($this->getSqlMapManager()->getSetting('localCacheScope') !== 'SESSION') {
			return null;
		}
		$select = $statement->getStatement();
		if (!$select instanceof TSqlMapSelect) {
			return null;
		}
		if ($select->getFlushCache() === true) {
			$this->clearCache();
			return null;
		}
		try {
			return md5(serialize([$method, $statement->getID(), $parameter, $arguments]));
		} catch (\Throwable $e) {
			return null;
		}
	}

	/**
	 * Runs the nested select statement of a result map through the session cache.
	 * @param string $method `queryForObject` or `queryForList`.
	 * @param \Prado\Data\SqlMap\Statements\IMappedStatement $statement nested select statement.
	 * @param mixed $parameter parameter of the nested select.
	 * @param callable $execute the query. It takes no arguments.
	 * @return mixed the query result.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function queryNested($method, $statement, $parameter, callable $execute)
	{
		$key = $this->getLocalCacheKey('nested:' . $method, $statement, $parameter, []);
		if ($key !== null && array_key_exists($key, $this->_localCache)) {
			return $this->_localCache[$key];
		}
		$result = $execute();
		if ($key !== null) {
			if (count($this->_localCache) >= self::LOCAL_CACHE_SIZE) {
				array_shift($this->_localCache);
			}
			$this->_localCache[$key] = $result;
		}
		return $result;
	}

	/**
	 * Clears the session cache.
	 *
	 * The session cache holds the results of the select statements that this
	 * gateway executes, as the local cache of a MyBatis `SqlSession` does. A
	 * query with the same method, statement, parameter, and arguments returns
	 * the held result, with the same result objects. {@see insert}, {@see update},
	 * {@see delete}, {@see commit}, {@see rollback}, and {@see flushCaches}
	 * clear the cache. Call this method after data changes by other means, such
	 * as a command of the connection or Active Record.
	 *
	 * The session cache is on when the `localCacheScope` setting is `SESSION`.
	 * The default, `STATEMENT`, holds no results.
	 * Queries with a row delegate, a `$result` argument, a paged list, or a
	 * cursor are not cached. The nested `select` statements of a result map are
	 * cached, except those that load lazily. The cache holds {@see LOCAL_CACHE_SIZE} results.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function clearCache()
	{
		$this->_localCache = [];
	}

	/**
	 * Starts a batch. While a batch is active, {@see insert}, {@see update},
	 * and {@see delete} queue the statement. `insert()` returns null, and
	 * `update()` and `delete()` return {@see BATCH_UPDATE_RETURN_VALUE}.
	 *
	 * The queued statements execute, in order, at {@see flushStatements},
	 * {@see executeBatch}, {@see commit}, and before a query of this gateway.
	 * {@see rollback} discards them. Consecutive executions of one statement
	 * with the same SQL text share one prepared PDO statement. The executions
	 * of one flush run in the current transaction, or else in a transaction of
	 * their own that rolls back when one of them fails.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function startBatch()
	{
		$this->_batch ??= [];
	}

	/**
	 * @return bool whether a batch is active.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getIsBatchActive()
	{
		return $this->_batch !== null;
	}

	/**
	 * Executes the queued statements of the active batch. The batch stays active.
	 * @return TSqlMapBatchResult[] one result for each run of consecutive
	 * executions of the same statement. Empty without queued statements.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function flushStatements()
	{
		if (!$this->_batch) {
			return [];
		}
		$queue = $this->_batch;
		$this->_batch = [];
		$this->clearCache();
		$connection = $this->getDbConnection();
		$connection->setActive(true);
		$current = $connection->getCurrentTransaction();
		$managed = $this->getSqlMapManager()->getIsTransactionManaged();
		$transaction = (!$managed && ($current === null || !$current->getActive())) ? $connection->beginTransaction() : null;
		$results = [];
		$result = null;
		$previous = null;
		try {
			foreach ($queue as [$isInsert, $statement, $parameter]) {
				if ($statement !== $previous) {
					$this->setReuseCommand($previous, false);
					$this->setReuseCommand($statement, true);
					$previous = $statement;
					$results[] = $result = new TSqlMapBatchResult((string) $statement->getID());
				}
				if ($isInsert) {
					$result->add($parameter, null, $statement->executeInsert($connection, $parameter));
				} else {
					$result->add($parameter, (int) $statement->executeUpdate($connection, $parameter));
				}
			}
			if ($transaction !== null) {
				$transaction->commit();
			}
		} catch (\Throwable $e) {
			if ($transaction !== null && $transaction->getActive()) {
				$transaction->rollback();
			}
			throw $e;
		} finally {
			$this->setReuseCommand($previous, false);
		}
		return $results;
	}

	/**
	 * Executes the queued statements of the active batch and ends the batch.
	 * @return int the number of rows that the update and delete statements affected.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function executeBatch()
	{
		try {
			$count = 0;
			foreach ($this->flushStatements() as $result) {
				$count += $result->getUpdateCount();
			}
			return $count;
		} finally {
			$this->_batch = null;
		}
	}

	/**
	 * Turns command reuse of a mapped statement on or off.
	 * @param ?\Prado\Data\SqlMap\Statements\IMappedStatement $statement mapped statement.
	 * @param bool $value whether the statement reuses its command.
	 */
	private function setReuseCommand($statement, $value)
	{
		if ($statement !== null && method_exists($statement, 'getCommand')) {
			$statement->getCommand()->setReuseCommand($value);
		}
	}

	/**
	 * The session cache and the batch queue are not serialized.
	 * @param array $exprops by reference
	 */
	protected function _getZappableSleepProps(&$exprops)
	{
		parent::_getZappableSleepProps($exprops);
		$exprops[] = "\0" . __CLASS__ . "\0_localCache";
		$exprops[] = "\0" . __CLASS__ . "\0_batch";
	}

	/**
	 * Restores the empty session cache after unserialization.
	 */
	public function __wakeup()
	{
		$this->_localCache ??= [];
		parent::__wakeup();
	}

	/**
	 * @param \Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandler $typeHandler new type handler.
	 */
	public function registerTypeHandler($typeHandler)
	{
		$this->getSqlMapManager()->getTypeHandlers()->registerTypeHandler($typeHandler);
	}
}
