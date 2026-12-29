<?php

use Prado\Data\SqlMap\TSqlMapManager;

require_once(__DIR__ . '/../../common.php');
require_once(__DIR__ . '/../../ProcedureOutputTest.php');

/**
 * Output parameters on Firebird. A Firebird procedure declares its output
 * values in `RETURNS`, and `EXECUTE PROCEDURE` returns them as one row. The
 * argument list holds input parameters only.
 *
 * | Mapping | Firebird procedure |
 * |---|---|
 * | `INOUT` parameter | an input argument, and a `RETURNS` column for the value |
 * | `OUT` parameter | an input argument that the procedure ignores, and a `RETURNS` column for the value |
 *
 * `sqlmap_swap` returns `O_FIRST` and `O_SECOND`. Neither name matches a
 * property, and the columns match the output parameters by position.
 * `sqlmap_total` returns `TOTAL`, which matches the property `result.total`
 * by name.
 */
class FirebirdProcedureOutputTest extends ProcedureOutputTest
{
	protected static string $configClass = 'FirebirdBaseTestConfig';

	// pdo_firebird reads `:name` and `?` in SQL text as placeholders. The
	// procedure bodies contain neither.
	protected static array $createSql = [
		'CREATE OR ALTER PROCEDURE sqlmap_swap (p_first VARCHAR(64), p_second VARCHAR(64)) RETURNS (o_first VARCHAR(64), o_second VARCHAR(64)) AS BEGIN o_first = p_second; o_second = p_first; END',
		'CREATE OR ALTER PROCEDURE sqlmap_total (p_a INTEGER, p_b INTEGER, p_unused INTEGER) RETURNS (total INTEGER) AS BEGIN total = p_a + p_b; END',
	];

	protected static array $dropSql = [
		'DROP PROCEDURE sqlmap_swap',
		'DROP PROCEDURE sqlmap_total',
	];

	protected static string $swapCall = 'EXECUTE PROCEDURE sqlmap_swap(#{first, mode=INOUT}, #{second, mode=INOUT})';

	protected static string $totalCall = 'EXECUTE PROCEDURE sqlmap_total(#{a}, #{b}, #{result.total, mode=OUT, javaType=int})';

	/**
	 * The base class skips a test when the procedure DDL fails. With a
	 * Firebird connection, a DDL failure fails the test.
	 */
	protected function setUp(): void
	{
		try {
			parent::setUp();
		} catch (\PHPUnit\Framework\SkippedTest $e) {
			if ($this->connection !== null && $this->connection->getActive()) {
				$this->connection->setActive(false);
				$this->fail('Firebird is connected and the procedures were not created. ' . $e->getMessage());
			}
			throw $e;
		}
	}

	/**
	 * Drops the procedures and closes the connection. Firebird refuses to
	 * drop a procedure that a live statement uses, and `CREATE OR ALTER`
	 * replaces a procedure that stays. An open connection with uncommitted
	 * DDL blocks the next connection.
	 */
	protected function tearDown(): void
	{
		$connection = $this->connection;
		$this->manager = null;
		$this->connection = null;
		if ($connection === null) {
			return;
		}
		gc_collect_cycles();
		if ($connection->getActive()) {
			foreach (static::$dropSql as $sql) {
				try {
					$connection->createCommand($sql)->execute();
				} catch (\Throwable $e) {
					// The procedure is in use or does not exist.
				}
			}
		}
		$connection->setActive(false);
	}

	/**
	 * @param string $xml the content of a `<mapper namespace="Fb">` element.
	 * @return TSqlMapManager manager of the test connection with the mapper.
	 */
	private function createManager(string $xml): TSqlMapManager
	{
		$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
		file_put_contents($file, '<mapper namespace="Fb">' . $xml . '</mapper>');
		try {
			$manager = new TSqlMapManager($this->connection);
			$manager->configureXml($file);
		} finally {
			unlink($file);
		}
		return $manager;
	}

	/**
	 * The row strategy depends on this behavior of `pdo_firebird`. A failure
	 * here locates a failure of the other tests in the driver.
	 */
	public function testExecuteProcedureReturnsOneRowOfReturnsColumns()
	{
		$command = $this->connection->createCommand('EXECUTE PROCEDURE sqlmap_total(?, ?, ?)');
		$command->bindValue(1, 4, PDO::PARAM_INT);
		$command->bindValue(2, 38, PDO::PARAM_INT);
		$command->bindValue(3, null, PDO::PARAM_NULL);
		$reader = $command->query();
		$row = $reader->read();
		$next = $reader->read();
		$reader->close();
		unset($reader, $command);
		$this->assertIsArray($row, 'pdo_firebird returned no row for EXECUTE PROCEDURE: ' . var_export($row, true));
		$this->assertSame(['TOTAL'], array_keys($row), 'Columns of the row: ' . json_encode($row));
		$this->assertEquals(42, $row['TOTAL'], 'Row: ' . json_encode($row));
		$this->assertFalse($next, 'EXECUTE PROCEDURE returned a second row: ' . json_encode($next));
	}

	public function testDriverUsesTheRowStrategy()
	{
		$this->assertSame('firebird', strtolower((string) $this->connection->getDriverName()));
		$this->assertSame(
			\Prado\Data\SqlMap\Statements\TOutputParameters::ROW,
			\Prado\Data\SqlMap\Statements\TOutputParameters::getDriverStrategy($this->connection->getDriverName())
		);
	}

	/**
	 * The `column` attribute selects the `RETURNS` column. Firebird returns
	 * upper case column names, and the match ignores case. Each property
	 * names the column that returns its own input value, where a match by
	 * position exchanges the values.
	 */
	public function testColumnAttributeSelectsTheReturnsColumn()
	{
		$manager = $this->createManager(
			'<parameterMap id="byColumn">'
			. '<parameter property="first" column="o_second" mode="INOUT"/>'
			. '<parameter property="second" column="O_First" mode="INOUT"/>'
			. '</parameterMap>'
			. '<procedure id="swap" parameterMap="byColumn">EXECUTE PROCEDURE sqlmap_swap(?, ?)</procedure>'
		);
		$swap = new ProcedureOutputTestSwap();
		$manager->getSqlMapGateway()->update('Fb.swap', $swap);
		unset($manager);
		$this->assertSame('a@example.com', $swap->first, 'first reads the column O_SECOND.');
		$this->assertSame('b@example.com', $swap->second, 'second reads the column O_FIRST.');
	}

	public function testNullOutputValueIsWritten()
	{
		$manager = $this->createManager(
			'<update id="total">EXECUTE PROCEDURE sqlmap_total(#{a}, #{b}, #{total, mode=OUT})</update>'
		);
		$parameter = new \stdClass();
		$parameter->a = null;
		$parameter->b = 2;
		$parameter->total = 'unset';
		$manager->getSqlMapGateway()->update('Fb.total', $parameter);
		unset($manager);
		$this->assertNull($parameter->total, 'NULL + 2 is NULL, and the output value replaces the property.');
	}
}
