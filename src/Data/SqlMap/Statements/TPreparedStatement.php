<?php

/**
 * TPreparedStatement class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Statements;

use Prado\Collections\TList;
use Prado\Collections\TMap;

/**
 * TpreparedStatement class.
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
class TPreparedStatement extends \Prado\TComponent
{
	private $_sqlString = '';
	private $_parameterNames;
	private $_parameterValues;
	private $_parameterMap;
	private $_bindings = [];

	public function getPreparedSql()
	{
		return $this->_sqlString;
	}
	public function setPreparedSql($value)
	{
		$this->_sqlString = $value;
	}

	public function getParameterNames($needed = true)
	{
		if (!$this->_parameterNames && $needed) {
			$this->_parameterNames = new TList();
		}
		return $this->_parameterNames;
	}

	public function setParameterNames($value)
	{
		$this->_parameterNames = $value;
	}

	public function getParameterValues($needed = true)
	{
		if (!$this->_parameterValues && $needed) {
			$this->_parameterValues = new TMap();
		}
		return $this->_parameterValues;
	}

	public function setParameterValues($value)
	{
		$this->_parameterValues = $value;
	}

	/**
	 * @return ?\Prado\Data\SqlMap\Configuration\TParameterMap the parameter map built for this
	 * prepared statement, null when the statement's own parameter map applies.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getParameterMap()
	{
		return $this->_parameterMap;
	}

	/**
	 * @param ?\Prado\Data\SqlMap\Configuration\TParameterMap $value the parameter map built
	 * for this prepared statement.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setParameterMap($value)
	{
		$this->_parameterMap = $value;
	}

	/**
	 * Bindings are the named values of a dynamic SQL evaluation, such as `<bind>`
	 * variables and `<foreach>` items. A parameter whose property path starts with
	 * a binding name takes its value from the bindings.
	 * @return array binding values indexed by name.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getBindings()
	{
		return $this->_bindings;
	}

	/**
	 * @param array $value binding values indexed by name.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setBindings($value)
	{
		$this->_bindings = $value;
	}

	protected function _getZappableSleepProps(&$exprops)
	{
		parent::_getZappableSleepProps($exprops);
		$cn = __CLASS__;
		if (!$this->_parameterNames || !$this->_parameterNames->getCount()) {
			$exprops[] = "\0$cn\0_parameterNames";
		}
		if (!$this->_parameterValues || !$this->_parameterValues->getCount()) {
			$exprops[] = "\0$cn\0_parameterValues";
		}
		if ($this->_parameterMap === null) {
			$exprops[] = "\0$cn\0_parameterMap";
		}
		if (!$this->_bindings) {
			$exprops[] = "\0$cn\0_bindings";
		}
	}
}
