<?php

use Prado\Data\SqlMap\DataMapper\TSqlMapConfigurationException;
use Prado\Data\SqlMap\DataMapper\TSqlMapExecutionException;
use Prado\Data\SqlMap\Scripting\TDynamicContext;
use Prado\Data\SqlMap\Scripting\TForEachSqlNode;
use Prado\Data\SqlMap\Scripting\TIfSqlNode;
use Prado\Data\SqlMap\Scripting\TStaticTextSqlNode;
use Prado\Data\SqlMap\Scripting\TTextSqlNode;
use Prado\Data\SqlMap\Scripting\TTrimSqlNode;
use Prado\Data\SqlMap\Scripting\TXmlScriptBuilder;
use Prado\Data\SqlMap\Statements\TDynamicSql;
use Prado\Data\SqlMap\Statements\TStaticSql;
use Prado\Data\SqlMap\TSqlMapManager;

/**
 * Dynamic SQL of maps/dynamic-sql.xml, evaluated without a database.
 */
class TDynamicSqlTest extends PHPUnit\Framework\TestCase
{
	private static array $managers = [];

	private function manager(?string $databaseId = null): TSqlMapManager
	{
		$key = (string) $databaseId;
		if (!isset(self::$managers[$key])) {
			$manager = new TSqlMapManager();
			$manager->setDatabaseId($databaseId);
			$manager->configureXml(__DIR__ . '/../maps/dynamic-sql.xml');
			self::$managers[$key] = $manager;
		}
		return self::$managers[$key];
	}

	/**
	 * @return array{0: string, 1: string[], 2: array} SQL with single spaces, parameter names, bindings.
	 */
	private function prepare(string $id, mixed $parameter = null, ?string $databaseId = null): array
	{
		$manager = $this->manager($databaseId);
		$sqlText = $manager->getMappedStatement($id)->getStatement()->getSqlText();
		$prepared = $sqlText instanceof TDynamicSql
			? $sqlText->createPreparedStatement($parameter, $manager->getDatabaseId())
			: $sqlText->getPreparedStatement($parameter);
		$names = $prepared->getParameterNames(false);
		return [
			trim(preg_replace('/\s+/', ' ', $prepared->getPreparedSql())),
			$names ? $names->toArray() : [],
			$prepared->getBindings(),
		];
	}

	private function sql(string $id, mixed $parameter = null, ?string $databaseId = null): string
	{
		return $this->prepare($id, $parameter, $databaseId)[0];
	}

	public function testStatementWithoutDynamicElementsIsStatic()
	{
		$manager = $this->manager();
		$sqlText = $manager->getMappedStatement('Blog.selectAll')->getStatement()->getSqlText();
		$this->assertInstanceOf(TStaticSql::class, $sqlText);
		$this->assertNotInstanceOf(TDynamicSql::class, $sqlText);
		$this->assertInstanceOf(TDynamicSql::class, $manager->getMappedStatement('Blog.selectIf')->getStatement()->getSqlText());
	}

	public function testInclude()
	{
		$this->assertSame('SELECT id, title, author_id FROM blog', $this->sql('selectAll'));
		$this->assertSame('SELECT id, title, author_id FROM blog', $this->sql('selectAll'), 'the fragment is reusable');
	}

	public function testIncludeProperties()
	{
		$this->assertSame('SELECT id, title, author_id FROM blog b', $this->sql('selectIncludeProperty'));
	}

	public function testIf()
	{
		[$sql, $names] = $this->prepare('selectIf', ['title' => 'x', 'author' => ['name' => 'bob']]);
		$this->assertSame("SELECT * FROM blog WHERE state = 'ACTIVE' AND title LIKE ? AND author_name LIKE ?", $sql);
		$this->assertSame(['title', 'author.name'], $names);

		[$sql, $names] = $this->prepare('selectIf', ['title' => null, 'author' => null]);
		$this->assertSame("SELECT * FROM blog WHERE state = 'ACTIVE'", $sql);
		$this->assertSame([], $names);
	}

	public function testChoose()
	{
		$base = "SELECT * FROM blog WHERE state = 'ACTIVE' ";
		$this->assertSame($base . 'AND title LIKE ?', $this->sql('selectChoose', ['title' => 't', 'author' => 'a']));
		$this->assertSame($base . 'AND author_name LIKE ?', $this->sql('selectChoose', ['title' => null, 'author' => 'a']));
		$this->assertSame($base . 'AND featured = 1', $this->sql('selectChoose', ['title' => null, 'author' => null]));
	}

