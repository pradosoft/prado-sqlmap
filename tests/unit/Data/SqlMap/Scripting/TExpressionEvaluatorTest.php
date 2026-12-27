<?php

use Prado\Collections\TList;
use Prado\Collections\TMap;
use Prado\Data\SqlMap\DataMapper\TSqlMapConfigurationException;
use Prado\Data\SqlMap\DataMapper\TSqlMapExecutionException;
use Prado\Data\SqlMap\Scripting\TDynamicContext;
use Prado\Data\SqlMap\Scripting\TExpressionEvaluator;

enum TExpressionEvaluatorTestStatus: string
{
	case Active = 'A';
	case Closed = 'C';
}

enum TExpressionEvaluatorTestKind
{
	case Plain;
	case Fancy;
}

class TExpressionEvaluatorTestUser
{
	public const ROLE_ADMIN = 'admin';
	public static $defaultRole = 'guest';
	public $name = 'Ann';
	public $tags = ['a', 'b'];
	private $_age = 30;
	public ?TExpressionEvaluatorTestUser $manager = null;
	public $status = TExpressionEvaluatorTestStatus::Active;

	public function getAge()
	{
		return $this->_age;
	}

	public function isAdmin()
	{
		return true;
	}

	public function hasTag($tag)
	{
		return in_array($tag, $this->tags, true);
	}

	public static function twice($value)
	{
		return $value * 2;
	}
}

class TExpressionEvaluatorTest extends PHPUnit\Framework\TestCase
{
	private function evaluate(string $expression, mixed $parameter = null, array $bindings = [])
	{
		$context = new TDynamicContext($parameter, 'mysql');
		foreach ($bindings as $name => $value) {
			$context->bind($name, $value);
		}
		return TExpressionEvaluator::evaluate($expression, $context);
	}

	public static function literalProvider(): array
	{
		return [
			['null', null],
			['true', true],
			['FALSE', false],
			['42', 42],
			['1.5', 1.5],
			['10L', 10],
			["'text'", 'text'],
			['"text"', 'text'],
			["'it\\'s'", "it's"],
			["'App\\Model'", 'App\\Model'],
			['{1, 2, 3}', [1, 2, 3]],
			['{}', []],
			['-3', -3],
			['(1 + 2) * 3', 9],
			['1 + 2 * 3', 7],
			['7 / 2', 3],
			['7.0 / 2', 3.5],
			['7 % 4', 3],
			["'a' + 'b'", 'ab'],
			["'%' + 5 + '%'", '%5%'],
			["'1' + 2", 3],
			['true ? 1 : 2', 1],
			['null ? 1 : 2', 2],
		];
	}

	/**
	 * @dataProvider literalProvider
	 */
	public function testLiteralsAndArithmetic(string $expression, mixed $expected)
	{
		$this->assertSame($expected, $this->evaluate($expression));
	}

	public static function comparisonProvider(): array
	{
		return [
			['1 == 1', true],
			['1 == 1.0', true],
			["1 == '1'", true],
			["'a' == 'a'", true],
			["'a' eq 'b'", false],
			["'a' != 'b'", true],
			["'a' neq 'a'", false],
			['null == null', true],
			['0 == null', false],
			["'' == null", false],
			["0 == ''", false],
			['true == 1', true],
			['1 < 2', true],
			['2 lt 1', false],
			['2 <= 2', true],
			['2 lte 1', false],
			['3 > 2', true],
			['3 gt 4', false],
			['3 >= 3', true],
			['3 gte 4', false],
			["'10' > '9'", true],
			["'b' > 'a'", true],
			['null > 1', false],
			['1 in {1, 2}', true],
			['3 in {1, 2}', false],
			['3 not in {1, 2}', true],
			["'x' in null", false],
			['true and false', false],
			['true && true', true],
			['false or true', true],
			['false || false', false],
			['not true', false],
			['!false', true],
			['1 == 1 and 2 == 2 or 3 == 4', true],
			['1 == 2 and (2 == 2 or 3 == 4)', false],
		];
	}

	/**
	 * @dataProvider comparisonProvider
	 */
	public function testComparisonsAndLogic(string $expression, bool $expected)
	{
		$this->assertSame($expected, $this->evaluate($expression));
	}

	public function testTruthFollowsOgnl()
	{
		$this->assertFalse(TExpressionEvaluator::isTrue(null));
		$this->assertFalse(TExpressionEvaluator::isTrue(false));
		$this->assertFalse(TExpressionEvaluator::isTrue(0));
		$this->assertFalse(TExpressionEvaluator::isTrue(0.0));
		$this->assertTrue(TExpressionEvaluator::isTrue(1));
		$this->assertTrue(TExpressionEvaluator::isTrue(''));
		$this->assertTrue(TExpressionEvaluator::isTrue('0'));
		$this->assertTrue(TExpressionEvaluator::isTrue([]));
	}

