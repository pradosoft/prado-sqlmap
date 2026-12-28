<?php

/**
 * TMapperResult class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Mapper;

/**
 * TMapperResult class.
 *
 * TMapperResult is one result of a {@see TMapperResults} attribute, as the
 * MyBatis `@Result` annotation is.
 *
 * | Arguments | Element of the result map |
 * |---|---|
 * | `id: true` | `<id>` |
 * | `select`, `many: false` | `<association>` loaded by the select statement, as `@One` |
 * | `select`, `many: true` | `<collection>` loaded by the select statement, as `@Many` |
 * | otherwise | `<result>` |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
final class TMapperResult
{
	private string $_element;
	private array $_attributes = [];

	/**
	 * @param string $property property of the result object.
	 * @param ?string $column column of the result set. It is the parameter of a `select` statement.
	 * @param bool $id whether the column identifies the object.
	 * @param ?string $javaType type of the property.
	 * @param ?string $jdbcType database type of the column.
	 * @param ?string $typeHandler type handler class name.
	 * @param ?string $select statement that loads the property.
	 * @param bool $many whether the `select` statement loads a collection.
	 * @param ?bool $lazy whether the `select` statement loads on first use.
	 */
	public function __construct(
		string $property,
		?string $column = null,
		bool $id = false,
		?string $javaType = null,
		?string $jdbcType = null,
		?string $typeHandler = null,
		?string $select = null,
		bool $many = false,
		?bool $lazy = null
	) {
		$this->_element = $select !== null ? ($many ? 'collection' : 'association') : ($id ? 'id' : 'result');
		$attributes = [
			'property' => $property,
			'column' => $column,
			'javaType' => $javaType,
			'jdbcType' => $jdbcType,
			'typeHandler' => $typeHandler,
			'select' => $select,
			'fetchType' => $lazy === null ? null : ($lazy ? 'lazy' : 'eager'),
		];
		foreach ($attributes as $name => $value) {
			if ($value !== null) {
				$this->_attributes[$name] = $value;
			}
		}
	}

	/**
	 * @return string the element of the result map as XML.
	 */
	public function toXml(): string
	{
		$xml = '<' . $this->_element;
		foreach ($this->_attributes as $name => $value) {
			$xml .= ' ' . $name . '="' . htmlspecialchars($value, ENT_XML1 | ENT_QUOTES) . '"';
		}
		return $xml . '/>';
	}
}
