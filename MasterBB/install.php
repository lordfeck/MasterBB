<?php
/***************************************************************************
*                           install.php  -  description
*                              -------------------
*     begin                : Sat Oct 14 2000
*     copyright            : (C) 2001 The phpBB Group
*     email                : support@phpbb.com
* 
*     $Id: install.php,v 1.40 2001/04/17 22:25:25 thefinn Exp $
* 
****************************************************************************/
  
/***************************************************************************
*
*   This program is free software; you can redistribute it and/or modify
*   it under the terms of the GNU General Public License as published by
*   the Free Software Foundation; either version 2 of the License, or
*   (at your option) any later version.
*
***************************************************************************/
include('extention.inc');
include("functions.$phpEx");

function installer_sqlite_progress($db)
{
	$expected_tables = array(
		'access', 'auth_attempts', 'banlist', 'catagories', 'config',
		'disallow', 'forum_access', 'forum_mods', 'forums',
		'headermetafooter', 'posts', 'posts_text', 'priv_msgs', 'ranks',
		'sessions', 'smiles', 'themes', 'topics', 'users', 'whosonline',
		'words',
	);
	$result = db_query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'", $db);
	if (!$result) {
		return array('state' => 'invalid', 'username' => '');
	}
	$tables = array();
	foreach (db_fetch_all($result) as $row) {
		$tables[] = (string) $row['name'];
	}
	sort($tables);
	if (!$tables) {
		return array('state' => 'empty', 'username' => '');
	}
	if ($tables !== $expected_tables) {
		return array('state' => 'invalid', 'username' => '');
	}

	$seed_result = db_query(
		'SELECT '
		. '(SELECT COUNT(*) FROM users WHERE user_id = -1) AS anonymous_rows, '
		. '(SELECT COUNT(*) FROM access) AS access_rows, '
		. '(SELECT COUNT(*) FROM themes) AS theme_rows, '
		. '(SELECT COUNT(*) FROM smiles) AS smile_rows',
		$db
	);
	$seed = $seed_result ? db_fetch_array($seed_result) : false;
	if (!$seed || (int) $seed['anonymous_rows'] !== 1 || (int) $seed['access_rows'] < 5
		|| (int) $seed['theme_rows'] < 7 || (int) $seed['smile_rows'] < 31) {
		return array('state' => 'invalid', 'username' => '');
	}

	$admin_result = db_query('SELECT username FROM users WHERE user_id = 1 AND user_level = 4', $db);
	$admin = $admin_result ? db_fetch_array($admin_result) : false;
	if (!$admin) {
		return array('state' => 'schema', 'username' => '');
	}
	$config_result = db_query('SELECT config_id FROM config WHERE selected = 1', $db);
	$configured = $config_result ? (bool) db_fetch_array($config_result) : false;
	return array(
		'state' => $configured ? 'options' : 'admin',
		'username' => (string) $admin['username'],
	);
}

