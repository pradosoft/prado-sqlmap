<?php

use Prado\Data\SqlMap\Statements\TStatementTimeout;
use Prado\Data\SqlMap\TSqlMapManager;

require_once(__DIR__ . '/../../common.php');

/**
 * The `timeout` attribute limits a statement on MySQL and MariaDB and the
 * session returns to its default afterwards. The test reads the server
 * version and asserts the behavior of the server it runs on.
 *
 * | | MySQL | MariaDB |
 * |---|---|---|
 * | Session variable | `max_execution_time`, milliseconds | `max_statement_time`, seconds |
 * | Limited statements | `SELECT` | every statement |
 * | Error of a row query | 3024 | 1969 |
 * | `SELECT SLEEP(n)` without a table | returns 1 | returns 1 |
 */
class MysqlStatementTimeoutTest extends PHPUnit\Framework\TestCase
{
	private const ROWS = '(SELECT 1 AS n UNION ALL SELECT 2 UNION ALL SELECT 3) t';

	private $connection;
	private TSqlMapManager $manager;
	private bool $mariaDb = false;
	private string $server = '';
	private string $variable = '';

	protected function setUp(): void
	{
		try {
			$this->connection = (new MySQLBaseTestConfig())->getConnection();
			$this->connection->setActive(true);
		} catch (\Throwable $e) {
			$this->markTestSkipped('MySQL is unavailable: ' . $e->getMessage());
		}
		$version = (string) $this->connection->getPdoInstance()->getAttribute(PDO::ATTR_SERVER_VERSION);
		$this->mariaDb = stripos($version, 'mariadb') !== false;
		$this->server = ($this->mariaDb ? 'MariaDB ' : 'MySQL ') . $version;
		$this->variable = $this->mariaDb ? '@@SESSION.max_statement_time' : '@@SESSION.max_execution_time';
		$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
		file_put_contents($file, '<mapper namespace="T">'
			. '<select id="slow" resultType="string" timeout="1">SELECT SLEEP(3)</select>'
			. '<select id="slowRows" resultType="string" timeout="1">SELECT SLEEP(2) FROM ' . self::ROWS . '</select>'
			. '<update id="slowWrite" timeout="1">DO SLEEP(3)</update>'
			. '<select id="limit" resultType="float" timeout="4">SELECT ' . $this->variable . '</select>'
			. '<select id="show" resultType="float">SELECT ' . $this->variable . '</select>'
			. '</mapper>');
		try {
			$this->manager = new TSqlMapManager($this->connection);
			$this->manager->configureXml($file);
		} finally {
			unlink($file);
		}
	}

	/**
	 * @param int $seconds limit in seconds.
	 * @return float the value of the session variable for the limit.
	 */
	private function limit(int $seconds): float
	{
		return $this->mariaDb ? (float) $seconds : $seconds * 1000.0;
	}

	public function testServerIsDetected()
	{
		$sql = TStatementTimeout::getSessionSql(
			'mysql',
			2,
			(string) $this->connection->getPdoInstance()->getAttribute(PDO::ATTR_SERVER_VERSION)
		);
		$comment = (string) $this->connection->createCommand('SELECT @@version_comment')->queryScalar();
		$this->assertSame(
			stripos($comment, 'mariadb') !== false,
			$this->mariaDb,
			'The server version "' . $this->server . '" and @@version_comment "' . $comment . '" name different servers.'
		);
		$this->assertSame(
			$this->mariaDb
				? ['SET SESSION max_statement_time = 2', 'SET SESSION max_statement_time = DEFAULT']
				: ['SET SESSION max_execution_time = 2000', 'SET SESSION max_execution_time = DEFAULT'],
			$sql,
			$this->server
		);
	}

