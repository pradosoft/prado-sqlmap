<?php

require_once(__DIR__ . '/../../common.php');
require_once(__DIR__ . '/../../BinaryParameterTest.php');

class OracleBinaryParameterTest extends BinaryParameterTest
{
	protected static string $configClass = 'OracleBaseTestConfig';

	// pdo_oci takes the string without a type. Oracle reads it as hexadecimal digits.
	protected static string $payload = '000102FEFF62696E617279';

	protected static ?string $stored = "\x00\x01\x02\xfe\xffbinary";
}
