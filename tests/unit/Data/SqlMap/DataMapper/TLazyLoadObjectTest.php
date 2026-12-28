<?php

use Prado\Collections\TList;
use Prado\Data\SqlMap\DataMapper\TLazyLoadObject;
use Prado\Data\SqlMap\DataMapper\TObjectProxy;
use Prado\Data\SqlMap\DataMapper\TSqlMapExecutionException;
use Prado\Data\SqlMap\Plugin\ISqlMapInterceptor;
use Prado\Data\SqlMap\Plugin\TSqlMapInvocation;
use Prado\Data\SqlMap\TSqlMapManager;
use Prado\Data\TDbConnection;

class TLazyLoadObjectTestAuthor
{
	public $id;
	public $name;
}

class TLazyLoadObjectTestPost
{
	public $id;
	public ?TLazyLoadObjectTestAuthor $author = null;
	public ?TLazyLoadObjectTestAuthor $eager = null;
	public $comments;
}

class TLazyLoadObjectTestCounter implements ISqlMapInterceptor
{
	public static array $statements = [];

	public function intercept(TSqlMapInvocation $invocation): mixed
	{
		if ($invocation->getType() === TSqlMapInvocation::PREPARE) {
			self::$statements[] = $invocation->getStatementId();
		}
		return $invocation->proceed();
	}
}

class TLazyLoadObjectTest extends PHPUnit\Framework\TestCase
{
	private const MAP = <<<'XML'
<?xml version="1.0" encoding="UTF-8" ?>
<mapper namespace="Blog">
	<resultMap id="post" type="TLazyLoadObjectTestPost">
		<id property="id" column="id" javaType="int"/>
		<association property="author" column="author_id" select="Blog.author" fetchType="lazy"/>
		<association property="eager" column="author_id" select="Blog.author"/>
		<result property="comments" column="id" select="Blog.comments" lazyLoad="true" type="TList"/>
	</resultMap>
	<select id="posts" resultMap="post">SELECT id, author_id FROM post ORDER BY id</select>
	<select id="author" resultType="TLazyLoadObjectTestAuthor">SELECT id, name FROM author WHERE id = #{value}</select>
	<select id="comments" resultType="string">SELECT body FROM comment WHERE post_id = #{value} ORDER BY id</select>
</mapper>
XML;

	private TSqlMapManager $manager;

	protected function setUp(): void
	{
		$connection = new TDbConnection('sqlite::memory:');
		$connection->setActive(true);
		foreach ([
			'CREATE TABLE author (id INTEGER PRIMARY KEY, name TEXT)',
			'CREATE TABLE post (id INTEGER PRIMARY KEY, author_id INTEGER)',
			'CREATE TABLE comment (id INTEGER PRIMARY KEY, post_id INTEGER, body TEXT)',
			"INSERT INTO author VALUES (7, 'Ada')",
			'INSERT INTO post VALUES (1, 7), (2, NULL), (3, 99)',
			"INSERT INTO comment VALUES (1, 1, 'first'), (2, 1, 'second')",
		] as $sql) {
			$connection->createCommand($sql)->execute();
		}
		$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
		file_put_contents($file, self::MAP);
		try {
			$this->manager = new TSqlMapManager($connection);
			$this->manager->configureXml($file);
		} finally {
			unlink($file);
		}
		TLazyLoadObjectTestCounter::$statements = [];
		$this->manager->addInterceptor(new TLazyLoadObjectTestCounter());
	}

	private function prepared(string $statementId): int
	{
		return count(array_keys(TLazyLoadObjectTestCounter::$statements, $statementId));
	}

	public function testAssociationLoadsOnFirstUse()
	{
		$posts = $this->manager->getSqlMapGateway()->queryForList('Blog.posts');
		$this->assertInstanceOf(TLazyLoadObjectTestAuthor::class, $posts[0]->author);
		$this->assertInstanceOf(TLazyLoadObjectTestAuthor::class, $posts[0]->eager);
		$this->assertSame('Ada', $posts[0]->eager->name);
		if (!TLazyLoadObject::getIsSupported()) {
			// Before PHP 8.4 the association loads with its parent.
			$this->assertSame('Ada', $posts[0]->author->name);
			$this->assertFalse(TLazyLoadObject::getIsUninitialized($posts[0]->author));
			return;
		}
		// One eager load for each post. The lazy association has not loaded.
		$this->assertSame(3, $this->prepared('Blog.author'));
		$this->assertTrue(TLazyLoadObject::getIsUninitialized($posts[0]->author));
		$this->assertSame('Ada', $posts[0]->author->name);
		$this->assertSame(7, (int) $posts[0]->author->id);
		$this->assertFalse(TLazyLoadObject::getIsUninitialized($posts[0]->author));
		$this->assertSame(4, $this->prepared('Blog.author'));
	}

	public function testNullKeyGivesNullWithoutAQuery()
	{
		$posts = $this->manager->getSqlMapGateway()->queryForList('Blog.posts');
		$this->assertNull($posts[1]->author);
		$this->assertNull($posts[1]->eager);
	}

	public function testMissingRowThrowsOnFirstUse()
	{
		$posts = $this->manager->getSqlMapGateway()->queryForList('Blog.posts');
		$this->assertNull($posts[2]->eager);
		if (!TLazyLoadObject::getIsSupported()) {
			$this->assertNull($posts[2]->author);
			return;
		}
		$this->assertTrue(TLazyLoadObject::getIsUninitialized($posts[2]->author));
		$this->expectException(TSqlMapExecutionException::class);
		$posts[2]->author->name;
	}

	public function testLazyListNeedsNoListClass()
	{
		$posts = $this->manager->getSqlMapGateway()->queryForList('Blog.posts');
		$this->assertInstanceOf(TObjectProxy::class, $posts[0]->comments);
		$this->assertSame(0, $this->prepared('Blog.comments'));
		$this->assertSame(2, $posts[0]->comments->getCount());
		$this->assertInstanceOf(TList::class, $posts[0]->comments);
		$this->assertSame(['first', 'second'], $posts[0]->comments->toArray());
		$this->assertSame(1, $this->prepared('Blog.comments'));
	}

	public function testResultClassRules()
	{
		$author = $this->manager->getMappedStatement('Blog.author');
		$this->assertSame(TLazyLoadObjectTestAuthor::class, TLazyLoadObject::getResultClass($author));
		$this->assertSame(TLazyLoadObjectTestPost::class, TLazyLoadObject::getResultClass($this->manager->getMappedStatement('Blog.posts')));
		$this->assertNull(TLazyLoadObject::getResultClass($this->manager->getMappedStatement('Blog.comments')));
		$this->assertNull(TLazyLoadObject::getResultClass($author, 'ArrayObject'));
		$this->assertNull(TLazyLoadObject::getResultClass($author, 'Countable'));
	}
}
