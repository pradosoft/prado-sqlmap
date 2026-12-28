<?php

use Prado\Collections\TList;
use Prado\Data\SqlMap\Configuration\TInlineParameterMapParser;
use Prado\Data\SqlMap\Configuration\TParameterMap;
use Prado\Data\SqlMap\Configuration\TParameterProperty;
use Prado\Data\SqlMap\Configuration\TSqlMapInsert;
use Prado\Data\SqlMap\Configuration\TSqlMapSelect;
use Prado\Data\SqlMap\DataMapper\TPropertyAccess;
use Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandlerRegistry;
use Prado\Data\SqlMap\DataMapper\TSqlMapUndefinedException;
use Prado\Data\SqlMap\Statements\TMappedStatement;
use Prado\Data\SqlMap\TSqlMapManager;

enum TMyBatisParameterTestSuit: string
{
	case Hearts = 'H';
	case Spades = 'S';
}

enum TMyBatisParameterTestRank: int
{
	case Two = 2;
	case Ace = 14;
}

enum TMyBatisParameterTestSide
{
	case Left;
	case Right;
}

class TMyBatisParameterTestConnection
{
	public array $sequences = [];

	public function getLastInsertID($sequenceName = '')
	{
		$this->sequences[] = $sequenceName;
		return '77';
	}
}

/**
 * The `#{}` inline parameter syntax, JDBC type names, bracketed property paths,
 * type conversion, and generated keys.
 */
class TMyBatisParameterTest extends PHPUnit\Framework\TestCase
{
	private function parse(string $sql): array
	{
		return (new TInlineParameterMapParser())->parse($sql, ['file' => 'test.xml', 'node' => 'statement']);
	}

	public function testBraceParameters()
	{
		$result = $this->parse('SELECT * FROM t WHERE a = #{a} AND b = #{ user.name } AND c = #c#');
		$this->assertSame('SELECT * FROM t WHERE a = ? AND b = ? AND c = ?', $result['sql']);
		$this->assertSame(['a', 'user.name', 'c'], array_map(fn ($p) => $p->getProperty(), $result['parameters']));
	}

	public function testParametersKeepTheirOrderAcrossBothSyntaxes()
	{
		$result = $this->parse('#first# #{second} #third# #{fourth}');
		$this->assertSame('? ? ? ?', $result['sql']);
		$this->assertSame(['first', 'second', 'third', 'fourth'], array_map(fn ($p) => $p->getProperty(), $result['parameters']));
	}

	public function testBraceParameterAttributes()
	{
		$result = $this->parse('#{amount, javaType=float, jdbcType=NUMERIC, numericScale=2, mode=IN, nullValue=-1, typeHandler=MyHandler}');
		$property = $result['parameters'][0];
		$this->assertSame('amount', $property->getProperty());
		$this->assertSame('float', $property->getType());
		$this->assertSame('float', $property->getJavaType());
		$this->assertSame('NUMERIC', $property->getDbType());
		$this->assertSame(2, $property->getNumericScale());
		$this->assertSame('IN', $property->getMode());
		$this->assertSame('-1', $property->getNullValue());
		$this->assertSame('MyHandler', $property->getTypeHandler());
	}

	public function testColonParameterSyntax()
	{
		$result = $this->parse('#name# #balance:DECIMAL:0.00# #createdAt:TIMESTAMP# #ids[0]:INT#');
		$this->assertSame('? ? ? ?', $result['sql']);
		[$name, $balance, $createdAt, $id] = $result['parameters'];
		$this->assertNull($name->getDbType());
		$this->assertSame('balance', $balance->getProperty());
		$this->assertSame('DECIMAL', $balance->getDbType());
		$this->assertSame('0.00', $balance->getNullValue());
		$this->assertSame('TIMESTAMP', $createdAt->getDbType());
		$this->assertNull($createdAt->getNullValue());
		$this->assertSame('ids[0]', $id->getProperty());
		$this->assertSame('INT', $id->getDbType());
	}

