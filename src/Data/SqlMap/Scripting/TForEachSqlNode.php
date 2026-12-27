<?php

/**
 * TForEachSqlNode class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Scripting;

use Prado\Data\SqlMap\DataMapper\TSqlMapExecutionException;

/**
 * TForEachSqlNode repeats its contents for each element of a collection.
 *
 * It corresponds to the `<foreach>` element.
 *
 * | Attribute | Effect |
 * |---|---|
 * | `collection` | expression for an array or `Traversable` |
 * | `item` | name bound to the current element |
 * | `index` | name bound to the position in a list or to the key in a map |
 * | `open` | text placed before the first repetition |
 * | `separator` | text placed between repetitions |
 * | `close` | text placed after the last repetition |
 * | `nullable` | when true, a null collection produces no SQL; when false it throws |
 *
 * A parameter object that is a list array or a `Traversable` is available as
 * `collection` and `list`. A list array is also available as `array`.
 *
 * The node appends nothing for an empty collection.
 *
 * Each repetition binds the element to a unique name and rewrites the `#{item}`
 * and `#{index}` parameters of its contents to that name, so every repetition
 * binds its own value.
 *
 * ```xml
 * <select id="selectPostIn" resultType="Post">
 *     SELECT * FROM post WHERE id IN
 *     <foreach item="id" collection="list" open="(" separator="," close=")">
 *         #{id}
 *     </foreach>
 * </select>
 * ```
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TForEachSqlNode implements ISqlNode
{
	public const ITEM_PREFIX = '__frch_';

	private array $_collection;
	private string $_collectionText;
	private ISqlNode $_contents;
	private ?string $_item;
	private ?string $_index;
	private ?string $_open;
	private ?string $_close;
	private ?string $_separator;
	private bool $_nullable;

	/**
	 * @param string $collection collection expression.
	 * @param ISqlNode $contents node repeated for each element.
	 * @param ?string $item name bound to the current element.
	 * @param ?string $index name bound to the current position or key.
	 * @param ?string $open text placed before the first repetition.
	 * @param ?string $close text placed after the last repetition.
	 * @param ?string $separator text placed between repetitions.
	 * @param bool $nullable whether a null collection produces no SQL.
	 * @throws \Prado\Data\SqlMap\DataMapper\TSqlMapConfigurationException if the expression has a syntax error.
	 */
	public function __construct(string $collection, ISqlNode $contents, ?string $item = null, ?string $index = null, ?string $open = null, ?string $close = null, ?string $separator = null, bool $nullable = false)
	{
		$this->_collectionText = $collection;
		$this->_collection = TExpressionEvaluator::parse($collection);
		$this->_contents = $contents;
		$this->_item = $item === '' ? null : $item;
		$this->_index = $index === '' ? null : $index;
		$this->_open = $open;
		$this->_close = $close;
		$this->_separator = $separator;
		$this->_nullable = $nullable;
	}

	public function apply(TDynamicContext $context): bool
	{
		$collection = TExpressionEvaluator::evaluateIterable($this->_collection, $context);
		if ($collection === null) {
			if ($this->_nullable) {
				return true;
			}
			throw new TSqlMapExecutionException('sqlmap_foreach_collection_null', $this->_collectionText);
		}

		$saved = [];
		foreach ([$this->_item, $this->_index] as $name) {
			if ($name !== null && $context->hasBinding($name)) {
				$saved[$name] = $context->getBinding($name);
			}
		}

		$parts = [];
		foreach ($collection as $key => $value) {
			$number = $context->getUniqueNumber();
			$rewrites = [];
			if ($this->_item !== null) {
				$context->bind($this->_item, $value);
				$context->bind($rewrites[$this->_item] = self::ITEM_PREFIX . $this->_item . '_' . $number, $value);
			}
			if ($this->_index !== null) {
				$context->bind($this->_index, $key);
				$context->bind($rewrites[$this->_index] = self::ITEM_PREFIX . $this->_index . '_' . $number, $key);
			}
			$context->pushBuffer();
			$this->_contents->apply($context);
			$sql = trim($context->popBuffer());
			if ($sql !== '') {
				$parts[] = $this->rewriteParameters($sql, $rewrites);
			}
		}

		foreach ([$this->_item, $this->_index] as $name) {
			if ($name !== null) {
				if (array_key_exists($name, $saved)) {
					$context->bind($name, $saved[$name]);
				} else {
					$context->unbind($name);
				}
			}
		}

		if (count($parts) > 0) {
			$separator = ($this->_separator === null || $this->_separator === '') ? ' ' : ' ' . $this->_separator . ' ';
			$sql = implode($separator, $parts);
			if ($this->_open !== null && $this->_open !== '') {
				$sql = $this->_open . ' ' . $sql;
			}
			if ($this->_close !== null && $this->_close !== '') {
				$sql .= ' ' . $this->_close;
			}
			$context->appendSql($sql);
		}
		return true;
	}

	/**
	 * Renames the item and index names in the `#{}` and `#name#` parameters of a
	 * repetition to the unique binding names of that repetition.
	 * @param string $sql SQL text of one repetition.
	 * @param array<string, string> $rewrites unique binding names indexed by item or index name.
	 * @return string SQL text with renamed parameters.
	 */
	protected function rewriteParameters(string $sql, array $rewrites): string
	{
		foreach ($rewrites as $name => $unique) {
			$quoted = preg_quote($name, '/');
			$sql = preg_replace(
				['/#\{\s*' . $quoted . '(?![\w])/', '/(?<![#\w])#' . $quoted . '(?=\s*[.,#\[])/'],
				['#{' . $unique, '#' . $unique],
				$sql
			);
		}
		return $sql;
	}
}
