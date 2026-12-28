<?php

use Prado\Data\SqlMap\TSqlMapManager;

require_once(__DIR__ . '/common.php');

class ProcedureOutputTestSwap
{
	public $first = 'a@example.com';
	public $second = 'b@example.com';
	public $total;
}

/**
 * `OUT` and `INOUT` parameters of a stored procedure are written to the
 * parameter object. Each driver wrapper supplies the procedure DDL.
 */
abstract class ProcedureOutputTest extends PHPUnit\Framework\TestCase
{
	protected static string $configClass = '';

	/** @var string[] statements that create the procedures `sqlmap_swap` and `sqlmap_total`. */
	protected static array $createSql = [];

	/** @var string[] statements that drop the procedures. */
	protected static array $dropSql = [];

	/** @var string call syntax of `sqlmap_swap(INOUT first, INOUT second)`. */
	protected static string $swapCall = 'CALL sqlmap_swap(#{first, mode=INOUT}, #{second, mode=INOUT})';

	/** @var string call syntax of `sqlmap_total(IN a, IN b, OUT total)`. */
	protected static string $totalCall = 'CALL sqlmap_total(#{a}, #{b}, #{result.total, mode=OUT, javaType=int})';

	protected $connection;
	protected ?TSqlMapManager $manager = null;

	protected function setUp(): void
	{
		try {
			$this->connection = (new static::$configClass())->getConnection();
			$this->connection->setActive(true);
			foreach (static::$dropSql as $sql) {
				try {
					$this->connection->createCommand($sql)->execute();
				} catch (\Throwable $e) {
					// The procedure does not exist yet.
				}
			}
			foreach (static::$createSql as $sql) {
				$this->connection->createCommand($sql)->execute();
			}
		} catch (\Throwable $e) {
			$this->markTestSkipped('Stored procedures are unavailable: ' . $e->getMessage());
		}
		$xml = '<mapper namespace="Proc">'
			. '<update id="swap">' . static::$swapCall . '</update>'
			. '<update id="total">' . static::$totalCall . '</update>'
			. '<parameterMap id="swapMap"><parameter property="first" mode="INOUT"/><parameter property="second" direction="InputOutput"/></parameterMap>'
			. '<procedure id="swapByMap" parameterMap="swapMap">' . preg_replace('/#\{[^}]*\}/', '?', static::$swapCall) . '</procedure>'
			. '</mapper>';
		$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
		file_put_contents($file, $xml);
		try {
			$this->manager = new TSqlMapManager($this->connection);
			$this->manager->configureXml($file);
		} finally {
			unlink($file);
		}
	}

	protected function tearDown(): void
	{
		if ($this->manager !== null) {
			foreach (static::$dropSql as $sql) {
				$this->connection->createCommand($sql)->execute();
			}
		}
	}

	public function testInOutParametersAreWrittenBack()
	{
		$swap = new ProcedureOutputTestSwap();
		$this->manager->getSqlMapGateway()->update('Proc.swap', $swap);
		$this->assertSame('b@example.com', $swap->first);
		$this->assertSame('a@example.com', $swap->second);
	}

	public function testParameterMapModes()
	{
		$swap = new ProcedureOutputTestSwap();
		$this->manager->getSqlMapGateway()->update('Proc.swapByMap', $swap);
		$this->assertSame('b@example.com', $swap->first);
		$this->assertSame('a@example.com', $swap->second);
	}

	public function testOutParameterIsConvertedAndSetOnNestedProperty()
	{
		$parameter = new \stdClass();
		$parameter->a = 4;
		$parameter->b = 38;
		$parameter->result = new ProcedureOutputTestSwap();
		$this->manager->getSqlMapGateway()->update('Proc.total', $parameter);
		$this->assertSame(42, $parameter->result->total);
	}

	public function testArrayParameterIsLeftUnchanged()
	{
		$parameter = ['first' => 'x', 'second' => 'y'];
		$this->manager->getSqlMapGateway()->update('Proc.swap', $parameter);
		$this->assertSame(['first' => 'x', 'second' => 'y'], $parameter);
	}
}
