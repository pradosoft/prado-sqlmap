<?php

/**
 * TSqlMapManager class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap;

use Prado\Caching\TChainedCacheDependency;
use Prado\Collections\TMap;
use Prado\Data\SqlMap\Configuration\TParameterMap;
use Prado\Data\SqlMap\Configuration\TResultMap;
use Prado\Data\SqlMap\Configuration\TSqlMapCacheModel;
use Prado\Data\SqlMap\Configuration\TSqlMapXmlConfiguration;
use Prado\Data\SqlMap\DataMapper\TSqlMapConfigurationException;
use Prado\Data\SqlMap\DataMapper\TSqlMapDuplicateException;
use Prado\Data\SqlMap\DataMapper\TSqlMapTypeHandlerRegistry;
use Prado\Data\SqlMap\DataMapper\TSqlMapUndefinedException;
use Prado\Data\SqlMap\Mapper\TMapperProxy;
use Prado\Data\SqlMap\Statements\IMappedStatement;
use Prado\Prado;
use Prado\TPropertyValue;

/**
 * TSqlMapManager class
 *
 * TSqlMapManager class holds the sqlmap configuation result maps, statements
 * parameter maps and a type handler factory.
 *
 * Use {@see SqlMapGateway getSqlMapGateway()} property to obtain the gateway
 * instance used for querying statements defined in the SqlMap configuration files.
 *
 * ```php
 * $conn = new TDbConnection($dsn,$dbuser,$dbpass);
 * $manager = new TSqlMapManager($conn);
 * $manager->configureXml('mydb-sqlmap.xml');
 * $sqlmap = $manager->getSqlMapGateway();
 * $result = $sqlmap->queryForObject('Products');
 * ```
 *
 * {@see getVersion Version} is the package version that built the manager. It is
 * serialized with the manager, so a manager restored from the application cache
 * reports the version that wrote the cache entry.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @since 3.1
 * see https://github.com/mybatis/
 */
class TSqlMapManager extends \Prado\TComponent
{
	/**
	 * Version of this package. Equal to {@see getVersion} for a new manager.
	 * @since 4.4.0
	 */
	public const VERSION = '2.0.0';

	private $_mappedStatements;
	private $_resultMaps;
	private $_parameterMaps;
	private $_typeHandlers;
	private $_cacheModels;

	private $_connection;
	private $_gateway;
	private $_interceptors = [];
	private $_transactionManagerType = 'JDBC';
	private $_cacheDependencies;
	/**
	 * @var ?string package version that built this manager. Null for a manager
	 * unserialized from a cache entry written before the version was recorded.
	 */
	private $_version;
	private $_settings = [];
	private $_databaseId;
	private $_databaseIdAliases = [];
	/**
	 * @var ?array<string, object> mapper instances indexed by interface name. Not serialized.
	 */
	private $_mappers = [];
	/**
	 * @var array<string, bool> registered mapper interface names.
	 */
	private $_mapperInterfaces = [];
	/**
	 * @var array<string, bool> namespaces whose IDs are registered without the namespace.
	 */
	private $_unqualifiedNamespaces = [];

	/**
	 * Settings of the `<settings>` configuration element and their defaults.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public const DEFAULT_SETTINGS = [
		'cacheEnabled' => true,
		'mapUnderscoreToCamelCase' => false,
		'autoMappingBehavior' => 'PARTIAL',
		'useGeneratedKeys' => false,
		'useStatementNamespaces' => false,
		'localCacheScope' => 'STATEMENT',
		'defaultStatementTimeout' => null,
	];

	/**
	 * Constructor, create a new SqlMap manager.
	 * @param \Prado\Data\TDbConnection $connection database connection
	 */
	public function __construct($connection = null)
	{
		$this->_connection = $connection;
		$this->_version = self::VERSION;

		$this->_mappedStatements = new TMap();
		$this->_resultMaps = new TMap();
		$this->_parameterMaps = new TMap();
		$this->_cacheModels = new TMap();
		parent::__construct();
	}

