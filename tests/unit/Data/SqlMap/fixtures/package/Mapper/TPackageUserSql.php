<?php

namespace SqlMapPackageFixture\Mapper;

class TPackageUserSql
{
	public static function byName($parameter): string
	{
		$sql = 'SELECT user_id, user_name, active FROM users';
		if (($parameter['name'] ?? null) !== null) {
			$sql .= ' WHERE user_name = #{name}';
		}
		return $sql . ' ORDER BY user_id';
	}

	public function countAll(): string
	{
		return 'SELECT COUNT(*) FROM users';
	}
}
