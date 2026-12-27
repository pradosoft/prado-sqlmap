<?php

/**
 * TDynamicSql class file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado-sqlmap
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Statements;

use Prado\Data\SqlMap\Configuration\TInlineParameterMapParser;
use Prado\Data\SqlMap\Configuration\TParameterMap;
use Prado\Data\SqlMap\Configuration\TSqlMapXmlMappingConfiguration;
use Prado\Data\SqlMap\Scripting\ISqlNode;
use Prado\Data\SqlMap\Scripting\TDynamicContext;

/**
 * TDynamicSql is the SQL text of a statement with dynamic SQL elements.
 *
 * A statement is dynamic when its body has an `<if>`, `<choose>`, `<trim>`,
 * `<where>`, `<set>`, `<foreach>`, or `<bind>` element, or a `${}` substitution.
 * TDynamicSql evaluates the {@see ISqlNode} tree of the statement against the
 * parameter object for each execution. The result is a {@see TPreparedStatement}
 * with the SQL text, the inline parameter map of that text, and the bindings of
 * the evaluation.
 *
 * A statement with a `parameterMap` attribute keeps that parameter map. Its
 * `?` placeholders bind in order.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
class TDynamicSql extends TStaticSql
{
	private ISqlNode $_rootNode;
	private string $_statementId;
	private bool $_inlineParameters;
	private string $_configFile;

	/**
	 * @param ISqlNode $rootNode root node of the statement body.
	 * @param string $statementId statement ID, for the parameter map ID and error messages.
	 * @param bool $inlineParameters whether the SQL text holds inline parameters.
	 * False for a statement with a `parameterMap` attribute.
	 * @param string $configFile mapping file name, for error messages.
	 */
	public function __construct(ISqlNode $rootNode, string $statementId, bool $inlineParameters = true, string $configFile = '')
	{
		$this->_rootNode = $rootNode;
		$this->_statementId = $statementId;
		$this->_inlineParameters = $inlineParameters;
		$this->_configFile = $configFile;
		parent::__construct();
	}

	/**
	 * @return ISqlNode root node of the statement body.
	 */
	public function getRootNode(): ISqlNode
	{
		return $this->_rootNode;
	}

	/**
	 * Evaluates the statement for a parameter object.
	 * @param mixed $parameter parameter object.
	 * @return TPreparedStatement prepared statement for the parameter object.
	 */
	public function getPreparedStatement($parameter = null)
	{
		return $this->createPreparedStatement($parameter);
	}

	/**
	 * Evaluates the statement for a parameter object.
	 * @param mixed $parameter parameter object.
	 * @param ?string $databaseId database id, available to expressions as `_databaseId`.
	 * @return TPreparedStatement prepared statement with the SQL text, the
	 * parameter map, and the bindings of the evaluation.
	 */
	public function createPreparedStatement($parameter = null, ?string $databaseId = null): TPreparedStatement
	{
		$context = new TDynamicContext($parameter, $databaseId);
		$this->_rootNode->apply($context);
		$sql = trim($context->getSql());

		$prepared = new TPreparedStatement();
		if ($this->_inlineParameters) {
			$sql = preg_replace(
				TSqlMapXmlMappingConfiguration::ESCAPED_INLINE_SYMBOL_REGEXP,
				TSqlMapXmlMappingConfiguration::INLINE_PLACEHOLDER,
				$sql
			);
			$parser = new TInlineParameterMapParser();
			$parsed = $parser->parse($sql, ['file' => $this->_configFile, 'node' => $this->_statementId]);
			$sql = str_replace(
				TSqlMapXmlMappingConfiguration::INLINE_PLACEHOLDER,
				TSqlMapXmlMappingConfiguration::INLINE_SYMBOL,
				$parsed['sql']
			);
			$map = new TParameterMap();
			$map->setID($this->_statementId . '-InLineParameterMap');
			foreach ($parsed['parameters'] as $property) {
				$map->addProperty($property);
				$prepared->getParameterNames()->add($property->getProperty());
			}
			$prepared->setParameterMap($map);
		}
		$prepared->setPreparedSql($sql);
		$prepared->setBindings($context->getBindings());
		return $prepared;
	}
}
