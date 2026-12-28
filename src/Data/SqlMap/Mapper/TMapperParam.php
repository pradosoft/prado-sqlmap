<?php

/**
 * TMapperParam class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Mapper;

/**
 * TMapperParam class.
 *
 * TMapperParam is a parameter attribute of a mapper method that names the
 * argument in the statement, as the MyBatis `@Param` annotation does. A method
 * with a TMapperParam attribute passes its arguments to the statement as an
 * array, including a method with one parameter.
 *
 * ```php
 * #[TMapperSelect('SELECT * FROM users WHERE id IN <foreach ...>', resultType: User::class)]
 * public function findByIds(#[TMapperParam('ids')] array $userIds): array;
 * ```
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class TMapperParam
{
	private string $_name;

	/**
	 * @param string $name name of the argument in the statement.
	 */
	public function __construct(string $name)
	{
		$this->_name = $name;
	}

	/**
	 * @return string name of the argument in the statement.
	 */
	public function getName(): string
	{
		return $this->_name;
	}
}
