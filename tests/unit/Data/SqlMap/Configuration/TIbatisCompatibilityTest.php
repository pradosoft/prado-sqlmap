<?php

use Prado\Data\SqlMap\Configuration\TParameterMap;
use Prado\Data\SqlMap\Configuration\TParameterProperty;
use Prado\Data\SqlMap\DataMapper\TPropertyAccess;
use Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandlerRegistry;
use Prado\Data\SqlMap\TSqlMapManager;
use Prado\Data\TDbConnection;
use Prado\Test\Unit\PradoUnit;

class TIbatisCompatibilityAccount
{
	public $id;
	public $name;
	public $orders = [];
}

class TIbatisCompatibilitySpecialAccount extends TIbatisCompatibilityAccount
{
}

class TIbatisCompatibilityComponent extends \Prado\TComponent
{
	public function getName()
	{
		return 'n';
	}
}

/**
 * iBATIS attributes and elements that 1.x documents: cache model properties,
 * `parameterMap` class, result `dbType`, nested `subMap`, `remapResults`,
 * `groupBy` property names, result map `extends`, and parameter null values.
 */
class TIbatisCompatibilityTest extends PHPUnit\Framework\TestCase
{
	private const MAP = <<<'XML'
<?xml version="1.0" encoding="UTF-8" ?>
<sqlMap>
	<cacheModel id="sized" implementation="LRU" size="7" readOnly="true" serialize="false"/>
	<cacheModel id="sizedByProperty" implementation="FIFO">
		<property name="size" value="9"/>
	</cacheModel>

	<parameterMap id="byId" class="TIbatisCompatibilityAccount">
		<parameter property="id"/>
	</parameterMap>

	<resultMap id="base" class="TIbatisCompatibilityAccount">
		<result property="id" column="account_id" type="integer" dbType="INTEGER"/>
		<result property="name" column="account_name"/>
	</resultMap>
	<resultMap id="child" class="TIbatisCompatibilityAccount" extends="base">
		<result property="name" column="account_email"/>
	</resultMap>

	<resultMap id="poly" class="TIbatisCompatibilityAccount">
		<result property="id" column="account_id" type="integer"/>
		<discriminator column="kind" type="string">
			<subMap value="special" resultMapping="special"/>
		</discriminator>
	</resultMap>
	<resultMap id="special" class="TIbatisCompatibilitySpecialAccount" extends="poly"/>

	<resultMap id="grouped" class="TIbatisCompatibilityAccount" groupBy="id">
		<result property="id" column="account_id" type="integer"/>
		<result property="orders" resultMapping="order"/>
	</resultMap>
	<resultMap id="order" class="array">
		<result property="number" column="order_number" type="integer"/>
	</resultMap>

	<select id="selectChild" resultMap="child" remapResults="true">
		SELECT 1 AS account_id, 'name' AS account_name, 'email' AS account_email
	</select>
	<select id="selectPoly" resultMap="poly">
		SELECT 1 AS account_id, 'special' AS kind UNION ALL SELECT 2, 'plain' ORDER BY 1
	</select>
	<select id="selectGrouped" resultMap="grouped">
		SELECT 1 AS account_id, 10 AS order_number UNION ALL SELECT 1, 11 UNION ALL SELECT 2, 20 ORDER BY 1, 2
	</select>
	<select id="selectById" parameterMap="byId" resultClass="integer">SELECT ? + 0</select>
</sqlMap>
XML;

	private static ?TSqlMapManager $manager = null;

	private function getManager(): TSqlMapManager
	{
		if (self::$manager === null) {
			$file = tempnam(sys_get_temp_dir(), 'sqlmap') . '.xml';
			file_put_contents($file, self::MAP);
			try {
				self::$manager = new TSqlMapManager(new TDbConnection('sqlite::memory:'));
				self::$manager->configureXml($file);
			} finally {
				unlink($file);
			}
		}
		return self::$manager;
	}

	public function testCacheModelPropertiesAndIgnoredAttributes()
	{
		$manager = $this->getManager();
		$this->assertEquals(7, TPropertyAccess::get(PradoUnit::getProp($manager->getCacheModel('sized'), '_cache'), 'CacheSize'));
		$this->assertEquals(9, TPropertyAccess::get(PradoUnit::getProp($manager->getCacheModel('sizedByProperty'), '_cache'), 'CacheSize'));
	}

	public function testParameterMapClassIsInformational()
	{
		$manager = $this->getManager();
		$this->assertSame('TIbatisCompatibilityAccount', $manager->getParameterMap('byId')->getClass());
		$this->assertSame(5, $manager->getSqlMapGateway()->queryForObject('selectById', ['id' => 5]));
	}

	public function testResultDbTypeAndRemapResultsAreStored()
	{
		$manager = $this->getManager();
		$this->assertSame('INTEGER', $manager->getResultMap('base')->getColumns()['id']->getDbType());
		$this->assertSame('true', $manager->getMappedStatement('selectChild')->getStatement()->getRemapResults());
	}

	public function testChildResultReplacesParentResult()
	{
		$manager = $this->getManager();
		$this->assertSame(['id', 'name'], array_keys($manager->getResultMap('child')->getColumns()->toArray()));
		$account = $manager->getSqlMapGateway()->queryForObject('selectChild');
		$this->assertSame(1, $account->id);
		$this->assertSame('email', $account->name);
	}

	public function testSubMapInsideDiscriminator()
	{
		$accounts = $this->getManager()->getSqlMapGateway()->queryForList('selectPoly');
		$this->assertSame(
			[TIbatisCompatibilitySpecialAccount::class, TIbatisCompatibilityAccount::class],
			[get_class($accounts[0]), get_class($accounts[1])]
		);
	}

	public function testGroupByPropertyName()
	{
		$accounts = $this->getManager()->getSqlMapGateway()->queryForList('selectGrouped');
		$this->assertCount(2, $accounts);
		$this->assertSame([10, 11], array_column($accounts[0]->orders, 'number'));
		$this->assertSame([20], array_column($accounts[1]->orders, 'number'));
	}

	public function testNumericValueMatchesNullValueByItsStringForm()
	{
		$property = new TParameterProperty();
		$property->setProperty('score');
		$property->setNullValue('-1');
		$map = new TParameterMap();
		$map->addProperty($property);
		$registry = new TSqlMapTypeHandlerRegistry();
		$this->assertNull($map->getPropertyValue($registry, $property, ['score' => -1]));
		$this->assertNull($map->getPropertyValue($registry, $property, ['score' => '-1']));
		$this->assertSame(1, $map->getPropertyValue($registry, $property, ['score' => 1]));
		$this->assertFalse($map->getPropertyValue($registry, $property, ['score' => false]));
	}

	public function testTypedNullParameterStaysNull()
	{
		$property = new TParameterProperty();
		$property->setProperty('name');
		$property->setType('string');
		$property->setNullValue('N/A');
		$map = new TParameterMap();
		$map->addProperty($property);
		$registry = new TSqlMapTypeHandlerRegistry();
		$this->assertNull($map->getPropertyValue($registry, $property, ['name' => 'N/A']));
		$this->assertNull($map->getPropertyValue($registry, $property, ['name' => null]));
		$this->assertSame('5', $map->getPropertyValue($registry, $property, ['name' => 5]));
	}

	public function testUndefinedComponentPropertyIsUnavailable()
	{
		$component = new TIbatisCompatibilityComponent();
		$this->assertTrue(TPropertyAccess::has($component, 'Name'));
		$this->assertFalse(TPropertyAccess::has($component, 'Missing'));
	}
}
