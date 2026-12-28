<?php

/**
 * TSqlMapInvocation class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Plugin;

use Prado\Data\SqlMap\Configuration\TSqlMapStatement;
use Prado\Data\SqlMap\Statements\IMappedStatement;

/**
 * TSqlMapInvocation class.
 *
 * TSqlMapInvocation describes one intercepted call and carries it through the
 * {@see ISqlMapInterceptor interceptors} of the manager.
 *
 * | {@see getType Type} | Call | {@see getMethod Method} | Result of {@see proceed} |
 * |---|---|---|---|
 * | {@see EXECUTE} | a statement method of {@see \Prado\Data\SqlMap\TSqlMapGateway} | the gateway method that executes: `queryForObject`, `queryForList`, `queryWithRowDelegate`, `queryForPagedList`, `queryForPagedListWithRowDelegate`, `queryForMap`, `queryForMapWithRowDelegate`, `selectCursor`, `insert`, `update` | the result of the gateway method |
 * | {@see PREPARE} | the creation of the database command of any statement, including nested `select` and `<selectKey>` statements | `prepare` | the {@see \Prado\Data\TDbCommand} |
 *
 * `selectOne()`, `selectList()`, `selectMap()`, and `delete()` execute through
 * `queryForList`, `queryForMap`, and `update`.
 *
 * An interceptor may change the invocation before it calls {@see proceed}:
 *
 * | Type | Change | Effect |
 * |---|---|---|
 * | {@see EXECUTE} | {@see setParameter} | the statement executes with the parameter |
 * | {@see EXECUTE} | {@see setArgument} | the gateway method runs with the argument, such as `skip` and `max` |
 * | {@see PREPARE} | {@see setSql} | the command has the SQL text; the placeholders keep their number and order |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TSqlMapInvocation
{
	/** The invocation of a statement method of the gateway. */
	public const EXECUTE = 'execute';
	/** The invocation that creates the database command of a statement. */
	public const PREPARE = 'prepare';

	private string $_type;
	private string $_method;
	private TSqlMapStatement $_statement;
	private ?IMappedStatement $_mappedStatement;
	private mixed $_parameter;
	private array $_arguments;
	private ?string $_sql;
	private mixed $_connection;
	/** @var ISqlMapInterceptor[] */
	private array $_interceptors;
	private int $_index = 0;
	/** @var callable */
	private $_target;

	/**
	 * @param string $type {@see EXECUTE} or {@see PREPARE}.
	 * @param string $method method name.
	 * @param TSqlMapStatement $statement statement.
	 * @param ?IMappedStatement $mappedStatement mapped statement of an {@see EXECUTE} invocation.
	 * @param mixed $parameter parameter object.
	 * @param array $arguments further arguments indexed by name.
	 * @param mixed $connection database connection.
	 * @param ISqlMapInterceptor[] $interceptors interceptor chain.
	 * @param callable $target the intercepted call. It receives the invocation.
	 * @param ?string $sql SQL text of a {@see PREPARE} invocation.
	 */
	public function __construct(string $type, string $method, TSqlMapStatement $statement, ?IMappedStatement $mappedStatement, mixed $parameter, array $arguments, mixed $connection, array $interceptors, callable $target, ?string $sql = null)
	{
		$this->_type = $type;
		$this->_method = $method;
		$this->_statement = $statement;
		$this->_mappedStatement = $mappedStatement;
		$this->_parameter = $parameter;
		$this->_arguments = $arguments;
		$this->_connection = $connection;
		$this->_interceptors = array_values($interceptors);
		$this->_target = $target;
		$this->_sql = $sql;
	}

	/**
	 * @return string {@see EXECUTE} or {@see PREPARE}.
	 */
	public function getType(): string
	{
		return $this->_type;
	}

	/**
	 * @return string the gateway method name, or `prepare`.
	 */
	public function getMethod(): string
	{
		return $this->_method;
	}

	/**
	 * @return TSqlMapStatement the statement.
	 */
	public function getStatement(): TSqlMapStatement
	{
		return $this->_statement;
	}

	/**
	 * @return string the statement ID.
	 */
	public function getStatementId(): string
	{
		return (string) $this->_statement->getID();
	}

	/**
	 * @return ?IMappedStatement the mapped statement, null for a {@see PREPARE} invocation.
	 */
	public function getMappedStatement(): ?IMappedStatement
	{
		return $this->_mappedStatement;
	}

	/**
	 * @return \Prado\Data\TDbConnection the database connection.
	 */
	public function getConnection(): mixed
	{
		return $this->_connection;
	}

	/**
	 * @return mixed the parameter object.
	 */
	public function getParameter(): mixed
	{
		return $this->_parameter;
	}

	/**
	 * @param mixed $value the parameter object.
	 */
	public function setParameter(mixed $value): void
	{
		$this->_parameter = $value;
	}

	/**
	 * @return array the further arguments indexed by name.
	 */
	public function getArguments(): array
	{
		return $this->_arguments;
	}

	/**
	 * @param string $name argument name, such as `skip`, `max`, `result`, `delegate`, `keyProperty`, `valueProperty`, `pageSize`, or `page`.
	 * @return mixed the argument, null when the invocation has no such argument.
	 */
	public function getArgument(string $name): mixed
	{
		return $this->_arguments[$name] ?? null;
	}

	/**
	 * @param string $name argument name.
	 * @param mixed $value argument value.
	 */
	public function setArgument(string $name, mixed $value): void
	{
		$this->_arguments[$name] = $value;
	}

	/**
	 * @return ?string the SQL text of a {@see PREPARE} invocation, with `?` placeholders.
	 */
	public function getSql(): ?string
	{
		return $this->_sql;
	}

	/**
	 * @param string $value the SQL text of a {@see PREPARE} invocation.
	 */
	public function setSql(string $value): void
	{
		$this->_sql = $value;
	}

	/**
	 * Passes the invocation to the next interceptor, or to the intercepted
	 * call after the last interceptor.
	 * @return mixed the result of the invocation.
	 */
	public function proceed(): mixed
	{
		if ($this->_index < count($this->_interceptors)) {
			return $this->_interceptors[$this->_index++]->intercept($this);
		}
		return ($this->_target)($this);
	}
}
