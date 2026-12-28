<?php

/**
 * TSqlMapBatchResult class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Statements;

/**
 * TSqlMapBatchResult class.
 *
 * TSqlMapBatchResult holds the results of the consecutive executions of one
 * statement in a batch. {@see \Prado\Data\SqlMap\TSqlMapGateway::flushStatements()}
 * returns one for each run of calls to the same statement.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TSqlMapBatchResult
{
	private string $_statementId;
	private array $_parameters = [];
	private array $_updateCounts = [];
	private array $_generatedKeys = [];

	/**
	 * @param string $statementId statement ID.
	 */
	public function __construct(string $statementId)
	{
		$this->_statementId = $statementId;
	}

	/**
	 * Adds the result of one execution.
	 * @param mixed $parameter parameter object of the execution.
	 * @param ?int $updateCount number of affected rows, null for an insert statement.
	 * @param mixed $generatedKey generated key of an insert statement.
	 */
	public function add(mixed $parameter, ?int $updateCount, mixed $generatedKey = null): void
	{
		$this->_parameters[] = $parameter;
		$this->_updateCounts[] = $updateCount;
		$this->_generatedKeys[] = $generatedKey;
	}

	/**
	 * @return string the statement ID.
	 */
	public function getStatementId(): string
	{
		return $this->_statementId;
	}

	/**
	 * @return array the parameter objects, one for each execution.
	 */
	public function getParameters(): array
	{
		return $this->_parameters;
	}

	/**
	 * @return array the numbers of affected rows, one for each execution. The
	 * entry of an insert statement is null.
	 */
	public function getUpdateCounts(): array
	{
		return $this->_updateCounts;
	}

	/**
	 * @return array the generated keys of an insert statement, one for each execution.
	 */
	public function getGeneratedKeys(): array
	{
		return $this->_generatedKeys;
	}

	/**
	 * @return int the sum of the numbers of affected rows.
	 */
	public function getUpdateCount(): int
	{
		return (int) array_sum($this->_updateCounts);
	}
}
