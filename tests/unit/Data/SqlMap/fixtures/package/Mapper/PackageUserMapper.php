<?php

namespace SqlMapPackageFixture\Mapper;

use Prado\Data\SqlMap\Mapper\TMapperInsert;
use Prado\Data\SqlMap\Mapper\TMapperOptions;
use Prado\Data\SqlMap\Mapper\TMapperParam;
use Prado\Data\SqlMap\Mapper\TMapperResult;
use Prado\Data\SqlMap\Mapper\TMapperResults;
use Prado\Data\SqlMap\Mapper\TMapperSelect;
use SqlMapPackageFixture\Model\TPackageUser;

interface PackageUserMapper
{
	#[TMapperSelect('SELECT user_id, user_name, active FROM users WHERE user_id = #{id}')]
	#[TMapperResults([
		new TMapperResult('name', 'user_name'),
		new TMapperResult('id', 'user_id', id: true, javaType: 'int'),
		new TMapperResult('active', 'active', javaType: 'yesno'),
		new TMapperResult('roles', 'user_id', select: 'findRoles', many: true),
	], id: 'user')]
	public function findById(int $id): ?TPackageUser;

	#[TMapperSelect('SELECT role FROM roles WHERE user_id = #{value} ORDER BY role', resultType: 'string')]
	public function findRoles(int $userId): array;

	#[TMapperSelect(provider: [TPackageUserSql::class, 'byName'], resultMap: 'user')]
	public function findByName(#[TMapperParam('name')] ?string $userName): array;

	#[TMapperSelect(provider: [TPackageUserSql::class, 'countAll'], resultType: 'int')]
	public function countAll(): int;

	#[TMapperSelect('SELECT user_id, user_name FROM users WHERE user_id IN (#{first}, #{second}) ORDER BY user_id', resultType: 'array')]
	public function findPair(#[TMapperParam('first')] int $a, #[TMapperParam('second')] int $b): array;

	#[TMapperInsert('INSERT INTO users (user_name, active) VALUES (#{name}, #{active, javaType=yesno})')]
	#[TMapperOptions(useGeneratedKeys: true, keyProperty: 'id', timeout: 7, fetchSize: 10)]
	public function insert(TPackageUser $user): mixed;
}
