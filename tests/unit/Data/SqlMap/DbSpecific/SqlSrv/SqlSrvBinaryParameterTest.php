<?php

require_once(__DIR__ . '/../../common.php');
require_once(__DIR__ . '/../../BinaryParameterTest.php');

class SqlSrvBinaryParameterTest extends BinaryParameterTest
{
	protected static string $configClass = 'SqlSrvBaseTestConfig';

	protected static string $createSql = 'CREATE TABLE sqlmap_blobs (id INTEGER, payload VARBINARY(MAX))';

	// pdo_sqlsrv takes the string without a type, as character data.
	protected static string $insertSql = 'INSERT INTO sqlmap_blobs (id, payload) VALUES (#{id}, CONVERT(VARBINARY(MAX), CONVERT(VARCHAR(MAX), #{payload,jdbcType=BLOB})))';

	protected static string $payload = 'binary text';
}
