<?php

/**
 * TIterateTagSqlNode class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Scripting;

use Prado\Data\SqlMap\DataMapper\TSqlMapExecutionException;

/**
 * TIterateTagSqlNode is the node of the iBATIS `<iterate>` element.
 *
 * The node repeats its contents for each element of a list. In the contents,
 * `[]` after the list property stands for the current element.
 *
 * | Attribute | Effect |
 * |---|---|
 * | `property` | property path of the list. Without it the parameter object is the list. |
 * | `conjunction` | text placed between repetitions |
 * | `open`, `close` | text placed around the repetitions |
 * | `prepend` | text placed before `open` |
 *
 * ```xml
 * <iterate property="ids" prepend="WHERE id IN" open="(" close=")" conjunction=",">
 *     #ids[]#
 * </iterate>
 * ```
 *
 * The node appends nothing for a null or empty list.
 * MyBatis 3 replaces this element with `<foreach>`.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TIterateTagSqlNode extends TConditionalTagSqlNode
{
	/**
	 * Text that stands for the current index in the contents. {@see TXmlScriptBuilder}
	 * replaces `[]` in the text of an `<iterate>` element with `[INDEX_NAME]`.
	 */
	public const INDEX_NAME = '__iterate_index';

	private string $_conjunction;

	/**
	 * @param string $tag element name.
	 * @param ISqlNode $contents contents node.
	 * @param array<string, string> $attributes element attributes indexed by name.
	 */
	public function __construct(string $tag, ISqlNode $contents, array $attributes = [])
	{
		parent::__construct($tag, $contents, $attributes);
		$this->_conjunction = array_change_key_case($attributes, CASE_LOWER)['conjunction'] ?? '';
	}

	protected function isCondition(TDynamicContext $context): bool
	{
		return true;
	}

	protected function applyContents(TDynamicContext $context): void
	{
		$list = $this->getValue($context, $this->getProperty());
		if ($list === null) {
			return;
		}
		if (!is_iterable($list)) {
			throw new TSqlMapExecutionException('sqlmap_expression_not_iterable', get_debug_type($list));
		}
		$parts = [];
		foreach ($list as $index => $item) {
			$context->bind(self::INDEX_NAME, $index);
			$context->pushBuffer();
			$this->getContents()->apply($context);
			$sql = trim($context->popBuffer());
			if ($sql !== '') {
				$parts[] = str_replace('[' . self::INDEX_NAME . ']', '[' . $index . ']', $sql);
			}
		}
		$context->unbind(self::INDEX_NAME);
		if ($parts) {
			$context->appendSql(implode($this->_conjunction === '' ? ' ' : ' ' . $this->_conjunction . ' ', $parts));
		}
	}
}
