<?php

/**
 * TInlineParameterMapParser class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Configuration;

use Prado\Data\SqlMap\DataMapper\TSqlMapUndefinedException;

/**
 * TInlineParameterMapParser class.
 *
 * The inline parameter map syntax lets you embed the property name,
 * the property type, the column type, and a null value replacement into a
 * parametrized SQL statement.
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
class TInlineParameterMapParser
{
	/**
	 * Regular expression for parsing inline parameter maps.
	 */
	public const PARAMETER_TOKEN_REGEXP = '/#([^#]+)#/';

	/**
	 * Regular expression for both inline parameter forms, `#{property}` and `#property#`.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public const INLINE_TOKEN_REGEXP = '/#\{([^}]*)\}|#([^#{][^#]*)#/';

	/**
	 * Parse the sql text for inline parameters.
	 *
	 * Both the MyBatis form `#{property}` and the iBATIS form `#property#` are
	 * replaced with `?`. The parameters are returned in the order they appear.
	 * @param string $sqlText sql text
	 * @param array $scope file and node details for exception message.
	 * @return array 'sql' and 'parameters' name value pairs.
	 */
	public function parse($sqlText, $scope)
	{
		$mappings = [];
		$sqlText = preg_replace_callback(
			self::INLINE_TOKEN_REGEXP,
			function ($matches) use (&$mappings, $scope) {
				$token = (isset($matches[2]) && $matches[2] !== '') ? $matches[2] : $matches[1];
				$mappings[] = $this->parseMapping($token, $scope);
				return '?';
			},
			$sqlText
		);
		return ['sql' => $sqlText, 'parameters' => $mappings];
	}

	/**
	 * Parse inline parameter with syntax as
	 * #propertyName,type=string,dbype=Varchar,nullValue=N/A,handler=string#
	 * or #{propertyName,javaType=string,jdbcType=VARCHAR,typeHandler=MyHandler}
	 * or #propertyName:dbType:nullValue#, where dbType and nullValue are optional.
	 * @param string $token parameter token
	 * @param array $scope file and node details for exception message.
	 */
	protected function parseMapping($token, $scope)
	{
		$mapping = new TParameterProperty();
		$properties = explode(',', $token);
		$name = explode(':', trim(array_shift($properties)), 3);
		$mapping->setProperty(trim($name[0]));
		if (isset($name[1]) && trim($name[1]) !== '') {
			$mapping->setDbType(trim($name[1]));
		}
		if (isset($name[2])) {
			$mapping->setNullValue(trim($name[2]));
		}
		foreach ($properties as $property) {
			$prop = explode('=', $property, 2);
			$name = trim($prop[0]);
			$value = trim($prop[1] ?? '');
			if (count($prop) === 2 && $mapping->canSetProperty($name)) {
				$mapping->{'set' . $name}($value);
			} else {
				throw new TSqlMapUndefinedException(
					'sqlmap_undefined_property_inline_map',
					$name,
					$scope['file'],
					$scope['node'],
					$token
				);
			}
		}
		return $mapping;
	}
}
