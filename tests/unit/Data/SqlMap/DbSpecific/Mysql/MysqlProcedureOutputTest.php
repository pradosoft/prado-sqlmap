<?php

require_once(__DIR__ . '/../../common.php');
require_once(__DIR__ . '/../../ProcedureOutputTest.php');

class MysqlProcedureOutputTest extends ProcedureOutputTest
{
	protected static string $configClass = 'MySQLBaseTestConfig';

	protected static array $createSql = [
		'CREATE PROCEDURE sqlmap_swap(INOUT first VARCHAR(64), INOUT second VARCHAR(64)) BEGIN DECLARE t VARCHAR(64); SET t = first; SET first = second; SET second = t; END',
		'CREATE PROCEDURE sqlmap_total(IN a INT, IN b INT, OUT total INT) BEGIN SET total = a + b; END',
	];

	protected static array $dropSql = [
		'DROP PROCEDURE IF EXISTS sqlmap_swap',
		'DROP PROCEDURE IF EXISTS sqlmap_total',
	];
}
