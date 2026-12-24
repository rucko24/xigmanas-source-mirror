<?php
/*
	system_totp.php

	Part of XigmaNAS® (https://www.xigmanas.com).
	Copyright © 2018-2026 XigmaNAS® <info@xigmanas.com>.
	All rights reserved.

	Redistribution and use in source and binary forms, with or without
	modification, are permitted provided that the following conditions are met:

	1. Redistributions of source code must retain the above copyright notice, this
	   list of conditions and the following disclaimer.

	2. Redistributions in binary form must reproduce the above copyright notice,
	   this list of conditions and the following disclaimer in the documentation
	   and/or other materials provided with the distribution.

	THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS" AND
	ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE IMPLIED
	WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
	DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT OWNER OR CONTRIBUTORS BE LIABLE FOR
	ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL DAMAGES
	(INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR SERVICES;
	LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER CAUSED AND
	ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY, OR TORT
	(INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE OF THIS
	SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.

	The views and conclusions contained in the software and documentation are those
	of the authors and should not be interpreted as representing official policies
	of XigmaNAS®, either expressed or implied.
 */

//	configure page permission, every user can manage the second factor of the own account
$pgperm['allowuser'] = true;

require_once 'autoload.php';
require_once 'auth.inc';
require_once 'guiconfig.inc';

use common\arr;
use common\session;
use common\QrCode;
use common\Totp;
use common\TotpAccount;
use common\TotpState;

$sphere_scriptname = basename(__FILE__);
$sphere_header = 'Location: ' . $sphere_scriptname;
//	the account of the running session. The built-in administrator has the user id 0.
$uid = (string)($_SESSION['uid'] ?? '');
$name = (string)($_SESSION['uname'] ?? '');
if($name === '' || !ctype_digit($uid)):
	header('Location: logout.php');
	exit;
endif;
if(!isset($config['system']['enabletotp'])):
//	not allowed in System > Advanced
	header('Location: index.php');
	exit;
endif;
$remote_addr = (isset($_SERVER['REMOTE_ADDR']) && is_string($_SERVER['REMOTE_ADDR'])) ? $_SERVER['REMOTE_ADDR'] : '';
$lock_key = 'pw:' . $uid;
$state = TotpState::fromConfig($g['varrun_path'] . DIRECTORY_SEPARATOR . 'totp_state.json',$config);
$is_admin_session = session::is_admin();
[$limit_failures,$limit_minutes] = TotpState::limitsFromConfig($config);
$account = TotpAccount::fromGlobals();
/**
 *	The round symbol of the XigmaNAS logo (the left part of the login logo) as a data URI,
 *	to put in the middle of the QR code.
 *	@return string|null Null if the image cannot be made, the code is then shown without it.
 */
function totpLogoDataUri(): ?string {
	$side = 68; // the symbol takes the first 68 x 68 pixels of the image
	$file = __DIR__ . '/images/login_logo.png';
	$source = (function_exists('imagecreatefrompng') && is_readable($file)) ? @imagecreatefrompng($file) : false;
	if($source === false || imagesx($source) < $side || imagesy($source) < $side):
		return null;
	endif;
	$symbol = imagecreatetruecolor($side,$side);
	imagealphablending($symbol,false);
	imagesavealpha($symbol,true);
	imagefill($symbol,0,0,imagecolorallocatealpha($symbol,255,255,255,127));
	imagecopy($symbol,$source,0,0,0,0,$side,$side);
	ob_start();
	imagepng($symbol);
	$png = ob_get_clean();
	return ($png === false || $png === '') ? null : 'data:image/png;base64,' . base64_encode($png);
}
/**
 *	Check the password of the logged in account, the same way as the login page does.
 */
