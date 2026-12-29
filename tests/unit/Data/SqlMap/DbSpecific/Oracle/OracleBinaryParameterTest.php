<?php

use Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandler;

require_once(__DIR__ . '/../../common.php');
require_once(__DIR__ . '/../../BinaryParameterTest.php');

/**
 * Writes a binary string as hexadecimal digits.
 */
class OracleHexBinaryHandler extends TSqlMapTypeHandler
{
	public function getParameter($object)
	{
		return $object === null ? null : strtoupper(bin2hex((string) $object));
	}

	public function getResult($string)
	{
		return $string;
	}

	public function createNewInstance($row = null)
	{
		return null;
	}
}

/**
 * The Oracle command of PRADO (TOracleDbCommand) writes every bound value into
 * the SQL text as a quoted literal, so the PDO type of a parameter has no effect
 * and raw bytes do not survive as a parameter value. A type handler sends the
 * bytes as hexadecimal digits and `HEXTORAW()` restores them in the database.
 * A string literal holds 4000 bytes (32767 with `MAX_STRING_SIZE=EXTENDED`), which
 * limits a value to 2000 bytes (16383).
 */
class OracleBinaryParameterTest extends BinaryParameterTest
{
	protected static string $configClass = 'OracleBaseTestConfig';

	protected static string $insertSql = 'INSERT INTO sqlmap_blobs (id, payload) VALUES (#{id}, HEXTORAW(#{payload,jdbcType=BLOB,typeHandler=OracleHexBinaryHandler}))';

	protected static ?string $hexSql = 'SELECT RAWTOHEX(DBMS_LOB.SUBSTR(payload, 2000, 1)) FROM sqlmap_blobs WHERE id = %d';

	/**
	 * Hexadecimal digits bound to a BLOB column without `HEXTORAW()` convert
	 * implicitly, as 1.x mappings rely on.
	 */
	public function testHexDigitsConvertImplicitly()
	{
		$this->insertPayload('Bin.addHex', 2, strtoupper(bin2hex(static::$payload)));
		$this->assertStoredBytes(static::$payload, 2);
	}

	/**
	 * The longest value that a 4000-byte literal carries.
	 */
	public function testTwoThousandBytes()
	{
		$payload = str_repeat(static::$payload, 100);
		$payload = substr($payload . $payload, 0, 2000);
		$this->insertPayload('Bin.add', 3, $payload);
		$this->assertStoredBytes($payload, 3);
	}

	protected function mapperBody(): string
	{
		return parent::mapperBody()
			. '<insert id="addHex">INSERT INTO sqlmap_blobs (id, payload) VALUES (#{id}, #{payload,jdbcType=BLOB})</insert>';
	}
}
