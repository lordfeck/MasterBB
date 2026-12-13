<?php
/***************************************************************************
                          auth.php  -  description
                             -------------------
    begin                : Sat June 17 2000
    copyright            : (C) 2001 The phpBB Group
    email                : support@phpbb.com

    $Id: auth.php,v 1.54 2001/08/11 14:18:55 psotfx Exp $

 ***************************************************************************/

/***************************************************************************
 *
 *   This program is free software; you can redistribute it and/or modify
 *   it under the terms of the GNU General Public License as published by
 *   the Free Software Foundation; either version 2 of the License, or
 *   (at your option) any later version.
 *
 ***************************************************************************/
// Set the error reporting to a sane value:
error_reporting  (E_ERROR | E_WARNING | E_PARSE); // This will NOT report uninitialized variables

// A persisted Docker configuration can still contain the original default.
// Rebase its derived URLs without rewriting the locked file or custom paths.
if ($url_phpbb === '/phpBB' && str_starts_with($PHP_SELF, '/MasterBB/')) {
	foreach (['url_phpbb', 'url_admin', 'url_images', 'url_smiles', 'url_phpbb_index',
		'url_admin_index', 'cookiepath', 'reply_wquote_image', 'folder_image',
		'hot_folder_image', 'newposts_image', 'hot_newposts_image', 'posticon',
		'edit_image', 'profile_image', 'email_image', 'locked_image', 'locktopic_image',
		'deltopic_image', 'movetopic_image', 'unlocktopic_image', 'ip_image',
		'www_image', 'icq_add_image', 'images_aim', 'images_yim', 'images_msnm'] as $setting) {
		$$setting = preg_replace('~^/phpBB(?=/|$)~', '/MasterBB', $$setting);
	}
	unset($setting);
}

// Setup owns the writable configuration until the installer writes its lock.
$config_file_name = __DIR__ . "/config.$phpEx";
if (!defined('PHPBB_INSTALLED')) {
	if (!isset($url_phpbb, $phpbbversion) || isset($dbtype) || !is_readable($config_file_name)) {
		http_response_code(503);
		exit('MasterBB cannot load its configuration. Check config.php and its permissions.');
	}
	header('Cache-Control: no-store');
	header('Location: ' . rtrim($url_phpbb, '/') . "/install.$phpEx", true, 303);
	exit;
}

if (strpos(' ' . $PHP_SELF, $url_admin))
{
	include("../fix.$phpEx");
}
else
{
	include("fix.$phpEx");
}

forum_csrf_initialize($cookiepath, $cookiedomain, $cookiesecure);
forum_csrf_require_valid_post();

if (is_writable($config_file_name))
{
	http_response_code(503);
	?>
	MasterBB cannot start because the web server can write to config.<?php echo $phpEx?>.<br><br>

	In the default Docker setup, the web server owns this file. Both 600 and 644
	allow the owner to write. Run this command on the Docker host to make the file read-only:
	<pre>docker exec masterbb-phpbb-1 chmod 400 /var/www/html/MasterBB/config.<?php echo $phpEx?></pre>

	If your container has a different name, substitute it for masterbb-phpbb-1.<br>
	For other installations, give the web server read access only to the configuration file.<br><br>
	Refresh this page after changing the permissions.

	<?php
	exit();
}

// Make a database connection.
$dbtype = isset($dbtype) ? strtolower((string) $dbtype) : 'mysql';
$dbpath = isset($dbpath) ? (string) $dbpath : '';
if ($dbtype === 'sqlite') {
	$db = @db_connect($dbpath, '', '', 'sqlite');
} else {
	$db = @db_connect("$dbhost", "$dbuser", "$dbpasswd", 'mysql');
}
if(!$db)
	die('<font size=+1>An Error Occurred</font><hr>MasterBB was unable to connect to the database. Please verify the installed database configuration.');
if($dbtype === 'mysql' && !@db_select_db("$dbname",$db))
	die('<font size=+1>An Error Occurred</font><hr>MasterBB was unable to select its database. Please make sure you ran the installation script.');

if(is_banned($REMOTE_ADDR, "ip", $db))
  die($l_banned);


