<?php

require_once(__DIR__ . '/../../common.php');
require_once(__DIR__ . '/../../MyBatisMapperTest.php');

class IbmMyBatisMapperTest extends MyBatisMapperTest
{
	protected static string $configClass = 'IbmBaseTestConfig';
}
