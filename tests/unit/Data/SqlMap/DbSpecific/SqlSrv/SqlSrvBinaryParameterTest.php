<?php

require_once(__DIR__ . '/../../common.php');
require_once(__DIR__ . '/../../BinaryParameterTest.php');

/**
 * pdo_sqlsrv sends a parameter as binary only with `PDO::SQLSRV_ENCODING_BINARY`.
 * TPreparedCommand binds a binary `dbType` that way for a stream and for a string
 * that is not valid UTF-8. A string that is valid UTF-8 binds as character data.
 */
class SqlSrvBinaryParameterTest extends BinaryParameterTest
{
	protected static string $configClass = 'SqlSrvBaseTestConfig';

	protected static string $createSql = 'CREATE TABLE sqlmap_blobs (id INTEGER, payload VARBINARY(MAX))';

	protected static ?string $hexSql = 'SELECT CONVERT(VARCHAR(MAX), payload, 2) FROM sqlmap_blobs WHERE id = %d';

	/**
	 * A stream binds as binary whatever its bytes are.
	 */
	public function testStreamIsStoredUnchanged()
	{
		foreach ([2 => 'valid UTF-8 text', 3 => static::$payload] as $id => $payload) {
			$stream = fopen('php://memory', 'w+b');
			fwrite($stream, $payload);
			rewind($stream);
			$this->insertPayload('Bin.add', $id, $stream);
			$this->assertStoredBytes($payload, $id);
		}
	}

	/**
	 * A string longer than the 8000 bytes of a sized `varbinary` parameter.
	 */
	public function testLongBinaryStringIsStoredUnchanged()
	{
		$payload = str_repeat(static::$payload, 1000);
		$this->insertPayload('Bin.add', 4, $payload);
		$this->assertStoredBytes($payload, 4);
	}

	/**
	 * A string that is valid UTF-8 binds as character data, as in 1.x. SQL Server
	 * does not convert character data to `varbinary` implicitly, so the statement
	 * converts it.
	 */
	public function testUtf8StringBindsAsCharacterData()
	{
		$this->insertPayload('Bin.addText', 5, 'binary text');
		$this->assertStoredBytes('binary text', 5);
	}

	protected function mapperBody(): string
	{
		return parent::mapperBody()
			. '<insert id="addText">INSERT INTO sqlmap_blobs (id, payload) VALUES (#{id}, CONVERT(VARBINARY(MAX), CONVERT(VARCHAR(MAX), #{payload,jdbcType=BLOB})))</insert>';
	}
}
