import pathlib, re, unittest
ROOT=pathlib.Path(__file__).parents[1]

class SecurityAuditRegressionTests(unittest.TestCase):
    def read(self, name): return (ROOT/name).read_text()
    def test_identity_and_csrf_controls(self):
        f=self.read("includes/functions.php")
        self.assertIn("function current_user_id", f); self.assertIn("function require_csrf", f)
        self.assertIn('DELETE FROM wallet WHERE id=? AND "user"=?', f)
        self.assertNotIn("$sender=$_POST['id']", f); self.assertNotIn("$userid = $_POST['userid']", f)
    def test_otp_is_hashed_and_expiring(self):
        f=self.read("includes/functions.php")
        self.assertIn("secure_otp()", f); self.assertIn("password_hash((string)$otp", f)
        self.assertNotIn("$otp = rand(", f); self.assertIn("password_verify($code", f)
    def test_sensitive_artifacts_and_migration_are_removed(self):
        self.assertNotIn("include drop", self.read("migrate_to_supabase.load").lower())
        tracked='\n'.join(__import__('subprocess').check_output(['git','ls-files'],cwd=ROOT,text=True).splitlines())
        self.assertNotRegex(tracked,r'(^|/)(error_log|__MACOSX/)')
    def test_admin_kyc_is_post_only(self):
        f=self.read("Rux09069779701/view-kyc.php")
        self.assertIn("require_csrf();", f); self.assertIn('name="kyc_action"', f)
        self.assertNotIn("isset($approve)", f); self.assertNotIn("isset($reject)", f)
    def test_upload_and_errors_are_hardened(self):
        f=self.read("includes/functions.php"); c=self.read("includes/mysqli_pgsql_compat.php")
        self.assertIn("is_uploaded_file", f); self.assertIn("FILEINFO_MIME_TYPE", f)
        self.assertNotIn("SQL: ", c); self.assertNotIn("$GLOBALS['__mysqli_connect_error'] = $e->getMessage()", c)
    def test_withdrawal_form_matches_handler(self):
        self.assertIn('name="wallet_id"', self.read("user/withdraw.php"))
        self.assertIn("filter_input(INPUT_POST, 'wallet_id'", self.read("includes/functions.php"))

if __name__=='__main__': unittest.main()
