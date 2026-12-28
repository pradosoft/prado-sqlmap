<?php

require_once(__DIR__ . '/../../common.php');
require_once(__DIR__ . '/../../BinaryParameterTest.php');

class IbmBinaryParameterTest extends BinaryParameterTest
{
	protected static string $configClass = 'IbmBaseTestConfig';

	protected static string $createSql = 'CREATE TABLE sqlmap_blobs (id INTEGER, payload BLOB(1M))';
}
