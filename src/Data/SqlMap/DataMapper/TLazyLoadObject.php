<?php

/**
 * TLazyLoadObject class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\DataMapper;

use Prado\Data\SqlMap\Statements\IMappedStatement;

/**
 * TLazyLoadObject class.
 *
 * TLazyLoadObject creates the lazy object of a single-object association: a
 * result property with a `select` statement and `lazyLoad="true"` (or
 * `fetchType="lazy"`). The lazy object is an instance of the class of the
 * association. The select statement executes when code first reads or writes
 * a property of the object.
 *
 * {@see newInstance} returns null, and the association loads with its parent,
 * in these cases:
 *
 * | Condition | Reason |
 * |---|---|
 * | PHP before 8.4 | lazy objects are a PHP 8.4 feature |
 * | the class of the association is unknown | the lazy object needs a class |
 * | the class is abstract, an interface, an enum, or internal | PHP creates no lazy object of it |
 * | the result map of the select has a discriminator | the row selects the class |
 *
 * The class of the association is the `type` of the result property, or else
 * the result class of the select statement or of its result map.
 *
 * The parent sets the property to null without a lazy object when the key of
 * the association is null. A select that returns no row for a key that is not
 * null throws {@see TSqlMapExecutionException} when the object is first used.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TLazyLoadObject
{
	/**
	 * @return bool whether PHP creates lazy objects.
	 */
	public static function getIsSupported(): bool
	{
		return method_exists(\ReflectionClass::class, 'newLazyProxy');
	}

	/**
	 * Finds the class of the objects that a select statement returns.
	 * @param IMappedStatement $mappedStatement select statement of the association.
	 * @param ?string $type `type` of the result property.
	 * @return ?string class name, null when no lazy object can stand for the result.
	 */
	public static function getResultClass($mappedStatement, ?string $type = null): ?string
	{
		$manager = $mappedStatement->getManager();
		$statement = $mappedStatement->getStatement();
		$registry = $manager->getTypeHandlers();
		$resultMapName = (string) $statement->getResultMap();
		if ($resultMapName !== '') {
			$resultMap = $manager->getResultMap($resultMapName);
			if ($resultMap->getDiscriminator() !== null) {
				return null;
			}
			$type ??= $resultMap->getClass();
		} else {
			$type ??= $statement->getResultClass();
		}
		if ($type === null || $type === '') {
			return null;
		}
		$class = ltrim($registry->resolveTypeAlias((string) $type), '\\');
		if (!class_exists($class)) {
			return null;
		}
		$reflection = new \ReflectionClass($class);
		if ($reflection->isAbstract() || $reflection->isInternal() || $reflection->isEnum()) {
			return null;
		}
		return $class;
	}

	/**
	 * Creates the lazy object of an association.
	 * @param IMappedStatement $mappedStatement select statement of the association.
	 * @param mixed $parameter parameter of the select statement.
	 * @param ?string $type `type` of the result property.
	 * @return ?object the lazy object, null when the association loads with its parent.
	 */
	public static function newInstance($mappedStatement, $parameter, ?string $type = null): ?object
	{
		if (!self::getIsSupported() || ($class = self::getResultClass($mappedStatement, $type)) === null) {
			return null;
		}
		$loader = static function () use ($mappedStatement, $parameter, $class) {
			$connection = $mappedStatement->getManager()->getDbConnection();
			$object = $mappedStatement->executeQueryForObject($connection, $parameter, null);
			if (!is_object($object) || $object::class !== $class) {
				throw new TSqlMapExecutionException(
					'sqlmap_lazy_object_not_loaded',
					$mappedStatement->getID(),
					$class,
					get_debug_type($object)
				);
			}
			return $object;
		};
		// Called by name: the method exists from PHP 8.4.
		return call_user_func([new \ReflectionClass($class), 'newLazyProxy'], $loader);
	}

	/**
	 * @param mixed $object a value.
	 * @return bool whether the value is a lazy object that has not loaded.
	 */
	public static function getIsUninitialized($object): bool
	{
		return is_object($object) && self::getIsSupported() && call_user_func([new \ReflectionClass($object), 'isUninitializedLazyObject'], $object);
	}
}
