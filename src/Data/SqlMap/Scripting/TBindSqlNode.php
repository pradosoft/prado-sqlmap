<?php

/**
 * TBindSqlNode class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Scripting;

/**
 * TBindSqlNode binds the value of an expression to a name.
 *
 * It corresponds to the `<bind name="" value="">` element. The binding is
 * available to the expressions and `#{}` parameters that follow it.
 *
 * ```xml
 * <bind name="pattern" value="'%' + title + '%'" />
 * SELECT * FROM blog WHERE title LIKE #{pattern}
 * ```
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TBindSqlNode implements ISqlNode
{
	private string $_name;
	private array $_value;

	/**
	 * @param string $name binding name.
	 * @param string $value value expression.
	 * @throws \Prado\Data\SqlMap\DataMapper\TSqlMapConfigurationException if the expression has a syntax error.
	 */
	public function __construct(string $name, string $value)
	{
		$this->_name = $name;
		$this->_value = TExpressionEvaluator::parse($value);
	}

	public function apply(TDynamicContext $context): bool
	{
		$context->bind($this->_name, TExpressionEvaluator::evaluate($this->_value, $context));
		return true;
	}
}
