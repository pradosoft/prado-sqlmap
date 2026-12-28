<?php

require_once(__DIR__ . '/../../common.php');
require_once(__DIR__ . '/../../ProcedureOutputTest.php');

class OracleProcedureOutputTest extends ProcedureOutputTest
{
	protected static string $configClass = 'OracleBaseTestConfig';

	protected static array $createSql = [
		'CREATE OR REPLACE PROCEDURE sqlmap_swap(p_first IN OUT VARCHAR2, p_second IN OUT VARCHAR2) AS t VARCHAR2(64); BEGIN t := p_first; p_first := p_second; p_second := t; END;',
		'CREATE OR REPLACE PROCEDURE sqlmap_total(p_a IN NUMBER, p_b IN NUMBER, p_total OUT NUMBER) AS BEGIN p_total := p_a + p_b; END;',
	];

	protected static array $dropSql = [
		'DROP PROCEDURE sqlmap_swap',
		'DROP PROCEDURE sqlmap_total',
	];

	protected static string $swapCall = 'BEGIN sqlmap_swap(#{first, mode=INOUT}, #{second, mode=INOUT}); END;';

	protected static string $totalCall = 'BEGIN sqlmap_total(#{a}, #{b}, #{result.total, mode=OUT, javaType=int}); END;';
}
