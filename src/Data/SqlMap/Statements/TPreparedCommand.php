<?php

/**
 * TPreparedCommand class file.
 *
 * @author Wei Zhuo <weizhuo[at]gmail[dot]com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Statements;

use Prado\Data\Common\IDbCommandBuilder;
use Prado\Data\Common\TDbMetaData;
use Prado\Data\SqlMap\DataMapper\TSqlMapExecutionException;
use Prado\Data\SqlMap\Plugin\TSqlMapInvocation;
use Prado\Data\SqlMap\TSqlMapManager;
use Prado\Prado;

/**
 * TPreparedCommand class.
 *
 * @author Wei Zhuo <weizho[at]gmail[dot]com>
 * @since 3.1
 */
class TPreparedCommand
{
	/** @var ?TOutputParameters output parameters of the last command. */
	private $_outputs;

	/** @var bool whether create() reuses the previous command. */
	private $_reuse = false;

	/** @var ?array the connection, SQL text, and command of the previous call. */
	private $_reusable;

	/**
	 * Returns the output parameters of the command that {@see create} built
	 * last, and releases them.
	 * @throws TSqlMapExecutionException if the statement has an output parameter and the driver is `oci`.
	 * @return ?TOutputParameters output parameters, null when the statement has none.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function takeOutputParameters()
	{
		$outputs = $this->_outputs;
		$this->_outputs = null;
		return $outputs;
	}

	/**
	 * Sets whether {@see create} returns the command of its previous call when
	 * the connection and the SQL text are the same. The command keeps its
	 * prepared PDO statement, and the new parameters replace its bindings.
	 * A batch turns this on for the statement that it executes.
	 * @param bool $value whether to reuse the command.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	public function setReuseCommand($value)
	{
		$this->_reuse = (bool) $value;
		$this->_reusable = null;
	}

	/**
	 * @return string[] no property is serialized.
	 */
	public function __sleep()
	{
		return [];
	}

