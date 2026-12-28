<?php

use Prado\Data\SqlMap\DataMapper\TSqlMapFifoCache;
use Prado\Data\SqlMap\DataMapper\TSqlMapLruCache;
use Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandler;
use Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandlerRegistry;
use Prado\Data\SqlMap\Statements\TStatementTimeout;
use Prado\Data\SqlMap\TSqlMapManager;
use Prado\Data\TDbConnection;
use Prado\Test\Unit\PradoUnit;

class TSqlMapGapsTestFlagHandler extends TSqlMapTypeHandler
{
	public string $yes = 'Y';

	public function getParameter($object)
	{
		return $object ? $this->yes : 'N';
	}

	public function getResult($string)
	{
		return $string === $this->yes;
	}

	public function createNewInstance($row = null)
	{
		return false;
	}
}

class Collection
{
	public $id;
}

class TSqlMapGapsTestOwner
{
	public $id;
	public $pet;
	public $pets = [];
}

/**
 * Cache expiry, `columnIndex`, `notNullColumn`, type handlers selected by
 * `dbType`, and statement timeouts.
 */
class TSqlMapGapsTest extends PHPUnit\Framework\TestCase
{
	public static function caches(): array
	{
		return [[TSqlMapLruCache::class], [TSqlMapFifoCache::class]];
	}

	/**
	 * @dataProvider caches
	 */
	public function testCachedValueExpires(string $class)
	{
		$cache = new $class();
		$cache->set('forever', 1);
		$cache->set('short', 2, 60);
		$this->assertSame(1, $cache->get('forever'));
		$this->assertSame(2, $cache->get('short'));
		PradoUnit::setProp($cache, '_expires', ['short' => time() - 1]);
		$this->assertNull($cache->get('short'));
		$this->assertSame([], PradoUnit::getProp($cache, '_expires'));
		$this->assertSame(1, $cache->get('forever'));
		$cache->set('short', 3, 60);
		$cache->flush();
		$this->assertSame([], PradoUnit::getProp($cache, '_expires'));
		$this->assertNull($cache->get('short'));
	}

	public function testFlushIntervalAppliesToAnLruCacheModel()
	{
		$manager = $this->createManager('<sqlMap><cacheModel id="c" implementation="LRU"><flushInterval seconds="30"/></cacheModel>'
			. '<select id="one" resultClass="int" cacheModel="c">SELECT 1</select></sqlMap>');
		$gateway = $manager->getSqlMapGateway();
		$manager->setSetting('localCacheScope', 'STATEMENT');
		$this->assertSame(1, $gateway->queryForObject('one'));
		$cache = PradoUnit::getProp($manager->getCacheModel('c'), '_cache');
		$expires = PradoUnit::getProp($cache, '_expires');
		$this->assertCount(1, $expires);
		$this->assertEqualsWithDelta(time() + 30, reset($expires), 2);
	}

	private function createManager(string $xml, ?TDbConnection $connection = null): TSqlMapManager
	{
		$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
		file_put_contents($file, $xml);
		try {
			$manager = new TSqlMapManager($connection ?? new TDbConnection('sqlite::memory:'));
			$manager->configureXml($file);
		} finally {
			unlink($file);
		}
		return $manager;
	}

	public function testColumnIndexReadsAColumnByPosition()
	{
		$manager = $this->createManager('<sqlMap><resultMap id="r" class="array">'
			. '<result property="second" columnIndex="1"/>'
			. '<result property="first" columnIndex="0" type="integer"/>'
			. '<result property="named" column="c" columnIndex="0"/>'
			. '<result property="absent" column="missing" columnIndex="2"/>'
			. '</resultMap><select id="s" resultMap="r">SELECT 10 AS a, \'b\' AS b, \'c\' AS c</select></sqlMap>');
		$this->assertSame(
			['second' => 'b', 'first' => 10, 'named' => 'c', 'absent' => null],
			$manager->getSqlMapGateway()->queryForObject('s')
		);
	}

	public function testDiscriminatorWithoutColumnIndexDoesNotReadTheFirstColumn()
	{
		$discriminator = new \Prado\Data\SqlMap\Configuration\TDiscriminator();
		$this->assertSame(-1, $discriminator->getColumnIndex());
		$discriminator->setColumn('kind');
		$discriminator->initMapping(new \Prado\Data\SqlMap\Configuration\TResultMap());
		$registry = new TSqlMapTypeHandlerRegistry();
		$this->assertNull($discriminator->getMapping()->getPropertyValue($registry, ['first' => 'x']));
		$this->assertSame('cat', $discriminator->getMapping()->getPropertyValue($registry, ['first' => 'x', 'kind' => 'cat']));
	}