	/**
	 * The version of this package that built the manager, in the form of
	 * {@see \Prado\Prado::getVersion()}. A new manager reports {@see VERSION}.
	 * A manager unserialized from the application cache reports the version of
	 * the package that wrote the entry, or null when that package recorded no
	 * version. {@see TSqlMapConfig} discards a cached manager whose version is
	 * not {@see VERSION}.
	 * @return ?string package version that built this manager.
	 * @since 4.4.0
	 */
	public function getVersion(): ?string
	{
		return $this->_version;
	}

	/**
	 * Resolves the name of a statement, result map, parameter map, or cache model
	 * to the ID it is registered under.
	 *
	 * | Name | Resolves to |
	 * |---|---|
	 * | a registered ID | the ID |
	 * | `namespace.name`, not registered | `name`, when `name` is a registered ID and `namespace` is an unqualified namespace |
	 * | `name` without a namespace | the single ID of the form `namespace.name` |
	 *
	 * @param TMap $map collection indexed by ID.
	 * @param ?string $name ID, or the part of an ID after its namespace.
	 * @throws TSqlMapConfigurationException if `name` is the short name of more than one ID.
	 * @return ?string the registered ID, null when the name does not resolve.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function resolveName(TMap $map, $name)
	{
		if ($name === null || $name === '') {
			return null;
		}
		if ($map->contains($name)) {
			return $name;
		}
		$name = (string) $name;
		if (($pos = strrpos($name, '.')) !== false) {
			$short = substr($name, $pos + 1);
			if ($this->isUnqualifiedNamespace(substr($name, 0, $pos)) && $map->contains($short)) {
				return $short;
			}
			return null;
		}
		$suffix = '.' . $name;
		$found = null;
		foreach ($map->getKeys() as $key) {
			if (is_string($key) && str_ends_with($key, $suffix)) {
				if ($found !== null) {
					throw new TSqlMapConfigurationException('sqlmap_ambiguous_name', $name, $found, $key);
				}
				$found = $key;
			}
		}
		return $found;
	}

	/**
	 * Records a namespace whose IDs are registered without the namespace.
	 * A `<sqlMap namespace="">` file has such a namespace when the
	 * `useStatementNamespaces` setting is false. The name `namespace.name`
	 * resolves to the ID `name` for these namespaces.
	 * @param string $namespace namespace name.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function addUnqualifiedNamespace($namespace)
	{
		$this->_unqualifiedNamespaces[(string) $namespace] = true;
	}

	/**
	 * @param string $namespace namespace name.
	 * @return bool whether the IDs of the namespace are registered without the namespace.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function isUnqualifiedNamespace($namespace)
	{
		return isset($this->_unqualifiedNamespaces[(string) $namespace]);
	}

	/**
	 * @param ?string $name statement ID or short name.
	 * @return ?string the registered statement ID, null when no statement has the name.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function resolveStatementName($name)
	{
		return $this->resolveName($this->_mappedStatements, $name);
	}

	/**
	 * @param ?string $name result map ID or short name.
	 * @return ?string the registered result map ID, null when no result map has the name.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function resolveResultMapName($name)
	{
		return $this->resolveName($this->_resultMaps, $name);
	}

	/**
	 * @param ?string $name parameter map ID or short name.
	 * @return ?string the registered parameter map ID, null when no parameter map has the name.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function resolveParameterMapName($name)
	{
		return $this->resolveName($this->_parameterMaps, $name);
	}

	/**
	 * @return array setting values indexed by name, with defaults for the settings not set.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getSettings()
	{
		return $this->_settings + self::DEFAULT_SETTINGS;
	}

	/**
	 * @param string $name setting name.
	 * @throws TSqlMapConfigurationException if the setting is unknown.
	 * @return mixed setting value.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getSetting($name)
	{
		if (!array_key_exists($name, self::DEFAULT_SETTINGS)) {
			throw new TSqlMapConfigurationException('sqlmap_unknown_setting', $name);
		}
		return $this->_settings[$name] ?? self::DEFAULT_SETTINGS[$name];
	}

	/**
	 * Sets a setting, as a `<setting name="" value="">` element does.
	 *
	 * | Setting | Values | Default | Effect |
	 * |---|---|---|---|
	 * | `cacheEnabled` | boolean | true | false disables the `<cache>` element of every mapper |
	 * | `mapUnderscoreToCamelCase` | boolean | false | automatic mapping matches column `user_name` to property `userName` |
	 * | `autoMappingBehavior` | `NONE`, `PARTIAL`, `FULL` | `PARTIAL` | which result maps map columns without a `<result>`: none, those without nested result maps, or all |
	 * | `useGeneratedKeys` | boolean | false | every insert statement returns the last insert ID |
	 * | `useStatementNamespaces` | boolean | false | a `<sqlMap namespace="">` root qualifies the IDs it defines, as a `<mapper namespace="">` root does |
	 * | `localCacheScope` | `SESSION`, `STATEMENT` | `STATEMENT` | `SESSION`: the gateway keeps the results of select statements until a statement changes data; `STATEMENT`: it keeps none |
	 * | `defaultStatementTimeout` | seconds | none | execution time limit of a statement without a `timeout` attribute; see {@see \Prado\Data\SqlMap\Statements\TStatementTimeout} |
	 *
	 * @param string $name setting name.
	 * @param mixed $value setting value.
	 * @throws TSqlMapConfigurationException if the setting is unknown.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setSetting($name, $value)
	{
		if (!array_key_exists($name, self::DEFAULT_SETTINGS)) {
			throw new TSqlMapConfigurationException('sqlmap_unknown_setting', $name);
		}
		if (is_bool(self::DEFAULT_SETTINGS[$name])) {
			$value = TPropertyValue::ensureBoolean($value);
		} else {
			$value = strtoupper((string) $value);
		}
		$this->_settings[$name] = $value;
	}

	/**
	 * Returns the database id that selects statements with a `databaseId` attribute.
	 * The id is the value of {@see setDatabaseId}, or else the PDO driver name of
	 * the connection, such as `mysql`, `pgsql`, `sqlite`, `sqlsrv`, `oci`, `firebird`,
	 * or `ibm`. A {@see setDatabaseIdAliases database id alias} replaces the driver name.
	 * @return ?string database id, null when there is no connection.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getDatabaseId()
	{
		if ($this->_databaseId === null && $this->_connection !== null) {
			try {
				$driver = (string) $this->_connection->getDriverName();
			} catch (\Throwable) {
				return null;
			}
			$this->_databaseId = $this->_databaseIdAliases[strtolower($driver)] ?? $driver;
		}
		return $this->_databaseId;
	}

	/**
	 * @param ?string $value database id. Null derives the id from the connection.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setDatabaseId($value)
	{
		$this->_databaseId = ($value === '') ? null : $value;
	}

	/**
	 * @return array<string, string> database ids indexed by lower-case PDO driver name.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getDatabaseIdAliases()
	{
		return $this->_databaseIdAliases;
	}

	/**
	 * Sets the database ids for PDO driver names, as the `<property>` elements of
	 * `<databaseIdProvider>` do.
	 * @param array<string, string> $value database ids indexed by PDO driver name.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setDatabaseIdAliases($value)
	{
		$this->_databaseIdAliases = array_change_key_case((array) $value, CASE_LOWER);
	}

	/**
	 * @param \Prado\Data\TDbConnection $conn default database connection
	 */
	public function setDbConnection($conn)
	{
		$this->_connection = $conn;
	}

