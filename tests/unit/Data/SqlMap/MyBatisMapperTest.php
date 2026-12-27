<?php

require_once(__DIR__ . '/BaseCase.php');

use Prado\Data\SqlMap\DataMapper\TSqlMapExecutionException;
use Prado\Data\SqlMap\Mapper\TMapperProxy;
use Prado\Data\SqlMap\Mapper\TMapperSelect;
use Prado\Data\SqlMap\Mapper\TMapperUpdate;

class MyBatisAccount
{
	public $id;
	public $firstName;
	public array $orders = [];
}

class MyBatisOrder
{
	public $id;
	public $city;
	public ?MyBatisAccount $account = null;
}

enum MyBatisAccountId: int
{
	case Three = 3;
}

class MyBatisImmutableAccount
{
	public function __construct(public readonly int $id, public readonly string $firstName)
	{
	}
}

/**
 * Mapper interface for maps/mybatis-mapper.xml. The statements come from that
 * file and from the attributes on firstNamesBelow() and renameAccount().
 */
interface AccountMapper
{
	public function findById(int $id): ?Account;

	public function search(?string $firstName = null, ?string $lastName = null): array;

	public function findByIds(array $ids): array;

	public function findByNamePrefix(string $prefix): array;

	public function findByChoice(?int $id, ?string $lastName): array;

	public function orderedBy(string $column, bool $descending = false): array;

	public function countAll(): int;

	public function streamAll(): \Generator;

	public function findWithOrders(): array;

	public function findOrdersWithAccount(int $maxOrderId): array;

	public function findImmutable(int $id): ?MyBatisImmutableAccount;

	public function insert(Account $account): mixed;

	public function updateNames(int $id, ?string $firstName, ?string $lastName): int;

	public function deleteById(int $id): bool;

	#[TMapperSelect('SELECT Account_FirstName FROM Accounts WHERE Account_Id < #{max} ORDER BY Account_Id', resultType: 'string')]
	public function firstNamesBelow(int $max): array;

	#[TMapperUpdate('<script>UPDATE Accounts <set><if test="firstName != null">Account_FirstName = #{firstName}</if></set> WHERE Account_Id = #{id}</script>')]
	public function renameAccount(int $id, ?string $firstName): int;
}

/**
 * MyBatis 3 mapper files, dynamic SQL, nested result maps, and mapper interfaces
 * against a database.
 */
abstract class MyBatisMapperTest extends BaseCase
{
	protected static ?AccountMapper $accounts = null;

	public static function setUpBeforeClass(): void
	{
		parent::setUpBeforeClass();
		static::$accounts = null;
		if (static::$config === null) {
			return;
		}
		self::initSqlMap();
		$manager = static::$sqlmap->getSqlMapManager();
		$manager->configureXml(__DIR__ . '/maps/mybatis-mapper.xml');
		static::$accounts = $manager->getMapper(AccountMapper::class);
	}

	protected function setUp(): void
	{
		parent::setUp();
		$this->initScript('account-init.sql');
	}

	private function ids(iterable $accounts): array
	{
		$ids = [];
		foreach ($accounts as $account) {
			$ids[] = (int) $account->getID();
		}
		return $ids;
	}

	public function testGetMapperReturnsTheInterface()
	{
		$this->assertInstanceOf(AccountMapper::class, static::$accounts);
		$this->assertSame(static::$accounts, static::$sqlmap->getMapper(AccountMapper::class));
		$this->assertInstanceOf(TMapperProxy::class, static::$accounts->getMapperProxy());
	}

	public function testSelectOneByScalarParameter()
	{
		$account = static::$accounts->findById(1);
		$this->assertInstanceOf(Account::class, $account);
		$this->assertSame(1, $account->getID());
		$this->assertSame('Joe', $account->getFirstName());
		$this->assertNull(static::$accounts->findById(999));
	}

	public function testStatementIdResolvesWithAndWithoutNamespace()
	{
		$byShortName = static::$sqlmap->selectOne('findById', 2);
		$byFullName = static::$sqlmap->queryForObject('AccountMapper.findById', 2);
		$this->assertSame(2, $byShortName->getID());
		$this->assertSame($byShortName->getFirstName(), $byFullName->getFirstName());
	}

	public function testIfAndWhere()
	{
		$this->assertSame([1, 2, 3, 4, 5], $this->ids(static::$accounts->search()));
		$this->assertSame([1], $this->ids(static::$accounts->search('Joe')));
		$this->assertSame([1], $this->ids(static::$accounts->search('Joe', 'Dalton')));
		$this->assertSame([], $this->ids(static::$accounts->search('Joe', 'Nobody')));
		$this->assertSame([1, 2, 3, 4], $this->ids(static::$accounts->search(null, 'Dalton')));
	}

	public function testForeach()
	{
		$this->assertSame([2, 4, 5], $this->ids(static::$accounts->findByIds([5, 2, 4])));
		$this->assertSame([3], $this->ids(static::$sqlmap->selectList('findByIds', new ArrayObject([3]))));
	}

