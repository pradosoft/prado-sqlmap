<?php

use Prado\Data\SqlMap\TSqlMapManager;

require_once(__DIR__ . '/../../common.php');

/**
 * The `timeout` attribute limits a statement on MySQL and MariaDB and the
 * session returns to its default afterwards.
 */
class MysqlStatementTimeoutTest extends PHPUnit\Framework\TestCase
{
	private $connection;
	private TSqlMapManager $manager;
	private bool $mariaDb = false;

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
		$variable = $this->mariaDb ? '@@SESSION.max_statement_time' : '@@SESSION.max_execution_time';
		$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
		file_put_contents($file, '<mapper namespace="T">'
			. '<select id="slow" resultType="string" timeout="1">SELECT SLEEP(3)</select>'
			. '<select id="limit" resultType="float" timeout="4">SELECT ' . $variable . '</select>'
			. '<select id="show" resultType="float">SELECT ' . $variable . '</select>'
			. '</mapper>');
		try {
			$this->manager = new TSqlMapManager($this->connection);
			$this->manager->configureXml($file);
		} finally {
			unlink($file);
		}
	}

	public function testTimeoutEndsTheStatementAndTheSessionRecovers()
	{
		$gateway = $this->manager->getSqlMapGateway();
		$default = $gateway->queryForObject('T.show');
		$this->assertSame($this->mariaDb ? 4.0 : 4000.0, $gateway->queryForObject('T.limit'));
		$this->assertSame($default, $gateway->queryForObject('T.show'));
		$start = microtime(true);
		try {
			// MySQL ends SLEEP() without an error. MariaDB reports an error.
			$gateway->queryForObject('T.slow');
		} catch (\Prado\Exceptions\TDbException $e) {
		}
		$this->assertLessThan(2.5, microtime(true) - $start);
		unset($e);
		$this->assertSame($default, $gateway->queryForObject('T.show'));
	}

	public function testDefaultStatementTimeoutSetting()
	{
		$this->manager->setSetting('defaultStatementTimeout', 9);
		$gateway = $this->manager->getSqlMapGateway();
		$this->assertSame($this->mariaDb ? 9.0 : 9000.0, $gateway->queryForObject('T.show'));
		$this->assertSame($this->mariaDb ? 4.0 : 4000.0, $gateway->queryForObject('T.limit'));
	}
}