	public function testArrayParameterProperties()
	{
		$parameter = ['name' => 'Ann', 'address' => ['city' => 'Oslo'], 'ids' => [7, 8], 'empty' => []];
		$this->assertSame('Ann', $this->evaluate('name', $parameter));
		$this->assertSame('Oslo', $this->evaluate('address.city', $parameter));
		$this->assertSame('Oslo', $this->evaluate("address['city']", $parameter));
		$this->assertSame(8, $this->evaluate('ids[1]', $parameter));
		$this->assertSame(8, $this->evaluate('ids[0 + 1]', $parameter));
		$this->assertNull($this->evaluate('missing', $parameter));
		$this->assertNull($this->evaluate('missing.deeper', $parameter));
		$this->assertSame(2, $this->evaluate('ids.size', $parameter));
		$this->assertSame(2, $this->evaluate('ids.size()', $parameter));
		$this->assertSame(2, $this->evaluate('ids.length', $parameter));
		$this->assertTrue($this->evaluate('empty.isEmpty()', $parameter));
		$this->assertTrue($this->evaluate('ids != null and ids.size() > 0', $parameter));
		$this->assertTrue($this->evaluate('ids.contains(8)', $parameter));
		$this->assertTrue($this->evaluate("address.containsKey('city')", $parameter));
		$this->assertSame(7, $this->evaluate('ids.get(0)', $parameter));
	}

	public function testObjectParameterProperties()
	{
		$user = new TExpressionEvaluatorTestUser();
		$user->manager = new TExpressionEvaluatorTestUser();
		$user->manager->name = 'Bob';
		$this->assertSame('Ann', $this->evaluate('name', $user));
		$this->assertSame(30, $this->evaluate('age', $user));
		$this->assertSame(30, $this->evaluate('Age', $user));
		$this->assertTrue($this->evaluate('admin', $user));
		$this->assertSame('Bob', $this->evaluate('manager.name', $user));
		$this->assertNull($this->evaluate('manager.manager', $user));
		$this->assertNull($this->evaluate('manager.manager.name', $user));
		$this->assertTrue($this->evaluate("hasTag('a')", $user));
		$this->assertTrue($this->evaluate("_parameter.hasTag('a')", $user));
		$this->assertFalse($this->evaluate("_parameter.hasTag('z')", $user));
		$this->assertSame('b', $this->evaluate('tags[1]', $user));
	}

	public function testCollectionsAndComponents()
	{
		$parameter = ['list' => new TList([1, 2, 3]), 'map' => new TMap(['k' => 'v']), 'object' => (object) ['a' => 1]];
		$this->assertSame(3, $this->evaluate('list.size()', $parameter));
		$this->assertSame(3, $this->evaluate('list.Count', $parameter));
		$this->assertSame(2, $this->evaluate('list[1]', $parameter));
		$this->assertSame('v', $this->evaluate('map.k', $parameter));
		$this->assertNull($this->evaluate('map.missing', $parameter));
		$this->assertSame(1, $this->evaluate('object.a', $parameter));
		$this->assertNull($this->evaluate('object.b', $parameter));
		$this->assertTrue($this->evaluate('2 in list', $parameter));
	}

	public function testUndefinedObjectPropertyThrows()
	{
		$this->expectException(TSqlMapExecutionException::class);
		$this->evaluate('nope', new TExpressionEvaluatorTestUser());
	}

	public function testUndefinedMethodThrows()
	{
		$this->expectException(TSqlMapExecutionException::class);
		$this->evaluate('name.explode()', ['name' => 'x']);
	}

	public function testMethodOnNullThrows()
	{
		$this->expectException(TSqlMapExecutionException::class);
		$this->evaluate('name.length()', ['name' => null]);
	}

	public function testScalarAndNullParameters()
	{
		$this->assertSame(5, $this->evaluate('id', 5));
		$this->assertSame(5, $this->evaluate('value', 5));
		$this->assertSame(5, $this->evaluate('_parameter', 5));
		$this->assertTrue($this->evaluate('id != null', 5));
		$this->assertNull($this->evaluate('id', null));
		$this->assertFalse($this->evaluate('id != null', null));
		$this->assertSame('mysql', $this->evaluate('_databaseId'));
	}

