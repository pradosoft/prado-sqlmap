<?php

use Prado\Data\SqlMap\DataMapper\TSqlMapExecutionException;
use Prado\Data\SqlMap\TSqlMapManager;

require_once(__DIR__ . '/../../common.php');

/**
 * The Oracle command of PRADO writes parameter values into the SQL text and
 * binds no variable. A statement with an `OUT` or `INOUT` parameter throws.
 */
class OracleProcedureOutputTest extends PHPUnit\Framework\TestCase
{
	public function testOutputParameterThrows()
	{
		try {
			$connection = (new OracleBaseTestConfig())->getConnection();
			$connection->setActive(true);
		} catch (\Throwable $e) {
			$this->markTestSkipped('Oracle is unavailable: ' . $e->getMessage());
		}
		$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
		file_put_contents($file, '<mapper namespace="Proc">'
			. '<update id="total">BEGIN sqlmap_total(#{a}, #{b}, #{total, mode=OUT}); END;</update></mapper>');
		try {
			$manager = new TSqlMapManager($connection);
			$manager->configureXml($file);
		} finally {
			unlink($file);
		}
		$parameter = new \stdClass();
		$parameter->a = 4;
		$parameter->b = 38;
		$parameter->total = null;
		$this->expectException(TSqlMapExecutionException::class);
		$this->expectExceptionMessage('Proc.total');
		$manager->getSqlMapGateway()->update('Proc.total', $parameter);
	}
}
