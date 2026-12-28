<?php

/**
 * TSqlMapXmlConfigBuilder, TSqlMapXmlConfiguration, TSqlMapXmlMappingConfiguration classes file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Configuration;

use Prado\Data\SqlMap\TSqlMapManager;
use Prado\Data\SqlMap\DataMapper\TPropertyAccess;
use Prado\Data\SqlMap\DataMapper\TSqlMapConfigurationException;
use Prado\Data\SqlMap\Mapper\TMapperStatement;
use Prado\Data\TDbConnection;
use Prado\Prado;

/**
 * TSqlMapXmlConfig class
 *
 * Configures the TSqlMapManager using xml configuration file.
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
class TSqlMapXmlConfiguration extends TSqlMapXmlConfigBuilder
{
	/**
	 * @var TSqlMapManager manager
	 */
	private $_manager;
	/**
	 * @var string configuration file.
	 */
	private $_configFile;
	/**
	 * @var array global properties.
	 */
	private $_properties = [];
	/**
	 * @var array<string, \DOMElement> `<sql>` fragments indexed by ID.
	 */
	private $_sqlFragments = [];

	/**
	 * XPath of the `<property>` elements that define global properties. The
	 * `<property>` children of other configuration elements belong to those elements.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public const GLOBAL_PROPERTY_XPATH = '//property[not(parent::cacheModel or parent::cache or parent::include'
		. ' or parent::dataSource or parent::databaseIdProvider or parent::typeHandler or parent::connection or parent::plugin)]';

	/**
	 * @param TSqlMapManager $manager manager instance.
	 */
	public function __construct($manager)
	{
		$this->_manager = $manager;
	}

	public function getManager()
	{
		return $this->_manager;
	}

	protected function getConfigFile()
	{
		return $this->_configFile;
	}

	/**
	 * Configure the TSqlMapManager using the given xml file.
	 * @param string $filename SqlMap configuration xml file.
	 */
	public function configure($filename = null)
	{
		$this->_configFile = $filename;
		$document = $this->loadXmlDocument($filename, $this);

		foreach ($document->xpath('//properties[@resource]') as $properties) {
			$this->loadPropertiesResource($properties);
		}

		foreach ($document->xpath(self::GLOBAL_PROPERTY_XPATH) as $property) {
			$this->loadGlobalProperty($property);
		}

		foreach ($document->xpath('//settings/setting') as $setting) {
			$this->_manager->setSetting((string) $setting['name'], $this->replaceProperties((string) $setting['value']));
		}

		foreach ($document->xpath('//typeAlias') as $alias) {
			$this->loadTypeAlias($alias);
		}

		foreach ($document->xpath('//typeAliases/package') as $package) {
			foreach ($this->findPackageClasses($this->replaceProperties((string) $package['name'])) as $class) {
				if (class_exists($class) || enum_exists($class)) {
					$this->_manager->getTypeHandlers()->registerTypeAlias(substr($class, (int) strrpos('\\' . $class, '\\')), $class);
				}
			}
		}

		foreach ($document->xpath('//typeHandler') as $handler) {
			$this->loadTypeHandler($handler);
		}

		foreach ($document->xpath('//typeHandlers/package') as $package) {
			foreach ($this->findPackageClasses($this->replaceProperties((string) $package['name'])) as $class) {
				if (is_subclass_of($class, \Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandler::class) && !(new \ReflectionClass($class))->isAbstract()) {
					$this->_manager->getTypeHandlers()->registerTypeHandler(new $class());
				}
			}
		}

		foreach ($document->xpath('//transactionManager[@type]') as $transactionManager) {
			$this->_manager->setTransactionManagerType((string) $transactionManager['type']);
		}

		foreach ($document->xpath('//plugins/plugin') as $plugin) {
			$this->loadPlugin($plugin);
		}

		foreach ($document->xpath('//connection[last()]') as $conn) {
			$this->loadDatabaseConnection($conn);
		}

		$this->loadEnvironment($document);

		foreach ($document->xpath('//databaseIdProvider') as $provider) {
			$this->loadDatabaseIdProvider($provider);
		}

		//try to load configuration in the current config file.
		$mapping = new TSqlMapXmlMappingConfiguration($this);
		$mapping->configure($filename);

		foreach ($document->xpath('//sqlMap | //mappers/mapper') as $sqlmap) {
			$this->loadSqlMappingFiles($sqlmap);
		}

		foreach ($document->xpath('//mappers/package') as $package) {
			$this->loadMapperPackage($package);
		}

		$this->resolveResultMapping();
		$this->attachCacheModels();
	}

	/**
	 * Registers a `<sql>` fragment for the `<include>` elements of every mapping file.
	 * @param string $id fragment ID, qualified with the namespace of its mapper.
	 * @param \DOMElement $element sql element.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function addSqlFragment($id, \DOMElement $element)
	{
		$this->_sqlFragments[$id] = $element;
	}

	/**
	 * @param string $id fragment ID.
	 * @return ?\DOMElement sql element, null when no fragment has the ID.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getSqlFragment($id)
	{
		return $this->_sqlFragments[$id] ?? null;
	}

	/**
	 * Loads global replacement properties from the file of a
	 * `<properties resource="">` element. The file has one `name=value` or
	 * `name: value` pair on each line. Lines that start with `#` or `!` are comments.
	 * @param \SimpleXmlElement $node properties node.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function loadPropertiesResource($node)
	{
		$filename = $this->getAbsoluteFilePath($this->_configFile, (string) $node['resource']);
		foreach (file($filename, FILE_IGNORE_NEW_LINES) as $line) {
			$line = trim($line);
			if ($line === '' || $line[0] === '#' || $line[0] === '!') {
				continue;
			}
			if (preg_match('/^([^=:\s]+)\s*[=:]?\s*(.*)$/', $line, $matches)) {
				$this->_properties[$matches[1]] = $matches[2];
			}
		}
	}

	/**
	 * Registers the type alias of a `<typeAlias alias="" type="">` element.
	 * Without an `alias` attribute the alias is the class name without its namespace.
	 * @param \SimpleXmlElement $node type alias node.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function loadTypeAlias($node)
	{
		$this->registerTypeAlias($node);
	}

	/**
	 * Registers the type alias of a `<typeAlias alias="" type="">` element of a
	 * configuration or mapping file. An alias is global to the manager.
	 * A `type` that contains a comma is an assembly-qualified iBATIS.NET type
	 * name and is skipped.
	 * @param \SimpleXmlElement $node type alias node.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function registerTypeAlias($node)
	{
		$type = $this->replaceProperties((string) $node['type']);
		if (strpos($type, ',') !== false) {
			// An assembly-qualified iBATIS.NET type name, such as "Domain.Account, Assembly", names no PHP class.
			return;
		}
		$alias = (string) $node['alias'];
		if ($alias === '') {
			$alias = (($pos = strrpos($type, '\\')) !== false) ? substr($type, $pos + 1) : $type;
		}
		$this->_manager->getTypeHandlers()->registerTypeAlias($alias, $type);
	}

	/**
	 * Registers the interceptor of a `<plugin interceptor="">` element. Each
	 * `<property name="" value="">` child sets a property of the interceptor.
	 * @param \SimpleXmlElement $node plugin node.
	 * @throws TSqlMapConfigurationException if the class is not an {@see \Prado\Data\SqlMap\Plugin\ISqlMapInterceptor}.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function loadPlugin($node)
	{
		$class = $this->_manager->getTypeHandlers()->resolveTypeAlias($this->replaceProperties((string) $node['interceptor']));
		$interceptor = $class !== '' ? Prado::createComponent($class) : null;
		if (!$interceptor instanceof \Prado\Data\SqlMap\Plugin\ISqlMapInterceptor) {
			throw new TSqlMapConfigurationException('sqlmap_invalid_interceptor', $class, $this->_configFile);
		}
		foreach ($node->xpath('property') as $property) {
			TPropertyAccess::set($interceptor, (string) $property['name'], $this->replaceProperties((string) $property['value']));
		}
		$this->_manager->addInterceptor($interceptor);
	}

	/**
	 * Creates the database connection from the `<dataSource>` element of the
	 * default `<environment>`, or else from the last `<dataSource>` element.
	 * A manager that already has a connection keeps it.
	 *
	 * The attributes and `<property name="" value="">` children of the element
	 * give the connection properties:
	 *
	 * | Name | Connection property |
	 * |---|---|
	 * | `dsn`, `url`, `connectionString` | `ConnectionString`, a PDO data source name |
	 * | `driver`, `host`, `port`, `database` | parts of the data source name, when it is not given whole |
	 * | `username` | `Username` |
	 * | `password` | `Password` |
	 * | `charset` | `Charset` |
	 *
	 * @param \SimpleXmlElement $document configuration document.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function loadEnvironment($document)
	{
		if ($this->_manager->getDbConnection() !== null) {
			return;
		}
		$nodes = [];
		foreach ($document->xpath('//environments[@default]') as $environments) {
			$default = (string) $environments['default'];
			foreach ($environments->xpath('environment') as $environment) {
				if ((string) $environment['id'] === $default) {
					$nodes = $environment->xpath('.//dataSource');
				}
			}
		}
		if (!$nodes) {
			$nodes = $document->xpath('(//dataSource)[last()]');
		}
		foreach ($nodes as $node) {
			$values = [];
			foreach ($node->attributes() as $name => $value) {
				$values[strtolower($name)] = (string) $value;
			}
			foreach ($node->xpath('property') as $property) {
				$values[strtolower((string) $property['name'])] = (string) $property['value'];
			}
			$values = array_map([$this, 'replaceProperties'], $values);
			$dsn = $values['dsn'] ?? $values['url'] ?? $values['connectionstring'] ?? $this->buildDsn($values);
			if ($dsn === null) {
				throw new TSqlMapConfigurationException('sqlmap_datasource_dsn_required', $this->_configFile);
			}
			$connection = new TDbConnection($dsn, $values['username'] ?? '', $values['password'] ?? '');
			if (isset($values['charset'])) {
				$connection->setCharset($values['charset']);
			}
			$this->_manager->setDbConnection($connection);
		}
	}

	/**
	 * Builds a PDO data source name from the `driver`, `host`, `port`, and
	 * `database` properties of a `<dataSource>` element.
	 * @param array<string, string> $values property values indexed by lower-case name.
	 * @return ?string data source name, null without a `driver` and `database`.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function buildDsn(array $values)
	{
		$driver = strtolower($values['driver'] ?? '');
		$database = $values['database'] ?? $values['dbname'] ?? '';
		if ($driver === '' || $database === '') {
			return null;
		}
		$host = $values['host'] ?? '';
		$port = $values['port'] ?? '';
		switch ($driver) {
			case 'sqlite':
				return 'sqlite:' . $database;
			case 'sqlsrv':
				return 'sqlsrv:Server=' . $host . ($port !== '' ? ',' . $port : '') . ';Database=' . $database;
			case 'oci':
				return 'oci:dbname=' . ($host !== '' ? '//' . $host . ($port !== '' ? ':' . $port : '') . '/' : '') . $database;
			case 'firebird':
				return 'firebird:dbname=' . ($host !== '' ? $host . ($port !== '' ? '/' . $port : '') . ':' : '') . $database;
			case 'ibm':
				return 'ibm:DRIVER={IBM DB2 ODBC DRIVER};DATABASE=' . $database
					. ($host !== '' ? ';HOSTNAME=' . $host . ';PORT=' . ($port !== '' ? $port : '50000') . ';PROTOCOL=TCPIP' : '') . ';';
		}
		$dsn = $driver . ':';
		if ($host !== '') {
			$dsn .= 'host=' . $host . ';';
		}
		if ($port !== '') {
			$dsn .= 'port=' . $port . ';';
		}
		return $dsn . 'dbname=' . $database;
	}

	/**
	 * Loads the `<databaseIdProvider>` element. Each `<property name="" value="">`
	 * child sets the database id (`value`) for a PDO driver name (`name`).
	 * @param \SimpleXmlElement $node database id provider node.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function loadDatabaseIdProvider($node)
	{
		$aliases = [];
		foreach ($node->xpath('property') as $property) {
			$aliases[(string) $property['name']] = (string) $property['value'];
		}
		$this->_manager->setDatabaseIdAliases($aliases);
	}

	/**
	 * Load global replacement property.
	 * @param \SimpleXmlElement $node property node.
	 */
	protected function loadGlobalProperty($node)
	{
		$this->_properties[(string) $node['name']] = (string) $node['value'];
	}

	/**
	 * Load the type handler configurations.
	 * The element names the handler class in its `class` attribute, with the
	 * handler properties as further attributes, or in the MyBatis form
	 * `<typeHandler handler="" javaType="" jdbcType="">`.
	 * @param \SimpleXmlElement $node type handler node
	 */
	protected function loadTypeHandler($node)
	{
		if (isset($node['handler'])) {
			$handler = Prado::createComponent($this->replaceProperties((string) $node['handler']));
			if (isset($node['javaType'])) {
				$handler->setType((string) $node['javaType']);
			}
			if (isset($node['jdbcType'])) {
				$handler->setDbType((string) $node['jdbcType']);
			}
		} else {
			$handler = $this->createObjectFromNode($node);
		}
		$this->_manager->getTypeHandlers()->registerTypeHandler($handler);
	}

	/**
	 * Load the database connection tag.
	 * @param \SimpleXmlElement $node connection node.
	 */
	protected function loadDatabaseConnection($node)
	{
		$conn = $this->createObjectFromNode($node);
		$this->_manager->setDbConnection($conn);
	}

	/**
	 * Load SqlMap mapping configuration.
	 * A `resource` attribute names an XML mapping file. A `class` attribute names
	 * a mapper interface, as {@see TSqlMapManager::addMapper()} takes.
	 * @param array $node
	 */
	protected function loadSqlMappingFiles($node)
	{
		if (strlen($resource = (string) $node['resource']) > 0) {
			if (strpos($resource, '${') !== false) {
				$resource = $this->replaceProperties($resource);
			}

			$mapping = new TSqlMapXmlMappingConfiguration($this);
			$filename = $this->getAbsoluteFilePath($this->_configFile, $resource);
			$mapping->configure($filename);
		} elseif (strlen($class = (string) $node['class']) > 0) {
			$this->configureMapper($this->replaceProperties($class), false);
		} elseif (strlen($url = (string) $node['url']) > 0) {
			$url = $this->replaceProperties($url);
			$scheme = parse_url($url, PHP_URL_SCHEME);
			if ($scheme !== null && $scheme !== false && strlen($scheme) > 1 && strtolower($scheme) !== 'file') {
				throw new TSqlMapConfigurationException('sqlmap_unsupported_mapper_url', $url, $this->_configFile);
			}
			$path = (is_string($scheme) && strtolower($scheme) === 'file') ? rawurldecode((string) preg_replace('#^file:(//[^/]*)?#i', '', $url)) : $url;
			$mapping = new TSqlMapXmlMappingConfiguration($this);
			$mapping->configure($this->getAbsoluteFilePath($this->_configFile, $path));
		}
	}

	/**
	 * Loads the `<package name="">` element of `<mappers>`: each interface of the
	 * namespace is a mapper interface.
	 * @param \SimpleXmlElement $node package node.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function loadMapperPackage($node)
	{
		foreach ($this->findPackageClasses($this->replaceProperties((string) $node['name'])) as $class) {
			if (interface_exists($class)) {
				$this->configureMapper($class, false);
			}
		}
	}

	/**
	 * Finds the classes, interfaces, and enums of a namespace and of its
	 * sub-namespaces. The directories of the namespace come from the PSR-4
	 * prefixes of the registered Composer class loaders. Each PHP file names
	 * one class by its path, as PSR-4 requires, and the class is autoloaded.
	 * @param string $namespace namespace name.
	 * @throws TSqlMapConfigurationException if no PSR-4 prefix holds a directory for the namespace.
	 * @return string[] class names, sorted.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function findPackageClasses($namespace)
	{
		$namespace = trim(str_replace('.', '\\', (string) $namespace), '\\');
		$directories = [];
		foreach (\Composer\Autoload\ClassLoader::getRegisteredLoaders() as $loader) {
			foreach ($loader->getPrefixesPsr4() as $prefix => $paths) {
				$prefix = trim($prefix, '\\');
				if ($prefix !== '' && $namespace !== $prefix && strncmp($namespace . '\\', $prefix . '\\', strlen($prefix) + 1) !== 0) {
					continue;
				}
				$relative = $prefix === '' ? $namespace : ltrim(substr($namespace, strlen($prefix)), '\\');
				foreach ($paths as $path) {
					$directory = rtrim($path, '/\\') . ($relative === '' ? '' : DIRECTORY_SEPARATOR . str_replace('\\', DIRECTORY_SEPARATOR, $relative));
					if (is_dir($directory)) {
						$directories[] = $directory;
					}
				}
			}
		}
		if (!$directories || $namespace === '') {
			throw new TSqlMapConfigurationException('sqlmap_package_not_found', $namespace, $this->_configFile);
		}
		$classes = [];
		foreach ($directories as $directory) {
			$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
			foreach ($files as $file) {
				if ($file->getExtension() !== 'php') {
					continue;
				}
				$relative = substr($file->getPathname(), strlen($directory) + 1, -4);
				$class = $namespace . '\\' . str_replace(DIRECTORY_SEPARATOR, '\\', $relative);
				if (class_exists($class) || interface_exists($class) || enum_exists($class)) {
					$classes[$class] = true;
				}
			}
		}
		$classes = array_keys($classes);
		sort($classes);
		return $classes;
	}

	/**
	 * Registers the statements that the {@see \Prado\Data\SqlMap\Mapper\TMapperStatement}
	 * attributes of a mapper interface define. The namespace of the statements is
	 * the interface name and each statement ID is a method name.
	 * @param string $interface mapper interface name.
	 * @param bool $finalize whether to resolve the nested result maps and attach
	 * the cache models of the new statements. False while a configuration file loads.
	 * @throws TSqlMapConfigurationException if `$interface` is not an interface.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function configureMapper($interface, $finalize = true)
	{
		$interface = ltrim((string) $interface, '\\');
		if (!interface_exists($interface)) {
			throw new TSqlMapConfigurationException('sqlmap_mapper_interface_required', $interface);
		}
		$this->_manager->registerMapper($interface);
		$xml = '';
		foreach ((new \ReflectionClass($interface))->getMethods() as $method) {
			$attributes = $method->getAttributes(TMapperStatement::class, \ReflectionAttribute::IS_INSTANCEOF);
			$defaults = [];
			foreach ($method->getAttributes(\Prado\Data\SqlMap\Mapper\TMapperOptions::class) as $options) {
				$defaults = $options->newInstance()->getOptions();
			}
			$statements = array_map(fn ($attribute) => $attribute->newInstance(), $attributes);
			foreach ($method->getAttributes(\Prado\Data\SqlMap\Mapper\TMapperResults::class) as $results) {
				$results = $results->newInstance();
				$type = $results->getType();
				foreach ($statements as $statement) {
					$type ??= $statement->getOptions()['resultType'] ?? null;
				}
				$returnType = $method->getReturnType();
				if ($type === null && $returnType instanceof \ReflectionNamedType && !$returnType->isBuiltin() && !is_a($returnType->getName(), \Traversable::class, true)) {
					$type = $returnType->getName();
				}
				$xml .= $results->toXml($method->getName(), $type ?? 'array') . "\n";
				$defaults['resultMap'] = $results->getId($method->getName());
			}
			foreach ($statements as $statement) {
				$statementDefaults = $defaults;
				if (isset($defaults['resultMap']) && isset($statement->getOptions()['resultType'])) {
					// The result map of the method replaces the resultType of the statement.
					$xml .= $statement->toXml($method->getName(), $statementDefaults, ['resultType']) . "\n";
					continue;
				}
				$xml .= $statement->toXml($method->getName(), $statementDefaults) . "\n";
			}
		}
		if ($xml === '') {
			return;
		}
		$xml = '<mapper namespace="' . htmlspecialchars($interface, ENT_XML1 | ENT_QUOTES) . '">' . "\n" . $xml . '</mapper>';
		$document = simplexml_load_string($this->replaceProperties($xml));
		if ($document === false) {
			throw new TSqlMapConfigurationException('sqlmap_mapper_invalid_sql', $interface);
		}
		$existing = $this->_manager->getMappedStatements()->getKeys();
		$mapping = new TSqlMapXmlMappingConfiguration($this);
		$mapping->setConfigFile($interface);
		$mapping->configureDocument($document);
		if ($finalize) {
			$this->resolveResultMapping();
			$this->attachCacheModels(array_diff($this->_manager->getMappedStatements()->getKeys(), $existing));
		}
	}

	/**
	 * Resolve nest result mappings.
	 */
	protected function resolveResultMapping()
	{
		$maps = $this->_manager->getResultMaps();
		foreach ($maps as $entry) {
			foreach ($entry->getColumns() as $item) {
				$resultMap = $item->getResultMapping();
				if ($resultMap !== null && strlen($resultMap) > 0) {
					if (($resolved = $this->_manager->resolveResultMapName($resultMap)) !== null) {
						$item->setResultMapping($resolved);
						$item->setNestedResultMap($maps[$resolved]);
					} else {
						throw new TSqlMapConfigurationException(
							'sqlmap_unable_to_find_result_mapping',
							$resultMap,
							$this->_configFile,
							$entry->getID()
						);
					}
				}
			}
			if ($entry->getDiscriminator() !== null) {
				$entry->getDiscriminator()->initialize($this->_manager);
			}
		}
	}

	/**
	 * Set the cache for each statement having a cache model property.
	 * An insert, update, or delete statement with a cache model flushes that cache
	 * when it executes, the same as a `<flushOnExecute>` entry in the cache model.
	 * @param ?string[] $only IDs of the statements to attach, null for every statement.
	 */
	protected function attachCacheModels($only = null)
	{
		foreach ($this->_manager->getMappedStatements() as $id => $mappedStatement) {
			if ($only !== null && !in_array($id, $only, true)) {
				continue;
			}
			$statement = $mappedStatement->getStatement();
			$model = $statement->getCacheModel();
			if ($model !== null && strlen($model) > 0) {
				$cache = $this->_manager->getCacheModel($model);
				$statement->setCache($cache);
				if ($statement instanceof TSqlMapInsert || $statement instanceof TSqlMapUpdate) {
					$cache->registerTriggerStatement($mappedStatement);
				}
			}
		}
	}

	/**
	 * Replace the place holders ${name} in text with properties the
	 * corresponding global property value.
	 * @param string $string original string.
	 * @return string string with global property replacement.
	 */
	public function replaceProperties($string)
	{
		foreach ($this->_properties as $find => $replace) {
			$string = str_replace('${' . $find . '}', $replace, $string);
		}
		return $string;
	}
}
