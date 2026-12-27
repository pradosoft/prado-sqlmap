<?php

/**
 * TTrimSqlNode class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Scripting;

/**
 * TTrimSqlNode adds a prefix and suffix to its contents and removes leading and
 * trailing override texts.
 *
 * | Attribute | Effect |
 * |---|---|
 * | `prefix` | text placed before the contents |
 * | `prefixOverrides` | texts separated by `\|`; the first one that starts the contents is removed |
 * | `suffix` | text placed after the contents |
 * | `suffixOverrides` | texts separated by `\|`; the first one that ends the contents is removed |
 *
 * The node appends nothing when its contents are empty. Override matching ignores case.
 *
 * ```xml
 * <trim prefix="WHERE" prefixOverrides="AND |OR ">
 *     <if test="state != null">AND state = #{state}</if>
 * </trim>
 * ```
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TTrimSqlNode implements ISqlNode
{
	private ISqlNode $_contents;
	private ?string $_prefix;
	private ?string $_suffix;
	/** @var string[] upper-case texts to remove from the start of the contents. */
	private array $_prefixOverrides;
	/** @var string[] upper-case texts to remove from the end of the contents. */
	private array $_suffixOverrides;

	/**
	 * @param ISqlNode $contents contents node.
	 * @param ?string $prefix text placed before the contents.
	 * @param null|string|string[] $prefixOverrides texts to remove from the start, as a list or separated by `|`.
	 * @param ?string $suffix text placed after the contents.
	 * @param null|string|string[] $suffixOverrides texts to remove from the end, as a list or separated by `|`.
	 */
	public function __construct(ISqlNode $contents, ?string $prefix = null, array|string|null $prefixOverrides = null, ?string $suffix = null, array|string|null $suffixOverrides = null)
	{
		$this->_contents = $contents;
		$this->_prefix = $prefix;
		$this->_suffix = $suffix;
		$this->_prefixOverrides = self::parseOverrides($prefixOverrides);
		$this->_suffixOverrides = self::parseOverrides($suffixOverrides);
	}

	/**
	 * @param null|string|string[] $overrides override texts as a list or separated by `|`.
	 * @return string[] upper-case override texts.
	 */
	protected static function parseOverrides(array|string|null $overrides): array
	{
		if ($overrides === null || $overrides === '') {
			return [];
		}
		if (is_string($overrides)) {
			$overrides = explode('|', $overrides);
		}
		return array_map('strtoupper', $overrides);
	}

	public function apply(TDynamicContext $context): bool
	{
		$context->pushBuffer();
		$result = $this->_contents->apply($context);
		$sql = trim($context->popBuffer());
		if ($sql !== '') {
			$upper = strtoupper($sql);
			foreach ($this->_prefixOverrides as $override) {
				if (str_starts_with($upper, $override)) {
					$sql = ltrim(substr($sql, strlen($override)));
					$upper = strtoupper($sql);
					break;
				}
			}
			foreach ($this->_suffixOverrides as $override) {
				if (str_ends_with($upper, $override)) {
					$sql = rtrim(substr($sql, 0, strlen($sql) - strlen($override)));
					break;
				}
			}
			if ($this->_prefix !== null && $this->_prefix !== '') {
				$sql = $this->_prefix . ' ' . $sql;
			}
			if ($this->_suffix !== null && $this->_suffix !== '') {
				$sql .= ' ' . $this->_suffix;
			}
			$context->appendSql($sql);
		}
		return $result;
	}
}