$config_path = __DIR__ . "/config.$phpEx";
$config_source = @file_get_contents($config_path);
if (is_string($config_source) && str_contains($config_source, "define('PHPBB_INSTALLED', true);")) {
	http_response_code(403);
	die('This board is already installed. The web installer is permanently locked.');
}
if (!is_string($config_source) || !str_contains($config_source, '$phpbbversion') ||
    preg_match('/^\s*\$dbtype\s*=/m', $config_source)) {
	http_response_code(503);
	exit('MasterBB cannot verify the configuration. Check config.php and its permissions before running setup.');
}
if (!is_writable($config_path)) {
	http_response_code(503);
	exit('MasterBB setup is incomplete. The web server needs temporary write access to config.php.<br>
	For the default Docker setup, run this command on the host:
	<pre>docker exec masterbb-phpbb-1 chmod 600 /var/www/html/MasterBB/config.php</pre>
	Refresh this page to continue. The installer will set the file to read-only when setup finishes.');
}

session_name('phpBBinstall');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params(array(
	'path' => rtrim(str_replace('\\', '/', dirname($PHP_SELF)), '/') ?: '/',
	'secure' => forum_request_is_https(),
	'httponly' => true,
	'samesite' => 'Strict',
));
session_start();

$install_cookie_path = rtrim(str_replace('\\', '/', dirname($PHP_SELF)), '/');
$install_cookie_path = $install_cookie_path === '' ? '/' : $install_cookie_path;
forum_csrf_initialize($install_cookie_path, '', forum_request_is_https());
forum_csrf_require_valid_post();

$next = request_string('next', '', 'post');
$done = request_present('done', 'post');
$dbtype = request_string('dbtype', 'mysql', 'post');
$dbserver = request_string('dbserver', '', 'post');
$dbname = request_string('dbname', '', 'post');
$dbuser = request_string('dbuser', '', 'post');
$dbpass = request_string('dbpass', '', 'post');
$dbpath = '';
$username = request_string('username', '', 'post');
$password = request_string('password', '', 'post');
$password_rep = request_string('password_rep', '', 'post');
$email = request_string('email', '', 'post');
$website = request_string('website', '', 'post');
$sig = request_string('sig', '', 'post');
$occ = request_string('occ', '', 'post');
$intrest = request_string('intrest', '', 'post');
$from = request_string('from', '', 'post');
$hint = request_string('hint', '', 'post');
$viewemail = request_int('viewemail', 0, 'post');
$icq = request_string('icq', '', 'post');
$aim = request_string('aim', '', 'post');
$yim = request_string('yim', '', 'post');
$msnm = request_string('msnm', '', 'post');
$name = request_string('name', '', 'post');
$email_from = request_string('email_from', '', 'post');
$email_sig = request_string('email_sig', '', 'post');
$bb = request_string('bb', '', 'post');
$hot = request_string('hot', '', 'post');
$ppp = request_string('ppp', '', 'post');
$tpp = request_string('tpp', '', 'post');
$language = request_string('language', 'english', 'post');
$resume_admin = false;
$resume_notice = '';

if ($next === 'database' && !$done) {
	if (!in_array($dbtype, array('mysql', 'sqlite'), true)) {
		die('The selected database type is not supported.');
	}
	if ($dbtype === 'sqlite') {
		$dbpath = (string) (getenv('MASTERBB_SQLITE_PATH') ?: '/var/lib/masterbb/data/masterbb.sqlite');
		if ($dbpath === '' || $dbpath[0] !== '/' || strlen($dbpath) > 4096) {
			die('The server SQLite database path is invalid.');
		}
		$install_database = array(
			'dbtype' => 'sqlite',
			'dbpath' => $dbpath,
			'dbserver' => '',
			'dbname' => '',
			'dbuser' => '',
			'dbpass' => '',
		);
	} else {
		foreach ([['Database Server Address', $dbserver, 255], ['Database Name', $dbname, 64],
			['Database Username', $dbuser, 128]] as [$label, $value, $limit]) {
			if (trim($value) === '' || strlen($value) > $limit)
				die("$label is required and must be at most $limit bytes. Please go back and try again.");
		}
		if (strlen($dbpass) > 255)
			die('Database Password must be at most 255 bytes. Please go back and try again.');
		$install_database = array(
			'dbtype' => 'mysql',
			'dbpath' => '',
			'dbserver' => $dbserver,
			'dbname' => $dbname,
			'dbuser' => $dbuser,
			'dbpass' => $dbpass,
		);
	}
	session_regenerate_id(true);
	$_SESSION['install_database'] = $install_database;
}
if ($next !== 'database' || $done) {
	$install_database = $_SESSION['install_database'] ?? array();
	$dbtype = (string) ($install_database['dbtype'] ?? 'mysql');
	$dbpath = (string) ($install_database['dbpath'] ?? '');
	$dbserver = (string) ($install_database['dbserver'] ?? '');
	$dbname = (string) ($install_database['dbname'] ?? '');
	$dbuser = (string) ($install_database['dbuser'] ?? '');
	$dbpass = (string) ($install_database['dbpass'] ?? '');
}

if ($next === 'database' && !$done && $dbtype === 'sqlite') {
	$resume_db = db_connect($dbpath, '', '', 'sqlite');
	if (!$resume_db) {
		die('The SQLite database could not be inspected. Please verify the server storage settings.');
	}
	$progress = installer_sqlite_progress($resume_db);
	if ($progress['state'] === 'invalid') {
		die('The SQLite database contains an incomplete or unfamiliar schema. This clean-install-only port will not overwrite it; reset the phpbb-data volume before trying again.');
	}
	if ($progress['state'] === 'schema') {
		$done = true;
		$resume_notice = 'The existing SQLite schema and seed data are complete. Resuming with administrator creation.';
	} else if ($progress['state'] === 'admin' || $progress['state'] === 'options') {
		$next = 'user';
		$resume_admin = true;
		$username = $progress['username'];
		$resume_notice = 'The existing SQLite schema and administrator are complete. Resuming with board configuration.';
	}
}
?>
<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 4.0 Strict//EN">
          <HTML>
          <HEAD>
          <TITLE>MasterBB - Installation</TITLE>
          </HEAD>
          <BODY BGCOLOR="#000000" TEXT="#FFFFFF" LINK="#11C6BD" VLINK="#11C6BD">
  
  
<?php
if ($resume_notice !== '') {
	echo '<P><B>' . html_escape($resume_notice) . '</B></P>';
}
if($next) {
   switch($next) {
    case 'database':
      if(!$done) {
	 echo "Testing DB Connection...";
	 flush();
	 if ($dbtype === 'sqlite') {
	   if(!$db = db_connect($dbpath, '', '', 'sqlite'))
	     die("<font color=\"#FF0000\">The database connection failed. Please verify the server storage settings and try again.");
	   echo "<font color=\"#00FF00\">SQLite Connection Good!</FONT><BR>";
	 } else {
	   if(!$db = db_connect("$dbserver", "$dbuser", "$dbpass", 'mysql'))
	     die("<font color=\"#FF0000\">The database connection failed. Please verify the supplied settings and try again.");
	   echo "<font color=\"#00FF00\">DB Connection Good!</FONT><BR>";
	   flush();
	   echo "Selected database " . html_escape($dbname) . "...";
	   flush();
	   if(!db_valid_identifier($dbname))
	     die("<font color=\"#FF0000\">Invalid database name. Please use only letters, numbers, and underscores.");
	   if(!@db_select_db("$dbname", $db)) {
	      echo "<font color=\"#FF0000\">Database could not be found</font><BR>";
	      flush();
	      echo "Attempting to create database " . html_escape($dbname) . "...";
	      flush();
	      if(!$r = db_query("CREATE DATABASE `$dbname`", $db))
	        die("<font color=\"#FF0000\">The database could not be selected or created. Please create it manually or ask your system administrator and try again.");
	      db_select_db("$dbname", $db);
	      echo "<font color=\"#00FF00\">Database Created!</font><BR>";
	      flush();
	   }
	   else
	     echo "<font color=\"#00FF00\">Database Selected!</font><BR>";
	 }
	 flush();
	 echo "Creating MasterBB tables and inserting default data...<BR>";
	 flush();
	 $tables = array ("categories" => "CREATE TABLE catagories (
							     cat_id int(10) NOT NULL auto_increment,
							     cat_title varchar(100),
							     cat_order varchar(10),
							     PRIMARY KEY (cat_id)
							     )",
			  "config" => "CREATE TABLE config (
							    config_id int(10) NOT NULL auto_increment,
							    sitename varchar(100),
							    allow_html int(2),
							    allow_bbcode int(2),
							    allow_sig int(2),
							    allow_namechange int(2) DEFAULT '0',
							    admin_passwd varchar(32),
							    selected int(2) DEFAULT '0' NOT NULL,
							    posts_per_page int(10),
							    hot_threshold int(10),
							    topics_per_page int(10),
							    allow_theme_create int(10),
							    override_themes int(2) DEFAULT '0',
							    email_sig varchar(255),
							    email_from varchar(100),
							    default_lang varchar(255),
							    UNIQUE selected (selected),
							    PRIMARY KEY (config_id)
							    )",
			  "disallow" => "CREATE TABLE disallow (
								disallow_id int(10) NOT NULL AUTO_INCREMENT,
								disallow_username varchar(50),
								PRIMARY KEY(disallow_id)
								)",
			  "forums" => "CREATE TABLE forums (   
							    forum_id int(10) NOT NULL auto_increment,
							    forum_name varchar(150),
							    forum_desc text, 
							    forum_access int(10) DEFAULT '1',
							    forum_moderator int(10),
							    forum_topics int(10) NOT NULL DEFAULT '0',
							    forum_posts int(10) NOT NULL DEFAULT '0',
							    forum_last_post_id int(10) NOT NULL DEFAULT '0',
							    cat_id int(10),
							    forum_type int(10) DEFAULT '0',
							    KEY(forum_last_post_id),
							    PRIMARY KEY (forum_id)
							    )",
			  "hmf" => "CREATE TABLE headermetafooter (
								   header text,
								   meta text,
								   footer text
								   )",
			  "ranks" => "CREATE TABLE ranks (
							  rank_id int(10) NOT NULL auto_increment,
							  rank_title varchar(50) NOT NULL,
							  rank_min int(10) NOT NULL,
							  rank_max int(10) NOT NULL,
							  rank_special int(2) DEFAULT '0',
							  rank_image varchar(255),
							  PRIMARY KEY(rank_id),
							  KEY (rank_min),
							  KEY (rank_max) 
							  )",
			  "posts" => "CREATE TABLE posts (
							  post_id int(10) NOT NULL auto_increment,
							  topic_id int(10) DEFAULT '0' NOT NULL,
							  forum_id int(10) DEFAULT '0' NOT NULL,
							  poster_id int(10) NOT NULL,
							  post_time varchar(20),
							  poster_ip varchar(45),
							  KEY(post_id),
 							  KEY(forum_id),
							  KEY(topic_id),
				          KEY(poster_id),
							  PRIMARY KEY (post_id)
							  )",
			  "posts_text" => "CREATE TABLE posts_text (
			  						post_id int(10) NOT NULL,
			  						post_text text,
			  						PRIMARY KEY(post_id)
			  						)",
			  "pmsg" => "CREATE TABLE priv_msgs (
							     msg_id int(10) NOT NULL auto_increment,
							     from_userid int(10) DEFAULT '0' NOT NULL,
							     to_userid int(10) DEFAULT '0' NOT NULL,
							     msg_time varchar(20),
							     poster_ip varchar(45),
							     msg_status int(10) DEFAULT '0',
							     msg_text text, 
							     PRIMARY KEY (msg_id),
							     KEY msg_id (msg_id),
							     KEY to_userid (to_userid)
							     )",
			  "sessions" => "CREATE TABLE sessions (
								sess_id char(64) NOT NULL,
								user_id int(10) DEFAULT '0' NOT NULL,
								created_at bigint unsigned NOT NULL,
								last_seen_at bigint unsigned NOT NULL,
								PRIMARY KEY (sess_id),
								KEY user_id (user_id),
								KEY last_seen_at (last_seen_at),
								KEY created_at (created_at)
								)",
			  "auth_attempts" => "CREATE TABLE auth_attempts (
								attempt_id bigint unsigned NOT NULL auto_increment,
								action_name varchar(32) NOT NULL,
								account_key char(64) NOT NULL,
								network_key char(64) NOT NULL,
								attempted_at bigint unsigned NOT NULL,
								succeeded tinyint(1) NOT NULL DEFAULT '0',
								PRIMARY KEY (attempt_id),
								KEY account_window (action_name, account_key, attempted_at),
								KEY network_window (action_name, network_key, attempted_at)
								)",
			  "themes" => "CREATE TABLE themes (
							    theme_id int(10) NOT NULL auto_increment,
							    theme_name varchar(35),
							    bgcolor varchar(10),
							    textcolor varchar(10),
							    color1 varchar(10), 
							    color2 varchar(10),
							    table_bgcolor varchar(10),
							    header_image varchar(50),
							    newtopic_image varchar(50),
							    reply_image varchar(50),
							    linkcolor varchar(15),
							    vlinkcolor varchar(15),
							    theme_default int(2) DEFAULT '0',
							    fontface varchar(100),
							    fontsize1 varchar(5),
							    fontsize2 varchar(5),
							    fontsize3 varchar(5),
							    fontsize4 varchar(5),
							    tablewidth varchar(10),
							    replylocked_image varchar(255),
							    PRIMARY KEY (theme_id)
							    )",
			  "topics" => "CREATE TABLE topics (
							    topic_id int(10) NOT NULL auto_increment,
							    topic_title varchar(100),
							    topic_poster int(10),
							    topic_time varchar(20),
							    topic_views int(10) DEFAULT '0' NOT NULL,
							    topic_replies int(10) NOT NULL DEFAULT '0',
							    topic_last_post_id int(10) NOT NULL DEFAULT '0',
							    forum_id int(10) NOT NULL,
							    topic_status int(10) DEFAULT '0' NOT NULL,
							    topic_notify int(2) DEFAULT '0',
							    KEY(topic_id),
							    KEY(forum_id),
							    KEY(topic_last_post_id),
							    PRIMARY KEY (topic_id) 
							    )",
			  "users" => "CREATE TABLE users (
							  user_id int(10) NOT NULL auto_increment,
							  username varchar(40) DEFAULT '' NOT NULL,
							  user_regdate varchar(20) NOT NULL,
							  user_password varchar(255) DEFAULT '' NOT NULL,
							  user_email varchar(50),
							  user_icq varchar(15),
							  user_website varchar(100),
							  user_occ varchar(100),
							  user_from varchar(100),
							  user_intrest varchar(150),
							  user_sig varchar(255),
							  user_viewemail tinyint(2),
							  user_theme int(10),
							  user_aim varchar(18),  
							  user_yim varchar(25),
							  user_msnm varchar(25),
							  user_posts int(10) DEFAULT '0',
							  user_attachsig int(2) DEFAULT '0',
							  user_desmile int(2) DEFAULT '0',
							  user_html int(2) DEFAULT '0',
							  user_bbcode int(2) DEFAULT '0',
							  user_rank int(10) DEFAULT '0',
							  user_level int(10) DEFAULT '1',
							  user_lang varchar(255),
							  user_reset_token char(64),
							  user_reset_expires bigint unsigned,
							  PRIMARY KEY (user_id)
							  )",
			  "online" => "CREATE TABLE whosonline (
								id int(3) NOT NULL auto_increment,
								ip varchar(255),
								name varchar(255),   
								count varchar(255),
								date varchar(255),
								username varchar(40),  
								forum int(10),
								PRIMARY KEY (id)
								)",
			  "access" => "CREATE TABLE access (   
							   access_id int(10) NOT NULL auto_increment,
							   access_title varchar(20),
							   PRIMARY KEY (access_id)
							   )",

			  "smiles" => "CREATE TABLE smiles (
							    id int(10) NOT NULL AUTO_INCREMENT,
							    code varchar(50),
							    smile_url varchar(100),
							    emotion varchar(75),
							    PRIMARY KEY(id)
							    )",
			  "words" => "CREATE TABLE words (
							  word_id int(10) NOT NULL AUTO_INCREMENT,
							  word varchar(100),
							  replacement varchar(100),
							  PRIMARY KEY(word_id))",
			  "banlist" => "CREATE TABLE banlist(
							     ban_id int(10) NOT NULL AUTO_INCREMENT,
							     ban_userid int(10),
							     ban_ip varchar(45),
							     ban_start int(32),
							     ban_end int(50),
							     ban_time_type int(10),
							     KEY(ban_id),
							     PRIMARY KEY(ban_id))",
			  "forum_mods" => "CREATE TABLE forum_mods (
								   forum_id int(10) NOT NULL,
								   user_id int(10) NOT NULL
								   )",
                          "forum_access" => "CREATE TABLE forum_access(
                                                                      forum_id int(10) NOT NULL,
                                                                      user_id  int(10) NOT NULL,
                                                                      can_post tinyint(1) NOT NULL DEFAULT '0',
                                                                      PRIMARY KEY(forum_id, user_id))");

	 if ($dbtype === 'sqlite') {
	    require_once __DIR__ . '/install_schema.php';
	    $tables = forum_install_sqlite_schema();
	    if (!db_begin_transaction($db))
	      die('<font color="#FF0000">Unable to start SQLite installation transaction.');
	 }

	 $ta_users_data = "INSERT INTO users (user_id, username, user_regdate) VALUES (-1, 'Anonymous', 'May 12, 1978')";
	 $ta_access_data = array("INSERT INTO access VALUES (-1, 'Deleted')",
				 "INSERT INTO access VALUES (1,'User')",
				 "INSERT INTO access VALUES (2,'Moderator')",
				 "INSERT INTO access VALUES (3,'Super Moderator')",
				 "INSERT INTO access VALUES (4,'Administrator')");
	 $ta_themes_data = array("default" => "INSERT INTO themes VALUES (1,'Default','#000000','#FFFFFF','#6C706D','#2E4460','#001100','images/header-dark.svg','images/new_topic-dark.jpg','images/reply-dark.jpg','#11C6BD','#11C6BD', '1', 'sans-serif', '1','2','-2','+1','95%','images/reply_locked-dark.jpg')",
				 "ocean" => "INSERT INTO themes VALUES (2,'Ocean','#FFFFFF','#000000','#CCCCCC','#9BB6DA','#000000','images/header.svg','images/new_topic.jpg','images/reply.jpg','#011001','#2100cc', '0', 'sans-serif', '1','2','-2','+1','95%','images/reply_locked-dark.jpg')",
				 "OCPrices.com" => "INSERT INTO themes VALUES (3,'OCPrices.com','#FFFFFF','#000000','#efefef','#cdcdcd','#001100','images/header.svg','images/new_topic.jpg','images/reply.jpg','#000000','#000000', '0', 'sans-serif', '1','2','-2','+1','95%','images/reply_locked-dark.jpg')",
				 "Midnight Terminal" => "INSERT INTO themes VALUES (4,'Midnight Terminal','#101510','#D5E9D0','#283428','#162116','#0B100B','images/header-dark.svg','images/new_topic-dark.jpg','images/reply-dark.jpg','#75D46C','#A7BD73', '0', 'monospace', '1','2','-2','+1','95%','images/reply_locked-dark.jpg')",
				 "Sepia Gazette" => "INSERT INTO themes VALUES (5,'Sepia Gazette','#F2E6C8','#2D2114','#C9B68B','#E6D7B6','#5B422A','images/header.svg','images/new_topic.jpg','images/reply.jpg','#6D1F1F','#4D2A16', '0', 'serif', '1','2','-2','+1','95%','images/reply_locked-dark.jpg')",
				 "Redmond95" => "INSERT INTO themes VALUES (6,'Redmond95','#008080','#000000','#C0C0C0','#FFFFFF','#808080','images/header.svg','images/new_topic.jpg','images/reply.jpg','#000080','#800080', '0', 'Arial, sans-serif', '1','2','-2','+1','95%','images/reply_locked-dark.jpg')",
				 "Hot Dog Stand" => "INSERT INTO themes VALUES (7,'Hot Dog Stand','#FFFF00','#000000','#FF0000','#00FFFF','#FF00FF','images/header-dark.svg','images/new_topic-dark.jpg','images/reply-dark.jpg','#0000FF','#800080', '0', 'Arial, sans-serif', '1','2','-2','+1','95%','images/reply_locked-dark.jpg')");
	 $ta_smile_data = array(
				"INSERT INTO smiles VALUES (1,':D','icon_biggrin.gif','Very Happy')",
				"INSERT INTO smiles VALUES (2,':-D','icon_biggrin.gif','Very Happy')",
				"INSERT INTO smiles VALUES (3,':grin:','icon_biggrin.gif','Very Happy')",
				"INSERT INTO smiles VALUES (4,':)','icon_smile.gif','Smile')",
				"INSERT INTO smiles VALUES (5,':-)','icon_smile.gif','Smile')",
				"INSERT INTO smiles VALUES (6,':smile:','icon_smile.gif','Smile')",
				"INSERT INTO smiles VALUES (7,':(','icon_frown.gif','Sad')", 
				"INSERT INTO smiles VALUES (8,':-(','icon_frown.gif','Sad')",
				"INSERT INTO smiles VALUES (9,':sad:','icon_frown.gif','Sad')", 
				"INSERT INTO smiles VALUES (10,':o','icon_eek.gif','Surprised')", 
				"INSERT INTO smiles VALUES (11,':-o','icon_eek.gif','Surprised')",
				"INSERT INTO smiles VALUES (12,':eek:','icon_eek.gif','Surprised')",
				"INSERT INTO smiles VALUES (13,':-?','icon_confused.gif','Confused')",
				"INSERT INTO smiles VALUES (14,':???:','icon_confused.gif','Confused')",
				"INSERT INTO smiles VALUES (15,'8)','icon_cool.gif','Cool')",
				"INSERT INTO smiles VALUES (16,'8-)','icon_cool.gif','Cool')",
				"INSERT INTO smiles VALUES (17,':cool:','icon_cool.gif','Cool')",
				"INSERT INTO smiles VALUES (18,':lol:','icon_lol.gif','Laughing')",
				"INSERT INTO smiles VALUES (19,':x','icon_mad.gif','Mad')",
				"INSERT INTO smiles VALUES (20,':-x','icon_mad.gif','Mad')",
				"INSERT INTO smiles VALUES (21,':mad:','icon_mad.gif','Mad')",
				"INSERT INTO smiles VALUES (22,':P','icon_razz.gif','Razz')",
				"INSERT INTO smiles VALUES (23,':-P','icon_razz.gif','Razz')",
				"INSERT INTO smiles VALUES (24,':razz:','icon_razz.gif','Razz')",
				"INSERT INTO smiles VALUES (25,':oops:','icon_redface.gif','Embarrassed')",
				"INSERT INTO smiles VALUES (26,':cry:','icon_cry.gif','Crying (very sad)')",
				"INSERT INTO smiles VALUES (27,':evil:','icon_evil.gif','Evil or Very Mad')",
				"INSERT INTO smiles VALUES (28,':roll:','icon_rolleyes.gif','Rolling Eyes')",
				"INSERT INTO smiles VALUES (29,':wink:','icon_wink.gif','Wink')",
				"INSERT INTO smiles VALUES (30,';)','icon_wink.gif','Wink')",
				"INSERT INTO smiles VALUES (31,';-)','icon_wink.gif','Wink')");
	 
	 echo "<TABLE BORDER=\"0\">\n";
	 foreach($tables as $name => $table) {
	    $label = $name === 'catagories' ? 'categories' : $name;
	    echo "<TR><TD>Creating table $label</TD> ";
	    if(!$r = db_query($table, $db))
	      die("<TD><font color=\"#FF0000\">ERROR! Could not create table. Reason: <b>". db_error()."</b></TD></TR></TABLE>");
	    echo "<TD><font color=\"#00FF00\">[OK]</FONT></TD></TR>";
	    flush();
	 }
	 echo "<TR><TD>Inserting default data</TD>";
	 if(!$r = db_query($ta_users_data, $db))
	   die("<TD>Error could not insert data into the users table. Reason: ". db_error() ."</TD></TR></TABLE>");
	 for($x = 0; $x < count($ta_access_data); $x++) {
	    if(!$r = db_query($ta_access_data[$x], $db))
	      die("<TD>Error, could not insert data into the access table. Reason: ". db_error() . "</TD></TR></TABLE>");
	 }
	 foreach($ta_themes_data as $name => $theme) {
	    if(!$r = db_query($theme, $db))
	      die("<TD><font color=\"#FF0000\">ERROR! Could not enter theme data. Reason: <b>". db_error()."</b></TD></TR></TABLE>");
	 }
	 for($x = 0; $x < count($ta_smile_data); $x++) { 
	    if(!$r = db_query($ta_smile_data[$x], $db))
	       die("<TD>Error, could not insert data into the access table. Reason: ". db_error() . "</TD></TR></TABLE>");
	 }
	 if ($dbtype === 'sqlite' && !db_commit($db))
	   die('<TD>Error, could not commit the SQLite installation.</TD></TR></TABLE>');
	 echo "<TD><font color=\"#00FF00\">[OK]</FONT></TD></TR>";
	 echo "</TABLE>";

	 echo "<font color=\"#00FF00\">Database Created Successfully!</FONT><BR>";
