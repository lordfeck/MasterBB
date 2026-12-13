<?php
/** Provider-neutral database assertions used by the disposable security suite. */

$phpEx = 'php';
$REMOTE_ADDR = '127.0.0.1';
$_SERVER['REMOTE_ADDR'] = $REMOTE_ADDR;
require_once '/var/www/html/MasterBB/functions.php';
require '/var/www/html/MasterBB/config.php';

$dbtype = isset($dbtype) ? strtolower((string) $dbtype) : 'mysql';
if ($dbtype === 'sqlite') {
	$db = db_connect((string) $dbpath, '', '', 'sqlite');
} else {
	$db = db_connect((string) $dbhost, (string) $dbuser, (string) $dbpasswd, 'mysql');
	if ($db) {
		db_select_db((string) $dbname, $db);
	}
}
if (!$db) {
	fwrite(STDERR, "Unable to connect to the installed database.\n");
	exit(2);
}

function assertion_count($sql, $parameters = array())
{
	global $db;
	$result = $parameters ? db_query_params($sql, $parameters, $db) : db_query($sql, $db);
	$row = $result ? db_fetch_array($result) : false;
	if (!$row) {
		fwrite(STDERR, "Database assertion query failed.\n");
		exit(2);
	}
	return (int) $row['total'];
}

$action = $argv[1] ?? '';
switch ($action) {
	case 'auth-attempts':
		$total = assertion_count('SELECT COUNT(*) AS total FROM auth_attempts');
		$invalid = assertion_count(
			"SELECT COUNT(*) AS total FROM auth_attempts WHERE LENGTH(account_key) != 64 "
			. "OR LENGTH(network_key) != 64 OR account_key LIKE '%ThrottleTarget%' "
			. "OR network_key LIKE '%127.0.0.1%'"
		);
		echo $total . ' ' . $invalid . "\n";
		break;

	case 'reset-token':
		$token = (string) ($argv[2] ?? '');
		if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
			fwrite(STDERR, "Invalid reset token argument.\n");
			exit(2);
		}
		$raw = assertion_count('SELECT COUNT(*) AS total FROM users WHERE user_reset_token = ?', array($token));
		$digest = assertion_count('SELECT COUNT(*) AS total FROM users WHERE user_reset_token = ?', array(hash('sha256', $token)));
		echo $raw . ' ' . $digest . "\n";
		break;

	case 'expire-reset':
		$username = (string) ($argv[2] ?? '');
		$result = db_query_params('UPDATE users SET user_reset_expires = 0 WHERE username = ?', array($username), $db);
		if (!$result || db_affected_rows($result) !== 1) {
			fwrite(STDERR, "Unable to expire the requested reset token.\n");
			exit(2);
		}
		echo "ok\n";
		break;

	case 'credential-state':
		$short_hashes = assertion_count('SELECT COUNT(*) AS total FROM users WHERE user_id > 0 AND LENGTH(user_password) <= 32');
		$reset_tokens = assertion_count('SELECT COUNT(*) AS total FROM users WHERE user_reset_token IS NOT NULL');
		echo $short_hashes . ' ' . $reset_tokens . "\n";
		break;

	case 'bounded-delete':
		$action_name = '__portability_test__';
		db_query_params('DELETE FROM auth_attempts WHERE action_name = ?', array($action_name), $db);
		for ($index = 0; $index < 3; $index++) {
			db_query_params(
				'INSERT INTO auth_attempts (action_name, account_key, network_key, attempted_at, succeeded) VALUES (?, ?, ?, ?, 1)',
				array($action_name, str_repeat('a', 64), str_repeat('b', 64), $index),
				$db
			);
		}
		$deleted = db_query_params(
			'DELETE FROM auth_attempts WHERE attempt_id IN '
			. '(SELECT attempt_id FROM (SELECT attempt_id FROM auth_attempts WHERE action_name = ? ORDER BY attempt_id ASC LIMIT ?) oldest)',
			array($action_name, 2),
			$db
		);
		$remaining = assertion_count('SELECT COUNT(*) AS total FROM auth_attempts WHERE action_name = ?', array($action_name));
		db_query_params('DELETE FROM auth_attempts WHERE action_name = ?', array($action_name), $db);
		if (!$deleted || $remaining !== 1) {
			fwrite(STDERR, "Bounded deletion is not portable for this provider.\n");
			exit(2);
		}
		echo "ok\n";
		break;

	case 'sqlite-state':
		if ($dbtype !== 'sqlite') {
			fwrite(STDERR, "The installed provider is not SQLite.\n");
			exit(2);
		}
		$journal = db_fetch_array(db_query('PRAGMA journal_mode', $db));
		$foreign_keys = db_fetch_array(db_query('PRAGMA foreign_keys', $db));
		$busy_timeout = db_fetch_array(db_query('PRAGMA busy_timeout', $db));
		echo strtolower((string) $journal[0]) . ' ' . (int) $foreign_keys[0] . ' ' . (int) $busy_timeout[0] . "\n";
		break;

	default:
		fwrite(STDERR, "Unknown database assertion.\n");
		exit(2);
}