	/**
	 * @return \Prado\Data\TDbConnection default database connection
	 */
	public function getDbConnection()
	{
		return $this->_connection;
	}

	/**
	 * @return TSqlMapTypeHandlerRegistry The TypeHandlerFactory
	 */
	public function getTypeHandlers()
	{
		if ($this->_typeHandlers === null) {
			$this->_typeHandlers = new TSqlMapTypeHandlerRegistry();
		}
		return $this->_typeHandlers;
	}

	/**
	 * @return TSqlMapGateway SqlMap gateway.
	 */
	public function getSqlmapGateway()
	{
		if ($this->_gateway === null) {
			$this->_gateway = $this->createSqlMapGateway();
		}
		return $this->_gateway;
	}

	/**
	 * Loads and parses the SqlMap configuration file.
	 * @param string $file xml configuration file.
	 */
	public function configureXml($file)
	{
		$config = new TSqlMapXmlConfiguration($this);
		$config->configure($file);
	}

	/**
	 * Registers a mapper interface. The statements that the
	 * {@see \Prado\Data\SqlMap\Mapper\TMapperStatement} attributes of its methods
	 * define are added to this manager. A mapper interface whose statements all
	 * come from a mapper XML file needs no registration.
	 * @param string $interface mapper interface name.
	 * @throws TSqlMapConfigurationException if `$interface` is not an interface.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function addMapper($interface)
	{
		$interface = ltrim((string) $interface, '\\');
		if (!$this->hasMapper($interface)) {
			$config = new TSqlMapXmlConfiguration($this);
			$config->configureMapper($interface);
		}
	}

	/**
	 * Records that the statements of a mapper interface are loaded.
	 * @param string $interface mapper interface name.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function registerMapper($interface)
	{
		$this->_mapperInterfaces[ltrim((string) $interface, '\\')] = true;
	}

	/**
	 * @param string $interface mapper interface name.
	 * @return bool whether the mapper interface is registered.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function hasMapper($interface)
	{
		return isset($this->_mapperInterfaces[ltrim((string) $interface, '\\')]);
	}

	/**
	 * Returns an object that implements a mapper interface. Each method of the
	 * object executes the statement whose ID is the method name, in the namespace
	 * that is the interface name. An interface that is not registered is
	 * registered first, as {@see addMapper} does.
	 *
	 * ```php
	 * $users = $manager->getMapper(UserMapper::class);
	 * $user = $users->findById(42);
	 * ```
	 *
	 * @param string $interface mapper interface name.
	 * @throws TSqlMapConfigurationException if `$interface` is not an interface.
	 * @return object instance of the mapper interface.
	 * @see \Prado\Data\SqlMap\Mapper\TMapperProxy
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getMapper($interface)
	{
		$interface = ltrim((string) $interface, '\\');
		if (!isset($this->_mappers[$interface])) {
			$this->addMapper($interface);
			$this->_mappers ??= [];
			$this->_mappers[$interface] = TMapperProxy::newInstance($this->getSqlmapGateway(), $interface);
		}
		return $this->_mappers[$interface];
	}

	/**
	 * @return TChainedCacheDependency
	 * @since 3.1.5
	 */
	public function getCacheDependencies()
	{
		if ($this->_cacheDependencies === null) {
			$this->_cacheDependencies = new TChainedCacheDependency();
		}

		return $this->_cacheDependencies;
	}

