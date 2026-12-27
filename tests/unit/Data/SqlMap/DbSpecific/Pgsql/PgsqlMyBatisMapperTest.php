<?php

require_once(__DIR__ . '/../../common.php');
require_once(__DIR__ . '/../../MyBatisMapperTest.php');

class PgsqlMyBatisMapperTest extends MyBatisMapperTest
{
	protected static string $configClass = 'PgsqlBaseTestConfig';
}