	public function testUnknownParameterAttributeThrows()
	{
		$this->expectException(TSqlMapUndefinedException::class);
		$this->parse('#{amount, bogus=1}');
	}

	public function testParameterAttributeWithoutValueThrows()
	{
		$this->expectException(TSqlMapUndefinedException::class);
		$this->parse('#{amount, jdbcType}');
	}

	public static function jdbcTypeProvider(): array
	{
		return [
			['INTEGER', 5, \PDO::PARAM_INT],
			['bigint', '12', \PDO::PARAM_INT],
			['Int32', 'abc', false],
			['INTEGER', 1.5, false],
			['BOOLEAN', true, \PDO::PARAM_BOOL],
			['BOOLEAN', 1, false],
			['BLOB', 'bytes', \PDO::PARAM_LOB],
			['VARCHAR', 'text', \PDO::PARAM_STR],
			['VarChar', 7, \PDO::PARAM_STR],
			['NUMERIC', 1.5, false],
			['TIMESTAMP', 'now', false],
			['PDO::PARAM_INT', 'abc', \PDO::PARAM_INT],
			['', 5, null],
		];
	}

	/**
	 * @dataProvider jdbcTypeProvider
	 */
	public function testDbTypeAndJdbcTypeNamesSelectThePdoType(string $name, mixed $value, mixed $pdoType)
	{
		$property = new TParameterProperty();
		$property->setJdbcType($name);
		$this->assertSame($name, (string) $property->getDbType());
		$this->assertSame($pdoType, $property->getPdoType($value));
		$property = new TParameterProperty();
		$property->setDbType($name);
		$this->assertSame($pdoType, $property->getPdoType($value));
	}

	public function testNumericScaleRoundsFloats()
	{
		$property = new TParameterProperty();
		$property->setProperty('amount');
		$property->setNumericScale('2');
		$map = new TParameterMap();
		$map->addProperty($property);
		$registry = new TSqlMapTypeHandlerRegistry();
		$this->assertSame(1.24, $map->getPropertyValue($registry, $property, ['amount' => 1.23678]));
		$this->assertSame('1.23678', $map->getPropertyValue($registry, $property, ['amount' => '1.23678']));
	}

	public function testBracketedPropertyPaths()
	{
		$data = ['orders' => [['id' => 5], ['id' => 6]], 'map' => ['a key' => 'v'], 'list' => new TList(['x', 'y'])];
		$this->assertSame(6, TPropertyAccess::get($data, 'orders[1].id'));
		$this->assertSame(6, TPropertyAccess::get($data, 'orders.1.id'));
		$this->assertSame('v', TPropertyAccess::get($data, "map['a key']"));
		$this->assertSame('v', TPropertyAccess::get($data, 'map["a key"]'));
		$this->assertSame('y', TPropertyAccess::get($data, 'list[1]'));
		$this->assertSame('b', TPropertyAccess::get(['a', 'b'], '[1]'));
		$this->assertTrue(TPropertyAccess::has($data, 'orders[0].id'));
		$this->assertFalse(TPropertyAccess::has($data, 'orders[2].id'));
		$holder = ['users' => [(object) ['id' => 1]]];
		TPropertyAccess::set($holder, 'users[0].id', 9);
		$this->assertSame(9, $holder['users'][0]->id);
	}

	public function testEnumConversion()
	{
		$registry = new TSqlMapTypeHandlerRegistry();
		$this->assertSame(TMyBatisParameterTestSuit::Spades, $registry->convertToType(TMyBatisParameterTestSuit::class, 'S'));
		$this->assertNull($registry->convertToType(TMyBatisParameterTestSuit::class, 'X'));
		$this->assertNull($registry->convertToType(TMyBatisParameterTestSuit::class, null));
		$this->assertSame(TMyBatisParameterTestRank::Ace, $registry->convertToType(TMyBatisParameterTestRank::class, '14'));
		$this->assertNull($registry->convertToType(TMyBatisParameterTestRank::class, 'ace'));
		$this->assertSame(TMyBatisParameterTestSide::Right, $registry->convertToType(TMyBatisParameterTestSide::class, 'Right'));
		$this->assertNull($registry->convertToType(TMyBatisParameterTestSide::class, 'Up'));
		$this->assertSame(TMyBatisParameterTestSuit::Hearts, $registry->convertToType(TMyBatisParameterTestSuit::class, TMyBatisParameterTestSuit::Hearts));

		$registry->registerTypeAlias('Suit', TMyBatisParameterTestSuit::class);
		$this->assertSame(TMyBatisParameterTestSuit::Hearts, $registry->convertToType('suit', 'H'));
		$this->assertArrayHasKey('suit', $registry->getTypeAliases());
		$this->assertArrayHasKey('map', $registry->getTypeAliases());
	}

