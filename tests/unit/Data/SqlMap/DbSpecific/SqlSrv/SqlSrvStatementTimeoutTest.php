<?php

use Prado\Data\SqlMap\TSqlMapManager;

require_once(__DIR__ . '/../../common.php');

/**
 * The `timeout` attribute limits a statement on SQL Server. The limit belongs
 * to the statement, and the next statement runs without it.
 */
class SqlSrvStatementTimeoutTest extends PHPUnit\Framework\TestCase
{
	private $connection;
	private TSqlMapManager $manager;

	protected function setUp(): void
	{
		try {
			$this->connection = (new SqlSrvBaseTestConfig())->getConnection();
			$this->connection->setActive(true);
		} catch (\Throwable $e) {
			$this->markTestSkipped('SQL Server is unavailable: ' . $e->getMessage());
		}
		$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
		file_put_contents($file, '<mapper namespace="T">'
			. '<update id="slow" timeout="1">WAITFOR DELAY \'00:00:04\'</update>'
			. '<update id="wait">WAITFOR DELAY \'00:00:02\'</update>'
			. '<select id="one" resultType="int" timeout="4">SELECT 1</select>'
			. '</mapper>');
		try {
			$this->manager = new TSqlMapManager($this->connection);
			$this->manager->configureXml($file);
		} finally {
			unlink($file);
		}
	}

	public function testTimeoutEndsTheStatement()
	{
		$gateway = $this->manager->getSqlMapGateway();
		$this->assertSame(1, $gateway->queryForObject('T.one'));
		$start = microtime(true);
		try {
			$gateway->update('T.slow');
			$this->fail('The statement did not time out.');
		} catch (\Prado\Exceptions\TDbException $e) {
			$this->assertLessThan(3.5, microtime(true) - $start);
		}
		unset($e);
		$this->assertSame(1, $gateway->queryForObject('T.one'));
	}

	public function testStatementWithoutATimeoutRunsToTheEnd()
	{
		$gateway = $this->manager->getSqlMapGateway();
		$this->manager->setSetting('defaultStatementTimeout', 1);
		try {
			$gateway->update('T.wait');
			$this->fail('The default limit did not apply.');
		} catch (\Prado\Exceptions\TDbException $e) {
		}
		unset($e);
		$this->manager->setSetting('defaultStatementTimeout', null);
		$start = microtime(true);
		$gateway->update('T.wait');
		$this->assertGreaterThan(1.5, microtime(true) - $start);
	}
}