function totpQrHtml(string $secret,string $name): string {
//	the QR code of the set up as html; error correction level Q, so that the logo in the middle does not matter
	$uri = Totp::otpauthUri($secret,$name,system_get_hostname());
	$logo = null;
	$matrix = QrCode::encode($uri,QrCode::LEVEL_Q);
	if($matrix !== null):
		$logo = totpLogoDataUri();
	else:
		$matrix = QrCode::encode($uri);
	endif;
	if($matrix === null):
		return '';
	endif;
	return '<div style="text-align:center;padding:8px 0;"><div style="background:#fff;display:inline-block;padding:10px;line-height:0;border-radius:18px;box-shadow:0 4px 16px rgba(0,0,0,0.28);">' . QrCode::toSvg($matrix,5,4,$logo,true) . '</div></div>';
}
function totpKeyText(string $secret): string {
	return trim(chunk_split($secret,4,' '));
}
function totpCheckPassword(string $uid,string $name,string $password): bool {
	global $config;

	if($uid === '0' && isset($config['system']['username']) && $name === $config['system']['username']):
		return isset($config['system']['password']) && is_string($config['system']['password']) && password_verify($password,$config['system']['password']);
	endif;
	$users = system_get_user_list();
	$row = arr::search_ex($name,$users,'name');
	if($row === false):
		return false;
	endif;
	$hash = $users[$row]['password'] ?? null;
	return is_string($hash) && password_verify($password,$hash);
}
/**
 *	Ask for the current password, with a limit on wrong attempts.
 *	@return bool True if the password is correct.
 */
function totpRequirePassword(array &$input_errors): bool {
	global $uid,$name,$state,$lock_key,$remote_addr;

	$wait = $state->lockedFor($lock_key);
	if($wait > 0):
		$input_errors[] = sprintf(gtext('Too many wrong passwords. Try again in %d minutes.'),(int)ceil($wait / 60));
		return false;
	endif;
	$password = (isset($_POST['password_current']) && is_string($_POST['password_current'])) ? $_POST['password_current'] : '';
	if($password === '' || !totpCheckPassword($uid,$name,$password)):
		$state->addFailure($lock_key);
		write_log(sprintf('TOTP: Wrong password for user %s on the two-factor page from IP address %s',$name,$remote_addr));
		$input_errors[] = gtext('The current password is not correct.');
		return false;
	endif;
	$state->clearFailures($lock_key);
	return true;
}
$enabled = $account->isEnabled($uid,$name);
$input_errors = [];
$savemsg = '';
$new_codes = null;
if($_SERVER['REQUEST_METHOD'] === 'POST'):
	$action = (isset($_POST['submit']) && is_string($_POST['submit'])) ? $_POST['submit'] : '';
	switch($action):
		case 'limits':
//			only administrators, the limits are valid for the whole system
			if(!$is_admin_session):
				header($sphere_header);
				exit;
			endif;
			$failures = filter_var($_POST['totp_maxfail'] ?? null,FILTER_VALIDATE_INT);
			$minutes = filter_var($_POST['totp_lockminutes'] ?? null,FILTER_VALIDATE_INT);
			if($failures === false || $failures < TotpState::MIN_FAILURES || $failures > TotpState::MAX_FAILURES_LIMIT):
				$input_errors[] = sprintf(gtext('The number of failed attempts must be between %d and %d.'),TotpState::MIN_FAILURES,TotpState::MAX_FAILURES_LIMIT);
			endif;
			if($minutes === false || $minutes < TotpState::MIN_LOCK_MINUTES || $minutes > TotpState::MAX_LOCK_MINUTES):
				$input_errors[] = sprintf(gtext('The blocking time must be between %d and %d minutes.'),TotpState::MIN_LOCK_MINUTES,TotpState::MAX_LOCK_MINUTES);
			endif;
			if(empty($input_errors)):
				$config['system']['totp_maxfail'] = (string)$failures;
				$config['system']['totp_lockminutes'] = (string)$minutes;
				write_config();
				write_log(sprintf('TOTP: Login limits changed to %d failed attempts and %d minutes by user %s from IP address %s',$failures,$minutes,$name,$remote_addr));
				header($sphere_header);
				exit;
			endif;
			break;
		case 'done':