	/**
	 * Finds the `OUT` and `INOUT` parameters of a prepared statement.
	 * @param \Prado\Data\TDbConnection $connection database connection.
	 * @param TPreparedStatement $prepared prepared statement.
	 * @param \Prado\Data\SqlMap\Configuration\TSqlMapStatement $statement statement.
	 * @return ?TOutputParameters output parameters, null when the statement has none.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function createOutputParameters($connection, $prepared, $statement)
	{
		$properties = $prepared->getParameterNames(false);
		$parameterMap = $prepared->getParameterMap() ?? $statement->parameterMap();
		if (!$properties || $parameterMap === null) {
			return null;
		}
		$outputs = null;
		for ($i = 0, $k = $properties->getCount(); $i < $k; $i++) {
			$property = $parameterMap->getProperty($i);
			if ($property->getIsOutput()) {
				if (strtolower((string) $connection->getDriverName()) === 'oci') {
					// TOracleDbCommand writes parameter values into the SQL text and binds no variable.
					throw new TSqlMapExecutionException('sqlmap_output_parameter_unsupported', $statement->getID(), 'oci');
				}
				$outputs ??= new TOutputParameters(TOutputParameters::getDriverStrategy($connection->getDriverName()), $parameterMap);
				$outputs->add($i, $property);
			}
		}
		return $outputs;
	}

	public function create(TSqlMapManager $manager, $connection, $statement, $parameterObject, $skip = null, $max = null)
	{
		$sqlText = $statement->getSQLText();

		if ($sqlText instanceof TDynamicSql) {
			$prepared = $sqlText->createPreparedStatement($parameterObject, $manager->getDatabaseId());
		} else {
			$prepared = $sqlText->getPreparedStatement($parameterObject);
		}
		$connection->setActive(true);
		$sql = $prepared->getPreparedSql();
		$this->_outputs = $outputs = $this->createOutputParameters($connection, $prepared, $statement);
		if ($outputs !== null && $outputs->getStrategy() === TOutputParameters::VARIABLE) {
			$sql = $outputs->replacePlaceholders($sql, array_keys($outputs->getProperties()));
		}

		if ($sqlText instanceof TSimpleDynamicSql) {
			$sql = $sqlText->replaceDynamicParameter($sql, $parameterObject);
		}

		if ($max !== null || $skip !== null) {
			$builder = TDbMetaData::getInstance($connection)->createCommandBuilder();
			if (!$builder instanceof IDbCommandBuilder) {
				throw new TSqlMapExecutionException('sqlmap_limit_offset_unsupported', $builder::class);
			}
			$sql = $builder->applyLimitOffset($sql, $max, $skip);
		}
		$interceptors = $manager->getInterceptors();
		if ($interceptors) {
			$invocation = new TSqlMapInvocation(
				TSqlMapInvocation::PREPARE,
				'prepare',
				$statement,
				null,
				$parameterObject,
				['skip' => $skip, 'max' => $max],
				$connection,
				$interceptors,
				fn (TSqlMapInvocation $invocation) => $this->createCommand($manager, $connection, (string) $invocation->getSql(), $prepared, $statement, $parameterObject, $outputs),
				$sql
			);
			return $invocation->proceed();
		}
		return $this->createCommand($manager, $connection, $sql, $prepared, $statement, $parameterObject, $outputs);
	}

	/**
	 * Creates the command for SQL text and binds the parameters.
	 * @param TSqlMapManager $manager manager.
	 * @param \Prado\Data\TDbConnection $connection database connection.
	 * @param string $sql SQL text with `?` placeholders.
	 * @param TPreparedStatement $prepared prepared statement.
	 * @param \Prado\Data\SqlMap\Configuration\TSqlMapStatement $statement statement.
	 * @param mixed $parameterObject parameter object.
	 * @param ?TOutputParameters $outputs output parameters of the statement.
	 * @return \Prado\Data\TDbCommand the command.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function createCommand($manager, $connection, $sql, $prepared, $statement, $parameterObject, $outputs)
	{
		if ($this->_reuse && $this->_reusable !== null && $this->_reusable[0] === $connection && $this->_reusable[1] === $sql) {
			$command = $this->_reusable[2];
		} else {
			$command = $connection->createCommand($sql);
			if ($this->_reuse) {
				$this->_reusable = [$connection, $sql, $command];
			}
		}
		$this->applyParameterMap($manager, $command, $prepared, $statement, $parameterObject, $outputs);
		$timeout = $statement->getTimeout() ?? $manager->getSetting('defaultStatementTimeout');
		if ($timeout !== null && $timeout !== '' && (int) $timeout > 0) {
			TStatementTimeout::apply($command, (int) $timeout);
		} else {
			TStatementTimeout::restore($connection);
		}

		return $command;
	}

	/**
	 * Binds the parameters of a statement to a command.
	 * @param TSqlMapManager $manager manager.
	 * @param \Prado\Data\TDbCommand $command command.
	 * @param TPreparedStatement $prepared prepared statement.
	 * @param \Prado\Data\SqlMap\Configuration\TSqlMapStatement $statement statement.
	 * @param mixed $parameterObject parameter object.
	 * @param ?TOutputParameters $outputs output parameters of the statement.
	 */
	protected function applyParameterMap($manager, $command, $prepared, $statement, $parameterObject, $outputs = null)
	{
		$properties = $prepared->getParameterNames(false);
		//$parameters = $prepared->getParameterValues();
		$registry = $manager->getTypeHandlers();
		if ($properties) {
			$driverName = $command->getConnection()->getDriverName();
			$parameterMap = $prepared->getParameterMap() ?? $statement->parameterMap();
			$bindings = $prepared->getBindings();
			$outputProperties = $outputs !== null ? $outputs->getProperties() : [];
			$position = 0;
			for ($i = 0, $k = $properties->getCount(); $i < $k; $i++) {
				$property = $parameterMap->getProperty($i);
				$isOutput = isset($outputProperties[$i]);
				$source = $parameterObject;
				if ($bindings && array_key_exists(preg_split('/[.\[]/', (string) $property->getProperty(), 2)[0], $bindings)) {
					$source = $bindings;
				}
				$value = (!$isOutput || $property->getIsInput()) ? $parameterMap->getPropertyValue($registry, $property, $source) : null;
				if ($value instanceof \BackedEnum) {
					$value = $value->value;
				} elseif ($value instanceof \UnitEnum) {
					$value = $value->name;
				} elseif ($value instanceof \DateTimeInterface) {
					$value = $value->format('Y-m-d H:i:s');
				}
				if (is_bool($value) && $driverName === 'firebird') {
					// pdo_firebird binds a PHP bool only to a BOOLEAN column; integer flag columns take 0 or 1.
					$value = (int) $value;
				}
				$dbType = (string) $property->getDbType();
				if ($isOutput) {
					$integerOutput = false;
					if ($value === null && $driverName === 'ibm' && !$property->getIsInput()) {
						// pdo_ibm binds an integer variable to a numeric output parameter
						// and a string variable to any other.
						$integerOutput = in_array(strtolower((string) $registry->resolveTypeAlias($property->getType())), ['int', 'integer'], true);
						$value = $integerOutput ? 0 : '';
					}
					$outputs->add($i, $property, $value);
					if ($outputs->getStrategy() === TOutputParameters::VARIABLE) {
						// The placeholder is a session variable.
						continue;
					}
					if ($outputs->getStrategy() === TOutputParameters::BIND) {
						$pdoType = $property->getPdoType($value);
						$pdoType = is_int($pdoType) ? $pdoType : ($integerOutput ? \PDO::PARAM_INT : \PDO::PARAM_STR);
						$command->bindParameter(
							++$position,
							$outputs->getReference($i),
							$pdoType | \PDO::PARAM_INPUT_OUTPUT,
							$property->getSize() ?? TOutputParameters::DEFAULT_SIZE
						);
						continue;
					}
				}
				$position++;
				$pdoType = $property->getPdoType($value);
				if ($pdoType === \PDO::PARAM_LOB && $driverName === 'sqlsrv' && $this->bindSqlSrvBinary($command, $position, $value)) {
					continue;
				}
				if ($pdoType === \PDO::PARAM_LOB && is_string($value) && in_array($driverName, ['oci', 'sqlsrv'], true)) {
					// pdo_oci binds a LOB parameter as a LOB locator, and the Oracle command
					// of PRADO writes each value into the SQL text as a quoted literal.
					// pdo_sqlsrv sends a LOB string in the connection encoding. The string
					// binds without a type, as character data.
					$pdoType = false;
				}
				if ($pdoType === \PDO::PARAM_LOB && is_string($value) && $driverName === 'ibm') {
					// pdo_ibm sets the length of a bound LOB string to zero after it
					// executes. The command binds a copy that no other variable shares.
					$value = strrev(strrev($value));
				}
				// null: the type follows the value, and may stay null for a driver
				// that takes untyped parameters, as pdo_ibm does for a null.
				$pdoType ??= $command->getColumnTypeFromValue($value);
				if (is_int($pdoType)) {
					$command->bindValue($position, $value, $pdoType);
				} else {
					$command->bindValue($position, $value);
				}
			}
		}
	}

