<?php

use PHPUnit\Framework\TestCase;
use Prado\Data\SqlMap\Statements\TPreparedCommand;
use Prado\Data\SqlMap\TSqlMapManager;
use Prado\Data\TDbConnection;

/**
 * Records the parameters that a command binds.
 */
class BinaryBindRecorder
{
	public array $values = [];
	public array $params = [];
	public int $prepared = 0;
	public $encoding = 65001;

	public function __construct(private string $_driver)
	{
	}

	public function getConnection()
	{
		return $this;
	}

	public function getDriverName()
	{
		return $this->_driver;
	}

	public function getPdoInstance()
	{
		return $this;
	}

	public function getAttribute($attribute)
	{
		if ($this->encoding instanceof \Throwable) {
			throw $this->encoding;
		}
		return $this->encoding;
	}

	public function prepare()
	{
		$this->prepared++;
	}

	public function getPdoStatement()
	{
		return $this;
	}

	public function bindParam($position, &$value, $type = null, $length = null, $options = null)
	{
		$this->params[$position] = [$value, $type, $length, $options];
	}

	public function bindValue($position, $value, $type = null)
	{
		$this->values[$position] = func_num_args() > 2 ? [$value, $type] : [$value];
	}

	public function getColumnTypeFromValue($value)
	{
		return match (gettype($value)) {
			'boolean' => \PDO::PARAM_BOOL,
			'integer' => \PDO::PARAM_INT,
			'string' => \PDO::PARAM_STR,
			'NULL' => \PDO::PARAM_NULL,
			default => null,
		};
	}
}

class TPreparedCommandBinaryProbe extends TPreparedCommand
{
	public function bind($manager, $command, $prepared, $statement, $parameter)
	{
		$this->applyParameterMap($manager, $command, $prepared, $statement, $parameter);
	}
}

/**
 * Binding of a binary `dbType` by driver.
 */
class TPreparedCommandBinaryTest extends TestCase
{
	private const BYTES = "\x00\x01\xfe\xff'bin";

	private function bind(string $driver, $payload, string $dbType = 'BLOB', $encoding = 65001): BinaryBindRecorder
	{
		$connection = new TDbConnection('sqlite::memory:');
		$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
		file_put_contents($file, '<mapper namespace="Bin"><insert id="add">INSERT INTO t (id, payload) VALUES (#{id}, #{payload,jdbcType=' . $dbType . '})</insert></mapper>');
		try {
			$manager = new TSqlMapManager($connection);
			$manager->configureXml($file);
		} finally {
			unlink($file);
		}
		$statement = $manager->getMappedStatement('Bin.add')->getStatement();
		$parameter = ['id' => 1, 'payload' => $payload];
		$prepared = $statement->getSqlText()->getPreparedStatement($parameter);
		$command = new BinaryBindRecorder($driver);
		$command->encoding = $encoding;
		(new TPreparedCommandBinaryProbe())->bind($manager, $command, $prepared, $statement, $parameter);
		return $command;
	}

	public function testSqlSrvBindsNonUtf8StringAsBinary()
	{
		$command = $this->bind('sqlsrv', self::BYTES);
		$this->assertSame([2 => [self::BYTES, \PDO::PARAM_LOB, 0, 2]], $command->params);
		$this->assertSame([1], array_keys($command->values));
		$this->assertSame(1, $command->prepared);
	}

	public function testSqlSrvBindsExplicitLobTypeAsBinary()
	{
		$command = $this->bind('sqlsrv', self::BYTES, 'PDO::PARAM_LOB');
		$this->assertSame([2 => [self::BYTES, \PDO::PARAM_LOB, 0, 2]], $command->params);
	}

	public function testSqlSrvBindsUtf8StringWithoutType()
	{
		foreach (['text', 'caf' . "\xc3\xa9", ''] as $text) {
			$command = $this->bind('sqlsrv', $text);
			$this->assertSame([], $command->params);
			$this->assertSame([$text], $command->values[2]);
		}
	}

	public function testSqlSrvBindsStreamAsBinary()
	{
		$stream = fopen('php://memory', 'w+b');
		$command = $this->bind('sqlsrv', $stream);
		$this->assertSame([2 => [$stream, \PDO::PARAM_LOB, 0, 2]], $command->params);
		fclose($stream);
	}

	public function testSqlSrvSystemEncodingKeepsStringAsCharacterData()
	{
		$command = $this->bind('sqlsrv', self::BYTES, 'BLOB', 3);
		$this->assertSame([], $command->params);
		$this->assertSame([self::BYTES], $command->values[2]);
	}

	public function testSqlSrvUnreadableEncodingBindsAsBinary()
	{
		$command = $this->bind('sqlsrv', self::BYTES, 'BLOB', new \RuntimeException('no attribute'));
		$this->assertSame([2 => [self::BYTES, \PDO::PARAM_LOB, 0, 2]], $command->params);
	}

	public function testSqlSrvNonBinaryTypeIsUnchanged()
	{
		$command = $this->bind('sqlsrv', self::BYTES, 'VARCHAR');
		$this->assertSame([], $command->params);
		$this->assertSame([self::BYTES, \PDO::PARAM_STR], $command->values[2]);
	}

	public function testOracleBindsStringWithoutType()
	{
		$command = $this->bind('oci', self::BYTES);
		$this->assertSame([], $command->params);
		$this->assertSame([self::BYTES], $command->values[2]);
	}

	public function testOtherDriverBindsLob()
	{
		$command = $this->bind('pgsql', self::BYTES);
		$this->assertSame([], $command->params);
		$this->assertSame([self::BYTES, \PDO::PARAM_LOB], $command->values[2]);
	}
}
