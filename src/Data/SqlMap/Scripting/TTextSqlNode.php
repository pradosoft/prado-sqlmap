<?php

/**
 * TTextSqlNode class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Scripting;

/**
 * TTextSqlNode appends SQL text with string substitutions.
 *
 * | Token | Substitution |
 * |---|---|
 * | `${expression}` | the text of the expression value |
 * | `$property$` | the text of the property value (iBATIS syntax) |
 * | `$$` | a literal `$` |
 * | `\${` | a literal `${` |
 *
 * A substitution inserts the value into the SQL text without escaping. It serves
 * identifiers such as table and column names. Values from an untrusted source
 * belong in a `#{}` parameter.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TTextSqlNode implements ISqlNode
{
	private const TOKEN_REGEXP = '/\\\\\$\{|\$\$|\$\{([^}]*)\}|\$([^\$\s{][^\$]*)\$/';

	/** @var array<int, array|string> literal text and expression syntax trees. */
	private array $_parts;

	/**
	 * @param string $text SQL text.
	 * @throws \Prado\Data\SqlMap\DataMapper\TSqlMapConfigurationException if a substitution has a syntax error.
	 */
	public function __construct(string $text)
	{
		$this->_parts = self::parseText($text);
	}

	/**
	 * @param string $text SQL text.
	 * @return bool whether the text has a `${}` or `$property$` substitution.
	 */
	public static function isDynamicText(string $text): bool
	{
		if (strpos($text, '$') === false) {
			return false;
		}
		foreach (self::parseText($text) as $part) {
			if (is_array($part)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Splits SQL text into literal text and expression syntax trees.
	 * @param string $text SQL text.
	 * @return array<int, array|string> literal strings and syntax trees in source order.
	 */
	protected static function parseText(string $text): array
	{
		$parts = [];
		$offset = 0;
		$literal = '';
		while (preg_match(self::TOKEN_REGEXP, $text, $m, PREG_OFFSET_CAPTURE, $offset)) {
			$literal .= substr($text, $offset, $m[0][1] - $offset);
			$offset = $m[0][1] + strlen($m[0][0]);
			if ($m[0][0] === '$$') {
				$literal .= '$';
			} elseif ($m[0][0] === '\\${') {
				$literal .= '${';
			} else {
				$expression = trim(isset($m[2]) && $m[2][1] >= 0 ? $m[2][0] : $m[1][0]);
				if ($literal !== '') {
					$parts[] = $literal;
					$literal = '';
				}
				$parts[] = TExpressionEvaluator::parse($expression);
			}
		}
		$literal .= substr($text, $offset);
		if ($literal !== '') {
			$parts[] = $literal;
		}
		return $parts;
	}

	public function apply(TDynamicContext $context): bool
	{
		$sql = '';
		foreach ($this->_parts as $part) {
			$sql .= is_array($part) ? TExpressionEvaluator::stringOf(TExpressionEvaluator::evaluate($part, $context)) : $part;
		}
		$context->appendSql($sql);
		return true;
	}
}
