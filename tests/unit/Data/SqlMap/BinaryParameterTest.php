<?php

use Prado\Data\SqlMap\TSqlMapManager;

require_once(__DIR__ . '/common.php');

/**
 * A string parameter with a binary `jdbcType` is stored in a binary column
 * and read back byte for byte. Each driver wrapper supplies the column type.
 */
abstract class BinaryParameterTest extends PHPUnit\Framework\TestCase
{
	protected static string $configClass = '';

	/** @var string statement that creates the table `sqlmap_blobs(id, payload)`. */
	protected static string $createSql = 'CREATE TABLE sqlmap_blobs (id INTEGER, payload BLOB)';

	/** @var string insert statement of the mapper. */
	protected static string $insertSql = 'INSERT INTO sqlmap_blobs (id, payload) VALUES (#{id}, #{payload,jdbcType=BLOB})';

	/**
	 * @var string the bytes that the test binds: NUL, control bytes, 0xFE 0xFF, both
	 * quotes, a backslash, a lone continuation byte, a truncated UTF-8 sequence, and
	 * a trailing NUL. The string is not valid UTF-8.
	 */
	protected static string $payload = "\x00\x01\x02\xfe\xff'\"\\\x80binary\xc3\x28\x00";

	/** @var ?string the bytes that the column holds, null when they are the bound string. */
	protected static ?string $stored = null;

	/**
	 * @var ?string query with a `%d` for the row id that returns the hexadecimal
	 * digits of the stored bytes, computed by the database. Null skips this check.
	 */
	protected static ?string $hexSql = null;

	protected $connection;
	protected ?TSqlMapManager $manager = null;

	protected function setUp(): void
	{
		try {
			$this->connection = (new static::$configClass())->getConnection();
			$this->connection->setActive(true);
		} catch (\Throwable $e) {
			$this->markTestSkipped('The database is unavailable: ' . $e->getMessage());
		}
		$this->dropTable();
		$this->connection->createCommand(static::$createSql)->execute();
		$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
		file_put_contents($file, '<mapper namespace="Bin">' . $this->mapperBody() . '</mapper>');
		try {
			$this->manager = new TSqlMapManager($this->connection);
			$this->manager->configureXml($file);
		} finally {
			unlink($file);
		}
	}

	protected function tearDown(): void
	{
		if ($this->manager !== null) {
			$this->dropTable();
		}
	}

	protected function dropTable(): void
	{
		try {
			$this->connection->createCommand('DROP TABLE sqlmap_blobs')->execute();
		} catch (\Throwable $e) {
			// The table does not exist yet.
		}
	}

	/**
	 * @return string the statements of the mapper.
	 */
	protected function mapperBody(): string
	{
		return '<insert id="add">' . static::$insertSql . '</insert>';
	}

	/**
	 * Inserts a row through a statement of the mapper.
	 * @param string $statement statement id.
	 * @param int $id row id.
	 * @param mixed $payload the value of the `payload` parameter.
	 */
	protected function insertPayload(string $statement, int $id, $payload): void
	{
		try {
			$this->manager->getSqlMapGateway()->insert($statement, ['id' => $id, 'payload' => $payload]);
		} catch (\Throwable $e) {
			$this->fail(sprintf(
				'%s on driver "%s" did not store the payload %s: %s',
				$statement,
				$this->connection->getDriverName(),
				is_string($payload) ? '0x' . bin2hex($payload) : get_debug_type($payload),
				$e->getMessage()
			));
		}
	}

	/**
	 * Asserts the bytes of a row. The database reports them as hexadecimal digits
	 * when the driver has a {@see $hexSql}, which checks the write apart from the
	 * read. The column is then read through PDO.
	 * @param string $expected the expected bytes.
	 * @param int $id row id.
	 */
	protected function assertStoredBytes(string $expected, int $id): void
	{
		$pdo = $this->connection->getPdoInstance();
		$driver = $this->connection->getDriverName();
		if (static::$hexSql !== null) {
			$statement = $pdo->query(sprintf(static::$hexSql, $id));
			$hex = $statement->fetchColumn();
			if (is_resource($hex)) {
				$hex = stream_get_contents($hex);
			}
			$statement->closeCursor();
			$this->assertSame(
				bin2hex($expected),
				strtolower((string) $hex),
				'The ' . $driver . ' column holds other bytes than the bound ones (hexadecimal digits computed by the database).'
			);
		}
		$statement = $pdo->query('SELECT payload FROM sqlmap_blobs WHERE id = ' . $id);
		$value = $statement->fetchColumn();
		if (is_resource($value)) {
			$value = stream_get_contents($value);
		}
		$statement->closeCursor();
		$this->assertSame(
			bin2hex($expected),
			bin2hex((string) $value),
			'PDO on ' . $driver . ' returns other bytes than the bound ones.'
		);
	}

	public function testBinaryStringIsStoredUnchanged()
	{
		$this->assertFalse(preg_match('//u', static::$stored ?? static::$payload) === 1, 'The payload must not be valid UTF-8.');
		$this->insertPayload('Bin.add', 1, static::$payload);
		$this->assertStoredBytes(static::$stored ?? static::$payload, 1);
	}
}
