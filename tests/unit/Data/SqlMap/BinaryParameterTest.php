<?php

use Prado\Data\SqlMap\TSqlMapManager;

require_once(__DIR__ . '/common.php');

/**
 * A string parameter with a binary `jdbcType` is stored in a binary column
 * and read back unchanged. Each driver wrapper supplies the column type.
 */
abstract class BinaryParameterTest extends PHPUnit\Framework\TestCase
{
	protected static string $configClass = '';

	/** @var string statement that creates the table `sqlmap_blobs(id, payload)`. */
	protected static string $createSql = 'CREATE TABLE sqlmap_blobs (id INTEGER, payload BLOB)';

	/** @var string insert statement of the mapper. */
	protected static string $insertSql = 'INSERT INTO sqlmap_blobs (id, payload) VALUES (#{id}, #{payload,jdbcType=BLOB})';

	/** @var string the string that the test binds. */
	protected static string $payload = "\x00\x01\x02\xfe\xffbinary";

	/** @var ?string the bytes that the column holds, null when they are the bound string. */
	protected static ?string $stored = null;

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
		file_put_contents($file, '<mapper namespace="Bin"><insert id="add">' . static::$insertSql . '</insert></mapper>');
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

	public function testBinaryStringIsStoredUnchanged()
	{
		$this->manager->getSqlMapGateway()->insert('Bin.add', ['id' => 1, 'payload' => static::$payload]);
		$statement = $this->connection->getPdoInstance()->query('SELECT payload FROM sqlmap_blobs WHERE id = 1');
		$value = $statement->fetchColumn();
		if (is_resource($value)) {
			$value = stream_get_contents($value);
		}
		$statement->closeCursor();
		$this->assertSame(bin2hex(static::$stored ?? static::$payload), bin2hex((string) $value));
	}
}
