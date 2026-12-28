<?php

use Prado\Data\SqlMap\DataMapper\TSqlMapConfigurationException;
use Prado\Data\SqlMap\Plugin\ISqlMapInterceptor;
use Prado\Data\SqlMap\Plugin\TSqlMapInvocation;
use Prado\Data\SqlMap\TSqlMapManager;
use Prado\Data\TDbConnection;

class TSqlMapInterceptorTestRecorder implements ISqlMapInterceptor
{
	public static array $log = [];
	public string $label = 'recorder';
	private ?string $_tenant = null;

	public function setTenant($value)
	{
		$this->_tenant = $value;
	}

	public function getTenant()
	{
		return $this->_tenant;
	}

	public function intercept(TSqlMapInvocation $invocation): mixed
	{
		self::$log[] = $this->label . ':' . $invocation->getType() . ':' . $invocation->getMethod() . ':' . $invocation->getStatementId();
		return $invocation->proceed();
	}
}

class TSqlMapInterceptorTestItem
{
	public $id;
	public $tags;
}

class TSqlMapInterceptorTestRewriter implements ISqlMapInterceptor
{
	public function intercept(TSqlMapInvocation $invocation): mixed
	{
		if ($invocation->getType() === TSqlMapInvocation::PREPARE) {
			if ($invocation->getStatementId() === 'Item.all') {
				$invocation->setSql(str_replace('ORDER BY id', 'ORDER BY id DESC', $invocation->getSql()));
			}
			return $invocation->proceed();
		}
		if ($invocation->getStatementId() === 'Item.byId') {
			$invocation->setParameter(['id' => 2]);
		}
		if ($invocation->getStatementId() === 'Item.count') {
			return -1;
		}
		if ($invocation->getMethod() === 'queryForList' && $invocation->getArgument('max') === 99) {
			$invocation->setArgument('max', 1);
		}
		return $invocation->proceed();
	}
}

class TSqlMapInterceptorTest extends PHPUnit\Framework\TestCase
{
	private const MAPPER = <<<'XML'
<mapper namespace="Item">
	<resultMap id="item" type="TSqlMapInterceptorTestItem">
		<result property="id" column="id" javaType="int"/>
		<result property="tags" column="id" select="Item.tags"/>
	</resultMap>
	<select id="byId" resultType="string">SELECT name FROM item WHERE id = #{id}</select>
	<select id="all" resultType="string">SELECT name FROM item ORDER BY id</select>
	<select id="count" resultType="int">SELECT COUNT(*) FROM item</select>
	<select id="withTags" resultMap="item">SELECT id FROM item WHERE id = 1</select>
	<select id="tags" resultType="string">SELECT 'tag' || #{value}</select>
	<update id="rename">UPDATE item SET name = #{name} WHERE id = #{id}</update>
</mapper>
XML;

	private TDbConnection $connection;

	protected function setUp(): void
	{
		TSqlMapInterceptorTestRecorder::$log = [];
		$this->connection = new TDbConnection('sqlite::memory:');
		$this->connection->setActive(true);
		$this->connection->createCommand('CREATE TABLE item (id INTEGER PRIMARY KEY, name TEXT NOT NULL)')->execute();
		$this->connection->createCommand("INSERT INTO item (id, name) VALUES (1, 'one'), (2, 'two')")->execute();
	}

	private function createManager(string $xml): TSqlMapManager
	{
		$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
		file_put_contents($file, $xml);
		try {
			$manager = new TSqlMapManager($this->connection);
			$manager->configureXml($file);
		} finally {
			unlink($file);
		}
		return $manager;
	}

	public function testInterceptorsSeeExecuteAndPrepareInOrder()
	{
		$manager = $this->createManager(self::MAPPER);
		$first = new TSqlMapInterceptorTestRecorder();
		$first->label = 'a';
		$second = new TSqlMapInterceptorTestRecorder();
		$second->label = 'b';
		$manager->addInterceptor($first);
		$manager->addInterceptor($second);
		$this->assertSame([$first, $second], $manager->getInterceptors());
		$gateway = $manager->getSqlMapGateway();
		$this->assertSame('one', $gateway->queryForObject('Item.byId', ['id' => 1]));
		$this->assertSame(1, $gateway->update('Item.rename', ['id' => 1, 'name' => 'uno']));
		$this->assertSame([
			'a:execute:queryForObject:Item.byId', 'b:execute:queryForObject:Item.byId',
			'a:prepare:prepare:Item.byId', 'b:prepare:prepare:Item.byId',
			'a:execute:update:Item.rename', 'b:execute:update:Item.rename',
			'a:prepare:prepare:Item.rename', 'b:prepare:prepare:Item.rename',
		], TSqlMapInterceptorTestRecorder::$log);
	}

