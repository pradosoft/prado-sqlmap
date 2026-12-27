<?php

/**
 * TConditionalTagSqlNode class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Scripting;

use Prado\Data\SqlMap\DataMapper\TPropertyAccess;
use Prado\TPropertyValue;

/**
 * TConditionalTagSqlNode is the node of an iBATIS dynamic SQL element.
 *
 * | Element | Applies its contents when |
 * |---|---|
 * | `<dynamic>` | always |
 * | `<isParameterPresent>`, `<isNotParameterPresent>` | the parameter object is, or is not, non-null |
 * | `<isPropertyAvailable>`, `<isNotPropertyAvailable>` | the parameter object has, or lacks, the property |
 * | `<isNull>`, `<isNotNull>` | the property value is, or is not, null |
 * | `<isEmpty>`, `<isNotEmpty>` | the property value is, or is not, null, an empty string, zero, or an empty collection |
 * | `<isEqual>`, `<isNotEqual>` | the property value equals, or differs from, the comparison value |
 * | `<isGreaterThan>`, `<isGreaterEqual>`, `<isLessThan>`, `<isLessEqual>` | the property value has that order relative to the comparison value |
 *
 * | Attribute | Effect |
 * |---|---|
 * | `property` | property path on the parameter object. Without it the parameter object is the value. |
 * | `compareValue` | literal comparison value |
 * | `compareProperty` | property path of the comparison value |
 * | `prepend` | text placed before the contents |
 * | `open`, `close` | text placed directly around the contents, after `prepend` |
 * | `removeFirstPrepend` | whether the first child that applies omits its `prepend`. True for `<dynamic>`. |
 *
 * The node appends nothing when its contents are empty.
 *
 * ```xml
 * <dynamic prepend="WHERE">
 *     <isNotNull prepend="AND" property="firstName">first_name = #firstName#</isNotNull>
 *     <isNotNull prepend="AND" property="lastName">last_name = #lastName#</isNotNull>
 * </dynamic>
 * ```
 *
 * MyBatis 3 replaces these elements with `<if>`, `<where>`, `<trim>`, and `<foreach>`.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TConditionalTagSqlNode implements ISqlNode
{
	/** Element names this node class handles, in lower case. */
	public const TAGS = [
		'dynamic', 'isparameterpresent', 'isnotparameterpresent', 'ispropertyavailable', 'isnotpropertyavailable',
		'isnull', 'isnotnull', 'isempty', 'isnotempty', 'isequal', 'isnotequal',
		'isgreaterthan', 'isgreaterequal', 'islessthan', 'islessequal',
	];

	private string $_tag;
	private ISqlNode $_contents;
	private string $_property;
	private ?string $_compareValue;
	private string $_compareProperty;
	private string $_prepend;
	private string $_open;
	private string $_close;
	private bool $_removeFirstPrepend;

	/**
	 * @param string $tag element name.
	 * @param ISqlNode $contents contents node.
	 * @param array<string, string> $attributes element attributes indexed by name.
	 */
	public function __construct(string $tag, ISqlNode $contents, array $attributes = [])
	{
		$attributes = array_change_key_case($attributes, CASE_LOWER);
		$this->_tag = strtolower($tag);
		$this->_contents = $contents;
		$this->_property = $attributes['property'] ?? '';
		$this->_compareValue = $attributes['comparevalue'] ?? null;
		$this->_compareProperty = $attributes['compareproperty'] ?? '';
		$this->_prepend = $attributes['prepend'] ?? '';
		$this->_open = $attributes['open'] ?? '';
		$this->_close = $attributes['close'] ?? '';
		$this->_removeFirstPrepend = isset($attributes['removefirstprepend'])
			? TPropertyValue::ensureBoolean($attributes['removefirstprepend'])
			: $this->_tag === 'dynamic';
	}

	/**
	 * @return string lower-case element name.
	 */
	public function getTag(): string
	{
		return $this->_tag;
	}

	/**
	 * @return string property path on the parameter object.
	 */
	public function getProperty(): string
	{
		return $this->_property;
	}

	/**
	 * @return ISqlNode contents node.
	 */
	public function getContents(): ISqlNode
	{
		return $this->_contents;
	}

	public function apply(TDynamicContext $context): bool
	{
		if (!$this->isCondition($context)) {
			return false;
		}
		// An element without a prepend passes the pending removal on to its children.
		$parentRemoves = $context->getRemoveFirstPrepend();
		$inherits = $parentRemoves && $this->_prepend === '';
		$context->setRemoveFirstPrepend($this->_removeFirstPrepend || $inherits);
		$context->pushBuffer();
		$this->applyContents($context);
		$sql = trim($context->popBuffer());
		if ($inherits && !$context->getRemoveFirstPrepend()) {
			$parentRemoves = false;
		}
		$context->setRemoveFirstPrepend($parentRemoves);
		if ($sql === '') {
			return true;
		}
		if ($this->_open !== '') {
			$sql = $this->_open . ' ' . $sql;
		}
		if ($this->_close !== '') {
			$sql .= ' ' . $this->_close;
		}
		if ($this->_prepend !== '') {
			if ($parentRemoves) {
				$context->setRemoveFirstPrepend(false);
			} else {
				$sql = $this->_prepend . ' ' . $sql;
			}
		}
		$context->appendSql($sql);
		return true;
	}

	/**
	 * Appends the SQL of the contents to the context.
	 * @param TDynamicContext $context evaluation context.
	 */
	protected function applyContents(TDynamicContext $context): void
	{
		$this->_contents->apply($context);
	}

	/**
	 * @param TDynamicContext $context evaluation context.
	 * @return bool whether the condition of the element holds.
	 */
	protected function isCondition(TDynamicContext $context): bool
	{
		$parameter = $context->getParameter();
		switch ($this->_tag) {
			case 'isparameterpresent':
				return $parameter !== null;
			case 'isnotparameterpresent':
				return $parameter === null;
			case 'ispropertyavailable':
				return TPropertyAccess::has($parameter, $this->_property);
			case 'isnotpropertyavailable':
				return !TPropertyAccess::has($parameter, $this->_property);
			case 'isnull':
				return $this->getValue($context, $this->_property) === null;
			case 'isnotnull':
				return $this->getValue($context, $this->_property) !== null;
			case 'isempty':
				return $this->isEmptyValue($this->getValue($context, $this->_property));
			case 'isnotempty':
				return !$this->isEmptyValue($this->getValue($context, $this->_property));
			case 'isequal':
				return $this->compare($context) === 0;
			case 'isnotequal':
				return $this->compare($context) !== 0;
			case 'isgreaterthan':
				return ($order = $this->compare($context)) !== null && $order > 0;
			case 'isgreaterequal':
				return ($order = $this->compare($context)) !== null && $order >= 0;
			case 'islessthan':
				return ($order = $this->compare($context)) !== null && $order < 0;
			case 'islessequal':
				return ($order = $this->compare($context)) !== null && $order <= 0;
		}
		return true;
	}

	/**
	 * Reads a property of the parameter object.
	 * @param TDynamicContext $context evaluation context.
	 * @param string $property property path.
	 * @return mixed the property value. The parameter object itself when the path
	 * is empty or the parameter object is a scalar. Null when the property is absent.
	 */
	protected function getValue(TDynamicContext $context, string $property): mixed
	{
		$parameter = $context->getParameter();
		if ($property === '' || (!is_array($parameter) && !is_object($parameter))) {
			return $parameter;
		}
		$root = preg_split('/[.\[]/', $property, 2)[0];
		if ($context->hasBinding($root)) {
			$bindings = $context->getBindings();
			return TPropertyAccess::has($bindings, $property) ? TPropertyAccess::get($bindings, $property) : null;
		}
		return TPropertyAccess::has($parameter, $property) ? TPropertyAccess::get($parameter, $property) : null;
	}

	/**
	 * @param mixed $value value to test.
	 * @return bool whether the value is null, an empty string, zero, or an empty collection.
	 */
	protected function isEmptyValue(mixed $value): bool
	{
		if ($value === null || $value === '' || $value === 0 || $value === 0.0) {
			return true;
		}
		return is_countable($value) && count($value) === 0;
	}

	/**
	 * Orders the property value relative to the comparison value.
	 * @param TDynamicContext $context evaluation context.
	 * @return ?int zero when the values are equal, negative or positive when the
	 * property value is less or greater, null when the values have no order.
	 */
	protected function compare(TDynamicContext $context): ?int
	{
		$value = $this->getValue($context, $this->_property);
		$other = $this->_compareProperty !== ''
			? $this->getValue($context, $this->_compareProperty)
			: $this->_compareValue;
		if (is_bool($value) && is_string($other)) {
			$other = TPropertyValue::ensureBoolean($other);
		}
		if (TExpressionEvaluator::isEqual($value, $other)) {
			return 0;
		}
		$order = TExpressionEvaluator::compare($value, $other);
		return $order === 0 ? null : $order;
	}
}
