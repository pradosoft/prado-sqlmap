<?php

use Prado\Collections\TList;
use Prado\Data\SqlMap\Configuration\TSqlMapInsert;
use Prado\Data\SqlMap\DataMapper\TSqlMapConfigurationException;
use Prado\Data\SqlMap\DataMapper\TSqlMapUndefinedException;
use Prado\Data\SqlMap\Mapper\TMapperDelete;
use Prado\Data\SqlMap\Mapper\TMapperInsert;
use Prado\Data\SqlMap\Mapper\TMapperProxy;
use Prado\Data\SqlMap\Mapper\TMapperSelect;
use Prado\Data\SqlMap\Mapper\TMapperUpdate;
use Prado\Data\SqlMap\Statements\TDynamicSql;
use Prado\Data\SqlMap\Statements\TMappedStatement;
use Prado\Data\SqlMap\TSqlMapGateway;
use Prado\Data\SqlMap\TSqlMapManager;

class TMapperProxyTestUser
{
	public $id;
	public $name;
}

interface TMapperProxyTestMapper
{
	public const DEFAULT_LIMIT = 10;

	#[TMapperSelect('SELECT * FROM users WHERE id = #{id}', resultType: TMapperProxyTestUser::class)]
	public function findById(int $id): ?TMapperProxyTestUser;

	#[TMapperSelect(['SELECT * FROM users', 'WHERE age < #{maxAge} AND name <> #{name}'], resultType: TMapperProxyTestUser::class)]
	public function findYounger(int $maxAge, string $name = 'root', int $limit = self::DEFAULT_LIMIT): array;

	#[TMapperSelect('<script>SELECT * FROM users <where><if test="name != null">name = #{name}</if></where></script>', resultType: 'array')]
	public function search(?string $name): iterable;

	#[TMapperSelect('SELECT * FROM users', resultType: 'array')]
	public function listAll(): TList;

	#[TMapperSelect('SELECT * FROM users', resultType: 'array')]
	public function streamAll(): \Generator;

	#[TMapperSelect('SELECT COUNT(*) FROM users', resultType: 'int')]
	public function countAll(): int;

	#[TMapperSelect('SELECT name FROM users WHERE id = #{id}', resultType: 'string')]
	public function untyped($id);

	#[TMapperInsert('INSERT INTO users (name) VALUES (#{name})', useGeneratedKeys: true, keyProperty: 'id')]
	public function insert(TMapperProxyTestUser $user): mixed;

	#[TMapperUpdate('UPDATE users SET name = #{name} WHERE id = #{id}')]
	public function rename(int $id, string $name): int;

	#[TMapperUpdate('UPDATE users SET seen = 1')]
	public function touchAll(): void;

	#[TMapperDelete('DELETE FROM users WHERE id = #{id}', flushCache: false)]
	public function delete(int $id): bool;

	#[TMapperSelect("SELECT 'mysql'", databaseId: 'mysql')]
	#[TMapperSelect("SELECT 'other'")]
	public function vendor(): string;

	public function inXmlOnly(int|string $key, ?array &$out = null, string ...$rest): static|null;

	public function notMapped(): mixed;
}

interface TMapperProxyTestStaticMapper
{
	public static function create(): self;
}

/**
 * Gateway that records calls in place of executing statements.
 */
class TMapperProxyTestGateway extends TSqlMapGateway
{
	public array $calls = [];
	public mixed $result = null;

	public function selectOne($statementName, $parameter = null)
	{
		$this->calls[] = ['selectOne', $statementName, $parameter];
		return $this->result;
	}

	public function selectList($statementName, $parameter = null, $offset = 0, $limit = -1)
	{
		$this->calls[] = ['selectList', $statementName, $parameter];
		return $this->result ?? [];
	}

	public function selectCursor($statementName, $parameter = null, $offset = 0, $limit = -1)
	{
		$this->calls[] = ['selectCursor', $statementName, $parameter];
		return (function () {
			yield 1;
		})();
	}

	public function insert($statementName, $parameter = null)
	{
		$this->calls[] = ['insert', $statementName, $parameter];
		return $this->result;
	}

	public function update($statementName, $parameter = null)
	{
		$this->calls[] = ['update', $statementName, $parameter];
		return $this->result ?? 0;
	}
}

class TMapperProxyTestManager extends TSqlMapManager
{
	protected function createSqlMapGateway()
	{
		return new TMapperProxyTestGateway($this);
	}
}