?>
	   <CENTER>
	   <FORM METHOD="POST" ACTION="<?php echo $PHP_SELF ?>">
	   <INPUT TYPE="HIDDEN" NAME="done" VALUE="1">
	   <INPUT TYPE="HIDDEN" NAME="next" VALUE="database">
	   <INPUT TYPE="SUBMIT" VALUE="Next >">
	   </FORM>
	   </CENTER>
<?php	   
	   
      }
      else {
	 $color1 = "#6C706D";
	 $color2 = "#2E4460";
?>
	    <FORM METHOD="POST" ACTION="<?php echo $PHP_SELF ?>">
	           <TABLE BORDER="0" CELLPADDING="1" CELLSPACING="0" ALIGN="CENTER" VALIGN="TOP" WIDTH="95%">
	                 <TR>
	                 <TD BGCOLOR="#001100">
	                 <TABLE BORDER="0" CELLPADDING="1" CELLSPACING="1" WIDTH="100%">
	                       <TR BGCOLOR="#6C706D" ALIGN="CENTER">
	                       <TD COLSPAN="2"><b>MasterBB Installer</b></TD>
	                       </TR>
	                       <TR BGCOLOR="#2E4460" ALIGN="LEFT">
	                       <TD COLSPAN="2">Now that you have created your database you must create an 'Administrator', a user who will be able to alter the settings of the forum. You can use your own username for this. Other Administrators can be added after the installation is completed.</TD>
	                       </TR>
	                       <TR>
	   <TR ALIGN="LEFT">
	   <TD  BGCOLOR="<?php echo $color1?>"  width=25%><b>Username: *</b><br><FONT SIZE=-2>(Must be unique. No 2 users can have the same Username)</FONT></TD>
	   <TD  BGCOLOR="<?php echo $color2?>"><INPUT TYPE="TEXT" NAME="username" SIZE="25" MAXLENGTH="40"></TD>
	   </TR>
	   <TR ALIGN="LEFT">
	   <TD  BGCOLOR="<?php echo $color1?>" width=25%><b>Password: *</b></TD>
	   <TD  BGCOLOR="<?php echo $color2?>"><INPUT TYPE="PASSWORD" NAME="password" SIZE="25" MAXLENGTH="255"></TD>
	   </TR>
	   <TR ALIGN="LEFT">
	   <TD  BGCOLOR="<?php echo $color1?>" width=25%><b>Retype Password: *</b></TD>
	   <TD  BGCOLOR="<?php echo $color2?>"><INPUT TYPE="PASSWORD" NAME="password_rep" SIZE="25" MAXLENGTH="255"></TD>
	   </TR>
	   <TR ALIGN="LEFT">
	   <TD  BGCOLOR="<?php echo $color1?>"  width=25%><b>Email Address: *<b></TD>
	   <TD  BGCOLOR="<?php echo $color2?>"><INPUT TYPE="TEXT" NAME="email" SIZE="25" MAXLENGTH="50"></TD>
	   </TR>
	   <TR ALIGN="LEFT">
	   <TD  BGCOLOR="<?php echo $color1?>"  width=25%><b>ICQ Number:</b></TD>
	   <TD  BGCOLOR="<?php echo $color2?>"><INPUT TYPE="TEXT" NAME="icq" SIZE="10" MAXLENGTH="15"></TD>
	   </TR>
	   <TR ALIGN="LEFT">
	   <TD  BGCOLOR="<?php echo $color1?>"  width=25%><b>AIM Name:</b></TD>
	   <TD  BGCOLOR="<?php echo $color2?>"><INPUT TYPE="TEXT" NAME="aim" SIZE="15" MAXLENGTH="18"></TD>
	   </TR>
	   <TR ALIGN="LEFT">
	   <TD  BGCOLOR="<?php echo $color1?>"  width=25%><b>Yahoo Messenger:</b></TD>
	   <TD  BGCOLOR="<?php echo $color2?>"><INPUT TYPE="TEXT" NAME="yim" SIZE="25" MAXLENGTH="25"></TD>
	   </TR>
	   <TR ALIGN="LEFT">
	   <TD  BGCOLOR="<?php echo $color1?>"  width=25%><b>MSN Messenger:</b></TD>
	   <TD  BGCOLOR="<?php echo $color2?>"><INPUT TYPE="TEXT" NAME="msnm" SIZE="25" MAXLENGTH="25"></TD>
	   </TR>
	   <TR ALIGN="LEFT">
	   <TD  BGCOLOR="<?php echo $color1?>"  width=25%><b>Website Address:</b></TD>
	   <TD  BGCOLOR="<?php echo $color2?>"><INPUT TYPE="TEXT" NAME="website" SIZE="25" MAXLENGTH="40" VALUE="http://"></TD>
	   </TR>
	   <TR ALIGN="LEFT">
	   <TD  BGCOLOR="<?php echo $color1?>"  width=25%><b>Location:</b></TD>
	   <TD  BGCOLOR="<?php echo $color2?>"><INPUT TYPE="TEXT" NAME="from" SIZE="25" MAXLENGTH="40"></TD>
	   </TR>
	   <TR ALIGN="LEFT">
	   <TD  BGCOLOR="<?php echo $color1?>"  width=25%><b>Occupation:</b></TD>
	   <TD  BGCOLOR="<?php echo $color2?>"><INPUT TYPE="TEXT" NAME="occ" SIZE="25" MAXLENGTH="40"></TD>
	   </TR>
	   <TR ALIGN="LEFT">
	   <TD  BGCOLOR="<?php echo $color1?>"  width=25%><b>Interests:</b></TD>
	   <TD  BGCOLOR="<?php echo $color2?>"><INPUT TYPE="TEXT" NAME="intrest" SIZE="25" MAXLENGTH="40"></TD>
	   </TR>
	   <TR ALIGN="LEFT">
	   <TD  BGCOLOR="<?php echo $color1?>" width=25%><b>Signature:</b><br><font size=-2>This is a block of text that can be added to posts you make.<BR>255 chars max!</font></TD>
	   <TD  BGCOLOR="<?php echo $color2?>"><TEXTAREA NAME="sig" ROWS=6 COLS=45></TEXTAREA></TD>
	   </TR>
	   <TR ALIGN="LEFT">
	   <TD  BGCOLOR="<?php echo $color1?>" width=25%><b>Options:</b></TD>
	   <TD  BGCOLOR="<?php echo $color2?>"><INPUT TYPE="CHECKBOX" NAME="viewemail" VALUE="1"> Allow other users to view my email address<BR>
	   <INPUT TYPE="CHECKBOX" NAME="cookie_username" VALUE="1"> Store username in a cookie for 1 year.<BR>
	   </TD>
	   </TR>
	   <TR ALIGN="LEFT">
	   <TD  BGCOLOR="<?php echo $color1?>" colspan = 2><font size=-1>Items marked with a * are required</font></TD>
	   </TR>
	   <TR>
	   <TD  BGCOLOR="<?php echo $color1?>" colspan=2 ALIGN="CENTER">
	   <INPUT TYPE="HIDDEN" NAME="next" VALUE="user">
	   <INPUT TYPE="SUBMIT" VALUE="Next >">&nbsp;<INPUT TYPE="RESET" VALUE="Clear">
	   </TR>
	   </TABLE></TD></TR></TABLE>
	   </FORM>
<?php	   
	 
      }
      break;
    case 'user':
      $db = $dbtype === 'sqlite'
	? db_connect($dbpath, '', '', 'sqlite')
	: db_connect("$dbserver", "$dbuser", "$dbpass", 'mysql');
      if(!$db)
	die("<font color=\"#FF0000\">The database connection failed. Please restart installation and verify the supplied settings.");
      if ($dbtype === 'mysql')
	db_select_db("$dbname", $db);

      if (!$resume_admin) {
      if (trim($username) === '')
	die('Administrator Username is required. Please go back and enter a username.');
      if ($password === '')
	die('Administrator Password is required. Please go back and enter a password.');
      if (!forum_valid_email($email) || strlen($email) > 50)
	die('Administrator Email Address must be a valid email address of at most 50 bytes. Please go back and try again.');
      if (trim($website) !== 'http://' && !forum_valid_web_url($website))
	die('Website Address must be an HTTP or HTTPS URL of at most 100 bytes. Please go back and correct it or leave it blank.');
      foreach ([['Username', $username, 40], ['Signature', $sig, 255], ['Occupation', $occ, 100],
	['Interests', $intrest, 150], ['Location', $from, 100], ['ICQ Number', $icq, 15],
	['AIM Name', $aim, 18], ['Yahoo Messenger', $yim, 25], ['MSN Messenger', $msnm, 25]] as [$label, $value, $limit]) {
	if (strlen($value) > $limit)
		die("$label must be at most $limit bytes. Please go back and shorten it.");
      }
      
      if($password != $password_rep)
	die("The passwords you entered do not match. Please go back and try again");
	  if($password_error = forum_password_error($password))
	die($password_error . " Please go back and try again.");
      $sig = str_replace("\n", "<BR>", $sig);
      $passwd = forum_hash_password($password);
      $regdate = date("M d, Y");
      
      if(trim($website) == "http://")
	$website = "";
      
      if($viewemail == 1) {
	 $sqlviewemail = "1";
      }
      else {
	 $sqlviewemail = "0";
      }
      $sql = "INSERT INTO users (user_id, username, user_regdate, user_email, user_icq, user_password, user_occ, user_intrest, user_from, user_website, user_sig,
			         user_aim, user_viewemail, user_yim, user_msnm, user_level)
	                         VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 4)";
      if(!$result = db_query_params($sql, array($username, $regdate, $email, $icq, $passwd, $occ, $intrest, $from, $website, $sig, $aim, (int) $sqlviewemail, $yim, $msnm), $db))
	die("An error occurred while creating the administrator. Please go back and try again.");
      }
      $name = 'This Site';
      $email_from = 'webmaster@example.com';
      $email_sig = "Yours Truly,\n\nThe Site Admin";
      $bb = $sig = '1';
      $hot = $ppp = '15';
      $tpp = '50';
      $language = 'english';
      // Fall through to the same form used for validation retries.
    case 'options':
      $errors = [];
      if (trim($name) === '' || strlen($name) > 100)
	$errors[] = 'Site Name is required and must be at most 100 bytes.';
      if (!forum_valid_email($email_from))
	$errors[] = 'Email From Address must be a valid email address of at most 100 bytes, such as webmaster@example.com.';
      if (!forum_valid_language($language))
	$errors[] = 'Forum Language must be selected from the list.';
      if (!in_array($bb, ['0', '1'], true))
	$errors[] = 'Allow BBCode requires Yes or No.';
      if (!in_array($sig, ['0', '1'], true))
	$errors[] = 'Allow Signatures requires Yes or No.';
      foreach ([['Hot Topic Threshold', $hot, 0, 999], ['Posts per Page', $ppp, 1, 100],
	['Topics per Forum', $tpp, 1, 100]] as [$label, $value, $min, $max]) {
	if (!preg_match('/^[0-9]{1,3}$/D', $value) || (int) $value < $min || (int) $value > $max)
		$errors[] = "$label must be a whole number from $min to $max.";
      }
      if ($next !== 'options' || $errors) {
      $color1 = "#6C706D";
      $color2 = "#2E4460";
      $lang_select = language_select($language, "language");

      
?>
	<FORM METHOD="POST" ACTION="<?php echo $PHP_SELF ?>">
	<TABLE BORDER="0" CELLPADDING="1" CELLSPACING="0" ALIGN="CENTER" VALIGN="TOP" WIDTH="95%">
	<TR>
	<TD BGCOLOR="#001100">
	<TABLE BORDER="0" CELLPADDING="1" CELLSPACING="1" WIDTH="100%">
	<TR BGCOLOR="#6C706D" ALIGN="CENTER">
	<TD COLSPAN="2"><b>MasterBB Installer</b></TD>
	</TR>
	<TR BGCOLOR="#2E4460" ALIGN="LEFT">
	<TD COLSPAN="2"><?php if ($errors) {
		echo '<b>Please correct the following settings</b><ul>';
		foreach ($errors as $error) echo '<li>' . html_escape($error) . '</li>';
		echo '</ul>';
	} else { ?>Administrator user, <b><?php echo html_escape($username) ?></b>, is ready. Next, set the forum options.<?php } ?></TD>
	</TR>
	<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD>Site Name:</TD>
	<TD><INPUT TYPE="TEXT" NAME="name" SIZE="30" MAXLENGTH="100" VALUE="<?= html_escape($name) ?>"></TD>
	</TR>
	<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD>Email From Address:<br><font size="-1"><i>(This is the email address that will appear on all emails sent by the forums)</i></td>
	<TD><INPUT TYPE="TEXT" NAME="email_from" SIZE="30" MAXLENGTH="100" VALUE="<?= html_escape($email_from) ?>"><br>Use your own sender address before enabling email.</TD>
	</TR>         
	<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD>Email Signature:<br><font size="-1"><i>(This is the email signature that will appear at the end of all emails sent by the forums)</i>
	<TD><TEXTAREA NAME="email_sig" ROWS="5" COLS="15"><?= html_escape($email_sig) ?></TEXTAREA></TD>
	</TR>  
	<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD>Raw HTML:</TD>
	<TD><INPUT TYPE="HIDDEN" NAME="html" VALUE="0">Disabled (use BBCode instead)</TD>
	</TR>
	<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD>Allow BBCode:</TD>
	<TD><INPUT TYPE="RADIO" NAME="bb" VALUE="1"<?= $bb === '1' ? ' CHECKED' : '' ?>> Yes <INPUT TYPE="RADIO" NAME="bb" VALUE="0"<?= $bb === '0' ? ' CHECKED' : '' ?>> No</TD>
	</TR>                    
	<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD>Allow Signatures:</TD>
	<TD><INPUT TYPE="RADIO" NAME="sig" VALUE="1"<?= $sig === '1' ? ' CHECKED' : '' ?>> Yes <INPUT TYPE="RADIO" NAME="sig" VALUE="0"<?= $sig === '0' ? ' CHECKED' : '' ?>> No</TD>
	</TR>
	<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD>Hot Topic Threshold:</FONT></TD>
	<TD><INPUT TYPE="TEXT" NAME="hot" SIZE="3" MAXLENGTH="3" VALUE="<?= html_escape($hot) ?>"></TD>
	</TR>
	<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD>Posts per Page:</FONT><br></TD>
	<TD><INPUT TYPE="TEXT" NAME="ppp" SIZE="3" MAXLENGTH="3" VALUE="<?= html_escape($ppp) ?>"></TD>
	</TR>
	<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD>Topics per Forum:</TD>
	<TD><INPUT TYPE="TEXT" NAME="tpp" SIZE="3" MAXLENGTH="3" VALUE="<?= html_escape($tpp) ?>"></TD>
	</TR>
	<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD>Forum Language:</TD>
	<TD><?php echo $lang_select?></TD>
	</TR>
	<TD BGCOLOR="<?php echo $color1?>" colspan=2 ALIGN="CENTER">
	<INPUT TYPE="HIDDEN" NAME="next" VALUE="options">
	<INPUT TYPE="SUBMIT" VALUE="Next >">&nbsp;<INPUT TYPE="RESET" VALUE="Clear">
	</TR>
	</TABLE></TD></TR></TABLE>
	</FORM>
<?php	
	
      break;
      }
      $db = $dbtype === 'sqlite'
	? db_connect($dbpath, '', '', 'sqlite')
	: db_connect("$dbserver", "$dbuser", "$dbpass", 'mysql');
      if(!$db)
	die("<font color=\"#FF0000\">The database connection failed. Please restart installation and verify the supplied settings.");
      if ($dbtype === 'mysql')
	db_select_db("$dbname", $db);
      
      $settings = array($name, 0, (int) $bb, (int) $sig, (int) $hot, (int) $ppp, (int) $tpp, $email_from, $email_sig, $language);
      $existing_config = db_query('SELECT config_id FROM config WHERE selected = 1', $db);
      $existing_config = $existing_config ? db_fetch_array($existing_config) : false;
      if ($existing_config) {
	 $sql = "UPDATE config SET sitename = ?, allow_html = ?, allow_bbcode = ?, allow_sig = ?, hot_threshold = ?, posts_per_page = ?, topics_per_page = ?, email_from = ?, email_sig = ?, default_lang = ? WHERE config_id = ?";
	 $settings[] = (int) $existing_config['config_id'];
      } else {
	 $sql = "INSERT INTO config (sitename, allow_html, allow_bbcode, allow_sig, hot_threshold, posts_per_page, topics_per_page, email_from, email_sig, selected, default_lang) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)";
      }
      $result = db_query_params($sql, $settings, $db);
      if (!$result) {
	 die("Error - Cannot update the database.</FONT>");
      }
      $config_file = file("./config.$phpEx");
      if(!strstr($config_file[count($config_file)-1], '?>') ) {  // Last line of config file shouldn't contain php closing tag.
	 if(!$fp = fopen("./config.$phpEx", "a"))
	   die("Error opening config.$phpEx, please check and make sure it exists in the same directory as this installation script and then try again.");
	 $config_data = '$dbtype = ' . var_export($dbtype, true) . ';' . "\n".
	   '$dbpath = ' . var_export($dbpath, true) . ';' . "\n".
	   '$dbhost = ' . var_export($dbserver, true) . ';' . "\n".
	   '$dbname = ' . var_export($dbname, true) . ';' . "\n".
	   '$dbuser = ' . var_export($dbuser, true) . ';' . "\n".
	   '$dbpasswd = ' . var_export($dbpass, true) . ';' . "\n".
	   "define('PHPBB_INSTALLED', true);" . "\n".
	   '?>' . "\n";
	 fputs($fp, $config_data);
	 fflush($fp);
	 fclose($fp);
	 @chmod($config_path, 0400);
	 $_SESSION = array();
	 if (ini_get('session.use_cookies')) {
		$params = session_get_cookie_params();
		setcookie(session_name(), '', array(
			'expires' => time() - 3600,
			'path' => $params['path'],
			'secure' => $params['secure'],
			'httponly' => true,
			'samesite' => 'Strict',
		));
	 }
	 session_destroy();
      } else print "DB config was probably already added. Did not modify DB config.<br>\n";
