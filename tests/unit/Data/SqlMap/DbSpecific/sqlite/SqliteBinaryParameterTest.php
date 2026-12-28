<?php

require_once(__DIR__ . '/../../common.php');
require_once(__DIR__ . '/../../BinaryParameterTest.php');

class SqliteBinaryParameterTest extends BinaryParameterTest
{
	protected static string $configClass = 'SQLiteBaseTestConfig';
}