	/**
	 * @return string the type of the `<transactionManager>` element, in upper case. The default is `JDBC`.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getTransactionManagerType()
	{
		return $this->_transactionManagerType;
	}

	/**
	 * Sets the transaction manager type.
	 *
	 * | Type | {@see TSqlMapGateway} transactions |
	 * |---|---|
	 * | `MANAGED`, `EXTERNAL` | `beginTransaction()`, `commit()`, and `rollback()` leave the transaction of the connection to the application; a batch opens no transaction |
	 * | any other, such as `JDBC` and `PDO` | the gateway begins, commits, and rolls back the transaction of the connection |
	 * @param string $value the type.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setTransactionManagerType($value)
	{
		$this->_transactionManagerType = strtoupper((string) $value);
	}

	/**
	 * @return bool whether the application manages the transactions of the connection.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getIsTransactionManaged()
	{
		return in_array($this->_transactionManagerType, ['MANAGED', 'EXTERNAL'], true);
	}

	/**
	 * Adds an interceptor to the end of the interceptor chain.
	 * @param \Prado\Data\SqlMap\Plugin\ISqlMapInterceptor $interceptor interceptor.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function addInterceptor(\Prado\Data\SqlMap\Plugin\ISqlMapInterceptor $interceptor)
	{
		$this->_interceptors[] = $interceptor;
	}

	/**
	 * @return \Prado\Data\SqlMap\Plugin\ISqlMapInterceptor[] the interceptor chain, in registration order.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function getInterceptors()
	{
		return $this->_interceptors;
	}

	/**
	 * @return TSqlMapGateway create and configure a new TSqlMapGateway.
	 */
	protected function createSqlMapGateway()
	{
		return new TSqlMapGateway($this);
	}

	/**
	 * @return TMap mapped statements collection.
	 */
	public function getMappedStatements()
	{
		return $this->_mappedStatements;
	}

	/**
	 * Gets a MappedStatement by name.
	 * @param string $name The name of the statement.
	 * @throws TSqlMapUndefinedException
	 * @return IMappedStatement The MappedStatement
	 */
	public function getMappedStatement($name)
	{
		if (($key = $this->resolveName($this->_mappedStatements, $name)) === null) {
			throw new TSqlMapUndefinedException('sqlmap_contains_no_statement', $name);
		}
		return $this->_mappedStatements[$key];
	}

