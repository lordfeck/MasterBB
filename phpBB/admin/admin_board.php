<?php
/***************************************************************************
                          admin_board.php  -  description
                             -------------------
    begin                : Wed July 19 2000
    copyright            : (C) 2001 The phpBB Group
    email                : support@phpbb.com

    $Id: admin_board.php,v 1.35 2001/06/16 06:05:50 thefinn Exp $

 ***************************************************************************/

/***************************************************************************
 *
 *   This program is free software; you can redistribute it and/or modify
 *   it under the terms of the GNU General Public License as published by
 *   the Free Software Foundation; either version 2 of the License, or
 *   (at your option) any later version.
 *
 ***************************************************************************/
include('../extention.inc');
include('../functions.'.$phpEx);
include('../config.'.$phpEx);
require('../auth.'.$phpEx);

$login = request_string('login', '', 'post');
$username = request_string('username', '', 'post');
$password = request_string('password', '', 'post');
$mode = request_string('mode');
$submit = request_string('submit', '', 'post');
$name = request_string('name', '', 'post');
$from = request_string('from', '', 'post');
$esig = request_string('esig', '', 'post');
$html = 0;
$bb = request_int('bb', 0, 'post');
$sig = request_int('sig', 0, 'post');
$hot = request_int('hot', 0, 'post');
$ppp = request_int('ppp', 0, 'post');
$tpp = request_int('tpp', 0, 'post');
$override_themes = request_int('override_themes', 0, 'post');
$allow_name_change = request_int('allow_name_change', 0, 'post');
$selected_lang = request_string('selected_lang', 'english', 'post');
$header = request_string('header', '', 'post');
$metacode = request_string('metacode', '', 'post');
$footer = request_string('footer', '', 'post');
$add = request_string('add', '', 'post');
$edit = request_string('edit', '', 'post');
$delete = request_string('delete', '', 'post');
$title = request_string('title', '', 'post');
$min_posts = request_int('min_posts', 0, 'post');
$max_posts = request_int('max_posts', 0, 'post');
$image = request_string('image', '', 'post');
$special = request_present('special', 'post');
$selected = request_present('selected', 'post');
$id = request_int('id', 0, 'post');