	public function testWhere()
	{
		$all = ['state' => null, 'title' => null, 'active' => null];
		$this->assertSame('SELECT * FROM blog', $this->sql('selectWhere', $all));
		$this->assertSame('SELECT * FROM blog WHERE state = ?', $this->sql('selectWhere', ['state' => 's'] + $all));
		$this->assertSame('SELECT * FROM blog WHERE title LIKE ?', $this->sql('selectWhere', ['title' => 't'] + $all));
		[$sql, $names] = $this->prepare('selectWhere', ['state' => 's', 'title' => 't', 'active' => 1]);
		$this->assertSame('SELECT * FROM blog WHERE state = ? AND title LIKE ? AND active = ?', $sql);
		$this->assertSame(['state', 'title', 'active'], $names);
	}

	public function testTrim()
	{
		$this->assertSame('SELECT * FROM blog WHERE ( state = ? )', $this->sql('selectTrim', ['state' => 's']));
		$this->assertSame('SELECT * FROM blog', $this->sql('selectTrim', ['state' => null]));
	}

	public function testSet()
	{
		[$sql, $names] = $this->prepare('updateSet', ['username' => 'u', 'email' => 'e', 'id' => 1]);
		$this->assertSame('UPDATE author SET username = ?, email = ? WHERE id = ?', $sql);
		$this->assertSame(['username', 'email', 'id'], $names);
		$this->assertSame('UPDATE author SET email = ? WHERE id = ?', $this->sql('updateSet', ['username' => null, 'email' => 'e', 'id' => 1]));
	}

	public function testForeachOverListParameter()
	{
		[$sql, $names, $bindings] = $this->prepare('selectForeach', [5, 6, 7]);
		$this->assertSame('SELECT * FROM post WHERE id IN ( ? , ? , ? )', $sql);
		$this->assertSame(['__frch_item_0', '__frch_item_1', '__frch_item_2'], $names);
		$this->assertSame([5, 6, 7], [$bindings['__frch_item_0'], $bindings['__frch_item_1'], $bindings['__frch_item_2']]);
		$this->assertSame(2, $bindings['__frch_index_2']);
		$this->assertArrayNotHasKey('item', $bindings, 'the item binding ends with the loop');
	}

	public function testForeachOverTraversable()
	{
		$this->assertSame('SELECT * FROM post WHERE id IN ( ? , ? )', $this->sql('selectForeach', new ArrayIterator([1, 2])));
	}

	public function testForeachOverMapUsesKeyAsIndex()
	{
		[$sql, $names, $bindings] = $this->prepare('selectForeachMap', ['filters' => ['a' => 1, 'b' => 2]]);
		$this->assertSame('SELECT * FROM post WHERE a = ? AND b = ?', $sql);
		$this->assertSame(['__frch_value_0', '__frch_value_1'], $names);
		$this->assertSame(2, $bindings['__frch_value_1']);
	}

	public function testForeachItemProperties()
	{
		$authors = [['username' => 'a', 'email' => 'a@x'], ['username' => 'b', 'email' => 'b@x']];
		[$sql, $names] = $this->prepare('insertBatch', ['authors' => $authors]);
		$this->assertSame('INSERT INTO author (username, email) VALUES (?, ?) , (?, ?)', $sql);
		$this->assertSame(
			['__frch_author_0.username', '__frch_author_0.email', '__frch_author_1.username', '__frch_author_1.email'],
			$names
		);
	}

	public function testForeachNullCollection()
	{
		$this->assertSame('SELECT * FROM post', $this->sql('selectForeachNullable', ['ids' => null]));
		$this->assertSame('SELECT * FROM post', $this->sql('selectForeachNullable', ['ids' => []]));
		$this->assertSame('SELECT * FROM post WHERE id IN ( ? )', $this->sql('selectForeachNullable', ['ids' => [1]]));
		$this->expectException(TSqlMapExecutionException::class);
		$this->sql('selectForeachMap', ['filters' => null]);
	}