	public function testBind()
	{
		$this->assertSame([1], $this->ids(static::$accounts->findByNamePrefix('Jo')));
		$this->assertSame([], $this->ids(static::$accounts->findByNamePrefix('Zz')));
	}

	public function testChoose()
	{
		$this->assertSame([3], $this->ids(static::$accounts->findByChoice(3, 'Dalton')));
		$this->assertSame([1, 2, 3, 4], $this->ids(static::$accounts->findByChoice(null, 'Dalton')));
		$this->assertSame([1], $this->ids(static::$accounts->findByChoice(null, null)));
	}

	public function testEnumParameterBindsItsValue()
	{
		$accounts = static::$sqlmap->selectList('findByChoice', ['id' => MyBatisAccountId::Three, 'lastName' => null]);
		$this->assertSame([3], $this->ids($accounts));
	}

	public function testStringSubstitution()
	{
		$this->assertSame([1, 2, 3, 4, 5], $this->ids(static::$accounts->orderedBy('Account_Id')));
		$this->assertSame([5, 4, 3, 2, 1], $this->ids(static::$accounts->orderedBy('Account_Id', true)));
	}

	public function testScalarResultType()
	{
		$this->assertSame(5, static::$accounts->countAll());
	}

	public function testSelectListWithOffsetAndLimit()
	{
		$this->assertSame([2, 3], $this->ids(static::$sqlmap->selectList('search', [], 1, 2)));
	}

	public function testSelectMap()
	{
		$map = static::$sqlmap->selectMap('search', ['lastName' => 'Dalton'], 'FirstName');
		$this->assertSame(['Averel', 'Jack', 'Joe', 'William'], $this->sorted(array_keys($map)));
		$this->assertSame(1, $map['Joe']->getID());
	}

	private function sorted(array $values): array
	{
		sort($values);
		return $values;
	}

	public function testSelectOneThrowsForSeveralRows()
	{
		$this->expectException(TSqlMapExecutionException::class);
		static::$sqlmap->selectOne('search', ['lastName' => 'Dalton']);
	}

	public function testCursor()
	{
		$cursor = static::$accounts->streamAll();
		$this->assertInstanceOf(\Generator::class, $cursor);
		$this->assertSame([1, 2, 3, 4, 5], $this->ids($cursor));
	}

	public function testCollection()
	{
		$accounts = static::$accounts->findWithOrders();
		$this->assertCount(5, $accounts);
		$this->assertContainsOnlyInstancesOf(MyBatisAccount::class, $accounts);
		$this->assertSame(1, $accounts[0]->id);
		foreach ($accounts as $account) {
			$this->assertNotEmpty($account->orders, "account {$account->id} has orders");
			$this->assertContainsOnlyInstancesOf(MyBatisOrder::class, $account->orders);
			$orderIds = array_map(fn ($order) => $order->id, $account->orders);
			$this->assertSame($orderIds, array_values(array_unique($orderIds)));
		}
		$this->assertSame(10, array_sum(array_map(fn ($account) => count($account->orders), $accounts)));
	}

	public function testAssociationWithColumnPrefix()
	{
		$orders = static::$accounts->findOrdersWithAccount(2);
		$this->assertCount(2, $orders);
		$this->assertSame(1, $orders[0]->id);
		$this->assertInstanceOf(MyBatisAccount::class, $orders[0]->account);
		$this->assertSame(1, $orders[0]->account->id);
		$this->assertSame('Joe', $orders[0]->account->firstName);
		$this->assertSame(4, $orders[1]->account->id);
	}

	public function testConstructorMapping()
	{
		$account = static::$accounts->findImmutable(1);
		$this->assertInstanceOf(MyBatisImmutableAccount::class, $account);
		$this->assertSame(1, $account->id);
		$this->assertSame('Joe', $account->firstName);
	}

	public function testInsertUpdateDelete()
	{
		static::$accounts->insert($this->NewAccount6());
		$this->assertSame(6, static::$accounts->countAll());
		$this->assertSame('Calamity', static::$accounts->findById(6)->getFirstName());

		$this->assertSame(1, static::$accounts->updateNames(6, null, 'Doe'));
		$account = static::$accounts->findById(6);
		$this->assertSame('Calamity', $account->getFirstName());
		$this->assertSame('Doe', $account->getLastName());

		$this->assertTrue(static::$accounts->deleteById(6));
		$this->assertFalse(static::$accounts->deleteById(6));
		$this->assertSame(5, static::$accounts->countAll());
	}

	public function testAttributeStatements()
	{
		$this->assertSame(['Joe', 'Averel'], static::$accounts->firstNamesBelow(3));
		$this->assertSame(1, static::$accounts->renameAccount(2, 'Avrell'));
		$this->assertSame('Avrell', static::$accounts->findById(2)->getFirstName());
	}

	public function testTransactionRollback()
	{
		static::$sqlmap->beginTransaction();
		static::$accounts->deleteById(5);
		$this->assertTrue(static::$sqlmap->rollback());
		$this->assertFalse(static::$sqlmap->rollback());
		$this->assertSame(5, static::$accounts->countAll());
	}
}