	/**
	 * Adds a (named) MappedStatement.
	 * @param IMappedStatement $statement The statement to add
	 * @throws TSqlMapDuplicateException
	 */
	public function addMappedStatement(IMappedStatement $statement)
	{
		$key = $statement->getID();
		if ($this->_mappedStatements->contains($key)) {
			throw new TSqlMapDuplicateException('sqlmap_already_contains_statement', $key);
		}
		$this->_mappedStatements->add($key, $statement);
	}

	/**
	 * @return TMap result maps collection.
	 */
	public function getResultMaps()
	{
		return $this->_resultMaps;
	}

	/**
	 * Gets a named result map
	 * @param string $name result name.
	 * @throws TSqlMapUndefinedException
	 * @return TResultMap the result map.
	 */
	public function getResultMap($name)
	{
		if (($key = $this->resolveName($this->_resultMaps, $name)) === null) {
			throw new TSqlMapUndefinedException('sqlmap_contains_no_result_map', $name);
		}
		return $this->_resultMaps[$key];
	}

	/**
	 * @param TResultMap $result add a new result map to this SQLMap
	 * @throws TSqlMapDuplicateException
	 */
	public function addResultMap(TResultMap $result)
	{
		$key = $result->getID();
		if ($this->_resultMaps->contains($key)) {
			throw new TSqlMapDuplicateException('sqlmap_already_contains_result_map', $key);
		}
		$this->_resultMaps->add($key, $result);
	}

	/**
	 * @return TMap parameter maps collection.
	 */
	public function getParameterMaps()
	{
		return $this->_parameterMaps;
	}

	/**
	 * @param string $name parameter map ID name.
	 * @throws TSqlMapUndefinedException
	 * @return TParameterMap the parameter with given ID.
	 */
	public function getParameterMap($name)
	{
		if (($key = $this->resolveName($this->_parameterMaps, $name)) === null) {
			throw new TSqlMapUndefinedException('sqlmap_contains_no_parameter_map', $name);
		}
		return $this->_parameterMaps[$key];
	}

	/**
	 * @param TParameterMap $parameter add a new parameter map to this SQLMap.
	 * @throws TSqlMapDuplicateException
	 */
	public function addParameterMap(TParameterMap $parameter)
	{
		$key = $parameter->getID();
		if ($this->_parameterMaps->contains($key)) {
			throw new TSqlMapDuplicateException('sqlmap_already_contains_parameter_map', $key);
		}
		$this->_parameterMaps->add($key, $parameter);
	}

	/**
	 * Adds a named cache.
	 * @param TSqlMapCacheModel $cacheModel the cache to add.
	 * @throws TSqlMapConfigurationException
	 */
	public function addCacheModel(TSqlMapCacheModel $cacheModel)
	{
		if ($this->_cacheModels->contains($cacheModel->getID())) {
			throw new TSqlMapConfigurationException('sqlmap_cache_model_already_exists', $cacheModel->getID());
		} else {
			$this->_cacheModels->add($cacheModel->getID(), $cacheModel);
		}
	}

	/**
	 * Gets a cache by name
	 * @param string $name the name of the cache to get.
	 * @throws TSqlMapConfigurationException
	 * @return TSqlMapCacheModel the cache object.
	 */
	public function getCacheModel($name)
	{
		if (($key = $this->resolveName($this->_cacheModels, $name)) === null) {
			throw new TSqlMapConfigurationException('sqlmap_unable_to_find_cache_model', $name);
		}
		return $this->_cacheModels[$key];
	}

	/**
	 * Flushes all cached objects that belong to this SqlMap
	 */
	public function flushCacheModels()
	{
		foreach ($this->_cacheModels as $cache) {
			$cache->flush();
		}
	}

	/**
	 * Leaves the mapper instances and the gateway reference to them out of serialization.
	 * @param array $exprops by reference
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function _getZappableSleepProps(&$exprops)
	{
		parent::_getZappableSleepProps($exprops);
		$exprops[] = "\0" . __CLASS__ . "\0_mappers";
	}
}