	public function testNestedForeachRestoresOuterItem()
	{
		$inner = new TForEachSqlNode('row', new TStaticTextSqlNode('#{cell}'), 'cell', null, '(', ')', ',');
		$outer = new TForEachSqlNode('rows', $inner, 'row', null, null, null, ',');
		$context = new TDynamicContext(['rows' => [[1, 2], [3]]]);
		$context->bind('row', 'before');
		$outer->apply($context);
		$this->assertSame('( #{__frch_cell_1} , #{__frch_cell_2} ) , ( #{__frch_cell_4} )', $context->getSql());
		$this->assertSame(3, $context->getBinding('__frch_cell_4'));
		$this->assertSame('before', $context->getBinding('row'));
	}

	public function testBind()
	{
		[$sql, $names, $bindings] = $this->prepare('selectBind', ['title' => 'php']);
		$this->assertSame('SELECT * FROM blog WHERE title LIKE ?', $sql);
		$this->assertSame(['pattern'], $names);
		$this->assertSame('%php%', $bindings['pattern']);
	}

	public function testStringSubstitution()
	{
		$this->assertSame('SELECT * FROM blog ORDER BY title DESC', $this->sql('selectSubstitution', ['column' => 'title', 'descending' => true]));
		$this->assertSame('SELECT * FROM blog ORDER BY id ASC', $this->sql('selectSubstitution', ['column' => 'id', 'descending' => false]));
	}

	public function testTextNodeTokens()
	{
		$this->assertFalse(TTextSqlNode::isDynamicText('no tokens'));
		$this->assertFalse(TTextSqlNode::isDynamicText('price in $$ and \\${literal}'));
		$this->assertTrue(TTextSqlNode::isDynamicText('ORDER BY ${column}'));
		$this->assertTrue(TTextSqlNode::isDynamicText('ORDER BY $column$'));

		$context = new TDynamicContext(['column' => 'title', 'n' => null]);
		(new TTextSqlNode('a $$ b \\${x} ${column} $column$ [${n}]'))->apply($context);
		$this->assertSame('a $ b ${x} title title []', $context->getSql());
	}

	public function testDatabaseIdBinding()
	{
		$this->assertSame('SELECT NOW()', $this->sql('selectDatabaseId', null, 'mysql'));
		$this->assertSame('SELECT CURRENT_TIMESTAMP', $this->sql('selectDatabaseId', null, 'pgsql'));
		$this->assertSame('SELECT CURRENT_TIMESTAMP', $this->sql('selectDatabaseId'));
	}

	public function testDatabaseIdSelectsStatement()
	{
		$this->assertSame("SELECT 'mysql'", $this->sql('selectByVendor', null, 'mysql'));
		$this->assertSame("SELECT 'pgsql'", $this->sql('selectByVendor', null, 'pgsql'));
		$this->assertSame("SELECT 'default'", $this->sql('selectByVendor', null, 'sqlite'));
		$this->assertSame("SELECT 'default'", $this->sql('selectByVendor'));
		$this->assertSame("SELECT 'default'", $this->sql('selectOnlyDefault', null, 'mysql'));
	}

	public function testBothInlineParameterSyntaxes()
	{
		[$sql, $names] = $this->prepare('selectMixedSyntax', ['state' => 1]);
		$this->assertSame("SELECT * FROM blog WHERE id = ? AND title = ? AND tag = '#1' AND state = ?", $sql);
		$this->assertSame(['id', 'title', 'state'], $names);
	}

	public function testInlineParameterAttributes()
	{
		$manager = $this->manager();
		$statement = $manager->getMappedStatement('selectStatic')->getStatement();
		$this->assertSame('int', $statement->getParameterClass());
		$this->assertSame('array', $statement->getResultClass());
		$property = $statement->parameterMap()->getProperty(0);
		$this->assertSame('id', $property->getProperty());
		$this->assertSame('int', $property->getType());
		$this->assertSame('PDO::PARAM_INT', $property->getDbType());
	}

