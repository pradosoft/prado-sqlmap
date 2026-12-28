<?php

use Prado\Data\SqlMap\TSqlMapManager;

require_once(__DIR__ . '/../../common.php');

/**
 * The `timeout` attribute limits a statement on PostgreSQL and the session
 * returns to its default afterwards.
 */
class PgsqlStatementTimeoutTest extends PHPUnit\Framework\TestCase
{
	private $connection;
	private TSqlMapManager $manager;

	protected function setUp(): void
	{
		try {
			$this->connection = (new PgsqlBaseTestConfig())->getConnection();
			$this->connection->setActive(true);
		} catch (\Throwable $e) {
			$this->markTestSkipped('PostgreSQL is unavailable: ' . $e->getMessage());
		}
		$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
		file_put_contents($file, '<mapper namespace="T">'
			. '<select id="slow" resultType="string" timeout="1">SELECT pg_sleep(3)</select>'
			. '<select id="limit" resultType="string" timeout="4">SHOW statement_timeout</select>'
			. '<select id="show" resultType="string">SHOW statement_timeout</select>'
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
		$this->assertSame('4s', $gateway->queryForObject('T.limit'));
		$gateway->clearCache();
		$this->assertSame($default, $gateway->queryForObject('T.show'));
		$start = microtime(true);
		try {
			$gateway->queryForObject('T.slow');
			$this->fail('The statement did not time out.');
		} catch (\Prado\Exceptions\TDbException $e) {
			$this->assertLessThan(2.5, microtime(true) - $start);
		}
		unset($e);
		$gateway->clearCache();
		$this->assertSame($default, $gateway->queryForObject('T.show'));
	}

	public function testDefaultStatementTimeoutSetting()
	{
		$this->manager->setSetting('defaultStatementTimeout', 9);
		$gateway = $this->manager->getSqlMapGateway();
		$this->assertSame('9s', $gateway->queryForObject('T.show'));
		$this->assertSame('4s', $gateway->queryForObject('T.limit'));
	}

	public function testLimitHoldsWhenACommandIsReused()
	{
		$default = $this->connection->createCommand('SHOW statement_timeout')->queryScalar();
		$show = $this->connection->createCommand('SHOW statement_timeout');
		$first = $this->connection->createCommand('SELECT 1');
		\Prado\Data\SqlMap\Statements\TStatementTimeout::apply($first, 4);
		$this->assertSame('4s', $show->queryScalar());
		\Prado\Data\SqlMap\Statements\TStatementTimeout::apply($first, 4);
		$this->assertSame('4s', $show->queryScalar());
		$second = $this->connection->createCommand('SELECT 2');
		\Prado\Data\SqlMap\Statements\TStatementTimeout::apply($second, 6);
		unset($first);
		$this->assertSame('6s', $show->queryScalar());
		unset($second);
		$this->assertSame($default, $show->queryScalar());
	}
}
