<?php

use Prado\Data\SqlMap\Statements\TStatementTimeout;

/**
 * PDO stand-in that records the statements it executes.
 */
class TStatementTimeoutTestPdo
{
	/** @var string[] executed statements. */
	public array $executed = [];
	public bool $fail = false;

	public function __construct(public string $version)
	{
	}

	public function getAttribute(int $attribute): string
	{
		return $this->version;
	}

	public function exec(string $sql): int
	{
		if ($this->fail) {
			throw new \RuntimeException('exec failed');
		}
		$this->executed[] = $sql;
		return 0;
	}
}

class TStatementTimeoutTestConnection
{
	public TStatementTimeoutTestPdo $pdo;
	public bool $active = true;

	public function __construct(public string $driver, string $version = '')
	{
		$this->pdo = new TStatementTimeoutTestPdo($version);
	}

	public function getDriverName(): string
	{
		return $this->driver;
	}

	public function getPdoInstance(): TStatementTimeoutTestPdo
	{
		return $this->pdo;
	}

	public function getActive(): bool
	{
		return $this->active;
	}
}

class TStatementTimeoutTestCommand
{
	public function __construct(public TStatementTimeoutTestConnection $connection)
	{
	}

	public function getConnection(): TStatementTimeoutTestConnection
	{
		return $this->connection;
	}
}

class TStatementTimeoutTest extends PHPUnit\Framework\TestCase
{
	public static function serverVersions(): array
	{
		return [
			'MySQL 8.0' => ['8.0.45', false],
			'MySQL 8.4 distribution build' => ['8.4.3-0ubuntu0.24.04.1', false],
			'MySQL 5.7 log build' => ['5.7.44-log', false],
			'MariaDB 11.4' => ['11.4.5-MariaDB-ubu2404', true],
			'MariaDB 10.11 with the replication prefix' => ['5.5.5-10.11.6-MariaDB-1:10.11.6+maria~ubu2204', true],
			'MariaDB in lower case' => ['10.6.18-mariadb-log', true],
			'unknown version' => ['', false],
		];
	}

	/**
	 * @dataProvider serverVersions
	 */
	public function testMysqlDriverSelectsTheVariableOfTheServer(string $version, bool $mariaDb)
	{
		$expected = $mariaDb
			? ['SET SESSION max_statement_time = 3', 'SET SESSION max_statement_time = DEFAULT']
			: ['SET SESSION max_execution_time = 3000', 'SET SESSION max_execution_time = DEFAULT'];
		$this->assertSame($expected, TStatementTimeout::getSessionSql('mysql', 3, $version));
		$this->assertSame($expected, TStatementTimeout::getSessionSql('MySQL', 3, $version));
	}

	public function testServerVersionAppliesToTheMysqlDriverOnly()
	{
		$this->assertSame(
			['SET statement_timeout = 3000', 'SET statement_timeout = DEFAULT'],
			TStatementTimeout::getSessionSql('pgsql', 3, '11.4.5-MariaDB')
		);
		foreach (['sqlite', 'firebird', 'oci', 'ibm', 'sqlsrv', 'odbc'] as $driver) {
			$this->assertNull(TStatementTimeout::getSessionSql($driver, 3, '11.4.5-MariaDB'), $driver);
		}
	}

	public function testMariaDbLimitIsSetInSecondsAndRestoredOnRelease()
	{
		$connection = new TStatementTimeoutTestConnection('mysql', '11.4.5-MariaDB-ubu2404');
		$command = new TStatementTimeoutTestCommand($connection);
		TStatementTimeout::apply($command, 2);
		$this->assertSame(['SET SESSION max_statement_time = 2'], $connection->pdo->executed);
		unset($command);
		$this->assertSame(
			['SET SESSION max_statement_time = 2', 'SET SESSION max_statement_time = DEFAULT'],
			$connection->pdo->executed
		);
		TStatementTimeout::restore($connection);
		$this->assertCount(2, $connection->pdo->executed, 'A restored session is not restored again.');
	}

	public function testMysqlLimitIsSetInMilliseconds()
	{
		$connection = new TStatementTimeoutTestConnection('mysql', '8.0.45');
		$command = new TStatementTimeoutTestCommand($connection);
		TStatementTimeout::apply($command, 2);
		unset($command);
		$this->assertSame(
			['SET SESSION max_execution_time = 2000', 'SET SESSION max_execution_time = DEFAULT'],
			$connection->pdo->executed
		);
	}

	public function testNextLimitRestoresThePreviousOneFirst()
	{
		$connection = new TStatementTimeoutTestConnection('mysql', '11.4.5-MariaDB');
		$first = new TStatementTimeoutTestCommand($connection);
		$second = new TStatementTimeoutTestCommand($connection);
		TStatementTimeout::apply($first, 2);
		TStatementTimeout::apply($second, 5);
		unset($first);
		$this->assertSame([
			'SET SESSION max_statement_time = 2',
			'SET SESSION max_statement_time = DEFAULT',
			'SET SESSION max_statement_time = 5',
		], $connection->pdo->executed, 'The release of the first command keeps the limit of the second.');
		unset($second);
		$this->assertSame('SET SESSION max_statement_time = DEFAULT', end($connection->pdo->executed));
		$this->assertCount(4, $connection->pdo->executed);
	}

	public function testFailedRestoreIsTriedAgain()
	{
		$connection = new TStatementTimeoutTestConnection('mysql', '11.4.5-MariaDB');
		$command = new TStatementTimeoutTestCommand($connection);
		TStatementTimeout::apply($command, 2);
		$connection->pdo->fail = true;
		unset($command);
		$this->assertSame(['SET SESSION max_statement_time = 2'], $connection->pdo->executed);
		$connection->pdo->fail = false;
		TStatementTimeout::restore($connection);
		$this->assertSame('SET SESSION max_statement_time = DEFAULT', end($connection->pdo->executed));
	}

	public function testNoLimitAndUnsupportedDriverExecuteNothing()
	{
		$connection = new TStatementTimeoutTestConnection('mysql', '11.4.5-MariaDB');
		TStatementTimeout::apply(new TStatementTimeoutTestCommand($connection), 0);
		TStatementTimeout::apply(new TStatementTimeoutTestCommand($connection), -1);
		$this->assertSame([], $connection->pdo->executed);
		$firebird = new TStatementTimeoutTestConnection('firebird');
		TStatementTimeout::apply(new TStatementTimeoutTestCommand($firebird), 2);
		TStatementTimeout::restore($firebird);
		$this->assertSame([], $firebird->pdo->executed);
	}
}
