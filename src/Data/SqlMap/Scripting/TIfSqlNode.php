<?php

/**
 * TIfSqlNode class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Scripting;

/**
 * TIfSqlNode applies its contents when a test expression is true.
 *
 * It corresponds to the `<if test="">` element and to the `<when test="">`
 * element of `<choose>`.
 *
 * ```xml
 * <if test="title != null">
 *     AND title LIKE #{title}
 * </if>
 * ```
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TIfSqlNode implements ISqlNode
{
	private array $_test;
	private ISqlNode $_contents;

	/**
	 * @param string $test test expression.
	 * @param ISqlNode $contents node applied when the test is true.
	 * @throws \Prado\Data\SqlMap\DataMapper\TSqlMapConfigurationException if the expression has a syntax error.
	 */
	public function __construct(string $test, ISqlNode $contents)
	{
		$this->_test = TExpressionEvaluator::parse($test);
		$this->_contents = $contents;
	}

	public function apply(TDynamicContext $context): bool
	{
		if (TExpressionEvaluator::evaluateBoolean($this->_test, $context)) {
			$this->_contents->apply($context);
			return true;
		}
		return false;
	}
}