	public function testNestedSelectIsPreparedThroughTheInterceptors()
	{
		$manager = $this->createManager(self::MAPPER);
		$manager->addInterceptor(new TSqlMapInterceptorTestRecorder());
		$row = $manager->getSqlMapGateway()->queryForObject('Item.withTags');
		$this->assertSame('tag1', $row->tags);
		$this->assertSame([
			'recorder:execute:queryForObject:Item.withTags',
			'recorder:prepare:prepare:Item.withTags',
			'recorder:prepare:prepare:Item.tags',
		], TSqlMapInterceptorTestRecorder::$log);
	}

	public function testInterceptorChangesParameterArgumentsSqlAndResult()
	{
		$manager = $this->createManager(self::MAPPER);
		$manager->addInterceptor(new TSqlMapInterceptorTestRewriter());
		$gateway = $manager->getSqlMapGateway();
		$this->assertSame('two', $gateway->queryForObject('Item.byId', ['id' => 1]));
		$this->assertSame(-1, $gateway->queryForObject('Item.count'));
		$this->assertSame(['two', 'one'], $gateway->queryForList('Item.all'));
		$this->assertSame(['two'], $gateway->queryForList('Item.all', null, null, -1, 99));
	}

	public function testInvocationAccessors()
	{
		$manager = $this->createManager(self::MAPPER);
		$seen = [];
		$manager->addInterceptor(new class ($seen) implements ISqlMapInterceptor {
			private $_seen;

			public function __construct(array &$seen)
			{
				$this->_seen = &$seen;
			}

			public function intercept(TSqlMapInvocation $invocation): mixed
			{
				$this->_seen[] = $invocation;
				return $invocation->proceed();
			}
		});
		$manager->getSqlMapGateway()->queryForList('Item.all', null, null, 1, 5);
		[$execute, $prepare] = $seen;
		$this->assertSame($manager->getMappedStatement('Item.all'), $execute->getMappedStatement());
		$this->assertSame($execute->getStatement(), $prepare->getStatement());
		$this->assertNull($prepare->getMappedStatement());
		$this->assertSame($this->connection, $execute->getConnection());
		$this->assertSame(['result' => null, 'skip' => 1, 'max' => 5], $execute->getArguments());
		$this->assertNull($execute->getSql());
		$this->assertStringContainsString('SELECT name FROM item ORDER BY id', $prepare->getSql());
		$this->assertSame(5, $prepare->getArgument('max'));
		$this->assertNull($prepare->getArgument('missing'));
	}

	public function testPluginElementRegistersAndConfiguresTheInterceptor()
	{
		$manager = $this->createManager(
			'<configuration><properties><property name="tenant" value="acme"/></properties>'
			. '<plugins><plugin interceptor="TSqlMapInterceptorTestRecorder">'
			. '<property name="tenant" value="${tenant}"/><property name="label" value="configured"/>'
			. '</plugin></plugins>' . self::MAPPER . '</configuration>'
		);
		$interceptors = $manager->getInterceptors();
		$this->assertCount(1, $interceptors);
		$this->assertSame('acme', $interceptors[0]->getTenant());
		$this->assertSame('configured', $interceptors[0]->label);
		$restored = unserialize(serialize($manager));
		$this->assertCount(1, $restored->getInterceptors());
		$this->assertSame('acme', $restored->getInterceptors()[0]->getTenant());
	}

	public function testPluginElementRejectsOtherClasses()
	{
		$this->expectException(TSqlMapConfigurationException::class);
		$this->createManager('<configuration><plugins><plugin interceptor="stdClass"/></plugins></configuration>');
	}
}