//			back to the status page after the recovery codes were shown
			header($sphere_header);
			exit;
		case 'cancel':
			unset($_SESSION['totp_setup']);
			header($sphere_header);
			exit;
		case 'setup':
			if(!$enabled):
				$_SESSION['totp_setup'] = ['secret' => Totp::generateSecret(),'tries' => 0];
			endif;
			header($sphere_header);
			exit;
		case 'randomize':
//			another secret (and QR code) for the same set up; the count of wrong codes is kept
			$setup = $_SESSION['totp_setup'] ?? null;
			if(!$enabled && is_array($setup)):
				$_SESSION['totp_setup'] = ['secret' => Totp::generateSecret(),'tries' => (int)($setup['tries'] ?? 0)];
			endif;
			if(($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch'):
//				the page asks in the background: send only the new image and key
				header('Content-Type: application/json');
				if(!$enabled && is_array($_SESSION['totp_setup'] ?? null)):
					echo json_encode(['qr' => totpQrHtml($_SESSION['totp_setup']['secret'],$name),'key' => totpKeyText($_SESSION['totp_setup']['secret'])]);
				else:
					http_response_code(409);
					echo '{}';
				endif;
				exit;
			endif;
			header($sphere_header);
			exit;
		case 'confirm':
			$setup = $_SESSION['totp_setup'] ?? null;
			if($enabled || !is_array($setup) || !is_string($setup['secret'] ?? null)):
				header($sphere_header);
				exit;
			endif;
			if(!totpRequirePassword($input_errors)):
				break;
			endif;
			$code = (isset($_POST['code']) && is_string($_POST['code'])) ? $_POST['code'] : '';
			if(Totp::verify($setup['secret'],$code) === null):
				$_SESSION['totp_setup']['tries'] = (int)($setup['tries'] ?? 0) + 1;
				$input_errors[] = gtext('The code is not correct. Check that the clock of this system and of your device are right.');
				if($_SESSION['totp_setup']['tries'] >= 5):
//					too many wrong codes, a new secret has to be made
					unset($_SESSION['totp_setup']);
					$input_errors[] = gtext('Too many wrong codes. Start again.');
				endif;
				break;
			endif;
			$new_codes = $account->activate($uid,$name,$setup['secret']);
			unset($_SESSION['totp_setup']);
			if($new_codes === null):
				$input_errors[] = gtext('Two-factor authentication could not be saved.');
			else:
				$enabled = true;
				write_log(sprintf('TOTP: Two-factor authentication enabled for user %s from IP address %s',$name,$remote_addr));
			endif;
			break;
		case 'regenerate':
			if(!$enabled):
				header($sphere_header);
				exit;
			endif;
			if(!totpRequirePassword($input_errors)):
				break;
			endif;
			$new_codes = $account->regenerateRecovery($uid,$name);
			if($new_codes !== null):
				write_log(sprintf('TOTP: New recovery codes created for user %s from IP address %s',$name,$remote_addr));
			endif;
			break;
		case 'disable':
			if(!$enabled):
				header($sphere_header);
				exit;
			endif;
			if(!totpRequirePassword($input_errors)):
				break;
			endif;
			$account->deactivate($uid);
			$enabled = false;
			write_log(sprintf('TOTP: Two-factor authentication disabled for user %s from IP address %s',$name,$remote_addr));
			$savemsg = gtext('Two-factor authentication has been disabled.');
			break;
		default:
//			unknown button, show the page again
			break;
	endswitch;
//	errors and messages are shown after a redirect, so that F5 does not send the form again
//	(and does not count one more wrong password); the recovery codes are shown at once, only this time
	if(!is_array($new_codes) && (!empty($input_errors) || $savemsg !== '')):
		$_SESSION['totp_flash'] = ['errors' => $input_errors,'message' => $savemsg];
		header($sphere_header);
		exit;
	endif;
endif;
$flash = $_SESSION['totp_flash'] ?? null;
unset($_SESSION['totp_flash']);
if(is_array($flash)):
	$input_errors = array_values(array_filter(is_array($flash['errors'] ?? null) ? $flash['errors'] : [],'is_string'));
	$savemsg = is_string($flash['message'] ?? null) ? $flash['message'] : '';
endif;
$setup = $_SESSION['totp_setup'] ?? null;
$ntp_enabled = !empty($config['system']['ntp']['enable']);
$pgtitle = [gtext('System'),gtext('Two-factor authentication')];
$pglocalheader = '<script src="js/totp.js"></script>';
include_once 'fbegin.inc';
?>
<script>
//<![CDATA[
$(window).on("load",function() {
<?php // Init spinner.?>
	$("#iform").submit(function() { spinner(); });
	$(".spin").click(function() { spinner(); });
});
//]]>
</script>
<form action="<?=$sphere_scriptname;?>" method="post" name="iform" id="iform" class="pagecontent" autocomplete="off"><div class="area_data_top"></div><div id="area_data_frame">
<?php
	if(!empty($input_errors)):
		print_input_errors($input_errors);
	endif;
	if(!empty($savemsg)):
		print_info_box($savemsg);
	endif;
	if(!$ntp_enabled):
		print_warning_box(
			gtext('The time server (NTP) is not enabled. Two-factor codes depend on the correct time, a clock that is wrong will lock users out.')
			. ' '
			. sprintf(gtext('Enable it in %s.'),'<a href="system.php#ntp_enable_tr">' . gtext('System > General') . '</a>')
		);
	endif;
?>
	<table class="area_data_settings">
		<colgroup>
			<col class="area_data_settings_col_tag">
			<col class="area_data_settings_col_data">
		</colgroup>
		<thead>
<?php
			html_titleline2(gtext('Two-factor authentication (TOTP)'));
?>
		</thead>
		<tbody>
<?php
			html_text2('account',gtext('Account'),htmlspecialchars($name));
			html_text2('servertime',gtext('Time of this system'),htmlspecialchars(date('Y-m-d H:i:s T')));
			if(is_array($new_codes)):
				html_text2('status',gtext('Status'),gtext('Enabled.'));
			elseif(is_array($setup)):
				html_text2('status',gtext('Status'),gtext('Setting up.'));
			elseif($enabled):
				$remaining = $account->recoveryCount($uid,$name);
				$status = gtext('Enabled.') . ' ' . sprintf(gtext('Unused recovery codes: %d.'),$remaining);
				if(!$account->isReadable($uid,$name)):
					$status .= ' ' . gtext('The secret cannot be read on this system. Disable two-factor authentication and set it up again.');
				endif;
				html_text2('status',gtext('Status'),htmlspecialchars($status));
			else:
				html_text2('status',gtext('Status'),gtext('Disabled.'));
			endif;
			if(is_array($setup) && !is_array($new_codes)):
?>
			<tr>
				<td class="celltag"><?=gtext('Authentication app');?></td>
				<td class="celldata">
					<p><?=gtext('Scan this image with an authentication app (for example FreeOTP, Aegis, Google Authenticator or Microsoft Authenticator), then enter the code that the app shows.');?></p>
<?php
				echo '<div id="totp_qr">',totpQrHtml($setup['secret'],$name),'</div>';
?>
				</td>
			</tr>
			<tr>
				<td class="celltag"><?=gtext('Setup key');?></td>
				<td class="celldata">
					<code id="totp_key" style="font-size:1.2em;"><?=htmlspecialchars(totpKeyText($setup['secret']));?></code><br/>
					<?=gtext('If you cannot scan the image, enter this key in the app (type: time based).');?>
				</td>
			</tr>
<?php
				html_inputbox2('code',gtext('Code'),'',gtext('The 6 digits that the app shows now.'),true,10,false,false,7);
				html_passwordbox2('password_current',gtext('Current password'),'','',true);
			elseif($enabled && !is_array($setup) && !is_array($new_codes)):
				html_passwordbox2('password_current',gtext('Current password'),'',gtext('Needed to create new recovery codes or to turn two-factor authentication off.'),true);
			endif;
?>
		</tbody>
	</table>
<?php
	if(is_array($new_codes)):
?>
	<div id="totp_codes">
		<p><strong><?=gtext('Recovery codes');?></strong></p>
		<p><?=gtext('Keep these codes in a safe place. Each code can be used once instead of the code of the app, for example when the device is lost. They are shown only now.');?></p>
		<pre style="font-size:1.2em;line-height:1.6;"><?=htmlspecialchars(implode("\n",$new_codes));?></pre>
	</div>
	<div id="submit">
<?php
		echo html_button('done',gtext('I have saved the codes'));
?>
	</div>
<?php
	elseif(is_array($setup)):
?>
	<div id="submit">
<?php
		echo html_button('confirm',gtext('Enable'));
//		same look as html_button(), but without the browser check of the required fields
		echo '<button name="submit" type="submit" class="formbtn" value="randomize" id="button_randomize" formnovalidate="formnovalidate">' . htmlspecialchars(gtext('Randomize')) . '</button>';
		echo html_button('cancel',gtext('Cancel'));
?>
	</div>
<?php
	endif;
	if(!is_array($setup) && !is_array($new_codes)):
//		buttons of the page, after the settings of the administrators (if any)
		$main_buttons = $enabled
			? html_button('regenerate',gtext('New recovery codes')) . html_button('disable',gtext('Disable'))
			: html_button('setup',gtext('Enable'));
	endif;
	if($is_admin_session && !is_array($setup) && !is_array($new_codes)):
?>
	<table class="area_data_settings">
		<colgroup>
			<col class="area_data_settings_col_tag">
			<col class="area_data_settings_col_data">
		</colgroup>
		<thead>
<?php
			html_titleline2(gtext('Login limits'));
?>
		</thead>
		<tbody>
<?php
			html_inputbox2('totp_maxfail',gtext('Failed attempts'),$_POST['totp_maxfail'] ?? (string)$limit_failures,sprintf(gtext('Default: 5 attempts. Failed attempts before an address or an account is blocked (%d to %d). Also counts wrong passwords at the login.'),TotpState::MIN_FAILURES,TotpState::MAX_FAILURES_LIMIT),true,5);
			html_inputbox2('totp_lockminutes',gtext('Blocking time'),$_POST['totp_lockminutes'] ?? (string)$limit_minutes,sprintf(gtext('Default: 15 minutes. Time an address or an account stays blocked (%d to %d minutes). The block is forgotten when the system restarts.'),TotpState::MIN_LOCK_MINUTES,TotpState::MAX_LOCK_MINUTES),true,5);
?>
			<tr>
				<td class="celltag"></td>
				<td class="celldata"><?=html_button('limits',gtext('Save limits'));?></td>
			</tr>
		</tbody>
	</table>
<?php
	endif;
	if(isset($main_buttons)):
?>
	<div id="submit">
<?php
		echo $main_buttons;
?>
	</div>
<?php
	endif;
?>
	<div id="remarks">
<?php
		$helpinghand = '<div id="enumeration"><ul>' .
			'<li>' . gtext('After the password, the login asks for a code from an authentication app on your device.') . '</li>' .
			'<li>' . gtext('The login also accepts a recovery code, which works only once.') . '</li>' .
			'<li>' . gtext('If you lose your phone and your recovery codes, choose "Reset WebGUI Password" in the console menu: it sets the default password and turns off two-factor authentication for the administrator account. For a portal user, the administrator has to disable it.') . '</li>' .
			'<li>' . sprintf(gtext('Failed attempts are limited: after %d wrong passwords the address is blocked, and after %d wrong codes the account is blocked, for %d minutes.'),$limit_failures,$limit_failures,$limit_minutes) . '</li>' .
			'</ul></div>';
		html_remark2('note',gtext('Note'),$helpinghand);
?>
	</div>
<?php
	include_once 'formend.inc';
?>
</div><div class="area_data_pot"></div></form>
<?php
include_once 'fend.inc';