	public function testNotNullColumnDecidesWhetherANestedObjectExists()
	{
		$manager = $this->createManager('<mapper namespace="O">'
			. '<resultMap id="owner" type="TSqlMapGapsTestOwner"><id property="id" column="owner_id" javaType="int"/>'
			. '<association property="pet" javaType="stdClass" columnPrefix="pet_" notNullColumn="id">'
			. '<result property="id" column="id"/><result property="kind" column="kind"/></association>'
			. '<collection property="pets" ofType="array" columnPrefix="pet_" notNullColumn="id,name">'
			. '<result property="kind" column="kind"/></collection>'
			. '</resultMap>'
			. '<select id="owners" resultMap="owner">'
			. "SELECT 1 AS owner_id, 5 AS pet_id, 'cat' AS pet_kind, NULL AS pet_name UNION ALL "
			. "SELECT 2, NULL, 'ghost', NULL UNION ALL SELECT 3, NULL, 'dog', 'rex' ORDER BY 1</select></mapper>");
		$owners = $manager->getSqlMapGateway()->queryForList('O.owners');
		$this->assertEquals(['id' => 5, 'kind' => 'cat'], (array) $owners[0]->pet);
		$this->assertSame([['kind' => 'cat']], $owners[0]->pets);
		$this->assertNull($owners[1]->pet);
		$this->assertSame([], $owners[1]->pets);
		$this->assertNull($owners[2]->pet);
		$this->assertSame([['kind' => 'dog']], $owners[2]->pets);
	}

	public function testDbTypeSelectsAmongHandlersOfOneType()
	{
		$registry = new TSqlMapTypeHandlerRegistry();
		$char = new TSqlMapGapsTestFlagHandler();
		$char->setType('flag');
		$char->setDbType('CHAR');
		$bit = new TSqlMapGapsTestFlagHandler();
		$bit->setType('flag');
		$bit->setDbType('Bit');
		$bit->yes = '1';
		$plain = new TSqlMapGapsTestFlagHandler();
		$plain->setType('flag');
		$registry->registerTypeHandler($char);
		$registry->registerTypeHandler($bit);
		$registry->registerTypeHandler($plain);
		$this->assertSame($char, $registry->getTypeHandler('flag', 'char'));
		$this->assertSame($bit, $registry->getTypeHandler('flag', 'BIT'));
		$this->assertSame($plain, $registry->getTypeHandler('flag', 'VARCHAR'));
		$this->assertSame($plain, $registry->getTypeHandler('flag'));
		$this->assertNull($registry->getTypeHandler('other', 'CHAR'));
		$this->assertNull($registry->getTypeHandler(null, 'CHAR'));
	}

	public function testResultAndParameterUseTheHandlerOfTheirDbType()
	{
		$connection = new TDbConnection('sqlite::memory:');
		$manager = new TSqlMapManager($connection);
		foreach (['CHAR' => 'Y', 'BIT' => '1'] as $dbType => $yes) {
			$handler = new TSqlMapGapsTestFlagHandler();
			$handler->setType('flag');
			$handler->setDbType($dbType);
			$handler->yes = $yes;
			$manager->getTypeHandlers()->registerTypeHandler($handler);
		}
		$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
		file_put_contents($file, '<sqlMap><resultMap id="r" class="array">'
			. '<result property="a" column="a" type="flag" dbType="CHAR"/><result property="b" column="b" type="flag" dbType="BIT"/>'
			. '</resultMap><select id="s" resultMap="r">SELECT #{x,javaType=flag,jdbcType=CHAR} AS a, #{x,javaType=flag,jdbcType=BIT} AS b</select></sqlMap>');
		try {
			$manager->configureXml($file);
		} finally {
			unlink($file);
		}
		$this->assertSame(['a' => true, 'b' => true], $manager->getSqlMapGateway()->queryForObject('s', ['x' => true]));
		$statement = $manager->getMappedStatement('s');
		$command = $statement->getCommand()->create($manager, $connection, $statement->getStatement(), ['x' => true]);
		$this->assertSame(['a' => 'Y', 'b' => '1'], array_map('strval', $command->queryRow()));
	}

