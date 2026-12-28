<?php

use Prado\Data\SqlMap\Configuration\TParameterMap;
use Prado\Data\SqlMap\Configuration\TParameterProperty;
use Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandlerRegistry;
use Prado\Data\SqlMap\Statements\TOutputParameters;

class TOutputParametersTest extends PHPUnit\Framework\TestCase
{
	private function property(string $name, ?string $mode, ?string $type = null, ?string $column = null): TParameterProperty
	{
		$property = new TParameterProperty();
		$property->setProperty($name);
		$property->setMode($mode);
		$property->setType($type);
		$property->setColumn($column);
		return $property;
	}

	public static function modes(): array
	{
		return [
			[null, true, false], ['IN', true, false], ['Input', true, false],
			['OUT', false, true], ['out', false, true], ['Output', false, true],
			['INOUT', true, true], ['InputOutput', true, true], ['in_out', true, true],
		];
	}

	/**
	 * @dataProvider modes
	 */
	public function testParameterModes(?string $mode, bool $isInput, bool $isOutput)
	{
		$property = $this->property('a', $mode);
		$this->assertSame($isInput, $property->getIsInput());
		$this->assertSame($isOutput, $property->getIsOutput());
	}

	public function testSize()
	{
		$property = $this->property('a', 'OUT');
		$this->assertNull($property->getSize());
		$property->setSize('32');
		$this->assertSame(32, $property->getSize());
	}

	public function testDriverStrategies()
	{
		$this->assertSame(TOutputParameters::BIND, TOutputParameters::getDriverStrategy('sqlsrv'));
		$this->assertSame(TOutputParameters::BIND, TOutputParameters::getDriverStrategy('oci'));
		$this->assertSame(TOutputParameters::BIND, TOutputParameters::getDriverStrategy('ibm'));
		$this->assertSame(TOutputParameters::VARIABLE, TOutputParameters::getDriverStrategy('mysql'));
		$this->assertSame(TOutputParameters::ROW, TOutputParameters::getDriverStrategy('pgsql'));
		$this->assertSame(TOutputParameters::ROW, TOutputParameters::getDriverStrategy('firebird'));
	}

	public function testReplacePlaceholdersSkipsQuotedTextAndComments()
	{
		$outputs = new TOutputParameters(TOutputParameters::VARIABLE);
		$sql = "CALL p(?, '?', \"?\", ?, ?) /* ? */ -- ?\n";
		$this->assertSame(
			"CALL p(?, '?', \"?\", @sqlmap_out_1, ?) /* ? */ -- ?\n",
			$outputs->replacePlaceholders($sql, [1])
		);
	}

	public function testBoundValuesAreConvertedAndWrittenBack()
	{
		$map = new TParameterMap();
		$outputs = new TOutputParameters(TOutputParameters::BIND, $map);
		$outputs->add(0, $this->property('total', 'OUT', 'integer'));
		$outputs->add(2, $this->property('name', 'INOUT'), 'before');
		$this->assertFalse($outputs->getIsEmpty());
		$reference = &$outputs->getReference(0);
		$reference = '42';
		$name = &$outputs->getReference(2);
		$this->assertSame('before', $name);
		$name = 'after';
		$parameter = new \stdClass();
		$parameter->total = null;
		$parameter->name = 'before';
		$outputs->apply(null, new TSqlMapTypeHandlerRegistry(), $parameter);
		$this->assertSame(42, $parameter->total);
		$this->assertSame('after', $parameter->name);
	}

	public function testRowValuesMatchByColumnThenProperty()
	{
		$outputs = new TOutputParameters(TOutputParameters::ROW, new TParameterMap());
		$outputs->add(1, $this->property('result.total', 'OUT', 'integer'));
		$outputs->add(2, $this->property('label', 'OUT', null, 'P_LABEL'));
		$parameter = new \stdClass();
		$parameter->result = new \stdClass();
		$parameter->result->total = null;
		$parameter->label = null;
		$outputs->apply(null, new TSqlMapTypeHandlerRegistry(), $parameter, ['TOTAL' => '7', 'p_label' => 'x', 'other' => 1]);
		$this->assertSame(7, $parameter->result->total);
		$this->assertSame('x', $parameter->label);
	}

	public function testRowValuesMatchByPositionWhenNoNameMatches()
	{
		$outputs = new TOutputParameters(TOutputParameters::ROW);
		$outputs->add(0, $this->property('first', 'INOUT'));
		$outputs->add(3, $this->property('second', 'OUT'));
		$parameter = new \stdClass();
		$parameter->first = null;
		$parameter->second = null;
		$outputs->apply(null, new TSqlMapTypeHandlerRegistry(), $parameter, ['a' => 1, 'b' => 2]);
		$this->assertSame(1, $parameter->first);
		$this->assertSame(2, $parameter->second);
	}

	public function testRowStrategyWithoutRowChangesNothing()
	{
		$outputs = new TOutputParameters(TOutputParameters::ROW);
		$outputs->add(0, $this->property('first', 'OUT'));
		$parameter = new \stdClass();
		$parameter->first = 'kept';
		$outputs->apply(null, new TSqlMapTypeHandlerRegistry(), $parameter, null);
		$this->assertSame('kept', $parameter->first);
	}
}
