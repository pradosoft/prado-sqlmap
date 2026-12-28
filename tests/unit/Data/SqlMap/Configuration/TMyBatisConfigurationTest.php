<?php

use Prado\Data\SqlMap\Configuration\TSqlMapCacheModel;
use Prado\Data\SqlMap\DataMapper\TSqlMapConfigurationException;
use Prado\Data\SqlMap\DataMapper\TSqlMapFifoCache;
use Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandler;
use Prado\Data\SqlMap\Mapper\TMapperSelect;
use Prado\Data\SqlMap\Statements\TCachingStatement;
use Prado\Data\SqlMap\Statements\TMappedStatement;
use Prado\Data\SqlMap\TSqlMapManager;
use Prado\Test\Unit\PradoUnit;

enum TMyBatisConfigStatus: string
{
	case Active = 'A';
	case Closed = 'C';
}

enum TMyBatisConfigLevel: int
{
	case Low = 1;
	case High = 2;
}

class TMyBatisConfigAuthor
{
	public $id;
	public $username;
	public $firstName;
	public $status;
	public $level;
	public $createdAt;
	public $active;
}

class TMyBatisConfigPost
{
	public $id;
	public $subject;
	public $author;
	public array $tags = [];
}

class TMyBatisConfigBlog
{
	public $id;
	public $title;
	public $views;
	public $author;
	public $posts;
}

class TMyBatisConfigImmutablePost
{
	public $views;

	public function __construct(public readonly int $id, public readonly string $subject)
	{
	}
}

class TMyBatisConfigVehicle
{
	public $id;
	public $kind;
}

class TMyBatisConfigCar extends TMyBatisConfigVehicle
{
	public $doors;
}

class TMyBatisConfigTruck extends TMyBatisConfigVehicle
{
	public $payload;
}

class TMyBatisConfigYesNoHandler extends TSqlMapTypeHandler
{
	public function getParameter($object)
	{
		return $object ? 'Y' : 'N';
	}

	public function getResult($string)
	{
		return $string === 'Y';
	}

	public function createNewInstance($row = null)
	{
		return false;
	}
}

interface TMyBatisConfigAuthorMapper
{
	#[TMapperSelect('SELECT * FROM author WHERE id < #{id}', resultType: 'Author')]
	public function findBelow(int $id): array;
}

class TMyBatisConfigRows
{
	public function __construct(private array $rows)
	{
	}

	public function query()
	{
		return $this->rows;
	}
}

class TMyBatisConfigConnection
{
	public function setActive($value)
	{
	}
}

/**
 * The MyBatis 3 configuration and mapper file format: maps/mybatis-config.xml
 * and maps/mybatis-result.xml. Result maps are applied to rows without a database.
 */
class TMyBatisConfigurationTest extends PHPUnit\Framework\TestCase
{
	private static ?TSqlMapManager $manager = null;

	private function manager(): TSqlMapManager
	{
		if (self::$manager === null) {
			self::$manager = new TSqlMapManager();
			self::$manager->configureXml(__DIR__ . '/../maps/mybatis-config.xml');
		}
		return self::$manager;
	}

	private function query(string $statementId, array $rows): array
	{
		$mapped = $this->manager()->getMappedStatement($statementId);
		if ($mapped instanceof TCachingStatement) {
			$mapped = PradoUnit::getProp($mapped, '_mappedStatement');
		}
		return $mapped->runQueryForList(new TMyBatisConfigConnection(), null, new TMyBatisConfigRows($rows), null);
	}

	public function testSettings()
	{
		$manager = $this->manager();
		$this->assertTrue($manager->getSetting('mapUnderscoreToCamelCase'));
		$this->assertSame('PARTIAL', $manager->getSetting('autoMappingBehavior'));
		$this->assertTrue($manager->getSetting('useGeneratedKeys'));
		$this->assertTrue($manager->getSetting('cacheEnabled'));
		$this->assertFalse($manager->getSetting('useStatementNamespaces'));
		$this->assertSame(['cacheEnabled', 'mapUnderscoreToCamelCase', 'autoMappingBehavior', 'useGeneratedKeys', 'useStatementNamespaces', 'localCacheScope', 'defaultStatementTimeout'], array_keys(TSqlMapManager::DEFAULT_SETTINGS));
	}

