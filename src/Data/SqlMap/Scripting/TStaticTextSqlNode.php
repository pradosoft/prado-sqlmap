<?php

/**
 * TStaticTextSqlNode class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Scripting;

/**
 * TStaticTextSqlNode appends SQL text that has no `${}` substitution.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TStaticTextSqlNode implements ISqlNode
{
	private string $_text;

	/**
	 * @param string $text SQL text.
	 */
	public function __construct(string $text)
	{
		$this->_text = $text;
	}

	/**
	 * @return string SQL text.
	 */
	public function getText(): string
	{
		return $this->_text;
	}

	public function apply(TDynamicContext $context): bool
	{
		$context->appendSql($this->_text);
		return true;
	}
}