	public function testTimeoutSessionSql()
	{
		$this->assertSame(['SET statement_timeout = 3000', 'SET statement_timeout = DEFAULT'], TStatementTimeout::getSessionSql('pgsql', 3));
		$this->assertSame(['SET SESSION max_execution_time = 2000', 'SET SESSION max_execution_time = DEFAULT'], TStatementTimeout::getSessionSql('mysql', 2, '8.4.0'));
		$this->assertSame(['SET SESSION max_statement_time = 2', 'SET SESSION max_statement_time = DEFAULT'], TStatementTimeout::getSessionSql('mysql', 2, '11.4.2-MariaDB'));
		$this->assertNull(TStatementTimeout::getSessionSql('sqlite', 2));
		$this->assertNull(TStatementTimeout::getSessionSql('oci', 2));
	}

	public function testTimeoutIsHarmlessOnADriverWithoutALimit()
	{
		$manager = $this->createManager('<configuration><settings><setting name="defaultStatementTimeout" value="5"/></settings>'
			. '<select id="a" resultType="int" timeout="1">SELECT 1</select>'
			. '<select id="b" resultType="int">SELECT 2</select></configuration>');
		$this->assertSame('5', $manager->getSetting('defaultStatementTimeout'));
		$this->assertSame('1', $manager->getMappedStatement('a')->getStatement()->getTimeout());
		$this->assertSame(1, $manager->getSqlMapGateway()->queryForObject('a'));
		$this->assertSame(2, $manager->getSqlMapGateway()->queryForObject('b'));
	}

	public function testQualifiedNameResolvesInItsOwnNamespaceOnly()
	{
		$manager = $this->createManager('<sqlMap namespace="Legacy"><select id="count" resultClass="int">SELECT 1</select></sqlMap>');
		$this->assertTrue($manager->isUnqualifiedNamespace('Legacy'));
		$this->assertSame('count', $manager->resolveStatementName('count'));
		$this->assertSame('count', $manager->resolveStatementName('Legacy.count'));
		$this->assertNull($manager->resolveStatementName('Nope.count'));
		$this->expectException(\Prado\Data\SqlMap\DataMapper\TSqlMapUndefinedException::class);
		$manager->getMappedStatement('Nope.count');
	}

	public function testQualifiedNameOfAMapperHasNoShortFallback()
	{
		$manager = $this->createManager('<mapper namespace="A"><select id="one" resultType="int">SELECT 1</select></mapper>');
		$this->assertFalse($manager->isUnqualifiedNamespace('A'));
		$this->assertSame('A.one', $manager->resolveStatementName('one'));
		$this->assertNull($manager->resolveStatementName('B.one'));
	}

	public function testDatabaseIdIsAvailableToDynamicSql()
	{
		$manager = $this->createManager('<mapper namespace="D"><select id="which" resultType="string">SELECT '
			. '<choose><when test="_databaseId == \'sqlite\'">\'lite\'</when><otherwise>\'other\'</otherwise></choose>'
			. '</select></mapper>');
		$this->assertSame('sqlite', $manager->getDatabaseId());
		$this->assertSame('lite', $manager->getSqlMapGateway()->queryForObject('D.which'));
		$this->assertStringContainsString("'lite'", $manager->getMappedStatement('D.which')->getSqlString());
	}

	public function testClassWithTheNameOfABuiltInAliasIsTheClass()
	{
		$registry = new TSqlMapTypeHandlerRegistry();
		$this->assertSame('Collection', $registry->resolveTypeAlias('Collection'));
		$this->assertSame('array', $registry->resolveTypeAlias('list'));
		$this->assertSame('array', $registry->resolveTypeAlias('map'));
		$registry->registerTypeAlias('collection', 'stdClass');
		$this->assertSame('stdClass', $registry->resolveTypeAlias('Collection'));
		$manager = $this->createManager('<sqlMap><select id="s" resultClass="Collection">SELECT 7 AS id</select></sqlMap>');
		$this->assertInstanceOf(Collection::class, $manager->getSqlMapGateway()->queryForObject('s'));
	}

	public function testBinaryStringBindsAsALob()
	{
		$connection = new TDbConnection('sqlite::memory:');
		$connection->setActive(true);
		$connection->createCommand('CREATE TABLE blobs (data BLOB)')->execute();
		$manager = $this->createManager('<mapper namespace="B">'
			. '<insert id="add">INSERT INTO blobs VALUES (#{data,jdbcType=BLOB})</insert>'
			. '<select id="kind" resultType="string">SELECT typeof(data) FROM blobs</select></mapper>', $connection);
		$manager->getSqlMapGateway()->insert('B.add', ['data' => "\x00\x01binary"]);
		$this->assertSame('blob', $manager->getSqlMapGateway()->queryForObject('B.kind'));
	}
}