	public function testUnknownSettingThrows()
	{
		$this->expectException(TSqlMapConfigurationException::class);
		(new TSqlMapManager())->setSetting('lazyLoadingEnabled', 'true');
	}

	public function testDefaultSettings()
	{
		$manager = new TSqlMapManager();
		$this->assertFalse($manager->getSetting('mapUnderscoreToCamelCase'));
		$this->assertSame('PARTIAL', $manager->getSetting('autoMappingBehavior'));
		$this->assertFalse($manager->getSetting('useGeneratedKeys'));
		$manager->setSetting('autoMappingBehavior', 'full');
		$this->assertSame('FULL', $manager->getSettings()['autoMappingBehavior']);
	}

	public function testTypeAliases()
	{
		$registry = $this->manager()->getTypeHandlers();
		$this->assertSame('TMyBatisConfigAuthor', $registry->resolveTypeAlias('Author'));
		$this->assertSame('TMyBatisConfigAuthor', $registry->resolveTypeAlias('author'));
		$this->assertSame('TMyBatisConfigPost', $registry->resolveTypeAlias('TMyBatisConfigPost'));
		$this->assertSame('array', $registry->resolveTypeAlias('map'));
		$this->assertSame('integer', $registry->resolveTypeAlias('long'));
		$this->assertSame('Unknown', $registry->resolveTypeAlias('Unknown'));
		$this->assertInstanceOf(TMyBatisConfigAuthor::class, $registry->createInstanceOf('Author'));
		$this->assertSame([], $registry->createInstanceOf('hashmap'));
	}

	public function testTypeHandlerElement()
	{
		$handler = $this->manager()->getTypeHandlers()->getTypeHandler('yesno');
		$this->assertInstanceOf(TMyBatisConfigYesNoHandler::class, $handler);
		$this->assertSame('CHAR', $handler->getDbType());
	}

	public function testEnvironmentDataSource()
	{
		$connection = $this->manager()->getDbConnection();
		$this->assertSame('sqlite::memory:', $connection->getConnectionString());
		$this->assertSame('tester', $connection->getUsername());
		$this->assertSame('secret', $connection->getPassword());
	}

	public function testDatabaseIdProvider()
	{
		$this->assertSame(['sqlite' => 'lite'], $this->manager()->getDatabaseIdAliases());
		$this->assertSame('lite', $this->manager()->getDatabaseId());
	}

	public function testDatabaseIdDefaultsToDriverName()
	{
		$manager = new TSqlMapManager(new \Prado\Data\TDbConnection('pgsql:host=localhost;dbname=x'));
		$this->assertSame('pgsql', $manager->getDatabaseId());
		$manager->setDatabaseId('custom');
		$this->assertSame('custom', $manager->getDatabaseId());
		$this->assertNull((new TSqlMapManager())->getDatabaseId());
	}

	public function testPropertiesResourceReplacesPlaceholders()
	{
		$sql = $this->manager()->getMappedStatement('Blog.selectBlogs')->getStatement()->getSqlText()->getPreparedStatement()->getPreparedSql();
		$this->assertStringContainsString('FROM blog b JOIN author a', $sql);
	}

	public function testNamespaceQualifiesIds()
	{
		$manager = $this->manager();
		$this->assertTrue($manager->getMappedStatements()->contains('Blog.selectBlogs'));
		$this->assertFalse($manager->getMappedStatements()->contains('selectBlogs'));
		$this->assertTrue($manager->getResultMaps()->contains('Blog.author'));
		$this->assertTrue($manager->getParameterMaps()->contains('Blog.authorKey'));
		$this->assertSame('Blog.selectBlogs', $manager->getMappedStatement('selectBlogs')->getID());
		$this->assertSame('Blog.selectBlogs', $manager->resolveStatementName('selectBlogs'));
		$this->assertSame('Blog.author', $manager->getResultMap('author')->getID());
		$this->assertNull($manager->resolveStatementName('Other.selectBlogs'));
		$this->assertSame('Blog.blog', $manager->getMappedStatement('selectBlogs')->getStatement()->getResultMap());
	}

