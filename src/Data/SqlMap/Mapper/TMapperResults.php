<?php

/**
 * TMapperResults class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Mapper;

/**
 * TMapperResults class.
 *
 * TMapperResults is a mapper method attribute that defines the result map of
 * the select statement of the method, as the MyBatis `@Results` annotation
 * does. The result map belongs to the namespace of the mapper. Its ID is the
 * `id` argument, or else the method name with the suffix `-results`. Another
 * statement uses it by that ID in its `resultMap` argument.
 *
 * The class of the result map is the `type` argument, or else the `resultType`
 * of the statement, or else the class that the method returns, or else `array`.
 *
 * ```php
 * #[TMapperSelect('SELECT user_id, user_name FROM users WHERE user_id = #{id}')]
 * #[TMapperResults([
 *     new TMapperResult('id', 'user_id', id: true),
 *     new TMapperResult('name', 'user_name'),
 *     new TMapperResult('roles', 'user_id', select: 'findRoles', many: true),
 * ])]
 * public function findById(int $id): ?User;
 * ```
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class TMapperResults
{
	/** @var TMapperResult[] */
	private array $_results;
	private ?string $_id;
	private ?string $_type;

	/**
	 * @param TMapperResult[] $results results of the result map.
	 * @param ?string $id ID of the result map.
	 * @param ?string $type class of the result objects.
	 */
	public function __construct(array $results, ?string $id = null, ?string $type = null)
	{
		$this->_results = $results;
		$this->_id = $id;
		$this->_type = $type;
	}

	/**
	 * @param string $method mapper method name.
	 * @return string ID of the result map.
	 */
	public function getId(string $method): string
	{
		return $this->_id ?? ($method . '-results');
	}

	/**
	 * @return ?string class of the result objects.
	 */
	public function getType(): ?string
	{
		return $this->_type;
	}

	/**
	 * @param string $method mapper method name.
	 * @param string $type class of the result objects.
	 * @return string the `<resultMap>` element as XML.
	 */
	public function toXml(string $method, string $type): string
	{
		$xml = '<resultMap id="' . htmlspecialchars($this->getId($method), ENT_XML1 | ENT_QUOTES)
			. '" type="' . htmlspecialchars($type, ENT_XML1 | ENT_QUOTES) . '">';
		// <id> elements come first, as in a MyBatis result map.
		foreach ([true, false] as $ids) {
			foreach ($this->_results as $result) {
				$element = $result->toXml();
				if ((strncmp($element, '<id ', 4) === 0) === $ids) {
					$xml .= $element;
				}
			}
		}
		return $xml . '</resultMap>';
	}
}
