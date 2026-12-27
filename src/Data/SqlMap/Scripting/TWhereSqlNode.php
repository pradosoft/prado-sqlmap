<?php

/**
 * TWhereSqlNode class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Scripting;

/**
 * TWhereSqlNode places `WHERE` before its contents and removes a leading `AND` or `OR`.
 *
 * It corresponds to the `<where>` element. The node appends nothing when its
 * contents are empty.
 *
 * ```xml
 * <where>
 *     <if test="state != null">state = #{state}</if>
 *     <if test="title != null">AND title LIKE #{title}</if>
 * </where>
 * ```
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TWhereSqlNode extends TTrimSqlNode
{
	/**
	 * @param ISqlNode $contents contents node.
	 */
	public function __construct(ISqlNode $contents)
	{
		parent::__construct($contents, 'WHERE', ["AND ", "OR ", "AND\n", "OR\n", "AND\r", "OR\r", "AND\t", "OR\t"]);
	}
}