	public function testAmbiguousShortNameThrows()
	{
		$manager = new TSqlMapManager();
		foreach (['A', 'B'] as $namespace) {
			$statement = new \Prado\Data\SqlMap\Configuration\TSqlMapSelect();
			$statement->setID($namespace . '.find');
			$manager->addMappedStatement(new TMappedStatement($manager, $statement));
		}
		$this->assertSame('A.find', $manager->getMappedStatement('A.find')->getID());
		$this->expectException(TSqlMapConfigurationException::class);
		$manager->getMappedStatement('find');
	}

	public function testMapperCache()
	{
		$manager = $this->manager();
		$cacheModel = $manager->getCacheModel('Blog');
		$this->assertInstanceOf(TSqlMapCacheModel::class, $cacheModel);
		$this->assertSame(91, $cacheModel->getFlushInterval());
		$cache = PradoUnit::getProp($cacheModel, '_cache');
		$this->assertInstanceOf(TSqlMapFifoCache::class, $cache);
		$this->assertSame(16, $cache->getCacheSize());

		$this->assertInstanceOf(TCachingStatement::class, $manager->getMappedStatement('selectBlogs'));
		$this->assertSame('Blog', $manager->getMappedStatement('selectBlogs')->getStatement()->getCacheModel());
		$this->assertInstanceOf(TMappedStatement::class, $manager->getMappedStatement('selectBlogsExtended'), 'useCache="false"');
		$this->assertSame('Blog', $manager->getMappedStatement('updateAuthor')->getStatement()->getCacheModel());
		$this->assertNull($manager->getMappedStatement('touchAuthor')->getStatement()->getCacheModel(), 'flushCache="false"');
	}

	public function testMapperCacheFlushesOnUpdate()
	{
		$manager = $this->manager();
		$cacheModel = $manager->getCacheModel('Blog');
		$cacheModel->set('key', 'value');
		$this->assertSame('value', $cacheModel->get('key'));
		$manager->getMappedStatement('touchAuthor')->onExecuteQuery(null);
		$this->assertSame('value', $cacheModel->get('key'));
		$manager->getMappedStatement('updateAuthor')->onExecuteQuery(null);
		$this->assertNull($cacheModel->get('key'));
	}

	public function testCacheRequiresNamespace()
	{
		$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
		file_put_contents($file, '<sqlMap><cache/></sqlMap>');
		try {
			$this->expectException(TSqlMapConfigurationException::class);
			(new TSqlMapManager())->configureXml($file);
		} finally {
			unlink($file);
		}
	}

	public function testStatementAttributes()
	{
		$manager = $this->manager();
		$statement = $manager->getMappedStatement('selectByKey')->getStatement();
		$this->assertSame('30', $statement->getTimeout());
		$this->assertSame('100', $statement->getFetchSize());
		$this->assertSame('PREPARED', $statement->getStatementType());
		$this->assertSame('Blog.authorKey', $statement->getParameterMap());
		$property = $statement->parameterMap()->getProperty(0);
		$this->assertSame('int', $property->getType());
		$this->assertSame('INTEGER', $property->getDbType());
		$this->assertSame(\PDO::PARAM_INT, $property->getPdoType(1));
		$this->assertSame('IN', $property->getMode());

		$insert = $manager->getMappedStatement('insertAuthor')->getStatement();
		$this->assertTrue($insert->getUseGeneratedKeys());
		$this->assertSame('id', $insert->getKeyProperty());
		$this->assertSame('author_seq', $insert->getKeyColumn());

		$selectKey = $manager->getMappedStatement('insertWithKey')->getStatement()->getSelectKey();
		$this->assertSame('Blog.insertWithKey.SelectKey', $selectKey->getID());
		$this->assertSame('id', $selectKey->getProperty());
		$this->assertSame('BEFORE', $selectKey->getOrder());
		$this->assertFalse($selectKey->getIsAfter());
		$this->assertSame('int', $selectKey->getResultClass());
		$this->assertSame(
			'INSERT INTO author (id, username) VALUES (?, ?)',
			trim($manager->getMappedStatement('insertWithKey')->getSqlString())
		);
	}

