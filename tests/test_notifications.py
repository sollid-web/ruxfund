import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]

class NotificationImplementationTests(unittest.TestCase):
    def read(self, relative):
        return (ROOT / relative).read_text(encoding='utf-8')

    def test_schema_has_durable_notification_and_outbox_tables(self):
        migration = self.read('migrations/postgresql/20261216_event_notifications.sql')
        for marker in ('CREATE TABLE IF NOT EXISTS notifications', 'notification_outbox', 'notification_preferences', 'notification_campaigns', 'notification_audit_logs'):
            self.assertIn(marker, migration)
        self.assertIn('idempotency_key varchar(64) NOT NULL UNIQUE', migration)

    def test_templates_cover_requested_events(self):
        service = self.read('includes/notifications.php')
        for event in ('deposit.requested', 'deposit.approved', 'deposit.rejected', 'withdrawal.requested', 'withdrawal.approved', 'withdrawal.rejected', 'withdrawal.failed', 'kyc.received', 'kyc.approved', 'kyc.rejected', 'account.activated', 'account.security'):
            self.assertIn("'{}'".format(event), service)

    def test_workflows_enqueue_after_successful_operations(self):
        functions = self.read('includes/functions.php')
        self.assertIn("$depositEvent = $paidby == 1 ? 'deposit.approved' : 'deposit.requested';", functions)
        self.assertIn("notification_enqueue_transactional($con, 'withdrawal.requested'", functions)
        self.assertIn("notification_enqueue_transactional($con, 'kyc.received'", functions)
        self.assertIn("notification_enqueue_transactional($con, $depositEvent", functions)
        self.assertIn('notification_enqueue_transactional($con, $event', functions)

    def test_admin_bulk_mail_is_protected_and_queued(self):
        functions = self.read('includes/functions.php')
        page = self.read('Rux09069779701/msg.php')
        self.assertIn('require_csrf();', functions[functions.index('function bulk_msg'):])
        self.assertIn('notification_campaigns', functions)
        self.assertIn('notification_audit', functions)
        self.assertIn('name="recipient_filter"', page)
        self.assertNotIn('foreach ($users as $user) {\n      $send = mail_template', functions)

    def test_admin_review_rejections_are_post_only(self):
        for relative in ('Rux09069779701/deposit.php', 'Rux09069779701/withdraw.php', 'Rux09069779701/view-kyc.php'):
            content = self.read(relative)
            self.assertIn('require_csrf();', content)
        self.assertIn("status=2", self.read('Rux09069779701/deposit.php'))
        self.assertIn("status=2", self.read('Rux09069779701/withdraw.php'))

if __name__ == '__main__':
    unittest.main()