	public function testDateConversion()
	{
		$registry = new TSqlMapTypeHandlerRegistry();
		$date = $registry->convertToType(DateTimeImmutable::class, '2026-12-27 08:30:00');
		$this->assertInstanceOf(DateTimeImmutable::class, $date);
		$this->assertSame('2026-12-27 08:30', $date->format('Y-m-d H:i'));
		$this->assertInstanceOf(DateTime::class, $registry->convertToType(DateTime::class, '2026-01-01'));
		$this->assertInstanceOf(DateTimeImmutable::class, $registry->convertToType(DateTimeInterface::class, '2026-01-01'));
		$this->assertSame(86400, $registry->convertToType(DateTimeImmutable::class, 86400)->getTimestamp());
		$this->assertNull($registry->convertToType(DateTimeImmutable::class, ''));
		$this->assertNull($registry->convertToType(DateTimeImmutable::class, null));
	}

	public function testOtherTypesAreUnchanged()
	{
		$registry = new TSqlMapTypeHandlerRegistry();
		$this->assertSame('5', $registry->convertToType('SomeUnknownClass', '5'));
		$this->assertSame('5', $registry->convertToType(TList::class, '5'));
		$this->assertSame(5, $registry->convertToType('long', '5'));
		$this->assertSame('5', $registry->convertToType(null, '5'));
	}

	private function generatedKey(TSqlMapManager $manager, $statement, &$parameter, $connection)
	{
		$mapped = new TMappedStatement($manager, $statement);
		$call = \Closure::bind(
			fn ($connection, &$parameter) => $this->getGeneratedKey($connection, $parameter),
			$mapped,
			TMappedStatement::class
		);
		return $call($connection, $parameter);
	}

	public function testGeneratedKeySetsKeyProperty()
	{
		$manager = new TSqlMapManager();
		$connection = new TMyBatisParameterTestConnection();
		$insert = new TSqlMapInsert();
		$insert->setUseGeneratedKeys('true');
		$insert->setKeyProperty('id');
		$insert->setKeyColumn('users_id_seq');

		$parameter = ['name' => 'ann'];
		$this->assertSame('77', $this->generatedKey($manager, $insert, $parameter, $connection));
		$this->assertSame('77', $parameter['id']);
		$this->assertSame(['users_id_seq'], $connection->sequences);

		$object = new stdClass();
		$this->generatedKey($manager, $insert, $object, $connection);
		$this->assertSame('77', $object->id);

		$scalar = 5;
		$this->assertSame('77', $this->generatedKey($manager, $insert, $scalar, $connection));
		$this->assertSame(5, $scalar);
	}

	public function testGeneratedKeyFollowsAttributeThenSetting()
	{
		$manager = new TSqlMapManager();
		$connection = new TMyBatisParameterTestConnection();
		$parameter = [];

		$insert = new TSqlMapInsert();
		$this->assertNull($this->generatedKey($manager, $insert, $parameter, $connection));

		$manager->setSetting('useGeneratedKeys', true);
		$this->assertSame('77', $this->generatedKey($manager, $insert, $parameter, $connection));

		$insert->setUseGeneratedKeys('false');
		$this->assertNull($this->generatedKey($manager, $insert, $parameter, $connection));

		$select = new TSqlMapSelect();
		$select->setUseGeneratedKeys('true');
		$this->assertNull($this->generatedKey($manager, $select, $parameter, $connection));
	}
}