	public function testMapperClassElementRegistersAttributeStatements()
	{
		$manager = $this->manager();
		$this->assertTrue($manager->hasMapper(TMyBatisConfigAuthorMapper::class));
		$statement = $manager->getMappedStatement('TMyBatisConfigAuthorMapper.findBelow');
		$this->assertSame('SELECT * FROM author WHERE id < ?', $statement->getSqlString());
		$this->assertSame('Author', $statement->getStatement()->getResultClass());
	}

	public function testResultMapStructure()
	{
		$manager = $this->manager();
		$blog = $manager->getResultMap('Blog.blog');
		$this->assertSame('TMyBatisConfigBlog', $blog->getClass());
		$this->assertSame(['blog_id'], $blog->getIdColumns());
		$this->assertSame('blog_id', $blog->getGroupBy(), 'a joined collection groups by the id columns');
		$this->assertSame('Blog.author', $blog->getColumns()['author']->getResultMapping());
		$this->assertFalse($blog->getColumns()['author']->getIsCollection());
		$posts = $blog->getColumns()['posts'];
		$this->assertTrue($posts->getIsCollection());
		$this->assertSame('Blog.blog-posts', $posts->getResultMapping());
		$this->assertSame($manager->getResultMap('Blog.blog-posts'), $posts->getNestedResultMap());

		$post = $manager->getResultMap('Blog.blog-posts');
		$this->assertSame('TMyBatisConfigPost', $post->getClass());
		$this->assertSame('post_id', $post->getGroupBy());
		$this->assertSame('post_', $post->getColumns()['author']->getColumnPrefix());
		$this->assertSame('array', $post->getColumns()['tags']->getType());
		$this->assertSame('Author', $manager->getResultMap('Blog.blog-posts-author')->getClass());

		$extended = $manager->getResultMap('blogExtended');
		$this->assertSame('blog_id', $extended->getGroupBy());
		$this->assertTrue($extended->getColumns()->contains('posts'));
	}

	private function blogRows(): array
	{
		$row = fn ($blog, $post, $tag, $postAuthor = 9) => [
			'blog_id' => $blog, 'blog_title' => 'Blog ' . $blog, 'author_id' => 1, 'author_username' => 'ann',
			'post_id' => $post, 'post_subject' => $post === null ? null : 'Post ' . $post,
			'post_author_id' => $post === null ? null : $postAuthor,
			'post_author_username' => $post === null ? null : 'user' . $postAuthor,
			'tag_name' => $tag,
		];
		return [
			$row(1, 10, 'php'),
			$row(1, 10, 'sql'),
			$row(1, 11, null, 8),
			$row(2, null, null),
			$row(3, 10, 'php'),
		];
	}

	public function testAssociationAndNestedCollections()
	{
		$blogs = $this->query('selectBlogs', $this->blogRows());
		$this->assertCount(3, $blogs);
		[$first, $second, $third] = $blogs;

		$this->assertSame(1, $first->id);
		$this->assertSame('Blog 1', $first->title);
		$this->assertInstanceOf(TMyBatisConfigAuthor::class, $first->author);
		$this->assertSame('ann', $first->author->username);

		$this->assertCount(2, $first->posts);
		$this->assertSame([10, 11], array_map(fn ($post) => $post->id, $first->posts));
		$this->assertSame(['php', 'sql'], $first->posts[0]->tags);
		$this->assertSame([], $first->posts[1]->tags);
		$this->assertSame(9, $first->posts[0]->author->id);
		$this->assertSame('user8', $first->posts[1]->author->username);

		$this->assertSame(2, $second->id);
		$this->assertSame([], $second->posts, 'a LEFT JOIN row without a post adds no element');

		$this->assertCount(1, $third->posts);
		$this->assertNotSame($first->posts[0], $third->posts[0], 'equal post ids under two blogs are two objects');
		$this->assertSame(['php'], $third->posts[0]->tags);
	}

	public function testAssociationIsNullWithoutRowData()
	{
		$rows = [['blog_id' => 1, 'blog_title' => 't', 'author_id' => null, 'author_username' => null, 'post_id' => null]];
		$blogs = $this->query('selectBlogs', $rows);
		$this->assertNull($blogs[0]->author);
	}

