import pathlib
import unittest


ROOT = pathlib.Path(__file__).resolve().parents[1]


class WalletFlowRegressionTests(unittest.TestCase):
    def setUp(self):
        self.functions = (ROOT / "includes" / "functions.php").read_text(encoding="utf-8")
        self.withdraw = (ROOT / "user" / "withdraw.php").read_text(encoding="utf-8")

    def test_wallet_insert_quotes_postgresql_reserved_user_column(self):
        self.assertIn(
            'INSERT INTO wallet ("user", wallet, type, time) VALUES (?, ?, ?, ?)',
            self.functions,
        )
        self.assertIn("$data = '\"user\"';", self.functions)
        self.assertIn("$column = '\"user\"';", self.functions)

    def test_wallet_owner_comes_from_authenticated_session(self):
        self.assertIn("$_SESSION['user']", self.functions)
        self.assertIn("get_data($con, 'users', 'username', $_SESSION['user'])", self.functions)
        self.assertNotIn("$id=$_POST['id']", self.functions)

    def test_wallet_address_validation_supports_configured_networks(self):
        self.assertIn("validate_wallet_address($name, $category)", self.functions)
        self.assertIn("$category === 'Bitcoin'", self.functions)
        self.assertIn("$category === 'Ethereum'", self.functions)
        self.assertIn("$category === 'Tether'", self.functions)

    def test_withdrawal_page_still_dispatches_wallet_addition(self):
        self.assertIn("add_wallet($con);", self.withdraw)
        self.assertIn('name="category"', self.withdraw)


if __name__ == "__main__":
    unittest.main()
