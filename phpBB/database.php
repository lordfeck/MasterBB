<?php
/**
 * Minimal PDO adapter for the original phpBB database call shape.
 *
 * Value-bearing queries use native prepared statements. Direct execution is
 * retained only for constant SQL and strictly validated identifiers.
 */

$db_default_connection = null;
$db_default_driver = 'mysql';
$db_last_error = '';
$db_last_errno = 0;

function db_connect($host, $username = '', $password = '', $driver = 'mysql')
{
    global $db_default_connection, $db_default_driver, $db_last_error, $db_last_errno;

    $driver = strtolower((string) $driver);
    if (!in_array($driver, array('mysql', 'sqlite'), true))
    {
        $db_last_error = 'Unsupported database driver.';
        $db_last_errno = 0;
        return false;
    }

    try
    {
        $options = array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_SILENT,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_BOTH,
        );
        if ($driver === 'sqlite')
        {
            if (!is_string($host) || $host === '' || $host[0] !== '/')
            {
                $db_last_error = 'Invalid SQLite database path.';
                $db_last_errno = 0;
                return false;
            }
            $database_exists = is_file($host);
            $connection = new PDO('sqlite:' . $host, null, null, $options);
            $connection->exec('PRAGMA busy_timeout = 5000');
            if (!$database_exists)
            {
                $connection->exec('PRAGMA journal_mode = WAL');
            }
            $connection->exec('PRAGMA synchronous = NORMAL');
            $connection->exec('PRAGMA foreign_keys = ON');
            if (!$database_exists)
            {
                @chmod($host, 0600);
            }
        }
        else
        {
            $options[PDO::ATTR_STRINGIFY_FETCHES] = true;
            $options[PDO::ATTR_EMULATE_PREPARES] = false;
            $options[PDO::MYSQL_ATTR_USE_BUFFERED_QUERY] = true;
            $connection = new PDO("mysql:host=$host;charset=utf8mb4", $username, $password, $options);
        }
    }
    catch (PDOException $exception)
    {
        $db_last_error = 'Database operation failed.';
        $db_last_errno = (int) $exception->getCode();
        db_log_error('connect', $db_last_errno, (string) $exception->getCode());
        return false;
    }

    $db_default_connection = $connection;
    $db_default_driver = $driver;
    $db_last_error = '';
    $db_last_errno = 0;
    return $connection;
}

function db_select_db($database, $connection = null)
{
    global $db_default_connection, $db_default_driver, $db_last_error, $db_last_errno;

    $connection = $connection ?: $db_default_connection;
    if ($connection && $db_default_driver === 'sqlite')
    {
        return true;
    }
    if (!$connection || !db_valid_identifier($database))
    {
        $db_last_error = 'Invalid database connection or database name.';
        $db_last_errno = 0;
        return false;
    }

    $result = $connection->query("USE `$database`");
    if ($result === false)
    {
        db_capture_error($connection);
        return false;
    }

    $connection->exec('SET NAMES utf8mb4');
    return true;
}

function db_valid_identifier($identifier)
{
    return is_string($identifier) && preg_match('/^[A-Za-z0-9_]+$/', $identifier) === 1;
}

function db_query($sql, $connection = null)
{
    global $db_default_connection, $db_last_error, $db_last_errno;

    $connection = $connection ?: $db_default_connection;
    if (!$connection)
    {
        $db_last_error = 'No database connection is available.';
        $db_last_errno = 0;
        return false;
    }

    $result = $connection->query($sql);
    if ($result === false)
    {
        db_capture_error($connection);
        return false;
    }

    $db_last_error = '';
    $db_last_errno = 0;
    return $result;
}

function db_query_params($sql, $parameters = array(), $connection = null)
{
    global $db_default_connection, $db_last_error, $db_last_errno;

    $connection = $connection ?: $db_default_connection;
    if (!$connection)
    {
        $db_last_error = 'No database connection is available.';
        $db_last_errno = 0;
        return false;
    }

    $statement = $connection->prepare($sql);
    if ($statement === false)
    {
        db_capture_error($connection);
        return false;
    }

    foreach ($parameters as $name => $value)
    {
        $placeholder = is_int($name) ? $name + 1 : ':' . ltrim($name, ':');
        $type = PDO::PARAM_STR;
        if (is_int($value) || is_bool($value))
        {
            $type = PDO::PARAM_INT;
            $value = (int) $value;
        }
        else if ($value === null)
        {
            $type = PDO::PARAM_NULL;
        }
        $statement->bindValue($placeholder, $value, $type);
    }

    if (!$statement->execute())
    {
        db_capture_error($statement);
        return false;
    }

    $db_last_error = '';
    $db_last_errno = 0;
    return $statement;
}

function db_fetch_array($result)
{
    return $result ? $result->fetch(PDO::FETCH_BOTH) : false;
}

function db_fetch_row($result)
{
    return $result ? $result->fetch(PDO::FETCH_NUM) : false;
}

function db_fetch_all($result)
{
    return $result ? $result->fetchAll(PDO::FETCH_BOTH) : array();
}

function db_free_result($result)
{
    return $result ? $result->closeCursor() : true;
}

function db_num_rows($result)
{
    // PDO does not define rowCount() for SELECT statements. Callers must use
    // COUNT(*) or consume the result instead; this remains for affected rows.
    return $result ? $result->rowCount() : 0;
}

function db_driver()
{
    global $db_default_driver;
    return $db_default_driver;
}

function db_affected_rows($result)
{
    return $result ? $result->rowCount() : 0;
}

function db_insert_id($connection = null)
{
    global $db_default_connection;
    $connection = $connection ?: $db_default_connection;
    return $connection ? (int) $connection->lastInsertId() : 0;
}

function db_begin_transaction($connection = null)
{
    global $db_default_connection;
    $connection = $connection ?: $db_default_connection;
    return $connection ? $connection->beginTransaction() : false;
}

function db_commit($connection = null)
{
    global $db_default_connection;
    $connection = $connection ?: $db_default_connection;
    return $connection ? $connection->commit() : false;
}

function db_error($connection = null)
{
    global $db_last_error;
    return $db_last_error ?: 'Database operation failed.';
}

function db_errno($connection = null)
{
    global $db_last_errno;
    return $db_last_errno;
}

function db_capture_error($connection)
{
    global $db_last_error, $db_last_errno;
    $details = $connection->errorInfo();
    $db_last_errno = isset($details[1]) ? (int) $details[1] : 0;
    $db_last_error = 'Database operation failed.';
    db_log_error('query', $db_last_errno, isset($details[0]) ? (string) $details[0] : '');
}

function db_log_error($stage, $driver_code, $sql_state)
{
    error_log(json_encode(array(
        'event' => 'database_error',
        'stage' => (string) $stage,
        'driver_code' => (int) $driver_code,
        'sql_state' => preg_replace('/[^A-Za-z0-9]/', '', (string) $sql_state),
    ), JSON_UNESCAPED_SLASHES));
}