// Setup forum Options.
$sitename = '';
$allow_html = 0;
$allow_bbcode = 0;
$allow_sig = 0;
$allow_namechange = 0;
$posts_per_page = 20;
$hot_threshold = 0;
$topics_per_page = 20;
$override_user_themes = 0;
$email_sig = '';
$email_from = '';
$default_lang = 'english';
$sys_lang = $default_lang;
$theme = false;
$username = isset($username) ? $username : request_string('username', '', 'post');
$password = isset($password) ? $password : request_string('password', '', 'post');
$l_banned = 'You have been banned from this forum.';

$sql = "SELECT * FROM config WHERE selected = 1";
if($result = db_query($sql, $db)) {
   if($myrow = db_fetch_array($result)) {
      $sitename = stripslashes($myrow["sitename"]);
      // Raw user-authored HTML is intentionally unsupported in the hardened port.
      $allow_html = 0;
      $allow_bbcode = $myrow["allow_bbcode"];
      $allow_sig = $myrow["allow_sig"];
      $allow_namechange = $myrow["allow_namechange"];
      $posts_per_page = $myrow["posts_per_page"];
      $hot_threshold = $myrow["hot_threshold"];
      $topics_per_page = $myrow["topics_per_page"];
      $override_user_themes = $myrow["override_themes"];
      $email_sig = stripslashes($myrow["email_sig"]);
      $email_from = $myrow["email_from"];
      $default_lang = $myrow["default_lang"];
      $sys_lang = $default_lang;
   }
	db_free_result($result);
}
if (!forum_valid_language($default_lang)) {
	$default_lang = 'english';
	$sys_lang = 'english';
}

// We MUST do this up here, so it's set even if the cookie's not present.
$user_logged_in = 0;
$logged_in = 0;
$userdata = Array(
	"username" => '',
	"user_id" => 0,
	"user_level" => 0,
	"user_theme" => 0,
	"user_lang" => ''
);

// Check for a cookie on the users's machine.
// If the cookie exists, build an array of the users info and setup the theme.

// new code for the session ID cookie..
if(isset($HTTP_COOKIE_VARS[$sesscookiename])) {
	$sessid = $HTTP_COOKIE_VARS[$sesscookiename];
	$userid = get_userid_from_session($sessid, $sesscookietime, $REMOTE_ADDR, $db);

	if ($userid) {
	   $user_logged_in = 1;
	   update_session_time($sessid, $db);

	   $userdata = get_userdata_from_id($userid, $db);
	   if(is_banned($userdata[user_id], "username", $db))
	     die($l_banned);
	   $theme = setuptheme($userdata["user_theme"], $db);
	   if($theme)
	   {
	      $bgcolor = $theme["bgcolor"];
	      $table_bgcolor = $theme["table_bgcolor"];
	      $textcolor = $theme["textcolor"];
	      $color1 = $theme["color1"];
	      $color2 = $theme["color2"];
	      $header_image = $theme["header_image"];
	      $newtopic_image = $theme["newtopic_image"];
	      $reply_image = $theme["reply_image"];
	      $linkcolor = $theme["linkcolor"];
	      $vlinkcolor = $theme["vlinkcolor"];
	      $FontFace = $theme["fontface"];
	      $FontSize1 = $theme["fontsize1"];
	      $FontSize2 = $theme["fontsize2"];
	      $FontSize3 = $theme["fontsize3"];
	      $FontSize4 = $theme["fontsize4"];
	      $tablewidth = $theme["tablewidth"];
	      $TableWidth = $tablewidth;
	      $reply_locked_image = $theme["replylocked_image"];

	   }
	   // Use the language the user has chosen
	   if($userdata["user_lang"] != '' && forum_valid_language($userdata["user_lang"]))
	     $default_lang = $userdata["user_lang"];
	} else {
		clear_forum_cookie($sesscookiename, $cookiepath, $cookiedomain, $cookiesecure);
	} // if

}


