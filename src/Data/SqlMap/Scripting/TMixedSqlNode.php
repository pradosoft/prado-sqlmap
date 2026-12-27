<?php

/**
 * TMixedSqlNode class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Scripting;

/**
 * TMixedSqlNode applies a list of child nodes in order.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TMixedSqlNode implements ISqlNode
{
	/** @var ISqlNode[] child nodes. */
	private array $_contents;

	/**
	 * @param ISqlNode[] $contents child nodes.
	 */
	public function __construct(array $contents = [])
	{
		$this->_contents = $contents;
	}

	/**
	 * @return ISqlNode[] child nodes.
	 */
	public function getContents(): array
	{
		return $this->_contents;
	}

	public function apply(TDynamicContext $context): bool
	{
		foreach ($this->_contents as $node) {
			$node->apply($context);
		}
		return true;
	}
}
