<?php
/**
 * Fresh-install schema for the SQLite installer.
 *
 * The application intentionally supports clean installations only, so there
 * are no upgrade or cross-provider data-migration statements here.
 */

function forum_install_sqlite_schema()
{
	$auto_id = 'INTEGER PRIMARY KEY AUTOINCREMENT';
	$username_type = "VARCHAR(40) COLLATE NOCASE DEFAULT '' NOT NULL";
	$disallow_type = 'VARCHAR(50) COLLATE NOCASE';

	return array(
		'catagories' => "CREATE TABLE catagories (
			cat_id $auto_id,
			cat_title VARCHAR(100),
			cat_order VARCHAR(10)
		)",
		'config' => "CREATE TABLE config (
			config_id $auto_id,
			sitename VARCHAR(100),
			allow_html INTEGER,
			allow_bbcode INTEGER,
			allow_sig INTEGER,
			allow_namechange INTEGER DEFAULT 0,
			admin_passwd VARCHAR(32),
			selected INTEGER DEFAULT 0 NOT NULL,
			posts_per_page INTEGER,
			hot_threshold INTEGER,
			topics_per_page INTEGER,
			allow_theme_create INTEGER,
			override_themes INTEGER DEFAULT 0,
			email_sig VARCHAR(255),
			email_from VARCHAR(100),
			default_lang VARCHAR(255),
			UNIQUE (selected)
		)",
		'disallow' => "CREATE TABLE disallow (
			disallow_id $auto_id,
			disallow_username $disallow_type
		)",
		'forums' => "CREATE TABLE forums (
			forum_id $auto_id,
			forum_name VARCHAR(150),
			forum_desc TEXT,
			forum_access INTEGER DEFAULT 1,
			forum_moderator INTEGER,
			forum_topics INTEGER NOT NULL DEFAULT 0,
			forum_posts INTEGER NOT NULL DEFAULT 0,
			forum_last_post_id INTEGER NOT NULL DEFAULT 0,
			cat_id INTEGER,
			forum_type INTEGER DEFAULT 0
		)",
		'forums_last_post_index' => 'CREATE INDEX forums_last_post_index ON forums (forum_last_post_id)',
		'headermetafooter' => 'CREATE TABLE headermetafooter (header TEXT, meta TEXT, footer TEXT)',
		'ranks' => "CREATE TABLE ranks (
			rank_id $auto_id,
			rank_title VARCHAR(50) NOT NULL,
			rank_min INTEGER NOT NULL,
			rank_max INTEGER NOT NULL,
			rank_special INTEGER DEFAULT 0,
			rank_image VARCHAR(255)
		)",
		'ranks_min_index' => 'CREATE INDEX ranks_min_index ON ranks (rank_min)',
		'ranks_max_index' => 'CREATE INDEX ranks_max_index ON ranks (rank_max)',
		'posts' => "CREATE TABLE posts (
			post_id $auto_id,
			topic_id INTEGER DEFAULT 0 NOT NULL,
			forum_id INTEGER DEFAULT 0 NOT NULL,
			poster_id INTEGER NOT NULL,
			post_time VARCHAR(20),
			poster_ip VARCHAR(45)
		)",
		'posts_forum_index' => 'CREATE INDEX posts_forum_index ON posts (forum_id)',
		'posts_topic_index' => 'CREATE INDEX posts_topic_index ON posts (topic_id)',
		'posts_poster_index' => 'CREATE INDEX posts_poster_index ON posts (poster_id)',
		'posts_text' => 'CREATE TABLE posts_text (post_id INTEGER NOT NULL PRIMARY KEY, post_text TEXT)',
		'priv_msgs' => "CREATE TABLE priv_msgs (
			msg_id $auto_id,
			from_userid INTEGER DEFAULT 0 NOT NULL,
			to_userid INTEGER DEFAULT 0 NOT NULL,
			msg_time VARCHAR(20),
			poster_ip VARCHAR(45),
			msg_status INTEGER DEFAULT 0,
			msg_text TEXT
		)",
		'priv_msgs_recipient_index' => 'CREATE INDEX priv_msgs_recipient_index ON priv_msgs (to_userid)',
		'sessions' => "CREATE TABLE sessions (
			sess_id CHAR(64) NOT NULL PRIMARY KEY,
			user_id INTEGER DEFAULT 0 NOT NULL,
			created_at BIGINT NOT NULL,
			last_seen_at BIGINT NOT NULL
		)",
		'sessions_user_index' => 'CREATE INDEX sessions_user_index ON sessions (user_id)',
		'sessions_seen_index' => 'CREATE INDEX sessions_seen_index ON sessions (last_seen_at)',
		'sessions_created_index' => 'CREATE INDEX sessions_created_index ON sessions (created_at)',
		'auth_attempts' => "CREATE TABLE auth_attempts (
			attempt_id $auto_id,
			action_name VARCHAR(32) NOT NULL,
			account_key CHAR(64) NOT NULL,
			network_key CHAR(64) NOT NULL,
			attempted_at BIGINT NOT NULL,
			succeeded INTEGER NOT NULL DEFAULT 0
		)",
		'auth_account_window_index' => 'CREATE INDEX auth_account_window_index ON auth_attempts (action_name, account_key, attempted_at)',
		'auth_network_window_index' => 'CREATE INDEX auth_network_window_index ON auth_attempts (action_name, network_key, attempted_at)',
		'themes' => "CREATE TABLE themes (
			theme_id $auto_id,
			theme_name VARCHAR(35),
			bgcolor VARCHAR(10),
			textcolor VARCHAR(10),
			color1 VARCHAR(10),
			color2 VARCHAR(10),
			table_bgcolor VARCHAR(10),
			header_image VARCHAR(50),
			newtopic_image VARCHAR(50),
			reply_image VARCHAR(50),
			linkcolor VARCHAR(15),
			vlinkcolor VARCHAR(15),
			theme_default INTEGER DEFAULT 0,
			fontface VARCHAR(100),
			fontsize1 VARCHAR(5),
			fontsize2 VARCHAR(5),
			fontsize3 VARCHAR(5),
			fontsize4 VARCHAR(5),
			tablewidth VARCHAR(10),
			replylocked_image VARCHAR(255)
		)",
		'topics' => "CREATE TABLE topics (
			topic_id $auto_id,
			topic_title VARCHAR(100),
			topic_poster INTEGER,
			topic_time VARCHAR(20),
			topic_views INTEGER DEFAULT 0 NOT NULL,
			topic_replies INTEGER NOT NULL DEFAULT 0,
			topic_last_post_id INTEGER NOT NULL DEFAULT 0,
			forum_id INTEGER NOT NULL,
			topic_status INTEGER DEFAULT 0 NOT NULL,
			topic_notify INTEGER DEFAULT 0
		)",
		'topics_forum_index' => 'CREATE INDEX topics_forum_index ON topics (forum_id)',
		'topics_last_post_index' => 'CREATE INDEX topics_last_post_index ON topics (topic_last_post_id)',
		'users' => "CREATE TABLE users (
			user_id $auto_id,
			username $username_type,
			user_regdate VARCHAR(20) NOT NULL,
			user_password VARCHAR(255) DEFAULT '' NOT NULL,
			user_email VARCHAR(50),
			user_icq VARCHAR(15),
			user_website VARCHAR(100),
			user_occ VARCHAR(100),
			user_from VARCHAR(100),
			user_intrest VARCHAR(150),
			user_sig VARCHAR(255),
			user_viewemail INTEGER,
			user_theme INTEGER,
			user_aim VARCHAR(18),
			user_yim VARCHAR(25),
			user_msnm VARCHAR(25),
			user_posts INTEGER DEFAULT 0,
			user_attachsig INTEGER DEFAULT 0,
			user_desmile INTEGER DEFAULT 0,
			user_html INTEGER DEFAULT 0,
			user_bbcode INTEGER DEFAULT 0,
			user_rank INTEGER DEFAULT 0,
			user_level INTEGER DEFAULT 1,
			user_lang VARCHAR(255),
			user_reset_token CHAR(64),
			user_reset_expires BIGINT
		)",
		'whosonline' => "CREATE TABLE whosonline (
			id $auto_id,
			ip VARCHAR(255),
			name VARCHAR(255),
			count VARCHAR(255),
			date VARCHAR(255),
			username VARCHAR(40),
			forum INTEGER
		)",
		'access' => "CREATE TABLE access (
			access_id $auto_id,
			access_title VARCHAR(20)
		)",
		'smiles' => "CREATE TABLE smiles (
			id $auto_id,
			code VARCHAR(50),
			smile_url VARCHAR(100),
			emotion VARCHAR(75)
		)",
		'words' => "CREATE TABLE words (
			word_id $auto_id,
			word VARCHAR(100),
			replacement VARCHAR(100)
		)",
		'banlist' => "CREATE TABLE banlist (
			ban_id $auto_id,
			ban_userid INTEGER,
			ban_ip VARCHAR(45),
			ban_start INTEGER,
			ban_end INTEGER,
			ban_time_type INTEGER
		)",
		'forum_mods' => 'CREATE TABLE forum_mods (forum_id INTEGER NOT NULL, user_id INTEGER NOT NULL)',
		'forum_access' => "CREATE TABLE forum_access (
			forum_id INTEGER NOT NULL,
			user_id INTEGER NOT NULL,
			can_post INTEGER NOT NULL DEFAULT 0,
			PRIMARY KEY (forum_id, user_id)
		)",
	);
}
