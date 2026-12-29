<?php

use Prado\Data\SqlMap\DataMapper\TSqlMapConfigurationException;
use Prado\Data\SqlMap\Plugin\ISqlMapInterceptor;
use Prado\Data\SqlMap\Plugin\TSqlMapInvocation;
use Prado\Data\SqlMap\TSqlMapManager;
use Prado\Data\TDbConnection;
use SqlMapPackageFixture\Handler\TPackageYesNoHandler;
use SqlMapPackageFixture\Mapper\PackageUserMapper;
use SqlMapPackageFixture\Model\TPackageUser;

class TMyBatisPackageTestCounter implements ISqlMapInterceptor
{
	public static array $prepared = [];

	public function intercept(TSqlMapInvocation $invocation): mixed
	{
		if ($invocation->getType() === TSqlMapInvocation::PREPARE) {
			self::$prepared[] = $invocation->getStatementId();
		}
		return $invocation->proceed();
	}
}

/**
 * `<package>` elements, mapper `url`, `<transactionManager>`, the mapper
 * attributes TMapperOptions, TMapperParam, TMapperResults, and SQL providers,
 * and the session cache of nested selects.
 */
class TMyBatisPackageTest extends PHPUnit\Framework\TestCase
{
	private static bool $registered = false;
	private TDbConnection $connection;

	public static function setUpBeforeClass(): void
	{
		if (!self::$registered) {
			$directory = dirname(__DIR__) . '/fixtures/package';
			$loader = new \Composer\Autoload\ClassLoader($directory . '/vendor');
			$loader->addPsr4('SqlMapPackageFixture\\', $directory);
			$loader->register();
			self::$registered = true;
		}
	}

