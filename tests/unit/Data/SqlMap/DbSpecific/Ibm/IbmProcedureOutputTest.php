<?php

require_once(__DIR__ . '/../../common.php');
require_once(__DIR__ . '/../../ProcedureOutputTest.php');

class IbmProcedureOutputTest extends ProcedureOutputTest
{
	protected static string $configClass = 'IbmBaseTestConfig';

	protected static array $createSql = [
		'CREATE OR REPLACE PROCEDURE sqlmap_swap(INOUT p_first VARCHAR(64), INOUT p_second VARCHAR(64)) LANGUAGE SQL BEGIN DECLARE t VARCHAR(64); SET t = p_first; SET p_first = p_second; SET p_second = t; END',
		'CREATE OR REPLACE PROCEDURE sqlmap_total(IN p_a INTEGER, IN p_b INTEGER, OUT p_total INTEGER) LANGUAGE SQL BEGIN SET p_total = p_a + p_b; END',
	];

	protected static array $dropSql = [
		'DROP PROCEDURE sqlmap_swap',
		'DROP PROCEDURE sqlmap_total',
	];
}