	public function testExtendedResultMapKeepsCollections()
	{
		$rows = array_map(fn ($row) => $row + ['blog_views' => '7'], $this->blogRows());
		$blogs = $this->query('selectBlogsExtended', $rows);
		$this->assertCount(3, $blogs);
		$this->assertSame(7, $blogs[0]->views);
		$this->assertCount(2, $blogs[0]->posts);
	}

	public function testAutoMappingWithUnderscoreToCamelCase()
	{
		$rows = [['author_id' => '3', 'username' => 'ann', 'first_name' => 'Ann', 'unknown_column' => 'x']];
		$author = $this->query('selectAutoAuthors', $rows)[0];
		$this->assertSame(3, $author->id);
		$this->assertSame('ann', $author->username);
		$this->assertSame('Ann', $author->firstName);
		$this->assertFalse(property_exists($author, 'unknown_column'));
	}

	public function testAutoMappingAttributeOverridesSetting()
	{
		$rows = [['author_id' => '3', 'username' => 'ann']];
		$author = $this->query('selectStrictAuthors', $rows)[0];
		$this->assertSame(3, $author->id);
		$this->assertNull($author->username);
	}

	public function testResultTypeMapsUnderscoreColumns()
	{
		$rows = [['id' => 4, 'first_name' => 'Ann']];
		$author = $this->query('selectAuthorClass', $rows)[0];
		$this->assertInstanceOf(TMyBatisConfigAuthor::class, $author);
		$this->assertSame('Ann', $author->firstName);
	}

	public function testEnumDateAndHandlerTypes()
	{
		$rows = [
			['author_id' => 1, 'status' => 'A', 'level' => '2', 'created_at' => '2026-12-27 10:00:00', 'active' => 'Y'],
			['author_id' => 2, 'status' => 'X', 'level' => null, 'created_at' => null, 'active' => 'N'],
		];
		[$first, $second] = $this->query('selectTypedAuthors', $rows);
		$this->assertSame(TMyBatisConfigStatus::Active, $first->status);
		$this->assertSame(TMyBatisConfigLevel::High, $first->level);
		$this->assertInstanceOf(DateTimeImmutable::class, $first->createdAt);
		$this->assertSame('2026-12-27 10:00', $first->createdAt->format('Y-m-d H:i'));
		$this->assertTrue($first->active);
		$this->assertNull($second->status, 'no enum case has the value');
		$this->assertNull($second->level);
		$this->assertNull($second->createdAt);
		$this->assertFalse($second->active);
	}

	public function testConstructorArguments()
	{
		$rows = [['post_id' => '5', 'post_subject' => 'Hello', 'post_views' => '12']];
		$post = $this->query('selectImmutable', $rows)[0];
		$this->assertInstanceOf(TMyBatisConfigImmutablePost::class, $post);
		$this->assertSame(5, $post->id);
		$this->assertSame('Hello', $post->subject);
		$this->assertSame(12, $post->views);
		$this->assertSame(['post_id'], $this->manager()->getResultMap('immutable')->getIdColumns());
	}

	public function testDiscriminatorCases()
	{
		$rows = [
			['id' => 1, 'kind' => 'car', 'doors' => '4', 'payload' => null],
			['id' => 2, 'kind' => 'truck', 'doors' => null, 'payload' => '900'],
			['id' => 3, 'kind' => 'bike', 'doors' => null, 'payload' => null],
		];
		[$car, $truck, $bike] = $this->query('selectVehicles', $rows);
		$this->assertInstanceOf(TMyBatisConfigCar::class, $car);
		$this->assertSame(1, $car->id);
		$this->assertSame(4, $car->doors);
		$this->assertInstanceOf(TMyBatisConfigTruck::class, $truck);
		$this->assertSame(2, $truck->id);
		$this->assertSame(900, $truck->payload);
		$this->assertSame(TMyBatisConfigVehicle::class, $bike::class);
		$this->assertSame('bike', $bike->kind);
	}

	public function testLegacyRootIgnoresNamespaceWithoutSetting()
	{
		$xml = '<sqlMap namespace="Legacy"><select id="one">SELECT 1</select></sqlMap>';
		$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
		file_put_contents($file, $xml);
		try {
			$manager = new TSqlMapManager();
			$manager->configureXml($file);
			$this->assertTrue($manager->getMappedStatements()->contains('one'));

			$manager = new TSqlMapManager();
			$manager->setSetting('useStatementNamespaces', true);
			$manager->configureXml($file);
			$this->assertTrue($manager->getMappedStatements()->contains('Legacy.one'));
		} finally {
			unlink($file);
		}
	}

