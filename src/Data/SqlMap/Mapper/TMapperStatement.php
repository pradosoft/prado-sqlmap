<?php

/**
 * TMapperStatement class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Mapper;

/**
 * TMapperStatement is the base class of the attributes that define a mapped
 * statement on a method of a mapper interface.
 *
 * The statement ID is the name of the method. Its namespace is the name of the interface.
 *
 * The SQL text takes the same inline parameters as a statement element:
 * `#{property}` and `${expression}`. Text that starts with `<script>` is the body of
 * a statement element and may hold dynamic SQL elements:
 *
 * ```php
 * #[TMapperSelect('<script>SELECT * FROM users <where><if test="name != null">name = #{name}</if></where></script>')]
 * public function find(?string $name): array;
 * ```
 *
 * Any other text is literal SQL, in which `<` and `&` need no escaping.
 *
 * | Argument | Statement attribute |
 * |---|---|
 * | `resultMap` | `resultMap` |
 * | `resultType` | `resultType` |
 * | `parameterType` | `parameterType` |
 * | `useCache` | `useCache` |
 * | `flushCache` | `flushCache` |
 * | `useGeneratedKeys` | `useGeneratedKeys` |
 * | `keyProperty` | `keyProperty` |
 * | `keyColumn` | `keyColumn` |
 * | `databaseId` | `databaseId` |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
abstract class TMapperStatement
{
	/** Name of the statement element this attribute defines. */
	public const ELEMENT = 'statement';

	private string $_sql;
	/** @var array<string, string> statement element attributes indexed by name. */
	private array $_options = [];
	private ?array $_provider = null;

	/**
	 * @param string|string[] $sql SQL text. A list of strings is joined with spaces.
	 * @param ?string $resultMap ID of the result map.
	 * @param ?string $resultType class or type of the result.
	 * @param ?string $parameterType class or type of the parameter.
	 * @param ?bool $useCache whether a select statement uses the cache of its mapper.
	 * @param ?bool $flushCache whether an insert, update, or delete statement flushes the cache of its mapper.
	 * @param ?bool $useGeneratedKeys whether an insert statement returns the last insert ID.
	 * @param ?string $keyProperty property of the parameter object that receives the generated key.
	 * @param ?string $keyColumn key column or sequence name.
	 * @param ?string $databaseId database id the statement is defined for.
	 * @param ?array $provider class name and method name of a method that returns the SQL text
	 * when the statement executes, in place of `$sql`. See {@see \Prado\Data\SqlMap\Scripting\TProviderSqlNode}.
	 * @param ?int $timeout execution time limit in seconds.
	 */
	public function __construct(
		array|string $sql = '',
		?string $resultMap = null,
		?string $resultType = null,
		?string $parameterType = null,
		?bool $useCache = null,
		?bool $flushCache = null,
		?bool $useGeneratedKeys = null,
		?string $keyProperty = null,
		?string $keyColumn = null,
		?string $databaseId = null,
		?array $provider = null,
		?int $timeout = null
	) {
		$this->_provider = $provider;
		$this->_sql = is_array($sql) ? implode(' ', $sql) : $sql;
		$options = [
			'resultMap' => $resultMap,
			'resultType' => $resultType,
			'parameterType' => $parameterType,
			'useCache' => $useCache,
			'flushCache' => $flushCache,
			'useGeneratedKeys' => $useGeneratedKeys,
			'keyProperty' => $keyProperty,
			'keyColumn' => $keyColumn,
			'databaseId' => $databaseId,
			'timeout' => $timeout,
		];
		foreach ($options as $name => $value) {
			if ($value !== null) {
				$this->_options[$name] = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
			}
		}
	}

	/**
	 * @return string SQL text.
	 */
	public function getSql(): string
	{
		return $this->_sql;
	}

	/**
	 * @return array<string, string> statement element attributes indexed by name.
	 */
	public function getOptions(): array
	{
		return $this->_options;
	}

	/**
	 * Renders the statement element for this attribute.
	 * @param string $id statement ID, the method name.
	 * @param array<string, string> $defaults statement attributes that apply where this attribute sets none.
	 * @param string[] $omit names of the statement attributes to leave out.
	 * @return string XML of the statement element.
	 */
	public function toXml(string $id, array $defaults = [], array $omit = []): string
	{
		$xml = '<' . static::ELEMENT . ' id="' . htmlspecialchars($id, ENT_XML1 | ENT_QUOTES) . '"';
		foreach ($this->_options + $defaults as $name => $value) {
			if (in_array($name, $omit, true)) {
				continue;
			}
			$xml .= ' ' . $name . '="' . htmlspecialchars($value, ENT_XML1 | ENT_QUOTES) . '"';
		}
		$sql = trim($this->_sql);
		if ($this->_provider !== null) {
			$body = '<provider type="' . htmlspecialchars((string) ($this->_provider[0] ?? ''), ENT_XML1 | ENT_QUOTES)
				. '" method="' . htmlspecialchars((string) ($this->_provider[1] ?? ''), ENT_XML1 | ENT_QUOTES) . '"/>';
		} elseif (preg_match('/^<script>(.*)<\/script>$/s', $sql, $matches)) {
			$body = $matches[1];
		} else {
			$body = '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $sql) . ']]>';
		}
		return $xml . '>' . $body . '</' . static::ELEMENT . '>';
	}
}