class TMapperProxyTest extends PHPUnit\Framework\TestCase
{
	private TMapperProxyTestManager $manager;
	private TMapperProxyTestGateway $gateway;
	private TMapperProxyTestMapper $mapper;

	protected function setUp(): void
	{
		$this->manager = new TMapperProxyTestManager();
		$xml = '<mapper namespace="TMapperProxyTestMapper"><select id="inXmlOnly" resultType="array">SELECT 1</select></mapper>';
		$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
		file_put_contents($file, $xml);
		try {
			$this->manager->configureXml($file);
		} finally {
			unlink($file);
		}
		$this->mapper = $this->manager->getMapper(TMapperProxyTestMapper::class);
		$this->gateway = $this->manager->getSqlmapGateway();
	}

	private function lastCall(): array
	{
		return end($this->gateway->calls);
	}

	public function testMapperImplementsInterface()
	{
		$this->assertInstanceOf(TMapperProxyTestMapper::class, $this->mapper);
		$this->assertSame($this->mapper, $this->manager->getMapper('\\' . TMapperProxyTestMapper::class));
		$this->assertSame(TMapperProxyTestMapper::class, $this->mapper->getMapperProxy()->getInterface());
		$this->assertSame($this->gateway, $this->mapper->getMapperProxy()->getGateway());
		$this->assertTrue($this->manager->hasMapper(TMapperProxyTestMapper::class));
	}

	public function testAttributesRegisterStatements()
	{
		$statements = $this->manager->getMappedStatements();
		$this->assertTrue($statements->contains('TMapperProxyTestMapper.findById'));
		$this->assertTrue($statements->contains('TMapperProxyTestMapper.inXmlOnly'));
		$this->assertFalse($statements->contains('TMapperProxyTestMapper.notMapped'));

		$find = $this->manager->getMappedStatement('findById');
		$this->assertSame('SELECT * FROM users WHERE id = ?', $find->getSqlString());
		$this->assertSame(TMapperProxyTestUser::class, $find->getStatement()->getResultClass());

		$younger = $this->manager->getMappedStatement('findYounger');
		$this->assertSame('SELECT * FROM users WHERE age < ? AND name <> ?', $younger->getSqlString());

		$search = $this->manager->getMappedStatement('search')->getStatement()->getSqlText();
		$this->assertInstanceOf(TDynamicSql::class, $search);
		$this->assertSame('SELECT * FROM users WHERE name = ?', $search->createPreparedStatement('x')->getPreparedSql());
		$this->assertSame('SELECT * FROM users', $search->createPreparedStatement(null)->getPreparedSql());

		$insert = $this->manager->getMappedStatement('insert')->getStatement();
		$this->assertInstanceOf(TSqlMapInsert::class, $insert);
		$this->assertTrue($insert->getUseGeneratedKeys());
		$this->assertSame('id', $insert->getKeyProperty());
		$this->assertFalse($this->manager->getMappedStatement('delete')->getStatement()->getFlushCache());
	}

	public function testDatabaseIdAttributeSelectsStatement()
	{
		$this->assertSame("SELECT 'other'", $this->manager->getMappedStatement('vendor')->getSqlString());

		$manager = new TMapperProxyTestManager();
		$manager->setDatabaseId('mysql');
		$manager->addMapper(TMapperProxyTestMapper::class);
		$this->assertSame("SELECT 'mysql'", $manager->getMappedStatement('vendor')->getSqlString());
	}

	public function testSingleArgumentIsTheParameter()
	{
		$user = new TMapperProxyTestUser();
		$this->gateway->result = $user;
		$this->assertSame($user, $this->mapper->findById(7));
		$this->assertSame(['selectOne', 'TMapperProxyTestMapper.findById', 7], $this->lastCall());
	}

	public function testSeveralArgumentsBecomeAnArray()
	{
		$this->assertSame([], $this->mapper->findYounger(30));
		$expected = ['maxAge' => 30, 'name' => 'root', 'limit' => 10, 'param1' => 30, 'param2' => 'root', 'param3' => 10];
		$this->assertSame(['selectList', 'TMapperProxyTestMapper.findYounger', $expected], $this->lastCall());

		$this->mapper->findYounger(name: 'ann', maxAge: 20);
		$this->assertSame('ann', $this->lastCall()[2]['name']);
		$this->assertSame(20, $this->lastCall()[2]['param1']);
	}

