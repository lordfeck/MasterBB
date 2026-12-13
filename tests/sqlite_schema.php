<?php
/** Isolated validation of the clean-install SQLite schema and identity collation. */

require '/var/www/html/MasterBB/install_schema.php';

try {
	$db = new PDO('sqlite::memory:', null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
	foreach (forum_install_sqlite_schema() as $name => $statement) {
		$db->exec($statement);
	}
	$db->exec("INSERT INTO users (user_id, username, user_regdate) VALUES (1, 'CaseUser', 'today')");
	$query = $db->prepare('SELECT COUNT(*) FROM users WHERE username = ?');
	$query->execute(array('caseuser'));
	if ((int) $query->fetchColumn() !== 1) {
		throw new RuntimeException('SQLite account identity is not case-insensitive.');
	}
	$tables = (int) $db->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'")->fetchColumn();
	if ($tables !== 21) {
		throw new RuntimeException("Expected 21 application tables, found $tables.");
	}
} catch (Throwable $error) {
	fwrite(STDERR, 'SQLite schema validation failed: ' . $error->getMessage() . "\n");
	exit(1);
}

echo "SQLite schema validation passed.\n";
