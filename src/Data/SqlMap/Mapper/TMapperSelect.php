<?php

/**
 * TMapperSelect class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Mapper;

/**
 * TMapperSelect defines a mapped select statement on a method of a mapper interface.
 *
 * ```php
 * #[TMapperSelect('SELECT * FROM users WHERE id = #{id}', resultType: User::class)]
 * public function findById(int $id): ?User;
 * ```
 *
 * {@see TMapperStatement} describes the arguments.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class TMapperSelect extends TMapperStatement
{
	public const ELEMENT = 'select';
}
