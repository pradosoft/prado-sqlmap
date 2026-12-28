<?php

require_once(__DIR__ . '/../../common.php');
require_once(__DIR__ . '/../../BinaryParameterTest.php');

class MysqlBinaryParameterTest extends BinaryParameterTest
{
	protected static string $configClass = 'MySQLBaseTestConfig';
}
