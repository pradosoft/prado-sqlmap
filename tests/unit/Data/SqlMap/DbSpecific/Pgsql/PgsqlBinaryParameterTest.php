<?php

require_once(__DIR__ . '/../../common.php');
require_once(__DIR__ . '/../../BinaryParameterTest.php');

class PgsqlBinaryParameterTest extends BinaryParameterTest
{
	protected static string $configClass = 'PgsqlBaseTestConfig';

	protected static string $createSql = 'CREATE TABLE sqlmap_blobs (id INTEGER, payload bytea)';
}
