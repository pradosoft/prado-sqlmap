<?php

/**
 * TSqlMapXmlMappingConfiguration classes file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Configuration;

use Prado\Caching\TFileCacheDependency;
use Prado\Data\SqlMap\DataMapper\TPropertyAccess;
use Prado\Data\SqlMap\DataMapper\TSqlMapConfigurationException;
use Prado\Data\SqlMap\Scripting\TXmlScriptBuilder;
use Prado\Data\SqlMap\Statements\TCachingStatement;
use Prado\Data\SqlMap\Statements\TDeleteMappedStatement;
use Prado\Data\SqlMap\Statements\TDynamicSql;
use Prado\Data\SqlMap\Statements\TInsertMappedStatement;
use Prado\Data\SqlMap\Statements\TInsertOrIgnoreMappedStatement;
use Prado\Data\SqlMap\Statements\TMappedStatement;
use Prado\Data\SqlMap\Statements\TSimpleDynamicSql;
use Prado\Data\SqlMap\Statements\TStaticSql;
use Prado\Data\SqlMap\Statements\TUpdateMappedStatement;
use Prado\Data\SqlMap\Statements\TUpsertMappedStatement;
use Prado\Prado;

/**
 * TSqlMapXmlMappingConfiguration class
 *
 * TSqlMapXmlMappingConfiguration loads statements, result maps, and parameter maps from XML mapping files.
 *
 * This builder parses XML mapping files and registers them with the SqlMap manager.
 * It handles loading of resultMap, parameterMap, select, insert, insertOrIgnore, upsert, update,
 * delete, statement, and cacheModel elements from the XML configuration.
 *
 * The XML mapping file follows the IBATIS SQL Map format:
 * ```xml
 * <?xml version="1.0" encoding="UTF-8"?>
 * <sqlMap>
 *     <resultMap id="UserResult" class="UserRecord">
 *         <result property="userId" column="user_id"/>
 *         <result property="username" column="username"/>
 *     </resultMap>
 *
 *     <select id="GetUser" resultMap="UserResult">
 *         SELECT user_id, username FROM users WHERE user_id = #id#
 *     </select>
 *
 *     <insert id="InsertUser" parameterClass="UserRecord">
 *         INSERT INTO users (username) VALUES (#username#)
 *     </insert>
 *
 *     <insertOrIgnore id="InsertUserIgnore" parameterClass="UserRecord">
 *         INSERT OR IGNORE INTO users (username) VALUES (#username#)
 *     </insertOrIgnore>
 *
 *     <upsert id="UpsertUser" parameterClass="UserRecord">
 *         INSERT INTO users (user_id, username) VALUES (#userId#, #username#)
 *         ON CONFLICT (user_id) DO UPDATE SET username = #username#
 *     </upsert>
 *
 *     <update id="UpdateUser">
 *         UPDATE users SET username = #username# WHERE user_id = #userId#
 *     </update>
 *
 *     <delete id="DeleteUser">
 *         DELETE FROM users WHERE user_id = #id#
 *     </delete>
 * </sqlMap>
 * ```
 *
 * The configuration uses constants for parameter markers:
 * - {@see SIMPLE_MARK} ($) for literal value substitution
 * - {@see INLINE_SYMBOL} (#) for parameterized queries (used with parameter maps)
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
class TSqlMapXmlMappingConfiguration extends TSqlMapXmlConfigBuilder
{
	private $_xmlConfig;
	private $_configFile;
	private $_manager;

	private $_document;

	private $_FlushOnExecuteStatements = [];

	/** @var ?string namespace that qualifies the IDs this mapping file defines. */
	private $_namespace;

	/** @var ?string ID of the cache model of the `<cache>` or `<cache-ref>` element. */
	private $_mapperCacheId;

	/**
	 * Regular expressions for escaping simple/inline parameter symbols
	 */
	public const SIMPLE_MARK = '$';
	public const INLINE_SYMBOL = '#';
	public const ESCAPED_SIMPLE_MARK_REGEXP = '/\$\$/';
	public const ESCAPED_INLINE_SYMBOL_REGEXP = '/\#\#/';
	public const SIMPLE_PLACEHOLDER = '`!!`';
	public const INLINE_PLACEHOLDER = '`!!!`';

	/**
	 * @param TSqlMapXmlConfiguration $xmlConfig parent xml configuration.
	 */
	public function __construct(TSqlMapXmlConfiguration $xmlConfig)
	{
		$this->_xmlConfig = $xmlConfig;
		$this->_manager = $xmlConfig->getManager();
	}

	/**
	 * @return string the configured XML mapping file path.
	 */
	protected function getConfigFile()
	{
		return $this->_configFile;
	}

	/**
	 * Configures the XML mapping by loading and parsing the XML file.
	 *
	 * This method loads the XML mapping file and registers all defined elements
	 * with the SqlMap manager:
	 * - resultMap elements for mapping query results to objects
	 * - parameterMap elements for mapping input parameters
	 * - select, insert, insertOrIgnore, upsert, update, delete statements
	 * - statement elements for generic statements
	 * - procedure elements (not yet implemented)
	 * - cacheModel elements for query caching
	 *
	 * Cache dependencies are automatically registered for cache invalidation.
	 *
	 * @param string $filename xml mapping filename.
	 */
	public function configure($filename)
	{
		$this->_configFile = $filename;
		$this->configureDocument($this->loadXmlDocument($filename, $this->_xmlConfig), $filename);
	}

	/**
	 * Registers the elements of a parsed mapping document with the SqlMap manager.
	 * @param \SimpleXmlElement $document mapping document.
	 * @param ?string $filename file to register as a cache dependency, null for a
	 * document that does not come from a file.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function configureDocument($document, $filename = null)
	{
		$this->_document = $document;

		static $bCacheDependencies;
		if ($bCacheDependencies === null) {
			$bCacheDependencies = true;
		} //Prado::getApplication()->getMode() !== TApplicationMode::Performance;

		if ($bCacheDependencies && $filename !== null) {
			$this->_manager->getCacheDependencies()
				->getDependencies()
				->add(new TFileCacheDependency($filename));
		}

		$inlineMappers = $this->detachInlineMappers($document);

		$this->_namespace = $this->detectNamespace($document);

		foreach ($document->xpath('//typeAlias') as $node) {
			$this->_xmlConfig->registerTypeAlias($node);
		}

		foreach ($this->selectNodes('//sql') as $node) {
			$this->loadSqlFragment($node);
		}

		$this->loadMapperCache($document);

		foreach ($document->xpath('//resultMap') as $node) {
			$this->loadResultMap($node);
		}

		foreach ($document->xpath('//parameterMap') as $node) {
			$this->loadParameterMap($node);
		}

		foreach ($this->selectNodes('//statement') as $node) {
			$this->loadStatementTag($node);
		}

		foreach ($this->selectNodes('//select') as $node) {
			$this->loadSelectTag($node);
		}

		foreach ($this->selectNodes('//insert') as $node) {
			$this->loadInsertTag($node);
		}

		foreach ($this->selectNodes('//insertOrIgnore') as $node) {
			$this->loadInsertOrIgnoreTag($node);
		}

		foreach ($this->selectNodes('//upsert') as $node) {
			$this->loadUpsertTag($node);
		}

		foreach ($this->selectNodes('//update') as $node) {
			$this->loadUpdateTag($node);
		}

		foreach ($this->selectNodes('//delete') as $node) {
			$this->loadDeleteTag($node);
		}

		foreach ($this->selectNodes('//procedure') as $node) {
			$this->loadProcedureTag($node);
		}

		foreach ($document->xpath('//cacheModel') as $node) {
			$this->loadCacheModel($node);
		}

		$this->registerCacheTriggers();

		foreach ($inlineMappers as $mapper) {
			$mapping = new self($this->_xmlConfig);
			$mapping->setConfigFile($this->_configFile);
			$mapping->configureDocument($mapper);
		}
	}

	/**
	 * Removes each `<mapper namespace="">` element with content from the
	 * `<mappers>` element of a document. Each removed element is a mapping
	 * document of its own, whose namespace qualifies the IDs it defines.
	 * @param \SimpleXmlElement $document mapping document.
	 * @return \SimpleXmlElement[] the removed mappers, each as a document.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function detachInlineMappers($document)
	{
		$mappers = [];
		foreach ($document->xpath('//mappers/mapper[@namespace]') as $node) {
			if ($node->count() === 0) {
				continue;
			}
			$mappers[] = simplexml_load_string($node->asXML());
			$element = dom_import_simplexml($node);
			$element->parentNode->removeChild($element);
		}
		return $mappers;
	}

	/**
	 * @param string $value name that identifies this mapping in error messages,
	 * for a document that does not come from a file.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setConfigFile($value)
	{
		$this->_configFile = $value;
	}

	/**
	 * @return ?string the namespace that qualifies the IDs this mapping file defines.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getNamespace()
	{
		return $this->_namespace;
	}

	/**
	 * Determines the namespace of a mapping document.
	 * A `<mapper namespace="">` root has a namespace. A `<sqlMap namespace="">`
	 * root has one when the `useStatementNamespaces` setting is true. Otherwise
	 * the manager records the namespace as unqualified, and `namespace.name`
	 * resolves to the ID `name`.
	 * @param \SimpleXmlElement $document mapping document.
	 * @return ?string namespace, null when the IDs of the document are not qualified.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function detectNamespace($document)
	{
		$namespace = (string) $document['namespace'];
		if ($namespace === '') {
			return null;
		}
		if (strtolower($document->getName()) === 'mapper' || $this->_manager->getSetting('useStatementNamespaces')) {
			return $namespace;
		}
		$this->_manager->addUnqualifiedNamespace($namespace);
		return null;
	}

	/**
	 * Qualifies a name with the namespace of this mapping file.
	 * @param ?string $name ID or reference.
	 * @return ?string `namespace.name`. The name is unchanged when the mapping
	 * file has no namespace, or the name is empty or contains a `.`.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function qualify($name)
	{
		if ($this->_namespace === null || $name === null || $name === '' || strpos($name, '.') !== false) {
			return $name;
		}
		return $this->_namespace . '.' . $name;
	}

	/**
	 * @param \SimpleXmlElement $node element.
	 * @return string value of the `id` attribute, whose name matches without regard to case.
	 */
	private function getNodeId($node)
	{
		foreach ($node->attributes() as $name => $value) {
			if (strtolower($name) === 'id') {
				return (string) $value;
			}
		}
		return '';
	}

	/**
	 * Selects the elements of an XPath query that apply to the database of the manager.
	 *
	 * | Element | Selected when |
	 * |---|---|
	 * | has a `databaseId` attribute | the attribute equals {@see \Prado\Data\SqlMap\TSqlMapManager::getDatabaseId()} |
	 * | has no `databaseId` attribute | no selected element with a `databaseId` has the same `id` |
	 *
	 * @param string $xpath XPath query on the mapping document.
	 * @return \SimpleXmlElement[] selected elements in document order.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function selectNodes($xpath)
	{
		$nodes = $this->_document->xpath($xpath);
		$specific = [];
		$hasDatabaseId = false;
		foreach ($nodes as $node) {
			if (isset($node['databaseId'])) {
				$hasDatabaseId = true;
				break;
			}
		}
		if (!$hasDatabaseId) {
			return $nodes;
		}
		$databaseId = $this->_manager->getDatabaseId();
		foreach ($nodes as $node) {
			if (isset($node['databaseId']) && (string) $node['databaseId'] === $databaseId) {
				$specific[$this->getNodeId($node)] = true;
			}
		}
		$selected = [];
		foreach ($nodes as $node) {
			if (isset($node['databaseId'])) {
				if ((string) $node['databaseId'] === $databaseId) {
					$selected[] = $node;
				}
			} elseif (!isset($specific[$this->getNodeId($node)])) {
				$selected[] = $node;
			}
		}
		return $selected;
	}

	/**
	 * Registers a `<sql id="">` fragment for `<include refid="">` elements.
	 * @param \SimpleXmlElement $node sql node.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function loadSqlFragment($node)
	{
		$id = $this->getNodeId($node);
		if ($id === '') {
			throw new TSqlMapConfigurationException('sqlmap_sql_fragment_id_required', $this->_configFile);
		}
		$this->_xmlConfig->addSqlFragment($this->qualify($id), dom_import_simplexml($node));
	}

	/**
	 * Loads the `<cache>` or `<cache-ref>` element of a mapper.
	 *
	 * `<cache>` defines a cache model whose ID is the namespace of the mapper.
	 * Every select statement of the mapper reads from it and every insert, update,
	 * and delete statement of the mapper flushes it. The `useCache` and `flushCache`
	 * statement attributes turn that off for one statement.
	 *
	 * | Attribute | Effect |
	 * |---|---|
	 * | `eviction` | `LRU` (default) or `FIFO` |
	 * | `size` | maximum number of entries |
	 * | `flushInterval` | milliseconds an entry lives; rounded up to seconds |
	 * | `type` | a cache type of {@see TSqlMapCacheModel::registerCacheType()}, in place of `eviction` |
	 *
	 * `<cache-ref namespace="">` uses the cache of another mapper.
	 * @param \SimpleXmlElement $document mapping document.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function loadMapperCache($document)
	{
		$this->_mapperCacheId = null;
		if (!$this->_manager->getSetting('cacheEnabled')) {
			return;
		}
		foreach ($document->xpath('/*/cache-ref') as $node) {
			$this->_mapperCacheId = (string) $node['namespace'];
		}
		foreach ($document->xpath('/*/cache') as $node) {
			if ($this->_namespace === null) {
				throw new TSqlMapConfigurationException('sqlmap_cache_requires_namespace', $this->_configFile);
			}
			$cacheModel = new TSqlMapCacheModel();
			$cacheModel->setID($this->_namespace);
			if (isset($node['type'])) {
				$cacheModel->setImplementation((string) $node['type']);
			} else {
				$cacheModel->setImplementation(strtoupper((string) $node['eviction']) === 'FIFO' ? TSqlMapCacheTypes::FIFO : TSqlMapCacheTypes::LRU);
			}
			$cache = Prado::createComponent($cacheModel->getImplementationClass(), $cacheModel);
			if (isset($node['size']) && TPropertyAccess::has($cache, 'CacheSize')) {
				TPropertyAccess::set($cache, 'CacheSize', (int) (string) $node['size']);
			}
			foreach ($node->xpath('property') as $propertyNode) {
				$name = (string) $propertyNode['name'];
				if ($name !== '' && TPropertyAccess::has($cache, $name)) {
					TPropertyAccess::set($cache, $name, (string) $propertyNode['value']);
				}
			}
			if (isset($node['flushInterval'])) {
				$cacheModel->setFlushInterval((int) ceil(((int) (string) $node['flushInterval']) / 1000));
			}
			$cacheModel->initialize($cache);
			$this->_manager->addCacheModel($cacheModel);
			$this->_mapperCacheId = $this->_namespace;
		}
	}

	/**
	 * Assigns the cache of the mapper to a statement without a `cacheModel` attribute.
	 * @param TSqlMapStatement $statement statement.
	 * @param bool $isSelect whether the statement is a select statement.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function applyMapperCache($statement, $isSelect)
	{
		if ($this->_mapperCacheId === null || (string) $statement->getCacheModel() !== '') {
			return;
		}
		$enabled = $isSelect ? $statement->getUseCache() : $statement->getFlushCache();
		if ($enabled !== false) {
			$statement->setCacheModel($this->_mapperCacheId);
		}
	}

	/**
	 * Sets the properties of a statement from its node and qualifies its ID and
	 * its result map and parameter map references with the namespace.
	 * @param TSqlMapStatement $statement statement.
	 * @param \SimpleXmlElement $node statement node.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function initStatement($statement, $node)
	{
		$this->setObjectPropFromNode($statement, $node);
		if ($this->_namespace !== null) {
			$statement->setID($this->qualify($statement->getID()));
			$statement->setResultMap($this->qualify($statement->getResultMap()));
			$statement->setParameterMap($this->qualify($statement->getParameterMap()));
		}
	}

	/**
	 * Copies a statement node and replaces its `<include>` elements with the
	 * contents of the `<sql>` fragments they name.
	 *
	 * An `<include>` may declare `<property name="" value="">` children. Each
	 * `${name}` in the text and attributes of the included fragment is replaced
	 * with the property value.
	 * @param \SimpleXmlElement $node statement node.
	 * @return \DOMElement copy of the node without `<include>` elements.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function expandIncludes($node)
	{
		$element = dom_import_simplexml($node)->cloneNode(true);
		$this->applyIncludes($element, [], []);
		return $element;
	}

	/**
	 * @param \DOMElement $element element whose descendants are expanded.
	 * @param array<string, string> $variables include property values indexed by name.
	 * @param string[] $stack IDs of the fragments being expanded, to detect a cycle.
	 */
	private function applyIncludes(\DOMElement $element, array $variables, array $stack)
	{
		if ($variables) {
			foreach (iterator_to_array($element->attributes) as $attribute) {
				$element->setAttribute($attribute->nodeName, $this->substituteVariables($attribute->nodeValue, $variables));
			}
		}
		foreach (iterator_to_array($element->childNodes) as $child) {
			if ($child instanceof \DOMText) {
				if ($variables) {
					$child->data = $this->substituteVariables($child->data, $variables);
				}
			} elseif ($child instanceof \DOMElement) {
				if ($child->localName !== 'include') {
					$this->applyIncludes($child, $variables, $stack);
					continue;
				}
				$refid = $this->substituteVariables($child->getAttribute('refid'), $variables);
				$id = $this->qualify($refid);
				$fragment = $this->_xmlConfig->getSqlFragment($id) ?? $this->_xmlConfig->getSqlFragment($refid);
				if ($fragment === null || in_array($id, $stack, true)) {
					throw new TSqlMapConfigurationException(
						$fragment === null ? 'sqlmap_unable_to_find_sql_fragment' : 'sqlmap_sql_fragment_cycle',
						$refid,
						$this->_configFile
					);
				}
				$included = $variables;
				foreach ($child->childNodes as $propertyNode) {
					if ($propertyNode instanceof \DOMElement && $propertyNode->localName === 'property') {
						$included[$propertyNode->getAttribute('name')] = $this->substituteVariables($propertyNode->getAttribute('value'), $variables);
					}
				}
				// importNode() returns the node itself for a node of the same document.
				$copy = $fragment->cloneNode(true);
				if ($copy->ownerDocument !== $element->ownerDocument) {
					$copy = $element->ownerDocument->importNode($copy, true);
				}
				$this->applyIncludes($copy, $included, array_merge($stack, [$id]));
				foreach (iterator_to_array($copy->childNodes) as $includedNode) {
					$element->insertBefore($includedNode, $child);
				}
				$element->removeChild($child);
			}
		}
	}

	/**
	 * @param string $text text with `${name}` placeholders.
	 * @param array<string, string> $variables values indexed by name.
	 * @return string text with the placeholders of known names replaced.
	 */
	private function substituteVariables($text, array $variables)
	{
		if (!$variables || strpos($text, '${') === false) {
			return $text;
		}
		return preg_replace_callback(
			'/\$\{\s*([^}\s]+)\s*\}/',
			fn ($m) => array_key_exists($m[1], $variables) ? $variables[$m[1]] : $m[0],
			$text
		);
	}

	/**
	 * Loads the result map from XML node.
	 * Handles inheritance from parent resultMaps if specified.
	 * @param \SimpleXmlElement $node result map node.
	 */
	protected function loadResultMap($node)
	{
		$id = $this->qualify($this->getNodeId($node));
		if ($id !== '' && $this->_manager->getResultMaps()->contains($id)) {
			return;
		}
		$resultMap = $this->createResultMap($node);

		//find extended result map.
		$extendMap = $resultMap->getExtends();
		if ($extendMap !== null && strlen($extendMap) > 0) {
			$qualified = $this->qualify($extendMap);
			if ($this->_manager->resolveResultMapName($qualified) === null) {
				$extendNode = $this->getElementByIdValue($this->_document, 'resultMap', $extendMap);
				if ($extendNode !== null) {
					$this->loadResultMap($extendNode);
				}
			}

			if ($this->_manager->resolveResultMapName($qualified) === null) {
				throw new TSqlMapConfigurationException(
					'sqlmap_unable_to_find_parent_result_map',
					$node,
					$this->_configFile,
					$extendMap
				);
			}

			$superMap = $this->_manager->getResultMap($qualified);
			// Parent results come first; a result of this map replaces the parent result of the same property.
			$columns = $resultMap->getColumns();
			$own = $columns->toArray();
			$columns->clear();
			$columns->mergeWith($superMap->getColumns());
			$columns->mergeWith($own);
			if (count($resultMap->getConstructorArgs()) === 0) {
				foreach ($superMap->getConstructorArgs() as $argument) {
					$resultMap->addConstructorArg($argument);
				}
			}
		}
		$this->initGroupBy($resultMap);

		//add the result map
		if (!$this->_manager->getResultMaps()->contains($resultMap->getID())) {
			$this->_manager->addResultMap($resultMap);
		}
	}

	/**
	 * Create a new result map and its associated result properties,
	 * disciminiator and sub maps.
	 *
	 * | Child element | Result |
	 * |---|---|
	 * | `<constructor>` with `<idArg>` and `<arg>` | constructor arguments |
	 * | `<id>` | result property that identifies the object |
	 * | `<result>` | result property |
	 * | `<association>` | property that holds one nested object |
	 * | `<collection>` | property that holds a list of nested objects |
	 * | `<discriminator>` with `<case>`, or with sibling `<subMap>` | discriminator |
	 *
	 * @param \SimpleXmlElement $node result map node
	 * @param ?string $id ID of a nested result map. Null reads the ID and the
	 * other result map attributes from the node.
	 * @param ?string $class class of a nested result map.
	 * @return TResultMap SqlMap result mapping.
	 */
	protected function createResultMap($node, $id = null, $class = null)
	{
		$resultMap = new TResultMap();
		if ($id === null) {
			$this->setObjectPropFromNode($resultMap, $node);
			$resultMap->setID($this->qualify($resultMap->getID()));
		} else {
			$resultMap->setID($id);
			$resultMap->setClass($class);
			if (isset($node['autoMapping'])) {
				$resultMap->setAutoMapping((string) $node['autoMapping']);
			}
		}

		foreach ($node->children() as $child) {
			switch ($child->getName()) {
				case 'constructor':
					foreach ($child->children() as $argument) {
						$property = new TResultProperty($resultMap);
						$this->setObjectPropFromNode($property, $argument, ['name']);
						$property->setProperty(isset($argument['name']) ? (string) $argument['name'] : null);
						$property->setIsId($argument->getName() === 'idArg');
						$resultMap->addConstructorArg($property);
					}
					break;
				case 'id':
				case 'result':
					$property = new TResultProperty($resultMap);
					$this->setObjectPropFromNode($property, $child);
					$property->setResultMapping($this->qualify($property->getResultMapping()));
					$property->setSelect($this->qualify($property->getSelect()));
					if ($child->getName() === 'id') {
						$property->setIsId(true);
					}
					$resultMap->addResultProperty($property);
					break;
				case 'association':
				case 'collection':
					$resultMap->addResultProperty(
						$this->createNestedResultProperty($resultMap, $child, $child->getName() === 'collection')
					);
					break;
			}
		}

		//create the discriminator
		$discriminator = null;
		if (isset($node->discriminator)) {
			$discriminator = new TDiscriminator();
			$this->setObjectPropFromNode($discriminator, $node->discriminator);
			$discriminator->initMapping($resultMap);
			foreach ($node->discriminator->xpath('case') as $caseNode) {
				$discriminator->addSubMap($this->createDiscriminatorCase($resultMap, $caseNode));
			}
		}

		foreach ($node->xpath('subMap | discriminator/subMap') as $subMapNode) {
			if ($discriminator === null) {
				throw new TSqlMapConfigurationException(
					'sqlmap_undefined_discriminator',
					$node,
					$this->_configFile,
					$subMapNode
				);
			}
			$subMap = new TSubMap();
			$this->setObjectPropFromNode($subMap, $subMapNode);
			$subMap->setResultMapping($this->qualify($subMap->getResultMapping()));
			$discriminator->addSubMap($subMap);
		}

		if ($discriminator !== null) {
			$resultMap->setDiscriminator($discriminator);
		}

		return $resultMap;
	}

	/**
	 * Creates the result property of an `<association>` or `<collection>` element.
	 *
	 * | Element form | Result |
	 * |---|---|
	 * | `resultMap` attribute | the named result map fills the property from the same row |
	 * | child elements | a nested result map with the ID `parentId-property` fills the property from the same row |
	 * | `select` attribute | the named statement fills the property, with the `column` value as its parameter |
	 *
	 * The class of a nested result map is the `javaType` of an association and the
	 * `ofType` of a collection. A nested result map without a class produces an array.
	 * @param TResultMap $resultMap result map that owns the property.
	 * @param \SimpleXmlElement $node association or collection node.
	 * @param bool $isCollection whether the node is a `<collection>`.
	 * @return TResultProperty result property.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function createNestedResultProperty($resultMap, $node, $isCollection)
	{
		$property = new TResultProperty($resultMap);
		$this->setObjectPropFromNode(
			$property,
			$node,
			['javaType', 'ofType', 'resultMap', 'autoMapping', 'foreignColumn', 'resultSet']
		);
		$property->setSelect($this->qualify($property->getSelect()));
		$property->setIsCollection($isCollection);

		$javaType = (string) $node['javaType'];
		$nestedClass = $isCollection ? (string) $node['ofType'] : $javaType;
		if ($isCollection && $javaType !== '') {
			$type = $this->_manager->getTypeHandlers()->resolveTypeAlias($javaType);
			if (strtolower($type) === 'array' || is_a($type, \ArrayAccess::class, true)) {
				$property->setType($type);
			} elseif ($nestedClass === '') {
				$nestedClass = $javaType;
			}
		}

		if (isset($node['resultMap'])) {
			$property->setResultMapping($this->qualify((string) $node['resultMap']));
		} elseif (count($node->children()) > 0) {
			$nestedId = $resultMap->getID() . '-' . $property->getProperty();
			if (!$this->_manager->getResultMaps()->contains($nestedId)) {
				$nestedMap = $this->createResultMap($node, $nestedId, $nestedClass);
				$this->initGroupBy($nestedMap);
				$this->_manager->addResultMap($nestedMap);
			}
			$property->setResultMapping($nestedId);
		} elseif (!$isCollection && $javaType !== '' && (string) $property->getSelect() === '') {
			$property->setType($javaType);
		}
		return $property;
	}

	/**
	 * Creates the sub map of a discriminator `<case>` element.
	 * A case with a `resultMap` attribute selects that result map. A case with
	 * child elements defines a result map with the ID `parentId-case-value`, which
	 * has the result properties of the parent and its own. Its class is the
	 * `resultType` attribute of the case, or the class of the parent.
	 * @param TResultMap $resultMap result map that owns the discriminator.
	 * @param \SimpleXmlElement $node case node.
	 * @return TSubMap sub map.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function createDiscriminatorCase($resultMap, $node)
	{
		$subMap = new TSubMap();
		$subMap->setValue((string) $node['value']);
		if (isset($node['resultMap'])) {
			$subMap->setResultMapping($this->qualify((string) $node['resultMap']));
			return $subMap;
		}
		$caseId = $resultMap->getID() . '-case-' . $subMap->getValue();
		if (!$this->_manager->getResultMaps()->contains($caseId)) {
			$class = isset($node['resultType']) ? (string) $node['resultType'] : $resultMap->getClass();
			$caseMap = $this->createResultMap($node, $caseId, $class);
			foreach ($resultMap->getColumns() as $name => $property) {
				if (!$caseMap->getColumns()->contains($name)) {
					$caseMap->addResultProperty($property);
				}
			}
			if (count($caseMap->getConstructorArgs()) === 0) {
				foreach ($resultMap->getConstructorArgs() as $argument) {
					$caseMap->addConstructorArg($argument);
				}
			}
			$caseMap->setGroupBy($resultMap->getGroupBy());
			$this->initGroupBy($caseMap);
			$this->_manager->addResultMap($caseMap);
		}
		$subMap->setResultMapping($caseId);
		return $subMap;
	}

	/**
	 * Sets the `groupBy` of a result map that has a joined `<collection>` and no
	 * `groupBy` attribute. The rows of one result object share the values of the
	 * `<id>` columns. A result map without `<id>` elements groups by all of its
	 * plain result columns.
	 * @param TResultMap $resultMap result map.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function initGroupBy($resultMap)
	{
		if ((string) $resultMap->getGroupBy() !== '') {
			return;
		}
		$hasJoinedCollection = false;
		$columns = [];
		foreach ($resultMap->getColumns() as $property) {
			if ((string) $property->getResultMapping() !== '') {
				$hasJoinedCollection = $hasJoinedCollection || $property->getIsCollection();
			} elseif ((string) $property->getSelect() === '' && (string) $property->getColumn() !== '') {
				$columns[] = $property->getColumn();
			}
		}
		if ($hasJoinedCollection) {
			$idColumns = $resultMap->getIdColumns();
			$resultMap->setGroupBy(implode(',', $idColumns ?: $columns));
		}
	}

	/**
	 * Loads parameter map from XML node.
	 * Handles inheritance from parent parameterMaps if specified.
	 * @param \SimpleXmlElement $node parameter map node.
	 */
	protected function loadParameterMap($node)
	{
		$id = $this->qualify($this->getNodeId($node));
		if ($this->_namespace !== null && $this->_manager->getParameterMaps()->contains($id)) {
			return;
		}
		$parameterMap = $this->createParameterMap($node);
		$parameterMap->setID($this->qualify($parameterMap->getID()));
		$extendMap = $parameterMap->getExtends();
		if ($extendMap !== null && strlen($extendMap) > 0) {
			$qualified = $this->qualify($extendMap);
			if ($this->_manager->resolveParameterMapName($qualified) === null) {
				$extendNode = $this->getElementByIdValue($this->_document, 'parameterMap', $extendMap);
				if ($extendNode !== null) {
					$this->loadParameterMap($extendNode);
				}
			}

			if ($this->_manager->resolveParameterMapName($qualified) === null) {
				throw new TSqlMapConfigurationException(
					'sqlmap_unable_to_find_parent_parameter_map',
					$node,
					$this->_configFile,
					$extendMap
				);
			}
			$superMap = $this->_manager->getParameterMap($qualified);
			$index = 0;
			foreach ($superMap->getPropertyNames() as $propertyName) {
				$parameterMap->insertProperty($index++, $superMap->getProperty($propertyName));
			}
		}
		$this->_manager->addParameterMap($parameterMap);
	}

	/**
	 * Create a new parameter map from xml node.
	 * @param \SimpleXmlElement $node parameter map node.
	 * @return TParameterMap new parameter mapping.
	 */
	protected function createParameterMap($node)
	{
		$parameterMap = new TParameterMap();
		$this->setObjectPropFromNode($parameterMap, $node);
		foreach ($node->parameter as $parameter) {
			$property = new TParameterProperty();
			$this->setObjectPropFromNode($property, $parameter);
			$parameterMap->addProperty($property);
		}
		return $parameterMap;
	}

	/**
	 * Loads generic statement mapping from XML configuration file.
	 * Processes SQL text, handles inheritance, applies inline parameters.
	 * @param \SimpleXmlElement $node statement node.
	 */
	protected function loadStatementTag($node)
	{
		$statement = new TSqlMapStatement();
		$this->initStatement($statement, $node);
		$this->processSqlStatement($statement, $node);
		$mappedStatement = new TMappedStatement($this->_manager, $statement);
		$this->_manager->addMappedStatement($mappedStatement);
	}

	/**
	 * Load extended SQL statements if application. Replaces `<include>` elements
	 * with their `<sql>` fragments. A body with dynamic SQL elements or a `${}`
	 * substitution becomes a {@see TDynamicSql}. Any other body is static text,
	 * from which the inline parameter map is extracted.
	 * @param TSqlMapStatement $statement mapped statement.
	 * @param \SimpleXmlElement $node statement node.
	 */
	protected function processSqlStatement($statement, $node)
	{
		$elements = [];
		$extend = $statement->getExtends();
		if ($extend !== null && strlen($extend) > 0) {
			$superNode = $this->getElementByIdValue($this->_document, '*', $extend);
			if ($superNode !== null) {
				$elements[] = $this->expandIncludes($superNode);
			} else {
				throw new TSqlMapConfigurationException(
					'sqlmap_unable_to_find_parent_sql',
					$extend,
					$this->_configFile,
					$node
				);
			}
		}
		$elements[] = $this->expandIncludes($node);
		$builder = new TXmlScriptBuilder((string) $this->_configFile);
		$rootNode = $builder->build(...$elements);
		$statement->initialize($this->_manager);
		if ($builder->getIsDynamic()) {
			$statement->setSqlText(new TDynamicSql(
				$rootNode,
				(string) $statement->getID(),
				$statement->parameterMap() === null,
				(string) $this->_configFile
			));
		} else {
			$this->applyInlineParameterMap($statement, $builder->getStaticText(), $node);
		}
	}

	/**
	 * Extract inline parameter maps.
	 * @param TSqlMapStatement $statement statement object.
	 * @param string $sqlStatement sql text
	 * @param \SimpleXmlElement $node statement node.
	 */
	protected function applyInlineParameterMap($statement, $sqlStatement, $node)
	{
		$scope['file'] = $this->_configFile;
		$scope['node'] = $node;

		$sqlStatement = preg_replace(self::ESCAPED_INLINE_SYMBOL_REGEXP, self::INLINE_PLACEHOLDER, $sqlStatement);
		if ($statement->parameterMap() === null) {
			// Build a Parametermap with the inline parameters.
			// if they exist. Then delete inline infos from sqltext.
			$parameterParser = new TInlineParameterMapParser();
			$sqlText = $parameterParser->parse($sqlStatement, $scope);
			if (count($sqlText['parameters']) > 0) {
				$map = new TParameterMap();
				$map->setID($statement->getID() . '-InLineParameterMap');
				$statement->setInlineParameterMap($map);
				foreach ($sqlText['parameters'] as $property) {
					$map->addProperty($property);
				}
			}
			$sqlStatement = $sqlText['sql'];
		}
		$sqlStatement = preg_replace('/' . self::INLINE_PLACEHOLDER . '/', self::INLINE_SYMBOL, $sqlStatement);

		$this->prepareSql($statement, $sqlStatement, $node);
	}

	/**
	 * Prepare the sql text (may extend to dynamic sql).
	 * @param TSqlMapStatement $statement mapped statement.
	 * @param string $sqlStatement sql text.
	 * @param \SimpleXmlElement $node statement node.
	 * @todo Extend to dynamic sql.
	 */
	protected function prepareSql($statement, $sqlStatement, $node)
	{
		$simpleDynamic = new TSimpleDynamicParser();
		$sqlStatement = preg_replace(self::ESCAPED_SIMPLE_MARK_REGEXP, self::SIMPLE_PLACEHOLDER, $sqlStatement);
		$dynamics = $simpleDynamic->parse($sqlStatement);
		if (count($dynamics['parameters']) > 0) {
			$sql = new TSimpleDynamicSql($dynamics['parameters']);
			$sqlStatement = $dynamics['sql'];
		} else {
			$sql = new TStaticSql();
		}
		$sqlStatement = preg_replace('/' . self::SIMPLE_PLACEHOLDER . '/', self::SIMPLE_MARK, $sqlStatement);
		$sql->buildPreparedStatement($statement, $sqlStatement);
		$statement->setSqlText($sql);
	}

	/**
	 * Loads select statement from XML mapping.
	 * Supports optional cacheModel for query caching.
	 * @param \SimpleXmlElement $node select node.
	 */
	protected function loadSelectTag($node)
	{
		$select = new TSqlMapSelect();
		$this->initStatement($select, $node);
		$this->applyMapperCache($select, true);
		$this->processSqlStatement($select, $node);
		$mappedStatement = new TMappedStatement($this->_manager, $select);
		$cacheModel = $select->getCacheModel();
		if ($cacheModel !== null && strlen($cacheModel) > 0) {
			$mappedStatement = new TCachingStatement($mappedStatement);
		}

		$this->_manager->addMappedStatement($mappedStatement);
	}

	/**
	 * Loads insert statement from XML mapping.
	 * Supports selectKey for auto-increment value retrieval.
	 * @param \SimpleXmlElement $node insert node.
	 */
	protected function loadInsertTag($node)
	{
		$insert = $this->createInsertStatement($node);
		$this->applyMapperCache($insert, false);
		$this->processSqlStatement($insert, $node);
		$mappedStatement = new TInsertMappedStatement($this->_manager, $insert);
		$this->_manager->addMappedStatement($mappedStatement);
	}

	/**
	 * Load insertOrIgnore statement from xml mapping.
	 * @param \SimpleXmlElement $node insertOrIgnore node.
	 * @since 4.4.0
	 */
	protected function loadInsertOrIgnoreTag($node)
	{
		$insert = $this->createInsertOrIgnoreStatement($node);
		$this->applyMapperCache($insert, false);
		$this->processSqlStatement($insert, $node);
		$mappedStatement = new TInsertOrIgnoreMappedStatement($this->_manager, $insert);
		$this->_manager->addMappedStatement($mappedStatement);
	}

	/**
	 * Load upsert statement from xml mapping.
	 * @param \SimpleXmlElement $node upsert node.
	 * @since 4.4.0
	 */
	protected function loadUpsertTag($node)
	{
		$insert = $this->createUpsertStatement($node);
		$this->applyMapperCache($insert, false);
		$this->processSqlStatement($insert, $node);
		$mappedStatement = new TUpsertMappedStatement($this->_manager, $insert);
		$this->_manager->addMappedStatement($mappedStatement);
	}

	/**
	 * Create new insert statement from xml node.
	 * @param \SimpleXmlElement $node insert node.
	 * @return TSqlMapInsert insert statement.
	 */
	protected function createInsertStatement($node)
	{
		$insert = new TSqlMapInsert();
		$this->initStatement($insert, $node);
		if (isset($node->selectKey)) {
			$this->loadSelectKeyTag($insert, $node->selectKey);
		}
		return $insert;
	}

	/**
	 * Create new insertOrIgnore statement from xml node.
	 * @param \SimpleXmlElement $node insertOrIgnore node.
	 * @return TSqlMapInsertOrIgnore insertOrIgnore statement.
	 * @since 4.4.0
	 */
	protected function createInsertOrIgnoreStatement($node)
	{
		$insert = new TSqlMapInsertOrIgnore();
		$this->initStatement($insert, $node);
		if (isset($node->selectKey)) {
			$this->loadSelectKeyTag($insert, $node->selectKey);
		}
		return $insert;
	}

	/**
	 * Create new upsert statement from xml node.
	 * @param \SimpleXmlElement $node upsert node.
	 * @return TSqlMapUpsert upsert statement.
	 * @since 4.4.0
	 */
	protected function createUpsertStatement($node)
	{
		$insert = new TSqlMapUpsert();
		$this->initStatement($insert, $node);
		if (isset($node->selectKey)) {
			$this->loadSelectKeyTag($insert, $node->selectKey);
		}
		return $insert;
	}

	/**
	 * Load the selectKey statement from xml mapping.
	 * @param mixed $insert
	 * @param \SimpleXmlElement $node selectkey node
	 */
	protected function loadSelectKeyTag($insert, $node)
	{
		$selectKey = new TSqlMapSelectKey();
		$this->setObjectPropFromNode($selectKey, $node);
		$selectKey->setID($insert->getID());
		$selectKey->setID($insert->getID() . '.SelectKey');
		$this->processSqlStatement($selectKey, $node);
		$insert->setSelectKey($selectKey);
		$mappedStatement = new TMappedStatement($this->_manager, $selectKey);
		$this->_manager->addMappedStatement($mappedStatement);
	}

	/**
	 * Load update statement from xml mapping.
	 * @param \SimpleXmlElement $node update node.
	 */
	protected function loadUpdateTag($node)
	{
		$update = new TSqlMapUpdate();
		$this->initStatement($update, $node);
		$this->applyMapperCache($update, false);
		$this->processSqlStatement($update, $node);
		$mappedStatement = new TUpdateMappedStatement($this->_manager, $update);
		$this->_manager->addMappedStatement($mappedStatement);
	}

	/**
	 * Loads delete statement from XML mapping.
	 * @param \SimpleXmlElement $node delete node.
	 */
	protected function loadDeleteTag($node)
	{
		$delete = new TSqlMapDelete();
		$this->initStatement($delete, $node);
		$this->applyMapperCache($delete, false);
		$this->processSqlStatement($delete, $node);
		$mappedStatement = new TDeleteMappedStatement($this->_manager, $delete);
		$this->_manager->addMappedStatement($mappedStatement);
	}

	/**
	 * Loads procedure statement from XML mapping.
	 * A procedure loads as a generic statement. Its SQL text is the call syntax of
	 * the database, such as `CALL swap_emails(#first#, #second#)`. A parameter
	 * with the mode `OUT` or `INOUT` receives its value after the call.
	 * @param \SimpleXmlElement $node procedure node
	 */
	protected function loadProcedureTag($node)
	{
		$this->loadStatementTag($node);
	}

	/**
	 * Load cache models from xml mapping.
	 * @param \SimpleXmlElement $node cache node.
	 */
	protected function loadCacheModel($node)
	{
		$cacheModel = new TSqlMapCacheModel();
		$properties = ['id', 'implementation'];
		foreach ($node->attributes() as $name => $value) {
			if (in_array(strtolower($name), $properties)) {
				$cacheModel->{'set' . $name}((string) $value);
			}
		}
		$cache = Prado::createComponent($cacheModel->getImplementationClass(), $cacheModel);
		foreach ($node->attributes() as $name => $value) {
			if (!in_array(strtolower($name), $properties)) {
				$this->setCacheProperty($cache, (string) $name, (string) $value);
			}
		}
		foreach ($node->xpath('property') as $propertyNode) {
			$this->setCacheProperty($cache, (string) $propertyNode['name'], (string) $propertyNode['value']);
		}

		$this->loadFlushInterval($cacheModel, $node);

		$cacheModel->initialize($cache);
		$this->_manager->addCacheModel($cacheModel);
		foreach ($node->xpath('flushOnExecute') as $flush) {
			$this->loadFlushOnCache($cacheModel, $node, $flush);
		}
	}

	/**
	 * Sets a property of a cache from a `<cacheModel>` attribute or `<property>`
	 * child. The name `size` is the `CacheSize` property. A name that the cache
	 * does not have, such as the iBATIS `readOnly` and `serialize`, is ignored.
	 * An empty name or value is ignored.
	 * @param object $cache cache implementation.
	 * @param string $name property name.
	 * @param string $value property value.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function setCacheProperty($cache, $name, $value)
	{
		if ($name === '' || $value === '') {
			return;
		}
		if (strtolower($name) === 'size') {
			$name = 'CacheSize';
		}
		if (TPropertyAccess::has($cache, $name)) {
			TPropertyAccess::set($cache, $name, $value);
		}
	}

	/**
	 * Load the flush interval
	 * @param TSqlMapCacheModel $cacheModel cache model
	 * @param \SimpleXmlElement $node cache node
	 */
	protected function loadFlushInterval($cacheModel, $node)
	{
		$flushInterval = $node->xpath('flushInterval');
		if ($flushInterval === null || count($flushInterval) === 0) {
			return;
		}
		$duration = 0;
		foreach ($flushInterval[0]->attributes() as $name => $value) {
			switch (strToLower($name)) {
				case 'seconds':
					$duration += (int) $value;
					break;
				case 'minutes':
					$duration += 60 * (int) $value;
					break;
				case 'hours':
					$duration += 3600 * (int) $value;
					break;
				case 'days':
					$duration += 86400 * (int) $value;
					break;
				case 'duration':
					$duration = (int) $value;
					break 2; // switch, foreach
			}
		}
		$cacheModel->setFlushInterval($duration);
	}

	/**
	 * Load the flush on cache properties.
	 * @param TSqlMapCacheModel $cacheModel cache model
	 * @param \SimpleXmlElement $parent parent node.
	 * @param \SimpleXmlElement $node flush node.
	 */
	protected function loadFlushOnCache($cacheModel, $parent, $node)
	{
		$id = $cacheModel->getID();
		if (!isset($this->_FlushOnExecuteStatements[$id])) {
			$this->_FlushOnExecuteStatements[$id] = [];
		}
		foreach ($node->attributes() as $name => $value) {
			if (strtolower($name) === 'statement') {
				$this->_FlushOnExecuteStatements[$id][] = (string) $value;
			}
		}
	}

	/**
	 * Attach CacheModel to statement and register trigger statements for cache models
	 */
	protected function registerCacheTriggers()
	{
		foreach ($this->_FlushOnExecuteStatements as $cacheID => $statementIDs) {
			$cacheModel = $this->_manager->getCacheModel($cacheID);
			foreach ($statementIDs as $statementID) {
				$statement = $this->_manager->getMappedStatement($statementID);
				$cacheModel->registerTriggerStatement($statement);
			}
		}
	}
}
