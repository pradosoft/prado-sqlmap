<?php

/**
 * TPropertyAccess class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\DataMapper;

/**
 * TPropertyAccess class provides dot notation stype property access and setting.
 *
 * Access object's properties (and subproperties) using dot path notation.
 * The following are equivalent.
 * ```php
 * echo $obj->property1;
 * echo $obj->getProperty1();
 * echo $obj['property1']; //$obj may be an array or object
 * echo TPropertyAccess($obj, 'property1');
 * ```
 *
 * Setting a property value.
 * ```php
 * $obj1->propert1 = 'hello';
 * $obj->setProperty('hello');
 * $obj['property1'] = 'hello'; //$obj may be an array or object
 * TPropertyAccess($obj, 'property1', 'hello');
 * ```
 *
 * Subproperties are supported using the dot notation. E.g.
 * ```php
 * echo $obj->property1->property2->property3
 * echo TPropertyAccess::get($obj, 'property1.property2.property3');
 * ```
 *
 * Each segment of the path is resolved by the type of the current value:
 * - array → the key, which must exist
 * - `\ArrayAccess` object → `offsetExists()` and `offsetGet()`
 * - other object → the `get`/`set` method, then the public property, then `__get`/`__set`
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
class TPropertyAccess
{
	/**
	 * Gets the property value.
	 * @param mixed $object object or path.
	 * @param string $path property path.
	 * @throws TInvalidPropertyException if property path is invalid.
	 * @return mixed property value.
	 */
	public static function get($object, $path)
	{
		if (!is_array($object) && !is_object($object)) {
			return $object;
		}
		$properties = self::splitPath($path);
		foreach ($properties as $prop) {
			if (is_array($object)) {
				if (array_key_exists($prop, $object)) {
					$object = $object[$prop];
				} else {
					throw new TInvalidPropertyException('sqlmap_invalid_property', $path);
				}
			} elseif ($object instanceof \ArrayAccess) {
				if ($object->offsetExists($prop)) {
					$object = $object->offsetGet($prop);
				} else {
					throw new TInvalidPropertyException('sqlmap_invalid_property', $path);
				}
			} elseif (is_object($object)) {
				$getter = 'get' . $prop;
				if (method_exists($object, $getter) && is_callable([$object, $getter])) {
					$object = $object->{$getter}();
				} elseif (in_array($prop, array_keys(get_object_vars($object)))) {
					$object = $object->{$prop};
				} elseif (method_exists($object, '__get') && is_callable([$object, '__get'])) {
					$object = $object->{$prop};
				} else {
					throw new TInvalidPropertyException('sqlmap_invalid_property', $path);
				}
			} else {
				throw new TInvalidPropertyException('sqlmap_invalid_property', $path);
			}
		}
		return $object;
	}

	/**
	 * Checks whether every segment of the property path resolves.
	 * @param mixed $object object or array
	 * @param string $path property path.
	 * @return bool true if property path is valid
	 */
	public static function has($object, $path)
	{
		if (!is_array($object) && !is_object($object)) {
			return false;
		}
		$properties = self::splitPath($path);
		foreach ($properties as $prop) {
			if (is_array($object)) {
				if (array_key_exists($prop, $object)) {
					$object = $object[$prop];
				} else {
					return false;
				}
			} elseif ($object instanceof \ArrayAccess) {
				if ($object->offsetExists($prop)) {
					$object = $object->offsetGet($prop);
				} else {
					return false;
				}
			} elseif (is_object($object)) {
				$getter = 'get' . $prop;
				if (method_exists($object, $getter) && is_callable([$object, $getter])) {
					$object = $object->{$getter}();
				} elseif (in_array($prop, array_keys(get_object_vars($object)))) {
					$object = $object->{$prop};
				} elseif ($object instanceof \Prado\TComponent && !$object->canGetProperty($prop)) {
					return false;
				} elseif (method_exists($object, '__get') && is_callable([$object, '__get'])) {
					$object = $object->{$prop};
				} else {
					return false;
				}
			} else {
				return false;
			}
		}
		return true;
	}

	/**
	 * Sets the property value.
	 * @param mixed $originalObject by reference, object or array
	 * @param string $path property path.
	 * @param mixed $value new property value.
	 * @throws TInvalidPropertyException if property path is invalid or the
	 * target is not an array or object.
	 */
	public static function set(&$originalObject, $path, $value)
	{
		$properties = self::splitPath($path);
		$prop = array_pop($properties);
		if (count($properties) > 0) {
			$object = self::get($originalObject, implode('.', $properties));
		} else {
			$object = &$originalObject;
		}

		if (is_array($object) || $object instanceof \ArrayAccess) {
			$object[$prop] = $value;
		} elseif (is_object($object)) {
			$setter = 'set' . $prop;
			if (method_exists($object, $setter) && is_callable([$object, $setter])) {
				$object->{$setter}($value);
			} else {
				$object->{$prop} = $value;
			}
		} else {
			throw new TInvalidPropertyException('sqlmap_invalid_property_type', $path);
		}
	}

	/**
	 * Splits a property path into its segments.
	 * A bracketed index is a segment: `orders[0].id` and `orders.0.id` are the
	 * same path, as are `map['key']` and `map.key`.
	 * @param string $path property path.
	 * @return string[] path segments.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected static function splitPath($path)
	{
		$path = (string) $path;
		if (strpos($path, '[') !== false) {
			$path = preg_replace('/\[\s*[\'"]?([^\]\'"]*)[\'"]?\s*\]/', '.$1', $path);
			$path = ltrim($path, '.');
		}
		return explode('.', $path);
	}
}
