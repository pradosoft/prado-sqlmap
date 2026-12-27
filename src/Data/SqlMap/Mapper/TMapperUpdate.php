<?php

/**
 * TMapperUpdate class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Mapper;

/**
 * TMapperUpdate defines a mapped update statement on a method of a mapper interface.
 *
 * ```php
 * #[TMapperUpdate('UPDATE users SET name = #{name} WHERE id = #{id}')]
 * public function update(User $user): int;
 * ```
 *
 * {@see TMapperStatement} describes the arguments.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class TMapperUpdate extends TMapperStatement
{
	public const ELEMENT = 'update';
}
