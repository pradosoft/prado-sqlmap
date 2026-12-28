<?php

/**
 * TProviderSqlNode class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Scripting;

use Prado\Data\SqlMap\DataMapper\TSqlMapExecutionException;

/**
 * TProviderSqlNode class.
 *
 * TProviderSqlNode is the SQL of a `<provider type="" method=""/>` element and
 * of the `provider` argument of a {@see \Prado\Data\SqlMap\Mapper\TMapperStatement}
 * attribute. It calls a method that builds the SQL text when the statement
 * executes, as a MyBatis SQL provider does.
 *
 * The method receives the parameter object and returns the SQL text. A static
 * method is called on the class. Any other method is called on a new instance
 * of the class. The SQL text holds `#{}` and `#property#` parameters. It does
 * not hold dynamic SQL elements, and `${}` in it is not replaced.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TProviderSqlNode implements ISqlNode
{
	private string $_type;
	private string $_method;

	/**
	 * @param string $type provider class name.
	 * @param string $method provider method name.
	 */
	public function __construct(string $type, string $method)
	{
		$this->_type = ltrim($type, '\\');
		$this->_method = $method;
	}

	/**
	 * @return string the provider class name.
	 */
	public function getType(): string
	{
		return $this->_type;
	}

	/**
	 * @return string the provider method name.
	 */
	public function getMethod(): string
	{
		return $this->_method;
	}

	/**
	 * Appends the SQL text of the provider method.
	 * @param TDynamicContext $context evaluation context.
	 * @throws TSqlMapExecutionException if the class has no such method or the method returns no text.
	 * @return bool true.
	 */
	public function apply(TDynamicContext $context): bool
	{
		if (!method_exists($this->_type, $this->_method)) {
			throw new TSqlMapExecutionException('sqlmap_provider_method_undefined', $this->_type, $this->_method);
		}
		$method = new \ReflectionMethod($this->_type, $this->_method);
		$target = $method->isStatic() ? null : new ($this->_type)();
		$sql = $method->invoke($target, $context->getParameter());
		if (!is_string($sql) && !$sql instanceof \Stringable) {
			throw new TSqlMapExecutionException('sqlmap_provider_method_undefined', $this->_type, $this->_method);
		}
		$context->appendSql((string) $sql);
		return true;
	}
}
