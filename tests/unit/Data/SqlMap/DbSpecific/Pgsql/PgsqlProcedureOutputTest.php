<?php

require_once(__DIR__ . '/../../common.php');
require_once(__DIR__ . '/../../ProcedureOutputTest.php');

class PgsqlProcedureOutputTest extends ProcedureOutputTest
{
	protected static string $configClass = 'PgsqlBaseTestConfig';

	protected static array $createSql = [
		'CREATE PROCEDURE sqlmap_swap(INOUT first text, INOUT second text) LANGUAGE plpgsql AS $$ DECLARE t text; BEGIN t := first; first := second; second := t; END $$',
		'CREATE PROCEDURE sqlmap_total(IN a integer, IN b integer, INOUT total integer) LANGUAGE plpgsql AS $$ BEGIN total := a + b; END $$',
	];

	protected static array $dropSql = [
		'DROP PROCEDURE IF EXISTS sqlmap_swap(text, text)',
		'DROP PROCEDURE IF EXISTS sqlmap_total(integer, integer, integer)',
	];

	protected static string $swapCall = 'CALL sqlmap_swap(#{first, mode=INOUT}::text, #{second, mode=INOUT}::text)';

	protected static string $totalCall = 'CALL sqlmap_total(#{a}::integer, #{b}::integer, #{result.total, mode=OUT, javaType=int}::integer)';
}