?>
<FORM METHOD="POST" ACTION="<?php echo $PHP_SELF ?>">
                   <TABLE BORDER="0" CELLPADDING="1" CELLSPACING="0" ALIGN="CENTER" VALIGN="TOP" WIDTH="95%">
                         <TR>
                         <TD BGCOLOR="#001100">
                         <TABLE BORDER="0" CELLPADDING="1" CELLSPACING="1" WIDTH="100%">
                               <TR BGCOLOR="#6C706D" ALIGN="CENTER">
                               <TD COLSPAN="2"><b>MasterBB Installer</b></TD>
                               </TR>
                               <TR BGCOLOR="#2E4460" ALIGN="LEFT">
                               <TD COLSPAN="2">Congratulations! You have now successfully installed MasterBB.
<P>Setup is locked. Visit the <a href="admin/">Administration Area</a> to configure your forums.
<P>Thank you for choosing MasterBB.</TD>
</TR>
</TABLE></TD></TR></TABLE>		     
<?php
      break;
      }
}
else {  // First screen

?>
	<FORM METHOD="POST" ACTION="<?php echo $PHP_SELF ?>">
	<TABLE BORDER="0" CELLPADDING="1" CELLSPACING="0" ALIGN="CENTER" VALIGN="TOP" WIDTH="95%">
	      <TR>
	      <TD BGCOLOR="#001100">
	      <TABLE BORDER="0" CELLPADDING="1" CELLSPACING="1" WIDTH="100%">
	            <TR BGCOLOR="#6C706D" ALIGN="CENTER">
	            <TD COLSPAN="2"><b>MasterBB Installer</b></TD>
	            </TR>
	            <TR BGCOLOR="#2E4460" ALIGN="LEFT">
	            <TD COLSPAN="2">Thank you for choosing MasterBB. This install will take only a few minutes of your time and when it is complete you will
	                have a forum that is ready to be posted to.<BR>The first step is to setup your database. In the form below please fill
	                in all relevant areas of the form and press the 'next' button. SQLite uses the server-configured data file and ignores
	                the MariaDB connection fields.
	            </TD>
	            </TR>
	            <TR ALIGN="LEFT">
                    <TD BGCOLOR="#6C706D">Database Type:</TD>
	            <TD BGCOLOR="#2E4460"><SELECT NAME="dbtype"><OPTION VALUE="mysql">MariaDB / MySQL</OPTION><OPTION VALUE="sqlite">SQLite</OPTION></SELECT></TD>
	            </TR>
	            <TR ALIGN="LEFT">
                    <TD BGCOLOR="#6C706D">Database Server Address:</TD>
	            <TD BGCOLOR="#2E4460"><INPUT TYPE="TEXT" NAME="dbserver" SIZE="30" VALUE="localhost"></TD>
	            </TR>
	            <TR>
                    <TD BGCOLOR="#6C706D">Database Name:</TD>
	            <TD BGCOLOR="#2E4460"><INPUT TYPE="TEXT" NAME="dbname" SIZE="30" VALUE="phpbb"></TD>
	            <TR>
	            <TD BGCOLOR="#6C706D">Database User name:</TD>
	            <TD BGCOLOR="#2E4460"><INPUT TYPE="TEXT" NAME="dbuser" SIZE="30" VALUE="root"></TD>
	            </TR>
	            <TR>
                    <TD BGCOLOR="#6C706D">Database Password:</TD>
	            <TD BGCOLOR="#2E4460"><INPUT TYPE="PASSWORD" NAME="dbpass" SIZE="30"></TD>
	            </TR>
	            <TR BGCOLOR="#6C706D" ALIGN="CENTER">
	            <TD COLSPAN="2"><INPUT TYPE="HIDDEN" NAME="next" VALUE="database"><INPUT TYPE="SUBMIT" VALUE="Next >"></TD>
	            </TR>
	      </TABLE>
	</TD>
	</TR>
      </TABLE>
<?php      

}
?>
</BODY>
</HTML>

	
