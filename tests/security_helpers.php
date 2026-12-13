<?php
require_once __DIR__ . '/../MasterBB/functions.php';

function test_assert($condition, $message) {
	if (!$condition) {
		fwrite(STDERR, "not ok - $message\n");
		exit(1);
	}
}

$password = 'correct horse battery staple';
$hash = forum_hash_password($password);
test_assert(forum_verify_password($password, $hash), 'password hash verification');
test_assert(!forum_verify_password('incorrect password', $hash), 'wrong password rejection');
test_assert(forum_password_error('too-short') !== '', 'minimum password length');
if (defined('PASSWORD_ARGON2ID')) {
	test_assert(str_starts_with($hash, '$argon2id$'), 'Argon2id preference');
}

putenv('MASTERBB_HTTPS_MODE=auto');
putenv('MASTERBB_TRUSTED_PROXIES=10.0.0.0/8,2001:db8::/32');
$_SERVER['REMOTE_ADDR'] = '10.1.2.3';
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.20, 10.2.3.4';
test_assert(forum_request_is_https(), 'trusted proxy HTTPS detection');
test_assert(forum_client_ip() === '198.51.100.20', 'trusted proxy client IP traversal');
$secure_cookie = forum_cookie_options(0, '/MasterBB', '', forum_request_is_https());
test_assert($secure_cookie['secure'] && $secure_cookie['httponly'] && $secure_cookie['samesite'] === 'Lax', 'trusted HTTPS cookie options');

$_SERVER['REMOTE_ADDR'] = '192.0.2.10';
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.99';
test_assert(!forum_request_is_https(), 'untrusted forwarded scheme rejection');
test_assert(forum_client_ip() === '192.0.2.10', 'untrusted forwarded client rejection');

putenv('MASTERBB_HTTPS_MODE=on');
test_assert(forum_request_is_https(), 'forced HTTPS mode');
putenv('MASTERBB_HTTPS_MODE=off');
$_SERVER['HTTPS'] = 'on';
test_assert(!forum_request_is_https(), 'forced HTTP mode');

putenv('MASTERBB_PUBLIC_URL=javascript://unsafe.example');
$url_phpbb = '/MasterBB';
$_SERVER['SERVER_NAME'] = 'forum.example.test';
test_assert(forum_public_url('sendpassword.php') === 'http://forum.example.test/MasterBB/sendpassword.php', 'unsafe public URL scheme rejection');

$member = array('user_id' => 7, 'user_level' => 1);
$administrator = array('user_id' => 1, 'user_level' => 4);
test_assert(forum_user_is_authenticated($member, true), 'member authentication predicate');
test_assert(!forum_user_is_authenticated($member, false), 'session required by authentication predicate');
test_assert(forum_user_is_admin($administrator, true), 'administrator predicate');
test_assert(!forum_user_is_admin(array('user_id' => 8, 'user_level' => 3), true), 'global moderator is not administrator');
test_assert(!forum_user_can_moderate(array('user_id' => 9, 'user_level' => 5), 1, null, true), 'undefined role fails closed');
test_assert(!forum_user_can_post_forum($member, array('forum_id' => 1, 'forum_type' => 0, 'forum_access' => 99), null, true), 'undefined forum access fails closed');
test_assert(forum_user_can_edit_profile($member, 7, true), 'profile owner predicate');
test_assert(!forum_user_can_edit_profile($member, 8, true), 'cross-user profile predicate');
test_assert(forum_user_can_access_message($member, array('to_userid' => 7), true), 'message recipient predicate');
test_assert(!forum_user_can_access_message($member, array('to_userid' => 8), true), 'cross-user message predicate');
test_assert(forum_user_can_edit_post($member, array('poster_id' => 7, 'forum_id' => 1), null, true), 'post owner predicate');
test_assert(forum_valid_email('person@example.test'), 'email validation');
test_assert(!forum_valid_email("person@example.test\r\nBcc: victim@example.test"), 'email header injection rejection');
test_assert(forum_valid_web_url('https://example.test/path'), 'web URL validation');
test_assert(!forum_valid_web_url('javascript:alert(1)'), 'active URL scheme rejection');
test_assert(forum_valid_color('#11C6BD') && !forum_valid_color('red'), 'theme colour validation');
test_assert(forum_valid_local_asset('images/theme/header.png'), 'local theme asset validation');
test_assert(!forum_valid_local_asset('images/../config.php'), 'theme path traversal rejection');

echo "ok - password, proxy, authorization, and validation helpers\n";
?>
