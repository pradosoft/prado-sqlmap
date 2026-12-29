<?php

/**
 * TStatementTimeout class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Statements;

/**
 * TStatementTimeout class.
 *
 * TStatementTimeout limits the execution time of one database command. The
 * limit is the `timeout` attribute of the statement in seconds, or else the
 * `defaultStatementTimeout` setting. {@see apply} sets the limit before the
 * command executes. The limit of the session returns to its default when the
 * command is released, and at the latest before the next command of the
 * connection that SqlMap creates.
 *
 * | Driver | Limit |
 * |---|---|
 * | `pgsql` | `SET statement_timeout`, in milliseconds |
 * | `mysql` (MySQL) | `SET SESSION max_execution_time`, in milliseconds; MySQL applies it to `SELECT` statements |
 * | `mysql` (MariaDB) | `SET SESSION max_statement_time`, in seconds; MariaDB applies it to every statement |
 * | `sqlsrv` | the `PDO::SQLSRV_ATTR_QUERY_TIMEOUT` attribute of the statement |
 * | other drivers | none |
 *
 * A server version text that contains `MariaDB` selects the MariaDB limit.
 *
 * The database ends a command that exceeds the limit with an error, which
 * {@see \Prado\Data\TDbCommand} throws as a {@see \Prado\Exceptions\TDbException}.
 * MySQL and MariaDB end a `SLEEP()` of a query without a table at the limit.
 * `SLEEP()` returns 1 and the query reports no error.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TStatementTimeout
{
	/** @var ?\WeakMap the timeouts of the live commands. */
	private static ?\WeakMap $_timeouts = null;

	/** @var ?\WeakMap the restore statements of the connections with a changed limit. */
	private static ?\WeakMap $_pending = null;

	/** @var ?\WeakMap the timeout that set the current limit of each connection. */
	private static ?\WeakMap $_owners = null;

	private $_connection;

	/**
	 * @param \Prado\Data\TDbConnection $connection database connection.
	 */
	protected function __construct($connection)
	{
		$this->_connection = $connection;
	}

	/**
	 * Returns the SQL that sets and restores the limit of a session.
	 * @param string $driverName PDO driver name.
	 * @param int $seconds limit in seconds.
	 * @param string $serverVersion server version text of the connection.
	 * @return ?array the set statement and the restore statement, null for a
	 * driver without a session limit.
	 */
	public static function getSessionSql(string $driverName, int $seconds, string $serverVersion = ''): ?array
	{
		switch (strtolower($driverName)) {
			case 'pgsql':
				return ['SET statement_timeout = ' . ($seconds * 1000), 'SET statement_timeout = DEFAULT'];
			case 'mysql':
				if (stripos($serverVersion, 'mariadb') !== false) {
					return ['SET SESSION max_statement_time = ' . $seconds, 'SET SESSION max_statement_time = DEFAULT'];
				}
				return ['SET SESSION max_execution_time = ' . ($seconds * 1000), 'SET SESSION max_execution_time = DEFAULT'];
		}
		return null;
	}

	/**
	 * Limits the execution time of a command.
	 * @param \Prado\Data\TDbCommand $command the command, before it executes.
	 * @param int $seconds limit in seconds. Zero and negative values set no limit.
	 */
	public static function apply($command, int $seconds): void
	{
		if ($seconds <= 0) {
			return;
		}
		$connection = $command->getConnection();
		$driverName = strtolower((string) $connection->getDriverName());
		if ($driverName === 'sqlsrv') {
			if (defined('PDO::SQLSRV_ATTR_QUERY_TIMEOUT')) {
				$command->prepare();
				$command->getPdoStatement()->setAttribute(constant('PDO::SQLSRV_ATTR_QUERY_TIMEOUT'), $seconds);
			}
			return;
		}
		$pdo = $connection->getPdoInstance();
		$version = $driverName === 'mysql' ? (string) $pdo->getAttribute(\PDO::ATTR_SERVER_VERSION) : '';
		if (($sql = self::getSessionSql($driverName, $seconds, $version)) === null) {
			return;
		}
		self::restore($connection);
		$pdo->exec($sql[0]);
		$timeout = new self($connection);
		self::$_pending ??= new \WeakMap();
		self::$_pending[$connection] = $sql[1];
		self::$_owners ??= new \WeakMap();
		self::$_owners[$connection] = \WeakReference::create($timeout);
		self::$_timeouts ??= new \WeakMap();
		self::$_timeouts[$command] = $timeout;
	}

	/**
	 * Restores the default limit of a session that {@see apply} changed.
	 * {@see TPreparedCommand} calls it before it creates the next command of
	 * the connection. A restore that fails, as in a failed transaction, is
	 * tried again at the next call.
	 * @param \Prado\Data\TDbConnection $connection database connection.
	 */
	public static function restore($connection): void
	{
		if (self::$_pending === null || !isset(self::$_pending[$connection])) {
			return;
		}
		try {
			if ($connection->getActive()) {
				$connection->getPdoInstance()->exec(self::$_pending[$connection]);
			}
			unset(self::$_pending[$connection]);
		} catch (\Throwable $e) {
			// The session keeps the limit until the transaction ends; the next call restores it.
		}
	}

	/**
	 * Restores the default limit of the session when the command is released.
	 * A timeout restores the limit it set. A limit that a later {@see apply}
	 * set on the connection stays.
	 */
	public function __destruct()
	{
		if (self::$_owners !== null && isset(self::$_owners[$this->_connection]) && self::$_owners[$this->_connection]->get() === $this) {
			self::restore($this->_connection);
		}
	}
}
