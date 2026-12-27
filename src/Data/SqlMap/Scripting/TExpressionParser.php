<?php

/**
 * TExpressionParser class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Scripting;

use Prado\Data\SqlMap\DataMapper\TSqlMapConfigurationException;

/**
 * TExpressionParser parses a dynamic SQL expression into a syntax tree.
 *
 * The expression language is the subset of OGNL that MyBatis mapper files use in
 * `test`, `collection`, and `value` attributes and in `${}` substitutions.
 *
 * | Syntax | Meaning |
 * |---|---|
 * | `name`, `user.name`, `list[0]`, `map['key']` | property, nested property, and index access |
 * | `null`, `true`, `false`, `12`, `1.5`, `'text'`, `"text"` | literals |
 * | `{1, 2, 3}` | list literal |
 * | `==` `eq`, `!=` `neq` | equality |
 * | `<` `lt`, `<=` `lte`, `>` `gt`, `>=` `gte` | comparison |
 * | `in`, `not in` | membership in a list |
 * | `and` `&&`, `or` `\|\|`, `not` `!` | logic |
 * | `+`, `-`, `*`, `/`, `%` | arithmetic; `+` concatenates when an operand is a non-numeric string |
 * | `test ? a : b` | conditional |
 * | `name.method(args)` | method call |
 * | `method(args)` | method call on the parameter object |
 * | `@Class@NAME`, `@Class@method(args)` | class constant, enum case, static property, and static method |
 *
 * The syntax tree is an array. Element 0 is the node type and the remaining
 * elements are its operands. {@see TExpressionEvaluator} evaluates the tree.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TExpressionParser
{
	/** Word operators and their symbolic equivalents. */
	private const WORD_OPERATORS = [
		'and' => '&&', 'or' => '||', 'not' => '!',
		'eq' => '==', 'neq' => '!=',
		'lt' => '<', 'lte' => '<=', 'gt' => '>', 'gte' => '>=',
		'in' => 'in',
	];

	private const TOKEN_REGEXP = '/\G(?:
		(?<ws>\s+)
		|(?<number>\d+(?:\.\d+)?(?:[eE][+-]?\d+)?)[lLdDfF]?
		|(?<sq>\'(?:[^\'\\\\]|\\\\.)*\')
		|(?<dq>"(?:[^"\\\\]|\\\\.)*")
		|@(?<static>[A-Za-z_\\\\][\w\\\\.]*)@(?<member>[A-Za-z_]\w*)
		|(?<ident>[A-Za-z_]\w*)
		|(?<op>==|!=|<=|>=|&&|\|\||[<>!+\-*\/%()\[\]{},.?:])
	)/xA';

	private string $_expression = '';
	/** @var array<int, array{0: string, 1: mixed, 2: int}> token type, value, offset. */
	private array $_tokens = [];
	private int $_position = 0;

	/**
	 * Parses an expression.
	 * @param string $expression expression text.
	 * @throws TSqlMapConfigurationException if the expression has a syntax error.
	 * @return array syntax tree.
	 */
	public function parse(string $expression): array
	{
		$this->_expression = $expression;
		$this->_tokens = $this->tokenize($expression);
		$this->_position = 0;
		$node = $this->parseTernary();
		if ($this->peekType() !== 'end') {
			$this->fail('unexpected ' . $this->describeToken());
		}
		return $node;
	}

	/**
	 * Splits an expression into tokens.
	 * @param string $expression expression text.
	 * @return array list of `[type, value, offset]`.
	 */
	protected function tokenize(string $expression): array
	{
		$tokens = [];
		$offset = 0;
		$length = strlen($expression);
		while ($offset < $length) {
			if (!preg_match(self::TOKEN_REGEXP, $expression, $m, 0, $offset)) {
				throw new TSqlMapConfigurationException(
					'sqlmap_expression_syntax',
					$expression,
					$offset,
					'unexpected character "' . $expression[$offset] . '"'
				);
			}
			if (($m['ws'] ?? '') !== '') {
				// skip
			} elseif (($m['number'] ?? '') !== '') {
				$number = $m['number'];
				$tokens[] = ['lit', strpbrk($number, '.eE') === false ? (int) $number : (float) $number, $offset];
			} elseif (($m['sq'] ?? '') !== '') {
				$tokens[] = ['lit', $this->unescape(substr($m['sq'], 1, -1)), $offset];
			} elseif (($m['dq'] ?? '') !== '') {
				$tokens[] = ['lit', $this->unescape(substr($m['dq'], 1, -1)), $offset];
			} elseif (($m['static'] ?? '') !== '') {
				$class = $m['static'];
				if (strpos($class, '\\') === false) {
					$class = str_replace('.', '\\', $class);
				}
				$tokens[] = ['static', [$class, $m['member']], $offset];
			} elseif (($m['ident'] ?? '') !== '') {
				$tokens[] = ['ident', $m['ident'], $offset];
			} else {
				$tokens[] = ['op', $m['op'], $offset];
			}
			$offset += strlen($m[0]);
		}
		$tokens[] = ['end', null, $length];
		return $tokens;
	}

	/**
	 * Removes the backslash from an escaped quote or backslash in a string literal.
	 * @param string $text string literal content.
	 * @return string unescaped text.
	 */
	private function unescape(string $text): string
	{
		return preg_replace('/\\\\([\\\\\'"])/', '$1', $text);
	}

	private function peekType(): string
	{
		return $this->_tokens[$this->_position][0];
	}

	/**
	 * @return ?string the operator at the current position, with word operators
	 * converted to their symbolic form. Null when the token is not an operator.
	 */
	private function peekOperator(): ?string
	{
		[$type, $value] = $this->_tokens[$this->_position];
		if ($type === 'op') {
			return $value;
		}
		if ($type === 'ident') {
			return self::WORD_OPERATORS[strtolower($value)] ?? null;
		}
		return null;
	}

	private function acceptOperator(string ...$operators): ?string
	{
		$operator = $this->peekOperator();
		if ($operator !== null && in_array($operator, $operators, true)) {
			$this->_position++;
			return $operator;
		}
		return null;
	}

	private function expectOperator(string $operator): void
	{
		if ($this->acceptOperator($operator) === null) {
			$this->fail('expected "' . $operator . '" but found ' . $this->describeToken());
		}
	}

	private function describeToken(): string
	{
		[$type, $value] = $this->_tokens[$this->_position];
		if ($type === 'end') {
			return 'end of expression';
		}
		if ($type === 'static') {
			return '"@' . $value[0] . '@' . $value[1] . '"';
		}
		return '"' . (is_scalar($value) ? (string) $value : $type) . '"';
	}

	private function fail(string $reason): never
	{
		throw new TSqlMapConfigurationException(
			'sqlmap_expression_syntax',
			$this->_expression,
			$this->_tokens[$this->_position][2],
			$reason
		);
	}

	private function parseTernary(): array
	{
		$condition = $this->parseOr();
		if ($this->acceptOperator('?') !== null) {
			$then = $this->parseTernary();
			$this->expectOperator(':');
			$else = $this->parseTernary();
			return ['tern', $condition, $then, $else];
		}
		return $condition;
	}

	private function parseOr(): array
	{
		$left = $this->parseAnd();
		while ($this->acceptOperator('||') !== null) {
			$left = ['or', $left, $this->parseAnd()];
		}
		return $left;
	}

	private function parseAnd(): array
	{
		$left = $this->parseEquality();
		while ($this->acceptOperator('&&') !== null) {
			$left = ['and', $left, $this->parseEquality()];
		}
		return $left;
	}

	private function parseEquality(): array
	{
		$left = $this->parseRelational();
		while (($operator = $this->acceptOperator('==', '!=')) !== null) {
			$left = ['bin', $operator, $left, $this->parseRelational()];
		}
		return $left;
	}

	private function parseRelational(): array
	{
		$left = $this->parseAdditive();
		while (true) {
			if (($operator = $this->acceptOperator('<', '<=', '>', '>=', 'in')) !== null) {
				$left = ['bin', $operator, $left, $this->parseAdditive()];
			} elseif ($this->peekOperator() === '!' && $this->isWordAt($this->_position, 'not') && $this->isWordAt($this->_position + 1, 'in')) {
				$this->_position += 2;
				$left = ['un', '!', ['bin', 'in', $left, $this->parseAdditive()]];
			} else {
				return $left;
			}
		}
	}

	private function isWordAt(int $position, string $word): bool
	{
		$token = $this->_tokens[$position] ?? null;
		return $token !== null && $token[0] === 'ident' && strtolower($token[1]) === $word;
	}

	private function parseAdditive(): array
	{
		$left = $this->parseMultiplicative();
		while (($operator = $this->acceptOperator('+', '-')) !== null) {
			$left = ['bin', $operator, $left, $this->parseMultiplicative()];
		}
		return $left;
	}

	private function parseMultiplicative(): array
	{
		$left = $this->parseUnary();
		while (($operator = $this->acceptOperator('*', '/', '%')) !== null) {
			$left = ['bin', $operator, $left, $this->parseUnary()];
		}
		return $left;
	}

	private function parseUnary(): array
	{
		if (($operator = $this->acceptOperator('!', '-', '+')) !== null) {
			$operand = $this->parseUnary();
			return $operator === '+' ? $operand : ['un', $operator, $operand];
		}
		return $this->parsePostfix($this->parsePrimary());
	}

	private function parsePostfix(array $node): array
	{
		while (true) {
			$token = $this->_tokens[$this->_position];
			if ($token[0] === 'op' && $token[1] === '.') {
				$this->_position++;
				$member = $this->_tokens[$this->_position];
				if ($member[0] !== 'ident') {
					$this->fail('expected a property name after "." but found ' . $this->describeToken());
				}
				$this->_position++;
				if ($this->isSymbol('(')) {
					$node = ['call', $node, $member[1], $this->parseArguments()];
				} else {
					$node = ['prop', $node, $member[1]];
				}
			} elseif ($token[0] === 'op' && $token[1] === '[') {
				$this->_position++;
				$index = $this->parseTernary();
				$this->expectOperator(']');
				$node = ['idx', $node, $index];
			} else {
				return $node;
			}
		}
	}

	private function isSymbol(string $symbol): bool
	{
		$token = $this->_tokens[$this->_position];
		return $token[0] === 'op' && $token[1] === $symbol;
	}

	/**
	 * Parses a parenthesized, comma separated argument list.
	 * @return array list of argument nodes.
	 */
	private function parseArguments(): array
	{
		$this->expectOperator('(');
		return $this->parseList(')');
	}

	private function parseList(string $close): array
	{
		$items = [];
		if ($this->isSymbol($close)) {
			$this->_position++;
			return $items;
		}
		do {
			$items[] = $this->parseTernary();
		} while ($this->isSymbol(',') && ++$this->_position);
		$this->expectOperator($close);
		return $items;
	}

	private function parsePrimary(): array
	{
		[$type, $value] = $this->_tokens[$this->_position];
		switch ($type) {
			case 'lit':
				$this->_position++;
				return ['lit', $value];
			case 'static':
				$this->_position++;
				$arguments = $this->isSymbol('(') ? $this->parseArguments() : null;
				return ['static', $value[0], $value[1], $arguments];
			case 'ident':
				$this->_position++;
				switch (strtolower($value)) {
					case 'null':
						return ['lit', null];
					case 'true':
						return ['lit', true];
					case 'false':
						return ['lit', false];
				}
				if ($this->isSymbol('(')) {
					return ['call', ['id', TDynamicContext::PARAMETER_OBJECT_KEY], $value, $this->parseArguments()];
				}
				return ['id', $value];
			case 'op':
				if ($value === '(') {
					$this->_position++;
					$node = $this->parseTernary();
					$this->expectOperator(')');
					return $node;
				}
				if ($value === '{') {
					$this->_position++;
					return ['list', $this->parseList('}')];
				}
				break;
		}
		$this->fail('unexpected ' . $this->describeToken());
	}
}
