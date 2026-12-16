# Event-driven notifications

Apply the matching migration before deploying the PHP changes:

- PostgreSQL/Supabase: `migrations/postgresql/20261216_event_notifications.sql`
- Legacy MySQL schema: `migrations/mysql/20261216_event_notifications.sql`

The application records notification rows and outbox rows after successful business writes. The unique `idempotency_key` prevents retries or repeated requests from creating duplicate events. `notifications.status` is `queued`, `sent`, or `failed`; the failure reason and attempt count are retained for operations review.

Run the worker continuously or from cron. It is safe to run multiple times because delivery removes the outbox row only after a successful send:

```cron
* * * * * cd /var/www/ruxfund && /usr/bin/php bin/process_notifications.php 50 >> /var/log/ruxfund-notifications.log 2>&1
```

The worker retries failed sends with exponential backoff and marks a message failed after five attempts. Configure the existing PHP `mail()` transport in the hosting environment (or replace `send_mail()` with the project’s SMTP adapter if one is supplied by deployment).

Covered transactional events:

- Deposit requested, approved, and rejected
- Withdrawal requested, approved, and rejected
- KYC received, approved, and rejected
- Account activation
- Account security template support
- Admin campaigns to all, active, KYC-approved, or selected users

Admin campaigns require the existing admin authorization, CSRF token, recipient filter, a one-minute rate limit, a 1,000-recipient cap, and an audit record. Transactional preferences can be stored in `notification_preferences`; operational and security notices should remain enabled unless the product policy explicitly permits opting out.
