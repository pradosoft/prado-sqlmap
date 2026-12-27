<?php

/**
 * TChooseSqlNode class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Scripting;

/**
 * TChooseSqlNode applies the first `<when>` whose test is true, or the `<otherwise>`
 * contents when no test is true.
 *
 * ```xml
 * <choose>
 *     <when test="title != null">AND title LIKE #{title}</when>
 *     <when test="author != null">AND author = #{author}</when>
 *     <otherwise>AND featured = 1</otherwise>
 * </choose>
 * ```
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TChooseSqlNode implements ISqlNode
{
	/** @var ISqlNode[] `<when>` nodes. */
	private array $_whenNodes;
	private ?ISqlNode $_otherwise;

	/**
	 * @param ISqlNode[] $whenNodes `<when>` nodes in document order.
	 * @param ?ISqlNode $otherwise `<otherwise>` contents.
	 */
	public function __construct(array $whenNodes, ?ISqlNode $otherwise = null)
	{
		$this->_whenNodes = $whenNodes;
		$this->_otherwise = $otherwise;
	}

	public function apply(TDynamicContext $context): bool
	{
		foreach ($this->_whenNodes as $node) {
			if ($node->apply($context)) {
				return true;
			}
		}
		if ($this->_otherwise !== null) {
			$this->_otherwise->apply($context);
			return true;
		}
		return false;
	}
}
