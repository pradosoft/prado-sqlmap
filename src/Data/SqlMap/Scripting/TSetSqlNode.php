<?php

/**
 * TSetSqlNode class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Scripting;

/**
 * TSetSqlNode places `SET` before its contents and removes a leading or trailing comma.
 *
 * It corresponds to the `<set>` element. The node appends nothing when its
 * contents are empty.
 *
 * ```xml
 * <update id="updateAuthor">
 *     UPDATE author
 *     <set>
 *         <if test="username != null">username = #{username},</if>
 *         <if test="email != null">email = #{email},</if>
 *     </set>
 *     WHERE id = #{id}
 * </update>
 * ```
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TSetSqlNode extends TTrimSqlNode
{
	/**
	 * @param ISqlNode $contents contents node.
	 */
	public function __construct(ISqlNode $contents)
	{
		parent::__construct($contents, 'SET', [','], null, [',']);
	}
}