// The optional permanent cookie is only a login-name convenience. It never
// selects a user profile, theme, language, or authenticated identity.
if (!$user_logged_in)
{
	if(isset($HTTP_COOKIE_VARS[$cookiename]))
	{
		$saved_username = (string) $HTTP_COOKIE_VARS[$cookiename];
		if (strlen($saved_username) <= 40 && preg_match('/^[^\x00-\x1F\x7F]*$/D', $saved_username)) {
			$userdata['username'] = $saved_username;
		} else {
			clear_forum_cookie($cookiename, $cookiepath, $cookiedomain, $cookiesecure);
		}
	}
}
// Setup the default theme

if($override_user_themes == 1 || !$theme)
{
   $sql = "SELECT * FROM themes WHERE theme_default = 1";
   if(!$r = db_query($sql, $db))
   {
		die('<font size=+1>An Error Occurred</font><hr>MasterBB was unable to retrieve its default theme from the database.');
   }
   if($theme = db_fetch_array($r))
   {
	  $theme = sanitize_theme_for_html($theme);
      $bgcolor = $theme["bgcolor"];
      $table_bgcolor = $theme["table_bgcolor"];
      $textcolor = $theme["textcolor"];
      $color1 = $theme["color1"];
      $color2 = $theme["color2"];
      $header_image = $theme["header_image"];
      $newtopic_image = $theme["newtopic_image"];
      $reply_image = $theme["reply_image"];
      $linkcolor = $theme["linkcolor"];
      $vlinkcolor = $theme["vlinkcolor"];
      $FontFace = $theme["fontface"];
      $FontSize1 = $theme["fontsize1"];
      $FontSize2 = $theme["fontsize2"];
      $FontSize3 = $theme["fontsize3"];
      $FontSize4 = $theme["fontsize4"];
      $tablewidth = $theme["tablewidth"];
      $TableWidth = $tablewidth;
      $reply_locked_image = $theme["replylocked_image"];
   }
	db_free_result($r);
}


// set expire dates: one for a year, one for 10 minutes
$expiredate1 = time() + 3600 * 24 * 365;
$expiredate2 = time() + 600;

// update LastVisit cookie. This cookie is updated each time auth.php runs
set_forum_cookie("LastVisit", (string) time(), $expiredate1, $cookiepath, $cookiedomain, $cookiesecure);

// set LastVisitTemp cookie, which only gets the time from the LastVisit
// cookie if it does not exist yet
// otherwise, it gets the time from the LastVisitTemp cookie
if (!isset($HTTP_COOKIE_VARS["LastVisitTemp"])) {
	$temptime = $HTTP_COOKIE_VARS["LastVisit"] ?? time();
}
else {
	$temptime = $HTTP_COOKIE_VARS["LastVisitTemp"];
}
$temptime = (int) $temptime;
if ($temptime < 0 || $temptime > time()) {
	$temptime = time();
}

// set cookie.
set_forum_cookie("LastVisitTemp", (string) $temptime, $expiredate2, $cookiepath, $cookiedomain, $cookiesecure);

// set vars for all scripts
$now_time = time();
$last_visit = $temptime;


// There are a few variables from the language file that get eval()-ed
// therefore if the user sets an invalid language file they can put the
// variable on the URL line and it will blindly eval() it. This is B - A - D!
// Here we set said vairables to nothing, then if the lang file specified is not
// valid they will remain as nothing..
$l_statsblock = "";
$l_pwdmessage = "";
$l_privnotify = "";


// Include the appropriate language file.
if(!strstr($PHP_SELF, "admin"))
{
   include('language/lang_'.$default_lang.'.'.$phpEx);
}
else
{
   if(strstr($PHP_SELF, "topicadmin")) {
     include('language/lang_'.$default_lang.'.'.$phpEx);
	} else {
     include('../language/lang_'.$default_lang.'.'.$phpEx);
	}
}

// See if translated pictures are available..
$header_image = get_translated_file($header_image);
$reply_locked_image = get_translated_file($reply_locked_image);
$newtopic_image = get_translated_file($newtopic_image);
$reply_image = get_translated_file($reply_image);

// Set documentation locations:
$faq_url = get_translated_file("faq.$phpEx");
$bbref_url = $faq_url . "#bbcode";
$smileref_url = $faq_url . "#smilies";

?>