	public function testIbatisDynamicElements()
	{
		$parameter = ['firstName' => 'a', 'lastName' => '', 'age' => 30, 'role' => 'admin'];
		[$sql, $names] = $this->prepare('selectLegacyDynamic', $parameter);
		$this->assertSame('SELECT * FROM account WHERE first_name = ? AND age = ? OR is_admin = 1', $sql);
		$this->assertSame(['firstName', 'age'], $names);

		$parameter = ['firstName' => null, 'lastName' => 'b', 'age' => 18, 'role' => 'user'];
		$this->assertSame('SELECT * FROM account WHERE last_name = ?', $this->sql('selectLegacyDynamic', $parameter));

		$parameter = ['firstName' => null, 'lastName' => null, 'age' => null, 'role' => null];
		$this->assertSame('SELECT * FROM account', $this->sql('selectLegacyDynamic', $parameter));
	}

	public function testIbatisIterate()
	{
		[$sql, $names] = $this->prepare('selectLegacyIterate', ['ids' => [4, 5, 6]]);
		$this->assertSame('SELECT * FROM account WHERE id IN ( ? , ? , ? )', $sql);
		$this->assertSame(['ids[0]', 'ids[1]', 'ids[2]'], $names);
		$this->assertSame('SELECT * FROM account', $this->sql('selectLegacyIterate', ['ids' => []]));
		$this->assertSame('SELECT * FROM account', $this->sql('selectLegacyIterate', ['other' => 1]));
	}

	public function testTrimOverridesIgnoreCase()
	{
		$node = new TTrimSqlNode(new TStaticTextSqlNode('and a = 1 or'), 'WHERE', 'AND |OR ', null, 'OR|AND');
		$context = new TDynamicContext();
		$node->apply($context);
		$this->assertSame('WHERE a = 1', $context->getSql());
	}

	public function testIfNodeReportsWhetherItApplied()
	{
		$node = new TIfSqlNode('flag', new TStaticTextSqlNode('X'));
		$context = new TDynamicContext(['flag' => true]);
		$this->assertTrue($node->apply($context));
		$this->assertFalse($node->apply(new TDynamicContext(['flag' => false])));
		$this->assertSame('X', $context->getSql());
	}

	private function build(string $xml): TXmlScriptBuilder
	{
		$builder = new TXmlScriptBuilder('test.xml');
		$builder->build(dom_import_simplexml(simplexml_load_string($xml)));
		return $builder;
	}

	public function testScriptBuilderClassifiesStatements()
	{
		$this->assertFalse($this->build('<select>SELECT 1 <selectKey>SELECT 2</selectKey></select>')->getIsDynamic());
		$this->assertSame('SELECT 1 ', $this->build('<select>SELECT 1 <selectKey>SELECT 2</selectKey></select>')->getStaticText());
		$this->assertFalse($this->build('<select>SELECT $column$ FROM t</select>')->getIsDynamic());
		$this->assertTrue($this->build('<select>SELECT ${column} FROM t</select>')->getIsDynamic());
		$this->assertTrue($this->build('<select>SELECT 1 <if test="a">x</if></select>')->getIsDynamic());
		$this->assertFalse($this->build('<select><![CDATA[SELECT 1 WHERE a < 2]]></select>')->getIsDynamic());
	}

	public function testUnknownElementIsAConfigurationError()
	{
		$this->expectException(TSqlMapConfigurationException::class);
		$this->build('<select>SELECT 1 <unless test="a">x</unless></select>');
	}

	public function testMissingTestAttributeIsAConfigurationError()
	{
		$this->expectException(TSqlMapConfigurationException::class);
		$this->build('<select>SELECT 1 <if>x</if></select>');
	}

	public function testInvalidTestExpressionIsAConfigurationError()
	{
		$this->expectException(TSqlMapConfigurationException::class);
		$this->build('<select>SELECT 1 <if test="a ==">x</if></select>');
	}

	public function testDynamicStatementSurvivesSerialization()
	{
		$manager = unserialize(serialize($this->manager('mysql')));
		$sqlText = $manager->getMappedStatement('selectWhere')->getStatement()->getSqlText();
		$prepared = $sqlText->createPreparedStatement(['state' => 's', 'title' => null, 'active' => 1], 'mysql');
		$this->assertSame('WHERE state = ? AND active = ?', substr(trim(preg_replace('/\s+/', ' ', $prepared->getPreparedSql())), 19));
		$this->assertSame('mysql', $manager->getDatabaseId());
		$this->assertSame($manager->getMappedStatement('Blog.selectIf'), $manager->getMappedStatement('selectIf'));
	}
}
