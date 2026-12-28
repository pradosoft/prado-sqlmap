<?php

namespace SqlMapPackageFixture\Handler;

use Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandler;

class TPackageYesNoHandler extends TSqlMapTypeHandler
{
	public function getType()
	{
		return 'yesno';
	}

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
