<?php

use Prado\Data\SqlMap\Statements\TSqlMapBatchResult;
use Prado\Data\SqlMap\TSqlMapGateway;
use Prado\Data\SqlMap\TSqlMapManager;
use Prado\Data\TDbConnection;

class TSqlMapGatewaySessionTestItem
{
	public $id;
	public $name;
}

/**
 * The session cache and the batch of TSqlMapGateway.
 */
class TSqlMapGatewaySessionTest extends PHPUnit\Framework\TestCase
{
	private const MAP = <<<'XML'
<?xml version="1.0" encoding="UTF-8" ?>
<mapper namespace="Item">
	<select id="byId" resultType="TSqlMapGatewaySessionTestItem">SELECT id, name FROM item WHERE id = #{id}</select>
	<select id="all" resultType="TSqlMapGatewaySessionTestItem">SELECT id, name FROM item ORDER BY id</select>
	<select id="fresh" resultType="TSqlMapGatewaySessionTestItem" flushCache="true">SELECT id, name FROM item ORDER BY id</select>
	<select id="count" resultType="int">SELECT COUNT(*) FROM item</select>
	<statement id="countStatement" resultClass="int">SELECT COUNT(*) FROM item</statement>
	<insert id="add">INSERT INTO item (id, name) VALUES (#{id}, #{name})</insert>
	<insert id="addWithKey" useGeneratedKeys="true">INSERT INTO item (name) VALUES (#{name})</insert>
	<update id="rename">UPDATE item SET name = #{name} WHERE id = #{id}</update>
	<delete id="remove">DELETE FROM item WHERE id = #{id}</delete>
</mapper>
XML;

	private TDbConnection $connection;
	private TSqlMapManager $manager;
	private TSqlMapGateway $gateway;

	protected function setUp(): void
	{
		$this->connection = new TDbConnection('sqlite::memory:');
		$this->connection->setActive(true);
		$this->connection->createCommand('CREATE TABLE item (id INTEGER PRIMARY KEY, name TEXT NOT NULL)')->execute();
		$this->connection->createCommand("INSERT INTO item (id, name) VALUES (1, 'one'), (2, 'two')")->execute();
		$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
		file_put_contents($file, self::MAP);
		try {
			$this->manager = new TSqlMapManager($this->connection);
			$this->manager->configureXml($file);
		} finally {
			unlink($file);
		}
		$this->manager->setSetting('localCacheScope', 'SESSION');
		$this->gateway = $this->manager->getSqlMapGateway();
	}

	private function sql(string $sql): void
	{
		$this->connection->createCommand($sql)->execute();
	}

	public function testRepeatedQueryReturnsTheHeldResult()
	{
		$first = $this->gateway->queryForObject('Item.byId', ['id' => 1]);
		$this->sql("UPDATE item SET name = 'changed' WHERE id = 1");
		$second = $this->gateway->queryForObject('Item.byId', ['id' => 1]);
		$this->assertSame($first, $second);
		$this->assertSame('one', $second->name);
		$this->assertSame('two', $this->gateway->queryForObject('Item.byId', ['id' => 2])->name);
	}

	public function testMethodsAndArgumentsHaveSeparateEntries()
	{
		$all = $this->gateway->queryForList('Item.all');
		$this->assertCount(2, $all);
		$this->assertCount(1, $this->gateway->queryForList('Item.all', null, null, 1, 1));
		$this->assertSame([1, 2], array_keys($this->gateway->queryForMap('Item.all', null, 'id')));
		$this->assertSame($all, $this->gateway->selectList('Item.all'));
	}

	public function testClearCache()
	{
		$this->assertSame(2, $this->gateway->queryForObject('Item.count'));
		$this->sql("INSERT INTO item (id, name) VALUES (3, 'three')");
		$this->assertSame(2, $this->gateway->queryForObject('Item.count'));
		$this->gateway->clearCache();
		$this->assertSame(3, $this->gateway->queryForObject('Item.count'));
	}

	public function testWriteStatementsClearTheCache()
	{
		$this->assertSame(2, $this->gateway->queryForObject('Item.count'));
		$this->gateway->insert('Item.add', ['id' => 3, 'name' => 'three']);
		$this->assertSame(3, $this->gateway->queryForObject('Item.count'));
		$this->gateway->delete('Item.remove', ['id' => 3]);
		$this->assertSame(2, $this->gateway->queryForObject('Item.count'));
		$this->assertSame('one', $this->gateway->queryForObject('Item.byId', ['id' => 1])->name);
		$this->gateway->update('Item.rename', ['id' => 1, 'name' => 'uno']);
		$this->assertSame('uno', $this->gateway->queryForObject('Item.byId', ['id' => 1])->name);
	}

	public function testCommitRollbackAndFlushCachesClearTheCache()
	{
		foreach (['commit', 'rollback', 'flushCaches'] as $index => $method) {
			$this->gateway->queryForObject('Item.count');
			$this->sql('INSERT INTO item (id, name) VALUES (' . (10 + $index) . ", 'x')");
			$this->gateway->{$method}();
			$this->assertSame(3 + $index, $this->gateway->queryForObject('Item.count'), $method);
		}
	}

	public function testUncachedQueries()
	{
		// A <statement>, a flushCache select, a result argument, and a row delegate.
		$this->assertSame(2, $this->gateway->queryForObject('Item.countStatement'));
		$this->assertCount(2, $this->gateway->queryForList('Item.fresh'));
		$this->gateway->queryForObject('Item.byId', ['id' => 1], new TSqlMapGatewaySessionTestItem());
		$this->gateway->queryWithRowDelegate('Item.all', function ($statement, $param) {
			$list = &$param->getList();
			$list[] = $param->getResult();
		});
		$this->sql("INSERT INTO item (id, name) VALUES (3, 'three')");
		$this->assertSame(3, $this->gateway->queryForObject('Item.countStatement'));
		$this->assertCount(3, $this->gateway->queryForList('Item.fresh'));
		$this->assertCount(3, $this->gateway->queryWithRowDelegate('Item.all', function ($statement, $param) {
			$list = &$param->getList();
			$list[] = $param->getResult();
		}));
	}

	public function testFlushCacheSelectClearsTheCache()
	{
		$this->assertSame(2, $this->gateway->queryForObject('Item.count'));
		$this->sql("INSERT INTO item (id, name) VALUES (3, 'three')");
		$this->gateway->queryForList('Item.fresh');
		$this->assertSame(3, $this->gateway->queryForObject('Item.count'));
	}

	public function testStatementScopeTurnsTheCacheOff()
	{
		$this->manager->setSetting('localCacheScope', 'statement');
		$this->assertSame(2, $this->gateway->queryForObject('Item.count'));
		$this->sql("INSERT INTO item (id, name) VALUES (3, 'three')");
		$this->assertSame(3, $this->gateway->queryForObject('Item.count'));
	}

	public function testUnserializableParameterIsNotCached()
	{
		$parameter = ['id' => 1, 'callback' => function () {
		}];
		$this->assertSame('one', $this->gateway->queryForObject('Item.byId', $parameter)->name);
		$this->sql("UPDATE item SET name = 'changed' WHERE id = 1");
		$this->assertSame('changed', $this->gateway->queryForObject('Item.byId', $parameter)->name);
	}

	public function testCacheSizeIsBounded()
	{
		for ($i = 0; $i < TSqlMapGateway::LOCAL_CACHE_SIZE + 10; $i++) {
			$this->gateway->queryForObject('Item.byId', ['id' => $i]);
		}
		$this->assertCount(TSqlMapGateway::LOCAL_CACHE_SIZE, \Prado\Test\Unit\PradoUnit::getProp($this->gateway, '_localCache'));
	}

	public function testGatewaySerializesWithoutSessionState()
	{
		$this->gateway->queryForObject('Item.count');
		$this->gateway->startBatch();
		$this->manager->setDbConnection(null);
		$gateway = unserialize(serialize($this->gateway));
		$this->assertSame([], \Prado\Test\Unit\PradoUnit::getProp($gateway, '_localCache'));
		$this->assertFalse($gateway->getIsBatchActive());
	}

	public function testBatchQueuesUntilExecuteBatch()
	{
		$this->assertFalse($this->gateway->getIsBatchActive());
		$this->gateway->startBatch();
		$this->assertTrue($this->gateway->getIsBatchActive());
		$this->assertNull($this->gateway->insert('Item.add', ['id' => 3, 'name' => 'three']));
		$this->assertNull($this->gateway->insert('Item.add', ['id' => 4, 'name' => 'four']));
		$this->assertSame(TSqlMapGateway::BATCH_UPDATE_RETURN_VALUE, $this->gateway->update('Item.rename', ['id' => 1, 'name' => 'uno']));
		$this->assertSame(TSqlMapGateway::BATCH_UPDATE_RETURN_VALUE, $this->gateway->delete('Item.remove', ['id' => 2]));
		$this->assertSame('2', (string) $this->connection->createCommand('SELECT COUNT(*) FROM item')->queryScalar());
		$this->assertSame(2, $this->gateway->executeBatch());
		$this->assertFalse($this->gateway->getIsBatchActive());
		$this->assertSame(['uno', 'three', 'four'], array_map(fn ($item) => $item->name, $this->gateway->queryForList('Item.all')));
		$this->assertSame(1, $this->gateway->update('Item.rename', ['id' => 1, 'name' => 'one']));
	}

	public function testFlushStatementsGroupsConsecutiveExecutions()
	{
		$this->gateway->startBatch();
		$this->gateway->insert('Item.addWithKey', ['name' => 'a']);
		$this->gateway->insert('Item.addWithKey', ['name' => 'b']);
		$this->gateway->update('Item.rename', ['id' => 1, 'name' => 'uno']);
		$this->gateway->update('Item.rename', ['id' => 99, 'name' => 'none']);
		$this->gateway->insert('Item.addWithKey', ['name' => 'c']);
		$results = $this->gateway->flushStatements();
		$this->assertContainsOnlyInstancesOf(TSqlMapBatchResult::class, $results);
		$this->assertSame(['Item.addWithKey', 'Item.rename', 'Item.addWithKey'], array_map(fn ($result) => $result->getStatementId(), $results));
		$this->assertEquals([3, 4], $results[0]->getGeneratedKeys());
		$this->assertSame([null, null], $results[0]->getUpdateCounts());
		$this->assertSame([['name' => 'a'], ['name' => 'b']], $results[0]->getParameters());
		$this->assertSame([1, 0], $results[1]->getUpdateCounts());
		$this->assertSame(1, $results[1]->getUpdateCount());
		$this->assertEquals([5], $results[2]->getGeneratedKeys());
		$this->assertTrue($this->gateway->getIsBatchActive());
		$this->assertSame([], $this->gateway->flushStatements());
		$this->assertSame(0, $this->gateway->executeBatch());
	}

	public function testQueryFlushesTheBatch()
	{
		$this->gateway->startBatch();
		$this->gateway->insert('Item.add', ['id' => 3, 'name' => 'three']);
		$this->assertSame(3, $this->gateway->queryForObject('Item.count'));
		$this->assertTrue($this->gateway->getIsBatchActive());
	}

	public function testCommitFlushesAndRollbackDiscards()
	{
		$this->gateway->startBatch();
		$this->gateway->beginTransaction();
		$this->gateway->insert('Item.add', ['id' => 3, 'name' => 'three']);
		$this->assertTrue($this->gateway->commit());
		$this->assertSame(3, $this->gateway->queryForObject('Item.count'));
		$this->gateway->insert('Item.add', ['id' => 4, 'name' => 'four']);
		$this->gateway->rollback();
		$this->assertSame([], $this->gateway->flushStatements());
		$this->assertSame(3, $this->gateway->queryForObject('Item.count'));
	}

	public function testFailedBatchRollsBackItsOwnTransaction()
	{
		$this->gateway->startBatch();
		$this->gateway->insert('Item.add', ['id' => 3, 'name' => 'three']);
		$this->gateway->insert('Item.add', ['id' => 1, 'name' => 'duplicate']);
		try {
			$this->gateway->executeBatch();
			$this->fail('The duplicate key did not throw.');
		} catch (\Prado\Exceptions\TDbException $e) {
		}
		$this->assertFalse($this->gateway->getIsBatchActive());
		$this->assertSame(2, $this->gateway->queryForObject('Item.count'));
	}

	public function testBatchReusesThePreparedStatement()
	{
		$statement = $this->manager->getMappedStatement('Item.add');
		$commands = [];
		$prepared = $statement->getCommand();
		$prepared->setReuseCommand(true);
		$commands[] = $prepared->create($this->manager, $this->connection, $statement->getStatement(), ['id' => 5, 'name' => 'five']);
		$commands[0]->execute();
		$commands[] = $prepared->create($this->manager, $this->connection, $statement->getStatement(), ['id' => 6, 'name' => 'six']);
		$commands[1]->execute();
		$this->assertSame($commands[0], $commands[1]);
		$prepared->setReuseCommand(false);
		$commands[] = $prepared->create($this->manager, $this->connection, $statement->getStatement(), ['id' => 7, 'name' => 'seven']);
		$this->assertNotSame($commands[0], $commands[2]);
		$this->assertSame(4, $this->gateway->queryForObject('Item.count'));
		$this->assertSame('six', $this->gateway->queryForObject('Item.byId', ['id' => 6])->name);
	}
}
