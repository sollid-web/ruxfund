<?php
require_once __DIR__.'/../includes/server.php';
require_once __DIR__.'/../includes/functions.php';
if (empty($_SESSION['otp_hash']) || empty($_SESSION['username']) || empty($_SESSION['otptime']) || time() > (int)$_SESSION['otptime'] + 900) { unset($_SESSION['otp_hash'], $_SESSION['username'], $_SESSION['otptime']); redirect_and_exit('login.php'); }
if ($_SERVER['REQUEST_METHOD']==='POST') { require_csrf(); $code=trim((string)($_POST['otp']??'')); $_SESSION['otp_attempts']=(int)($_SESSION['otp_attempts']??0)+1; if ($_SESSION['otp_attempts']>5 || !password_verify($code,$_SESSION['otp_hash'])) { if ($_SESSION['otp_attempts']>5) unset($_SESSION['otp_hash'],$_SESSION['username'],$_SESSION['otptime']); set_flash_message('Invalid verification code.'); redirect_and_exit('2fa.php'); } $username=$_SESSION['username']; unset($_SESSION['otp_hash'],$_SESSION['username'],$_SESSION['otptime'],$_SESSION['otp_attempts']); session_regenerate_id(true); $_SESSION['user']=$username; redirect_and_exit('../user/index.php'); }
?>
<!doctype html><html><body><form method="post"><?php echo csrf_field(); ?><label>Verification code <input name="otp" inputmode="numeric" maxlength="6" required></label><button type="submit">Verify</button></form></body></html>
