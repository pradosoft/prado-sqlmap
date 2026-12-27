<?php

/**
 * TMapperInsert class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Mapper;

/**
 * TMapperInsert defines a mapped insert statement on a method of a mapper interface.
 *
 * ```php
 * #[TMapperInsert('INSERT INTO users (name) VALUES (#{name})', useGeneratedKeys: true, keyProperty: 'id')]
 * public function insert(User $user): mixed;
 * ```
 *
 * {@see TMapperStatement} describes the arguments.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class TMapperInsert extends TMapperStatement
{
	public const ELEMENT = 'insert';
}