	protected function setUp(): void
	{
		$this->connection = new TDbConnection('sqlite::memory:');
		$this->connection->setActive(true);
		foreach ([
			'CREATE TABLE users (user_id INTEGER PRIMARY KEY, user_name TEXT, active TEXT)',
			'CREATE TABLE roles (user_id INTEGER, role TEXT)',
			"INSERT INTO users VALUES (1, 'ada', 'Y'), (2, 'bob', 'N')",
			"INSERT INTO roles VALUES (1, 'admin'), (1, 'dev'), (2, 'dev')",
		] as $sql) {
			$this->connection->createCommand($sql)->execute();
		}
		TMyBatisPackageTestCounter::$prepared = [];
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

	private function packageManager(): TSqlMapManager
	{
		return $this->createManager(
			'<configuration>'
			. '<typeAliases><package name="SqlMapPackageFixture\Model"/></typeAliases>'
			. '<typeHandlers><package name="SqlMapPackageFixture.Handler"/></typeHandlers>'
			. '<mappers><package name="SqlMapPackageFixture\Mapper"/></mappers>'
			. '</configuration>'
		);
	}

	public function testPackagesRegisterAliasesHandlersAndMappers()
	{
		$manager = $this->packageManager();
		$registry = $manager->getTypeHandlers();
		$this->assertSame(TPackageUser::class, $registry->resolveTypeAlias('tpackageuser'));
		$this->assertInstanceOf(TPackageYesNoHandler::class, $registry->getTypeHandler('yesno'));
		$this->assertTrue($manager->hasMapper(PackageUserMapper::class));
		$this->assertNotNull($manager->getMappedStatement(PackageUserMapper::class . '.findById'));
	}

	public function testFindPackageClasses()
	{
		$configuration = new \Prado\Data\SqlMap\Configuration\TSqlMapXmlConfiguration(new TSqlMapManager($this->connection));
		$this->assertSame([
			'SqlMapPackageFixture\Handler\TPackageYesNoHandler',
			'SqlMapPackageFixture\Mapper\PackageUserMapper',
			'SqlMapPackageFixture\Mapper\TPackageUserSql',
			'SqlMapPackageFixture\Model\TPackageUser',
		], $configuration->findPackageClasses('SqlMapPackageFixture'));
		$this->assertSame(['SqlMapPackageFixture\Model\TPackageUser'], $configuration->findPackageClasses('\SqlMapPackageFixture\Model\\'));
		$this->expectException(TSqlMapConfigurationException::class);
		$configuration->findPackageClasses('SqlMapPackageFixture\Missing');
	}

	public function testResultsAttributeDefinesTheResultMap()
	{
		$manager = $this->packageManager();
		$map = $manager->getResultMap(PackageUserMapper::class . '.user');
		$this->assertSame(TPackageUser::class, $map->getClass());
		$this->assertSame(['user_id'], $map->getIdColumns());
		$user = $manager->getMapper(PackageUserMapper::class)->findById(1);
		$this->assertInstanceOf(TPackageUser::class, $user);
		$this->assertSame(1, $user->id);
		$this->assertSame('ada', $user->name);
		$this->assertTrue($user->active);
		$this->assertSame(['admin', 'dev'], $user->roles);
	}

	public function testProviderBuildsTheSqlForEachExecution()
	{
		$mapper = $this->packageManager()->getMapper(PackageUserMapper::class);
		$this->assertSame(['ada', 'bob'], array_map(fn ($user) => $user->name, $mapper->findByName(null)));
		$found = $mapper->findByName('bob');
		$this->assertCount(1, $found);
		$this->assertSame(2, $found[0]->id);
		$this->assertFalse($found[0]->active);
		$this->assertSame(2, $mapper->countAll());
	}

	public function testProviderElementInAMapperFile()
	{
		$manager = $this->createManager('<mapper namespace="P"><select id="count" resultType="int">'
			. '<provider type="SqlMapPackageFixture\Mapper\TPackageUserSql" method="countAll"/></select>'
			. '<select id="bad" resultType="int"><provider type="SqlMapPackageFixture\Mapper\TPackageUserSql" method="missing"/></select></mapper>');
		$this->assertSame(2, $manager->getSqlMapGateway()->queryForObject('P.count'));
		$this->expectException(\Prado\Data\SqlMap\DataMapper\TSqlMapExecutionException::class);
		$manager->getSqlMapGateway()->queryForObject('P.bad');
	}

	public function testParamAttributeNamesTheArguments()
	{
		$mapper = $this->packageManager()->getMapper(PackageUserMapper::class);
		$this->assertSame(['ada', 'bob'], array_column($mapper->findPair(1, 2), 'user_name'));
		$this->assertSame(['bob'], array_column($mapper->findPair(2, 2), 'user_name'));
	}

	public function testOptionsAttributeSetsStatementAttributes()
	{
		$manager = $this->packageManager();
		$statement = $manager->getMappedStatement(PackageUserMapper::class . '.insert')->getStatement();
		$this->assertTrue($statement->getUseGeneratedKeys());
		$this->assertSame('id', $statement->getKeyProperty());
		$this->assertSame('7', $statement->getTimeout());
		$this->assertSame('10', $statement->getFetchSize());
		$user = new TPackageUser();
		$user->name = 'cy';
		$user->active = true;
		$this->assertEquals(3, $manager->getMapper(PackageUserMapper::class)->insert($user));
		$this->assertEquals(3, $user->id);
		$this->assertSame('Y', $this->connection->createCommand('SELECT active FROM users WHERE user_id = 3')->queryScalar());
	}

	public function testNestedSelectsUseTheSessionCache()
	{
		$manager = $this->createManager('<mapper namespace="N">'
			. '<resultMap id="role" type="array"><result property="role" column="role"/></resultMap>'
			. '<resultMap id="roleRow" type="stdClass"><result property="role" column="role"/>'
			. '<association property="user" column="user_id" select="N.user"/></resultMap>'
			. '<select id="roles" resultMap="roleRow">SELECT user_id, role FROM roles ORDER BY role, user_id</select>'
			. '<select id="user" resultType="string">SELECT user_name FROM users WHERE user_id = #{value}</select>'
			. '<update id="touch">UPDATE users SET active = active</update>'
			. '</mapper>');
		$manager->addInterceptor(new TMyBatisPackageTestCounter());
		$manager->setSetting('localCacheScope', 'SESSION');
		$rows = $manager->getSqlMapGateway()->queryForList('N.roles');
		$this->assertSame(['ada', 'ada', 'bob'], array_map(fn ($row) => $row->user, $rows));
		// Three rows name two users: the nested select runs once for each user.
		$this->assertSame(2, count(array_keys(TMyBatisPackageTestCounter::$prepared, 'N.user')));
		$manager->getSqlMapGateway()->update('N.touch');
		$manager->getSqlMapGateway()->queryForList('N.roles');
		$this->assertSame(4, count(array_keys(TMyBatisPackageTestCounter::$prepared, 'N.user')));
		$manager->setSetting('localCacheScope', 'STATEMENT');
		$manager->getSqlMapGateway()->queryForList('N.roles');
		$this->assertSame(7, count(array_keys(TMyBatisPackageTestCounter::$prepared, 'N.user')));
	}

	public function testInlineMapperQualifiesItsStatementsWithItsNamespace()
	{
		$manager = $this->createManager(
			'<configuration><mappers>'
			. '<mapper namespace="A"><select id="count" resultType="int">SELECT COUNT(*) FROM users</select></mapper>'
			. '<mapper namespace="B"><select id="count" resultType="int">SELECT 5</select></mapper>'
			. '</mappers>'
			. '<select id="root" resultType="int">SELECT 9</select>'
			. '</configuration>'
		);
		$gateway = $manager->getSqlMapGateway();
		$this->assertSame(2, $gateway->queryForObject('A.count'));
		$this->assertSame(5, $gateway->queryForObject('B.count'));
		$this->assertSame(9, $gateway->queryForObject('root'));
		$this->assertFalse($manager->getMappedStatements()->contains('count'));
	}

	public function testMapperUrl()
	{
		$mapper = tempnam(sys_get_temp_dir(), 'sqlmap mapper') . '.xml';
		file_put_contents($mapper, '<mapper namespace="U"><select id="count" resultType="int">SELECT COUNT(*) FROM users</select></mapper>');
		try {
			$url = 'file://' . implode('/', array_map('rawurlencode', explode('/', $mapper)));
			$manager = $this->createManager('<configuration><mappers><mapper url="' . $url . '"/></mappers></configuration>');
			$this->assertSame(2, $manager->getSqlMapGateway()->queryForObject('U.count'));
			$manager = $this->createManager('<configuration><mappers><mapper url="' . htmlspecialchars($mapper) . '"/></mappers></configuration>');
			$this->assertSame(2, $manager->getSqlMapGateway()->queryForObject('U.count'));
		} finally {
			unlink($mapper);
		}
		$this->expectException(TSqlMapConfigurationException::class);
		$this->createManager('<configuration><mappers><mapper url="https://example.com/mapper.xml"/></mappers></configuration>');
	}

	public function testManagedTransactionManagerLeavesTransactionsToTheApplication()
	{
		$manager = $this->createManager('<configuration><environments default="a"><environment id="a">'
			. '<transactionManager type="managed"/></environment></environments>'
			. '<insert id="add">INSERT INTO roles VALUES (#{id}, #{role})</insert></configuration>');
		$this->assertSame('MANAGED', $manager->getTransactionManagerType());
		$this->assertTrue($manager->getIsTransactionManaged());
		$gateway = $manager->getSqlMapGateway();
		$this->assertNull($gateway->beginTransaction());
		$transaction = $this->connection->beginTransaction();
		$gateway->startBatch();
		$gateway->insert('add', ['id' => 9, 'role' => 'x']);
		$this->assertFalse($gateway->commit());
		$this->assertTrue($transaction->getActive());
		$this->assertFalse($gateway->rollback());
		$this->assertTrue($transaction->getActive());
		$transaction->rollback();
		$this->assertSame('3', (string) $this->connection->createCommand('SELECT COUNT(*) FROM roles')->queryScalar());

		$default = $this->createManager('<sqlMapConfig><transactionManager type="PDO"/></sqlMapConfig>');
		$this->assertSame('PDO', $default->getTransactionManagerType());
		$this->assertFalse($default->getIsTransactionManaged());
		$this->assertFalse((new TSqlMapManager())->getIsTransactionManaged());
	}
}