	public function testTimeoutEndsTheStatementAndTheSessionRecovers()
	{
		$gateway = $this->manager->getSqlMapGateway();
		$default = $gateway->queryForObject('T.show');
		$this->assertSame($this->limit(4), $gateway->queryForObject('T.limit'), $this->server);
		$this->assertSame($default, $gateway->queryForObject('T.show'), $this->server);
		$start = microtime(true);
		$result = null;
		$error = null;
		try {
			// The server interrupts SLEEP() of a query without a table, and
			// SLEEP() returns 1 without an error.
			$result = $gateway->queryForObject('T.slow');
		} catch (\Prado\Exceptions\TDbException $e) {
			$error = $e->getMessage();
		}
		$elapsed = microtime(true) - $start;
		unset($e);
		$this->assertLessThan(2.5, $elapsed, 'The limit of 1 second did not end SLEEP(3) on ' . $this->server . '.');
		if ($error === null) {
			$this->assertSame('1', $result, 'An interrupted SLEEP() returns 1 on ' . $this->server . '.');
		} else {
			$this->assertMatchesRegularExpression('/\b(1969|3024)\b/', $error, $this->server);
		}
		$this->assertSame($default, $gateway->queryForObject('T.show'), $this->server);
	}

	public function testTimeoutOfARowQueryThrows()
	{
		$gateway = $this->manager->getSqlMapGateway();
		$default = $gateway->queryForObject('T.show');
		$start = microtime(true);
		try {
			$rows = $gateway->queryForList('T.slowRows');
			$this->fail('The statement did not time out on ' . $this->server . '. It returned ' . json_encode($rows) . '.');
		} catch (\Prado\Exceptions\TDbException $e) {
			$this->assertLessThan(3.5, microtime(true) - $start, $this->server);
			// MariaDB reports error 1969 and MySQL reports error 3024.
			$this->assertStringContainsString($this->mariaDb ? '1969' : '3024', $e->getMessage(), $this->server);
		}
		unset($e);
		$this->assertSame($default, $gateway->queryForObject('T.show'), $this->server);
	}

	public function testWriteStatementIsLimitedOnMariaDbOnly()
	{
		$gateway = $this->manager->getSqlMapGateway();
		$default = $gateway->queryForObject('T.show');
		$start = microtime(true);
		try {
			$gateway->update('T.slowWrite');
		} catch (\Prado\Exceptions\TDbException $e) {
			$this->assertTrue($this->mariaDb, 'MySQL limits SELECT statements only: ' . $e->getMessage());
		}
		$elapsed = microtime(true) - $start;
		unset($e);
		if ($this->mariaDb) {
			$this->assertLessThan(2.5, $elapsed, 'max_statement_time did not end DO SLEEP(3) on ' . $this->server . '.');
		} else {
			$this->assertGreaterThan(2.5, $elapsed, 'max_execution_time ended DO SLEEP(3) on ' . $this->server . '.');
		}
		$this->assertSame($default, $gateway->queryForObject('T.show'), $this->server);
	}

	public function testDefaultStatementTimeoutSetting()
	{
		$this->manager->setSetting('defaultStatementTimeout', 9);
		$gateway = $this->manager->getSqlMapGateway();
		$this->assertSame($this->limit(9), $gateway->queryForObject('T.show'), $this->server);
		$this->assertSame($this->limit(4), $gateway->queryForObject('T.limit'), $this->server);
	}

	public function testLimitHoldsWhenACommandIsReused()
	{
		$show = $this->connection->createCommand('SELECT ' . $this->variable);
		$default = (float) $show->queryScalar();
		$first = $this->connection->createCommand('SELECT 1');
		TStatementTimeout::apply($first, 4);
		$this->assertSame($this->limit(4), (float) $show->queryScalar(), $this->server);
		TStatementTimeout::apply($first, 4);
		$this->assertSame($this->limit(4), (float) $show->queryScalar(), $this->server);
		$second = $this->connection->createCommand('SELECT 2');
		TStatementTimeout::apply($second, 6);
		unset($first);
		$this->assertSame($this->limit(6), (float) $show->queryScalar(), $this->server);
		unset($second);
		$this->assertSame($default, (float) $show->queryScalar(), $this->server);
	}
}