	private function configure(string $xml): TSqlMapManager
	{
		$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
		file_put_contents($file, $xml);
		try {
			$manager = new TSqlMapManager();
			$manager->configureXml($file);
			return $manager;
		} finally {
			unlink($file);
		}
	}

	public static function dataSourceProvider(): array
	{
		return [
			['driver="sqlite" database="/var/data/app.db"', 'sqlite:/var/data/app.db'],
			['driver="mysql" host="127.0.0.1" port="3306" database="app"', 'mysql:host=127.0.0.1;port=3306;dbname=app'],
			['driver="pgsql" host="db" database="app"', 'pgsql:host=db;dbname=app'],
			['driver="sqlsrv" host="db" port="1433" database="app"', 'sqlsrv:Server=db,1433;Database=app'],
			['driver="oci" host="db" port="1521" database="XE"', 'oci:dbname=//db:1521/XE'],
			['driver="firebird" host="db" database="/data/app.fdb"', 'firebird:dbname=db:/data/app.fdb'],
			['connectionString="pgsql:host=x;dbname=y" driver="mysql" database="ignored"', 'pgsql:host=x;dbname=y'],
		];
	}

	/**
	 * @dataProvider dataSourceProvider
	 */
	public function testDataSourceAttributes(string $attributes, string $dsn)
	{
		$manager = $this->configure("<sqlMapConfig><transactionManager type=\"PDO\"><dataSource $attributes username=\"u\"/></transactionManager></sqlMapConfig>");
		$this->assertSame($dsn, $manager->getDbConnection()->getConnectionString());
		$this->assertSame('u', $manager->getDbConnection()->getUsername());
	}

	public function testDataSourceWithoutDsnThrows()
	{
		$this->expectException(TSqlMapConfigurationException::class);
		$this->configure('<sqlMapConfig><dataSource username="u"/></sqlMapConfig>');
	}

	public function testMappingFileTypeAliasAndProcedure()
	{
		$manager = $this->configure(
			'<sqlMap>'
			. '<alias><typeAlias alias="Writer" type="TMyBatisConfigAuthor"/>'
			. '<typeAlias alias="NetType" type="Some.Net.Type, Some.Assembly"/></alias>'
			. '<procedure id="swap" parameterClass="array">CALL swap_emails(#first#, #second:VARCHAR#)</procedure>'
			. '<select id="writers" resultClass="Writer">SELECT 1</select>'
			. '</sqlMap>'
		);
		$registry = $manager->getTypeHandlers();
		$this->assertSame('TMyBatisConfigAuthor', $registry->resolveTypeAlias('writer'));
		$this->assertSame('NetType', $registry->resolveTypeAlias('NetType'), 'an assembly-qualified .NET name is skipped');
		$procedure = $manager->getMappedStatement('swap');
		$this->assertSame('CALL swap_emails(?, ?)', $procedure->getSqlString());
		$this->assertSame('VARCHAR', $procedure->getStatement()->parameterMap()->getProperty(1)->getDbType());
	}

	public function testIbatisIsEmptyTreatsZeroAsEmpty()
	{
		$manager = $this->configure(
			'<sqlMap><select id="s">SELECT 1<isNotEmpty prepend="WHERE" property="age">age = #age#</isNotEmpty>'
			. '<isEmpty prepend="WHERE" property="age">age IS NULL</isEmpty></select></sqlMap>'
		);
		$sqlText = $manager->getMappedStatement('s')->getStatement()->getSqlText();
		$this->assertSame('SELECT 1 WHERE age = ?', $sqlText->createPreparedStatement(['age' => 30])->getPreparedSql());
		foreach ([0, null, '', []] as $empty) {
			$this->assertSame('SELECT 1 WHERE age IS NULL', $sqlText->createPreparedStatement(['age' => $empty])->getPreparedSql());
		}
	}

	public function testManagerVersion()
	{
		$this->assertSame('2.0.0', TSqlMapManager::VERSION);
	}
}
