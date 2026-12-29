<?php

use Prado\Data\TDbConnection;

class MySQLBaseTestConfig extends BaseTestConfig
{
	public function __construct()
	{
		$this->_sqlmapConfigFile = SQLMAP_TESTS . '/maps/MySql/sqlmap.xml';
		$this->_scriptDir = SQLMAP_TESTS . '/scripts/mysql/';
		$this->_features = ['insert_id'];
		// MYSQL_HOST and MYSQL_PORT select a server other than the local socket,
		// such as a MariaDB container at 127.0.0.1.
		$host = getenv('MYSQL_HOST') ?: 'localhost';
		$port = getenv('MYSQL_PORT') ?: '3306';
		$dsn = 'mysql:host=' . $host . ';dbname=prado_unitest;port=' . $port;
		$this->_connection = new TDbConnection($dsn, 'prado_unitest', 'prado_unitest');
	}
}
