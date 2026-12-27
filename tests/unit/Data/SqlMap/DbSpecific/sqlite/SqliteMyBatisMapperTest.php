<?php

require_once(__DIR__ . '/../../MyBatisMapperTest.php');

class SqliteMyBatisMapperTest extends MyBatisMapperTest
{
	protected static string $configClass = 'SQLiteBaseTestConfig';
}