	/**
	 * Binds a binary parameter value on pdo_sqlsrv with `PDO::SQLSRV_ENCODING_BINARY`.
	 * The driver then sends the bytes unchanged as `varbinary`.
	 *
	 * | Value | Result |
	 * |---|---|
	 * | a stream | binds as binary |
	 * | a string that is not valid UTF-8, on a connection whose encoding is not `PDO::SQLSRV_ENCODING_SYSTEM` | binds as binary |
	 * | any other | is not bound |
	 *
	 * pdo_sqlsrv rejects a character string that is not valid UTF-8 on a UTF-8
	 * connection, so no character binding changes. A string that is valid UTF-8
	 * stays character data, which a `varchar` or `nvarchar` column stores as text.
	 * @param \Prado\Data\TDbCommand $command command.
	 * @param int $position one-based position of the parameter.
	 * @param mixed $value the value to bind.
	 * @return bool whether the method bound the value.
	 * @since 2.0.0 (prado-sqlmap)
	 */
	protected function bindSqlSrvBinary($command, $position, $value)
	{
		if (is_string($value)) {
			if (preg_match('//u', $value) === 1) {
				return false;
			}
			$system = defined('PDO::SQLSRV_ENCODING_SYSTEM') ? constant('PDO::SQLSRV_ENCODING_SYSTEM') : 3;
			try {
				$attribute = defined('PDO::SQLSRV_ATTR_ENCODING') ? constant('PDO::SQLSRV_ATTR_ENCODING') : 1000;
				if ($command->getConnection()->getPdoInstance()->getAttribute($attribute) === $system) {
					return false;
				}
			} catch (\Throwable $e) {
				// The connection does not report its encoding. The default is UTF-8.
			}
		} elseif (!is_resource($value) || get_resource_type($value) !== 'stream') {
			return false;
		}
		$binary = defined('PDO::SQLSRV_ENCODING_BINARY') ? constant('PDO::SQLSRV_ENCODING_BINARY') : 2;
		$command->prepare();
		$command->getPdoStatement()->bindParam($position, $value, \PDO::PARAM_LOB, 0, $binary);
		return true;
	}
}
