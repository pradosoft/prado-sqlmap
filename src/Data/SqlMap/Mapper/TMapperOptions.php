<?php

/**
 * TMapperOptions class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Mapper;

/**
 * TMapperOptions class.
 *
 * TMapperOptions is a mapper method attribute that sets statement attributes
 * for every {@see TMapperStatement} attribute of the method, as the MyBatis
 * `@Options` annotation does. An argument of the statement attribute takes
 * precedence over the same option here.
 *
 * ```php
 * #[TMapperInsert('INSERT INTO users (name) VALUES (#{name})')]
 * #[TMapperOptions(useGeneratedKeys: true, keyProperty: 'id', timeout: 5)]
 * public function insert(User $user): mixed;
 * ```
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class TMapperOptions
{
	private array $_options = [];

	/**
	 * @param ?bool $useCache whether a select statement uses the `<cache>` of its mapper.
	 * @param ?bool $flushCache whether the statement flushes the `<cache>` of its mapper.
	 * @param ?bool $useGeneratedKeys whether an insert statement returns the generated key.
	 * @param ?string $keyProperty property of the parameter object that receives the generated key.
	 * @param ?string $keyColumn sequence name of the generated key.
	 * @param ?int $timeout execution time limit in seconds.
	 * @param ?int $fetchSize the `fetchSize` attribute.
	 * @param ?string $statementType the `statementType` attribute.
	 * @param ?string $resultSetType the `resultSetType` attribute.
	 */
	public function __construct(
		?bool $useCache = null,
		?bool $flushCache = null,
		?bool $useGeneratedKeys = null,
		?string $keyProperty = null,
		?string $keyColumn = null,
		?int $timeout = null,
		?int $fetchSize = null,
		?string $statementType = null,
		?string $resultSetType = null
	) {
		foreach (get_defined_vars() as $name => $value) {
			if ($value !== null) {
				$this->_options[$name] = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
			}
		}
	}

	/**
	 * @return array<string, string> statement attributes.
	 */
	public function getOptions(): array
	{
		return $this->_options;
	}
}
