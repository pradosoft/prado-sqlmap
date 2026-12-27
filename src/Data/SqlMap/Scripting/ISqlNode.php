<?php

/**
 * ISqlNode interface file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Scripting;

/**
 * ISqlNode is a node of a dynamic SQL statement.
 *
 * {@see TXmlScriptBuilder} builds a tree of nodes from the body of a statement
 * element. Applying the root node to a {@see TDynamicContext} produces the SQL
 * text for one parameter object.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
interface ISqlNode
{
	/**
	 * Appends the SQL of this node to the context.
	 * @param TDynamicContext $context evaluation context.
	 * @return bool whether the node applied. A conditional node returns false
	 * when its condition is false.
	 */
	public function apply(TDynamicContext $context): bool;
}