	public function testListParameterBindings()
	{
		$this->assertSame(2, $this->evaluate('list.size()', [4, 5]));
		$this->assertSame(2, $this->evaluate('collection.size()', [4, 5]));
		$this->assertSame(5, $this->evaluate('array[1]', [4, 5]));
		$this->assertSame(2, $this->evaluate('list.size()', new ArrayObject([4, 5])));
		$this->assertNull($this->evaluate('list', ['a' => 1]));
	}

	public function testBindingsTakePrecedence()
	{
		$this->assertSame('bound', $this->evaluate('name', ['name' => 'param'], ['name' => 'bound']));
	}

	public static function stringMethodProvider(): array
	{
		return [
			['name.length()', 5],
			['name.isEmpty()', false],
			["''.isEmpty()", true],
			["'  '.isBlank()", true],
			["' x '.trim()", 'x'],
			['name.toUpperCase()', 'HELLO'],
			["'ABC'.toLowerCase()", 'abc'],
			["name.contains('ell')", true],
			["name.startsWith('he')", true],
			["name.endsWith('x')", false],
			["name.indexOf('l')", 2],
			["name.indexOf('z')", -1],
			['name.substring(1)', 'ello'],
			['name.substring(1, 3)', 'el'],
			["name.equals('hello')", true],
			["name.equalsIgnoreCase('HELLO')", true],
			['name.toString()', 'hello'],
		];
	}

	/**
	 * @dataProvider stringMethodProvider
	 */
	public function testStringMethods(string $expression, mixed $expected)
	{
		$this->assertSame($expected, $this->evaluate($expression, ['name' => 'hello']));
	}

	public function testStaticReferences()
	{
		$class = TExpressionEvaluatorTestUser::class;
		$this->assertSame('admin', $this->evaluate("@{$class}@ROLE_ADMIN"));
		$this->assertSame('guest', $this->evaluate("@{$class}@defaultRole"));
		$this->assertSame(8, $this->evaluate("@{$class}@twice(4)"));
		$this->assertSame(TExpressionEvaluatorTestStatus::Active, $this->evaluate('@TExpressionEvaluatorTestStatus@Active'));
	}

	public function testUndefinedStaticThrows()
	{
		$this->expectException(TSqlMapExecutionException::class);
		$this->evaluate('@TExpressionEvaluatorTestUser@NOPE');
	}

	public function testEnums()
	{
		$user = new TExpressionEvaluatorTestUser();
		$this->assertTrue($this->evaluate('status == @TExpressionEvaluatorTestStatus@Active', $user));
		$this->assertFalse($this->evaluate('status == @TExpressionEvaluatorTestStatus@Closed', $user));
		$this->assertTrue($this->evaluate("status == 'A'", $user));
		$this->assertTrue($this->evaluate("kind == 'Fancy'", ['kind' => TExpressionEvaluatorTestKind::Fancy]));
		$this->assertSame('A', TExpressionEvaluator::stringOf(TExpressionEvaluatorTestStatus::Active));
	}

	public function testDates()
	{
		$parameter = ['from' => new DateTimeImmutable('2026-01-01'), 'to' => new DateTime('2026-06-01')];
		$this->assertTrue($this->evaluate('from < to', $parameter));
		$this->assertSame('2026-01-01 00:00:00', TExpressionEvaluator::stringOf($parameter['from']));
	}

	public function testEvaluateIterable()
	{
		$context = new TDynamicContext(['ids' => [1], 'none' => null, 'text' => 'x']);
		$this->assertSame([1], TExpressionEvaluator::evaluateIterable('ids', $context));
		$this->assertNull(TExpressionEvaluator::evaluateIterable('none', $context));
		$this->expectException(TSqlMapExecutionException::class);
		TExpressionEvaluator::evaluateIterable('text', $context);
	}

	public static function syntaxErrorProvider(): array
	{
		return [[''], ['a =='], ['a b'], ['(a'], ['a ? b'], ['a.'], ['a[1'], ['a # b'], ['{1, 2'], ["'open"]];
	}

	/**
	 * @dataProvider syntaxErrorProvider
	 */
	public function testSyntaxErrors(string $expression)
	{
		$this->expectException(TSqlMapConfigurationException::class);
		TExpressionEvaluator::parse($expression);
	}

	public function testSyntaxErrorMessageNamesTheExpression()
	{
		try {
			TExpressionEvaluator::parse('a == ');
			$this->fail('expected a syntax error');
		} catch (TSqlMapConfigurationException $e) {
			$this->assertStringContainsString("a == ", $e->getMessage());
			$this->assertStringContainsString('end of expression', $e->getMessage());
		}
	}
}