if($login) {
      if ($username == '') {
	       die("You have to enter your username. Go back and do so.");
      }
      if ($password == '') {
	       die("You have to enter your password. Go back and do so.");
      }
      if (!check_user_pw($username, $password, $db)) {
	       die("Invalid username or password. Go back and try again.");
      }

      $userdata = get_userdata($username, $db);
      $sessid = new_session($userdata[user_id], $REMOTE_ADDR, $sesscookietime, $db);
      set_session_cookie($sessid, $sesscookietime, $sesscookiename, $cookiepath, $cookiedomain, $cookiesecure);

      if (defined('USE_IIS_LOGIN_HACK') && USE_IIS_LOGIN_HACK)
		{
			echo "<META HTTP-EQUIV=\"refresh\" content=\"1;URL=$url_admin_index\">";
		}
		else
		{
			header("Location: $url_admin_index");
		}
}
else if(!$user_logged_in) {
   $pagetitle = "Forum Administration";
      $pagetype = "admin";
      include('../page_header.'.$phpEx);

   ?>
     <TABLE BORDER="0" CELLPADDING="1" CELLSPACING="0" ALIGN="CENTER" VALIGN="TOP" WIDTH="<?php echo $TableWidth?>">
     <TR><TD BGCOLOR="<?php echo $table_bgcolor?>">
     <TABLE BORDER="0" CELLPADDING="1" CELLSPACING="1" WIDTH="100%">
     <TR BGCOLOR="<?php echo $color1?>" ALIGN="LEFT">
     <TD><P><BR><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">
     Please enter your username and password to login.<BR>
     <i>(NOTE: You MUST have cookies enabled in order to login to the administration section of this forum)</i><BR>
     <UL>
     <FORM ACTION="<?php echo $PHP_SELF?>" METHOD="POST">
     <b>User Name: </b><INPUT TYPE="TEXT" NAME="username" SIZE="25" MAXLENGTH="40" VALUE="<?php echo html_escape($userdata[username])?>"><BR>
     <b>Password: </b><INPUT TYPE="PASSWORD" NAME="password" SIZE="25" MAXLENGTH="255"><br><br>
     <INPUT TYPE="SUBMIT" NAME="login" VALUE="Submit">&nbsp;&nbsp;&nbsp;<INPUT TYPE="RESET" VALUE="Clear"></ul>
     </FORM>
     </TD></TR></TABLE></TD></TR></TABLE>
     <?php
          include('../page_tail.'.$phpEx);
        exit();
}
else if(forum_user_is_admin($userdata, $user_logged_in)) {

$pagetitle = "Forum Administration";
$pagetype = "admin";
include('../page_header.'.$phpEx);

switch($mode) {
	case 'setoptions':
		if($submit) {
		   if (trim($name) === '' || strlen($name) > 100 || !forum_valid_email($from)
			   || strlen($esig) > 255 || !forum_valid_language($selected_lang)
			   || $hot < 0 || $hot > 999 || $ppp < 1 || $ppp > 100 || $tpp < 1 || $tpp > 100
			   || !in_array($bb, array(0, 1), true) || !in_array($sig, array(0, 1), true)
			   || !in_array($override_themes, array(0, 1), true)
			   || !in_array($allow_name_change, array(0, 1), true)) {
			  die('One or more forum settings are invalid.');
		   }
		   $sql = "SELECT count(*) AS total FROM config WHERE (selected = 1)";
		   $result = db_query($sql, $db);
		   if (!$result) {
		      die("Error doing DB query.");
		   }
		   $row = db_fetch_array($result);
		   if ($row[total] != 0) {
		      // settings exist, so we can just update.
		      $sql = "UPDATE config SET sitename = ?, allow_html = ?, allow_bbcode = ?, allow_sig = ?, hot_threshold = ?, posts_per_page = ?, topics_per_page = ?, override_themes = ?, allow_namechange = ?, email_from = ?, email_sig = ?, default_lang = ? WHERE selected = 1";
		      $result = db_query_params($sql, array($name, $html, $bb, $sig, $hot, $ppp, $tpp, $override_themes, $allow_name_change, $from, $esig, $selected_lang), $db);
		   } else {
		      // have to do an insert..
		      $sql = "INSERT INTO config (sitename, allow_html, allow_bbcode, allow_sig, hot_threshold, posts_per_page, topics_per_page, override_themes, allow_namechange, email_from, email_sig, default_lang, selected) ";
		      $sql .= "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)";
		      $result = db_query_params($sql, array($name, $html, $bb, $sig, $hot, $ppp, $tpp, $override_themes, $allow_name_change, $from, $esig, $selected_lang), $db);
		   }
		   if (!$result) {
		      echo db_error() . "<br>";
		      die("<FONT FACE=\"$FontFace\" SIZE=\"$FontSize\" COLOR=\"$textcolor\">Error - Cannot update the database.</FONT");
		   }
		   echo "<TABLE width=\"95%\" border=\"1\" cellspacing=\"0\" cellpadding=\"0\" align=\"center\" bordercolor=\"$table_bgcolor\">";
		   echo "<tr><td align=\"center\" width=\"100%\" bgcolor=\"$color1\"><font face=\"$FontFace\" size=\"$FontSize1\" color=\"$textcolor\"><B>Forum Settings Updated.</B></font></td>";
		   echo "</tr><TR><TD><TABLE width=\"100%\" cellspacing=\"0\" cellpadding=\"0\"><TR>";
		   echo "<td align=\"center\" width=\"100%\" bgcolor=\"$color2\"><font face=\"$FontFace\" size=\"$FontSize1\" color=\"$textcolor\"><P><BR>&nbsp;&nbsp;Click <a href=\"$url_admin_index\">here</a> to return to the Administration Panel.<P>Click <a href=\"$url_phpbb_index\">here</a> to return to the forum index.</font><P><BR><P></TD>";
		   echo "</TR></table></TD></TR></TABLE>";

		}
		else {
		$html_no = "CHECKED";
		$bb_yes = $bb_no = $sig_yes = $sig_no = "";

		   if($allow_bbcode == 1)
		     $bb_yes = "CHECKED";
		   else
		     $bb_no = "CHECKED";

		   if($allow_sig == 1)
		     $sig_yes = "CHECKED";
		   else
		     $sig_no = "CHECKED";

		   if($override_user_themes == 1)
		     $override_yes = "CHECKED";
		   else
		     $override_no = "CHECKED";

		   if($allow_namechange == 1)
		     $namechange_yes = "CHECKED";
		   else
		     $namechange_no = "CHECKED";
?>
<FORM ACTION="<?php echo $PHP_SELF?>" METHOD="POST">
<TABLE BORDER="0" CELLPADDING="1" CELLSPACING="0" ALIGN="CENTER" VALIGN="TOP" WIDTH="95%"><TR><TD  BGCOLOR="<?php echo $table_bgcolor?>">
<TABLE BORDER="0" CELLPADDING="1" CELLSPACING="1" WIDTH="100%">
<TR BGCOLOR="<?php echo $color1?>" ALIGN="LEFT">
	<TD ALIGN="CENTER" COLSPAN="2"><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>"><B>Set Forum Wide Options</B></FONT></TD>
</TR>
<TR BGCOLOR="<?php echo $color1?>" ALIGN="LEFT">
	<TD ALIGN="CENTER" COLSPAN="2"><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>"><I>NOTE: These settings will be stored in the database and will override any settings in config.<?php echo $phpEx?></I></FONT></TD>
</TR>
<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Site Name:</FONT></TD>
	<TD><INPUT TYPE="TEXT" NAME="name" SIZE="30" MAXLENGTH="100" VALUE="<?php echo html_escape(stripslashes($sitename))?>"></TD>
</TR>
<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Email From Address:</FONT><BR>
	    <font face="<?php echo $FontFace?>" size="<?php echo $FontSize1?>" color="<?php echo $textcolor?>"><i>(This is the address that will appear on every email sent by the forums)</i></font></TD>
	<TD><INPUT TYPE="TEXT" NAME="from" SIZE="30" MAXLENGTH="100" VALUE="<?php echo html_escape($email_from)?>"></TD>
</TR>
<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Email Signature:</FONT><BR>
	    <font face="<?php echo $FontFace?>" size="<?php echo $FontSize1?>" color="<?php echo $textcolor?>"><i>(This is the signature that will appear on every email sent by the forums)</i></font></TD>
	<TD><TEXTAREA NAME="esig" ROWS="5" COLS="20"><?php echo html_escape(stripslashes($email_sig))?></TEXTAREA></TD>
</TR>

<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Default Language:</FONT><BR>
	    <font face="<?php echo $FontFace?>" size="<?php echo $FontSize1?>" color="<?php echo $textcolor?>"><i>(This is the language your board will appear in)</i></font></TD>
	</TD>
	<TD>
	<?php
	  print language_select($sys_lang, "selected_lang", "../language/");
        ?>
        </td>
<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Raw HTML:</FONT></TD>
	<TD><INPUT TYPE="HIDDEN" NAME="html" VALUE="0">Disabled (use BBCode instead)</TD>
</TR>
<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Allow BBCode:</FONT></TD>
	<TD><INPUT TYPE="RADIO" NAME="bb" VALUE="1" <?php echo $bb_yes?>> Yes <INPUT TYPE="RADIO" NAME="bb" VALUE="0" <?php echo $bb_no?>> No</TD>
</TR>
<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Allow Signatures:</FONT></TD>
	<TD><INPUT TYPE="RADIO" NAME="sig" VALUE="1" <?php echo $sig_yes?>> Yes <INPUT TYPE="RADIO" NAME="sig" VALUE="0" <?php echo $sig_no?>> No</TD>
</TR>
<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Override user theme selection</FONT><BR>
	    <FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize1?>" COLOR="<?php echo $textcolor?>"><I>(Setting this will mean that the forum's default theme will override the theme users' select in their preferences)</I></FONT></TD>
	<TD><INPUT TYPE="RADIO" NAME="override_themes" VALUE="1" <?php echo $override_yes?>> Yes <INPUT TYPE="RADIO" NAME="override_themes" VALUE="0" <?php echo $override_no?>> No</TD>
</TR>
<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
        <TD><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Allow Users to change their Usernames:</FONT></TD>
	<TD><INPUT TYPE="RADIO" NAME="allow_name_change" VALUE="1" <?php echo $namechange_yes?>> Yes <INPUT TYPE="RADIO" NAME="allow_name_change" VALUE="0" <?php echo $namechange_no?>> No</TD>
</TR>
<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Hot Topic Threshold:</FONT></TD>
	<TD><INPUT TYPE="TEXT" NAME="hot" SIZE="3" MAXLENGTH="3" VALUE="<?php echo $hot_threshold?>"></TD>
</TR>
<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Posts per Page:</FONT><br><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize1?>" COLOR="<?php echo $textcolor?>"><I>(This is the number of posts per topic that will be displayed per page of a topic)</I></FONT></TD>
	<TD><INPUT TYPE="TEXT" NAME="ppp" SIZE="3" MAXLENGTH="3" VALUE="<?php echo $posts_per_page?>"></TD>
</TR>
<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
        <TD><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Topics per Forum:</FONT><br><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize1?>" COLOR="<?php echo $textcolor?>"><I>(This is the number of topics per forum that will be displayed per page of a forum)</I></FONT></TD>
        <TD><INPUT TYPE="TEXT" NAME="tpp" SIZE="3" MAXLENGTH="3" VALUE="<?php echo $topics_per_page?>"></TD>
</TR>
<TR BGCOLOR="<?php echo $color1?>" ALIGN="LEFT">
	<TD ALIGN="CENTER" COLSPAN="2">
		<INPUT TYPE="HIDDEN" NAME="mode" VALUE="setoptions">
		<INPUT TYPE="SUBMIT" NAME="submit" VALUE="Save Changes">&nbsp;&nbsp;
		<INPUT TYPE="RESET" VALUE="Clear">
	</TD>
</TR>
</TABLE></TD></TR></TABLE>
<?php
		}
	break;
	case 'headermetafooter':

		if($submit) {
			$sql = "DELETE FROM headermetafooter WHERE (1=1)";
			$result = db_query($sql, $db);
			if (!$result) {
				echo db_error() . "<br>\n";
				die("Error doing deletion in admin_board.$phpEx");
			}
			$sql = "INSERT INTO headermetafooter (header, meta, footer) VALUES (?, ?, ?)";
			$result = db_query_params($sql, array($header, $metacode, $footer), $db);
			if(!$result) {
				echo db_error() . "<br>\n";
				die("<FONT FACE=\"$FontFace\" SIZE=\"$FontSize\" COLOR=\"$textcolor\">Error doing insertion in board_admin.$phpEx</FONT>");
			}
		echo "<TABLE width=\"95%\" border=\"1\" cellspacing=\"0\" cellpadding=\"0\" align=\"center\" bordercolor=\"$table_bgcolor\">";
		echo "<tr><td align=\"center\" width=\"100%\" bgcolor=\"$color1\"><font face=\"$FontFace\" size=\"$FontSize1\" color=\"$textcolor\"><B>Data Added.</B></font></td>";
		echo "</tr><TR><TD><TABLE width=\"100%\" cellspacing=\"0\" cellpadding=\"0\"><TR>";
		echo "<td align=\"center\" width=\"100%\" bgcolor=\"$color2\"><font face=\"$FontFace\" size=\"$FontSize1\" color=\"$textcolor\"><P><BR>&nbsp;&nbsp;Click <a href=\"$url_admin_index\">here</a> to return to the Administration Panel.<P>Click <a href=\"$url_phpbb_index\">here</a> to return to the forum index.</font><P><BR><P></TD>";
		echo "</TR></table></TD></TR></TABLE>";

		} else {
			$sql = "SELECT * FROM headermetafooter WHERE (1=1)";
			$result = db_query($sql, $db);
			if (!$result) {
				echo db_error() . "<br>\n";
				die("Error doing DB query in admin_board.$phpEx");
			}
			$row = db_fetch_array($result);
			$currHeader = stripslashes($row[header]);
			$currMeta = stripslashes($row[meta]);
			$currFooter = stripslashes($row[footer]);
?>
<FORM ACTION="<?php echo $PHP_SELF?>" METHOD="POST">
<TABLE BORDER="0" CELLPADDING="1" CELLSPACING="0" ALIGN="CENTER" VALIGN="TOP" WIDTH="95%"><TR><TD  BGCOLOR="<?php echo $table_bgcolor?>">
<TABLE BORDER="0" CELLPADDING="1" CELLSPACING="1" WIDTH="100%">
<TR BGCOLOR="<?php echo $color1?>" ALIGN="LEFT">
	<TD ALIGN="CENTER" COLSPAN="2"><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>"><B>Add Header/Meta/Footer Text</B></FONT></TD>
</TR>

<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Header Text:</FONT></TD>
	<TD><TEXTAREA NAME="header" ROWS="15" COLS="45" WRAP="VIRTUAL"><?php echo html_escape($currHeader)?></TEXTAREA></TD>
</TR>

<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Meta Description:</FONT></TD>
	<TD><TEXTAREA NAME="metacode" ROWS="15" COLS="45" WRAP="VIRTUAL"><?php echo html_escape($currMeta)?></TEXTAREA></TD>
</TR>

<TR BGCOLOR="<?php echo $color2?>" ALIGN="LEFT">
	<TD><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Footer Text:</FONT></TD>
	<TD><TEXTAREA NAME="footer" ROWS="15" COLS="45" WRAP="VIRTUAL"><?php echo html_escape($currFooter)?></TEXTAREA></TD>
</TR>
<TR BGCOLOR="<?php echo $color1?>" ALIGN="LEFT">
	<TD ALIGN="CENTER" COLSPAN="2">
		<INPUT TYPE="HIDDEN" NAME="mode" VALUE="headermetafooter">
		<INPUT TYPE="SUBMIT" NAME="submit" VALUE="Save Text">&nbsp;&nbsp;
		<INPUT TYPE="RESET" VALUE="Clear">
	</TD>
</TR>
</TABLE></TD></TR></TABLE>
</FORM>
<?php
		}
	break;
	case 'rankadmin':
		if($edit || $delete || $add) {
			if (($edit || $add) && (trim($title) === '' || strlen($title) > 50
				|| ($image !== '' && !forum_valid_local_asset($image, 'images'))
				|| $min_posts < 0 || $min_posts > 1000000000
				|| $max_posts < 0 || $max_posts > 1000000000
				|| (!$special && !$selected && $min_posts > $max_posts))) {
				die('The rank title, post range, or local image path is invalid.');
			}

			if($add) {
				if($special) {
					$sql = "INSERT INTO ranks (rank_title, rank_min, rank_max, rank_special, rank_image) VALUES (?, -1, -1, 1, ?)";
					$rank_params = array($title, $image);
				}
				else {
					$sql = "INSERT INTO ranks (rank_title, rank_min, rank_max, rank_special, rank_image) VALUES (?, ?, ?, 0, ?)";
					$rank_params = array($title, $min_posts, $max_posts, $image);
				}
				if($r = db_query_params($sql, $rank_params, $db))
					echo "<DIV ALIGN=\"CENTER\"><FONT FACE=\"$FontFace\" SIZE=\"$FontSize\" COLOR=\"$textcolor\">Rank added to the database.</FONT></DIV>";
				else
					echo "<DIV ALIGN=\"CENTER\"><FONT FACE=\"$FontFace\" SIZE=\"$FontSize\" COLOR=\"$textcolor\">Error. Could not add rank to the database.</FONT></DIV>";

			}
			else if($edit) {
				if($selected) {
					$sql = "UPDATE ranks SET rank_title = ?, rank_image = ? WHERE rank_id = ?";
					$rank_params = array($title, $image, $id);
				}
				else {
					$sql = "UPDATE ranks SET rank_title = ?, rank_max = ?, rank_min = ?, rank_image = ? WHERE rank_id = ?";
					$rank_params = array($title, $max_posts, $min_posts, $image, $id);
				}
				if($r = db_query_params($sql, $rank_params, $db))
					echo "<DIV ALIGN=\"CENTER\"><FONT FACE=\"$FontFace\" SIZE=\"$FontSize\" COLOR=\"$textcolor\">Rank Updated</FONT></DIV>";
				else
					echo "<DIV ALIGN=\"CENTER\"><FONT FACE=\"$FontFace\" SIZE=\"$FontSize\" COLOR=\"$textcolor\">Error. Could not modify the database.</FONT></DIV>";
			}
			else if($delete) {
				$sql = "DELETE FROM ranks WHERE rank_id = ?";
				if($r = db_query_params($sql, array($id), $db))
                                        echo "<DIV ALIGN=\"CENTER\"><FONT FACE=\"$FontFace\" SIZE=\"$FontSize\" COLOR=\"$textcolor\">Rank Removed</FONT></DIV>";
                                else
                                        echo "<DIV ALIGN=\"CENTER\"><FONT FACE=\"$FontFace\" SIZE=\"$FontSize\" COLOR=\"$textcolor\">Error. Could not modify the database.</FONT></DIV>";
			}
		}
?>
<TABLE BORDER="0" CELLPADDING="1" CELLSPACING="0" ALIGN="CENTER" VALIGN="TOP" WIDTH="95%"><TR><TD  BGCOLOR="<?php echo $table_bgcolor?>">
<TABLE BORDER="0" CELLPADDING="1" CELLSPACING="1" WIDTH="100%">
<TR BGCOLOR="<?php echo $color1?>" ALIGN="LEFT">
        <TD ALIGN="CENTER" COLSPAN="6"><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Current Rankings<BR>To modify a ranking simply change the values in the text boxes and click the Edit button.<BR>
	To remove a ranking simply click on the 'Delete' button next to the ranking.</FONT></TD>
</TR>
<TR BGCOLOR="<?php echo $color1?>" ALIGN="LEFT">
	<TD ALIGN="CENTER"><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Title</FONT></TD>
	<TD ALIGN="CENTER"><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Min. Posts</FONT></TD>
	<TD ALIGN="CENTER"><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Max. Posts</FONT></TD>
        <TD ALIGN="CENTER"><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Image</FONT></TD>
	<TD ALIGN="CENTER"><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Edit</FONT></TD>
	<TD ALIGN="CENTER"><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Delete</FONT></TD>
</TR>

<?php
	$sql = "SELECT * FROM ranks WHERE rank_special = 0";
	if(!$r = db_query($sql, $db)) {
		echo "<TD ALIGN=\"CENTER\" COLSPAN=\"6\"><FONT FACE=\"$FontFace\" SIZE=\"$FontSize\" COLOR=\"$textcolor\">Error connecting to the database.</FONT></TD></TR></TABLE></TABLE>";
		include('../page_tail.'.$phpEx);
		exit();
	}
	if($m = db_fetch_array($r)) {
		do {
			echo "<FORM ACTION=\"$PHP_SELF\" METHOD=\"POST\">\n";
			echo "<TR BGCOLOR=\"$color2\" ALIGN=\"CENTER\">\n";
			echo "<TD><INPUT TYPE=\"TEXT\" NAME=\"title\" VALUE=\"" . html_escape(stripslashes($m[rank_title])) . "\" MAXLENGTH=\"50\" SIZE=\"25\"></TD>\n";
			echo "<TD><INPUT TYPE=\"TEXT\" NAME=\"min_posts\" VALUE=\"$m[rank_min]\" MAXLENGTH=\"5\" SIZE=\"4\"></TD>\n";
			echo "<TD><INPUT TYPE=\"TEXT\" NAME=\"max_posts\" VALUE=\"$m[rank_max]\" MAXLENGTH=\"5\" SIZE=\"4\"></TD>\n";
		        echo "<TD><INPUT TYPE=\"TEXT\" NAME=\"image\" VALUE=\"" . html_escape($m[rank_image]) . "\"  MAXLENGTH=\"50\" SIZE=\"25\"></TD>\n";
			echo "<TD><INPUT TYPE=\"HIDDEN\" NAME=\"id\" VALUE=\"$m[rank_id]\">\n";
			echo "<INPUT TYPE=\"HIDDEN\" NAME=\"mode\" VALUE=\"$mode\">\n";
			echo "<INPUT TYPE=\"SUBMIT\" NAME=\"edit\" VALUE=\"Edit\"></TD>\n";
			echo "<TD><BR><INPUT TYPE=\"SUBMIT\" NAME=\"delete\" VALUE=\"Delete\"></FORM></TD>\n";
			echo "</TR>";
		} while($m = db_fetch_array($r));
	}
	else {
		echo "<TR BGCOLOR=\"$color1\" ALIGN=\"CENTER\"><TD COLSPAN=\"6\"><FONT FACE=\"$FontFace\" SIZE=\"$FontSize\" COLOR=\"$textcolor\">No Ranks in the Database. You can add one by entering into the form below</FONT></TD></TR>";
	}
?>
<TR BGCOLOR="<?php echo $color1?>" ALIGN="LEFT">
        <TD ALIGN="CENTER" COLSPAN="6"><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Special Rankings<BR>These are ranks that can be individually assigned to specific users<BR>To assign a special rank to a user click <a href="admin_users.<?php echo $phpEx?>?mode=moduser">here</a>.
	<BR>NOTE: Min and Max post values will be ignored and automatically set to -1 on these rankings.</FONT>
	</TD>
</TR>

<?php
	$sql = "SELECT * FROM ranks WHERE rank_special != 0";
	if(!$r = db_query($sql, $db)) {
                echo "<TD ALIGN=\"CENTER\" COLSPAN=\"6\"><FONT FACE=\"$FontFace\" SIZE=\"$FontSize\" COLOR=\"$textcolor\">Error connecting to the database.</FONT></TD></TR></TABLE></TABLE>";
                include('../page_tail.'.$phpEx);
                exit();
        }
	if($m = db_fetch_array($r)) {
                do {
                        echo "<FORM ACTION=\"$PHP_SELF\" METHOD=\"POST\">\n";
                        echo "<TR BGCOLOR=\"$color2\" ALIGN=\"CENTER\">\n";
				echo "<TD><INPUT TYPE=\"TEXT\" NAME=\"title\" VALUE=\"" . html_escape($m[rank_title]) . "\" MAXLENGTH=\"50\" SIZE=\"25\"></TD>\n";
                        echo "<TD><INPUT TYPE=\"TEXT\" NAME=\"min_posts\" VALUE=\"$m[rank_min]\" MAXLENGTH=\"5\" SIZE=\"4\"></TD>\n";
                        echo "<TD><INPUT TYPE=\"TEXT\" NAME=\"max_posts\" VALUE=\"$m[rank_max]\" MAXLENGTH=\"5\" SIZE=\"4\"></TD>\n";
		        echo "<TD><INPUT TYPE=\"TEXT\" NAME=\"image\" VALUE=\"" . html_escape($m[rank_image]) . "\"  MAXLENGTH=\"50\" SIZE=\"25\"></TD>\n";
                        echo "<TD><INPUT TYPE=\"HIDDEN\" NAME=\"id\" VALUE=\"$m[rank_id]\">\n";
                        echo "<INPUT TYPE=\"HIDDEN\" NAME=\"mode\" VALUE=\"$mode\">\n";
			echo "<INPUT TYPE=\"HIDDEN\" NAME=\"special\" VALUE=\"1\">\n";
                        echo "<INPUT TYPE=\"SUBMIT\" NAME=\"edit\" VALUE=\"Edit\"></TD>\n";
                        echo "<TD><BR><INPUT TYPE=\"SUBMIT\" NAME=\"delete\" VALUE=\"Delete\"></FORM></TD>\n";
                        echo "</TR>";
                } while($m = db_fetch_array($r));
        }
	else {
                echo "<TR BGCOLOR=\"$color1\" ALIGN=\"CENTER\"><TD COLSPAN=\"6\"><FONT FACE=\"$FontFace\" SIZE=\"$FontSize\" COLOR=\"$textcolor\">No Special Ranks in the Database. You can add one by entering into the form below.</FONT></TD></TR>";
        }
?>
<TR BGCOLOR="<?php echo $color1?>" ALIGN="LEFT">
        <TD ALIGN="CENTER" COLSPAN="6"><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">Add a Ranking<BR>Use this form to add a ranking to the database.</FONT>
	<FORM ACTION="<?php echo $PHP_SELF?>" METHOD="POST"></TD>
</TR>
<TR BGCOLOR="<?php echo $color2?>" ALIGN="CENTER">
	<TD><INPUT TYPE="TEXT" NAME="title" MAXLENGTH="50" SIZE="25"></TD>
	<TD><INPUT TYPE="TEXT" NAME="min_posts" MAXLENGTH="5" SIZE="4"></TD>
	<TD><INPUT TYPE="TEXT" NAME="max_posts" MAXLENGTH="5" SIZE="4"></TD>
        <TD><INPUT TYPE="TEXT" NAME="image" MAXLENGTH="50" SIZE="25"></TD>
	<TD><INPUT TYPE="CHECKBOX" NAME="special"><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>"> Special Rank</FONT></TD>
	<TD><INPUT TYPE="HIDDEN" NAME="mode" VALUE="rankadmin">
	<INPUT TYPE="SUBMIT" NAME="add" VALUE="Add"></TD>
	</FORM>
</TR>
<?php
	echo "</TABLE></TABLE>\n";
	break;
	case 'sync':
		if($submit)
		{
			echo "<div align=\"center\">Syncing forum index (This may take a while)<br>";
			flush();
			sync($db, NULL, "all forums");
			echo "Forum index synced<br>";
			echo "Syncing topics (This may take longer!)<br>";
			flush();
			sync($db, NULL, "all topics");
			echo "Topics synced<br>";
			echo "Done!</div>";
		}
		else
		{
?>
<TABLE BORDER="0" CELLPADDING="1" CELLSPACING="0" ALIGN="CENTER" VALIGN="TOP" WIDTH="95%"><TR><TD  BGCOLOR="<?php echo $table_bgcolor?>">
<TABLE BORDER="0" CELLPADDING="1" CELLSPACING="1" WIDTH="100%">
<TR BGCOLOR="<?php echo $color1?>" ALIGN="LEFT">
  <td>Clicking the button below will sync up your forums and topics pages with the correct data from the database. Use this section whenever you notice anomolies in the topics and forums lists.</td>
</tr>
<tr bgcolor="<?php echo $color2?>" align="center">
	<td><form action="<?php echo $PHP_SELF?>" method="POST">
	    <input type="hidden" name="mode" value="<?php echo $mode?>"><input type="submit" name="submit" value="Sync Database"></form></td>
	</td>
</tr>
</table>
</td></tr></table>
<?php
		}
	break;


}
}
else {
      http_response_code(403);
      $pagetype = "admin";
      $pagetitle = "Access Denied!";

      include('../page_header.'.$phpEx);
   ?>
          <TABLE BORDER="0" CELLPADDING="1" CELLSPACING="0" ALIGN="CENTER" VALIGN="TOP" WIDTH="<?php echo $TableWidth?>">
          <TR><TD  BGCOLOR="<?php echo $table_bgcolor?>">
          <TABLE BORDER="0" CELLPADDING="1" CELLSPACING="1" WIDTH="100%">
          <TR BGCOLOR="<?php echo $color1?>" ALIGN="center" VALIGN="TOP">
          <TD><FONT FACE="<?php echo $FontFace?>" SIZE="<?php echo $FontSize2?>" COLOR="<?php echo $textcolor?>">
          <B>You do not have access to this area!</b><BR>
          Go <a href="<?php echo $url_phpbb_index?>">Back</a>
          </TD></TR></TABLE></TD></TR></TABLE>
     <?php
}

include('../page_tail.'.$phpEx);
?>
