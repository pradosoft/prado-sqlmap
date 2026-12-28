<?php

require_once(__DIR__ . '/../../common.php');
require_once(__DIR__ . '/../../ProcedureOutputTest.php');

class SqlSrvProcedureOutputTest extends ProcedureOutputTest
{
	protected static string $configClass = 'SqlSrvBaseTestConfig';

	protected static array $createSql = [
		'CREATE PROCEDURE sqlmap_swap @first VARCHAR(64) OUTPUT, @second VARCHAR(64) OUTPUT AS BEGIN DECLARE @t VARCHAR(64); SET @t = @first; SET @first = @second; SET @second = @t; END',
		'CREATE PROCEDURE sqlmap_total @a INT, @b INT, @total INT OUTPUT AS BEGIN SET @total = @a + @b; END',
	];

	protected static array $dropSql = [
		'DROP PROCEDURE sqlmap_swap',
		'DROP PROCEDURE sqlmap_total',
	];

	protected static string $swapCall = '{CALL sqlmap_swap(#{first, mode=INOUT}, #{second, mode=INOUT})}';

	protected static string $totalCall = '{CALL sqlmap_total(#{a}, #{b}, #{result.total, mode=OUT, javaType=int})}';
}
