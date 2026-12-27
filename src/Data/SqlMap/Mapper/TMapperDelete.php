<?php

/**
 * TMapperDelete class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Mapper;

/**
 * TMapperDelete defines a mapped delete statement on a method of a mapper interface.
 *
 * ```php
 * #[TMapperDelete('DELETE FROM users WHERE id = #{id}')]
 * public function delete(int $id): int;
 * ```
 *
 * {@see TMapperStatement} describes the arguments.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class TMapperDelete extends TMapperStatement
{
	public const ELEMENT = 'delete';
}