	public function testReturnTypeSelectsTheCall()
	{
		$this->mapper->search(null);
		$this->assertSame(['selectList', 'TMapperProxyTestMapper.search', null], $this->lastCall());

		$this->gateway->result = new TList();
		$this->assertInstanceOf(TList::class, $this->mapper->listAll());
		$this->assertSame('selectList', $this->lastCall()[0]);

		$this->assertSame([1], iterator_to_array($this->mapper->streamAll()));
		$this->assertSame('selectCursor', $this->lastCall()[0]);

		$this->gateway->result = 12;
		$this->assertSame(12, $this->mapper->countAll());
		$this->assertSame(['selectOne', 'TMapperProxyTestMapper.countAll', null], $this->lastCall());

		$this->gateway->result = 'ann';
		$this->assertSame('ann', $this->mapper->untyped(1));
		$this->assertSame('selectOne', $this->lastCall()[0]);
	}

	public function testInsertUpdateDelete()
	{
		$user = new TMapperProxyTestUser();
		$this->gateway->result = 41;
		$this->assertSame(41, $this->mapper->insert($user));
		$this->assertSame(['insert', 'TMapperProxyTestMapper.insert', $user], $this->lastCall());

		$this->gateway->result = 1;
		$this->assertSame(1, $this->mapper->rename(3, 'bob'));
		$this->assertSame('update', $this->lastCall()[0]);
		$this->assertSame(['id' => 3, 'name' => 'bob', 'param1' => 3, 'param2' => 'bob'], $this->lastCall()[2]);

		$this->assertTrue($this->mapper->delete(3));
		$this->gateway->result = 0;
		$this->assertFalse($this->mapper->delete(3));
		$this->assertSame(['update', 'TMapperProxyTestMapper.delete', 3], $this->lastCall());

		$this->assertNull($this->mapper->touchAll());
		$this->assertSame(['update', 'TMapperProxyTestMapper.touchAll', null], $this->lastCall());
	}

	public function testXmlStatementAndSignatureForms()
	{
		$out = ['x'];
		$this->gateway->result = null;
		$this->assertNull($this->mapper->inXmlOnly('k', $out, 'a', 'b'));
		$call = $this->lastCall();
		$this->assertSame('selectOne', $call[0]);
		$this->assertSame('k', $call[2]['key']);
		$this->assertSame(['a', 'b'], $call[2]['rest']);
	}

	public function testMethodWithoutStatementThrows()
	{
		$this->expectException(TSqlMapUndefinedException::class);
		$this->mapper->notMapped();
	}

	public function testProxyWithoutInterfaceInstance()
	{
		$proxy = new TMapperProxy($this->gateway, TMapperProxyTestMapper::class);
		$proxy->rename(5, 'eve');
		$this->assertSame(['id' => 5, 'name' => 'eve', 'param1' => 5, 'param2' => 'eve'], $this->lastCall()[2]);
		$proxy->findYounger(18);
		$this->assertSame('root', $this->lastCall()[2]['name']);
	}

	public function testGetMapperRequiresAnInterface()
	{
		$this->expectException(TSqlMapConfigurationException::class);
		$this->manager->getMapper(TMapperProxyTestUser::class);
	}

	public function testStaticMapperMethodIsRejected()
	{
		$this->expectException(TSqlMapConfigurationException::class);
		$this->manager->getMapper(TMapperProxyTestStaticMapper::class);
	}

	public function testMapperInstancesAreNotSerialized()
	{
		$manager = unserialize(serialize($this->manager));
		$this->assertTrue($manager->hasMapper(TMapperProxyTestMapper::class));
		$mapper = $manager->getMapper(TMapperProxyTestMapper::class);
		$this->assertInstanceOf(TMapperProxyTestMapper::class, $mapper);
		$this->assertNotSame($this->mapper, $mapper);
		$this->assertSame($manager->getSqlmapGateway(), $mapper->getMapperProxy()->getGateway());
	}

	public function testStatementXml()
	{
		$attribute = new TMapperSelect('SELECT a FROM t WHERE a < 1 AND b = "x"', resultType: 'int', useCache: false);
		$this->assertSame(
			'<select id="find" resultType="int" useCache="false"><![CDATA[SELECT a FROM t WHERE a < 1 AND b = "x"]]></select>',
			$attribute->toXml('find')
		);
		$this->assertSame(['resultType' => 'int', 'useCache' => 'false'], $attribute->getOptions());
		$script = new TMapperUpdate('<script>UPDATE t <set><if test="a != null">a = #{a}</if></set></script>');
		$this->assertSame('<update id="u">UPDATE t <set><if test="a != null">a = #{a}</if></set></update>', $script->toXml('u'));
	}
}
