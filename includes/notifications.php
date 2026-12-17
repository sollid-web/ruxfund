<?php
/**
 * Durable notification service. Events are recorded in one transaction and
 * delivered later by bin/process_notifications.php, so business requests do
 * not fail or send duplicate mail when the mail transport is unavailable.
 */

if (!defined('NOTIFICATION_MAX_ATTEMPTS')) { define('NOTIFICATION_MAX_ATTEMPTS', 5); }

function notification_now(): int { return time(); }

function notification_event_key(string $event, int $userId, string $entityType, int $entityId): string {
    return hash('sha256', implode('|', [$event, $userId, $entityType, $entityId]));
}

function notification_template(string $event, array $data, array $site, array $user): array {
    $name = htmlspecialchars((string)($user['username'] ?? 'there'), ENT_QUOTES, 'UTF-8');
    $amount = isset($data['amount']) ? '$'.number_format((float)$data['amount'], 2) : '';
    $titles = [
        'deposit.requested'=>'Deposit request received', 'deposit.approved'=>'Deposit confirmed', 'deposit.rejected'=>'Deposit rejected',
        'withdrawal.requested'=>'Withdrawal request received', 'withdrawal.approved'=>'Withdrawal approved', 'withdrawal.rejected'=>'Withdrawal rejected', 'withdrawal.failed'=>'Withdrawal failed',
        'kyc.received'=>'KYC documents received', 'kyc.approved'=>'KYC approved', 'kyc.rejected'=>'KYC rejected',
        'account.activated'=>'Account activated', 'account.security'=>'Important account security activity',
    ];
    $title = $titles[$event] ?? ($data['subject'] ?? 'Account notification');
    $messages = [
        'deposit.requested'=>"We received your {$amount} deposit request. It is now being processed.",
        'deposit.approved'=>"Your {$amount} deposit has been confirmed.",
        'deposit.rejected'=>"Your {$amount} deposit was rejected. Please contact support if you need help.",
        'withdrawal.requested'=>"We received your {$amount} withdrawal request.",
        'withdrawal.approved'=>"Your {$amount} withdrawal has been approved and sent to the requested wallet.",
        'withdrawal.rejected'=>"Your {$amount} withdrawal was rejected. Please contact support for details.",
        'withdrawal.failed'=>"Your {$amount} withdrawal could not be completed. Please contact support.",
        'kyc.received'=>'Your KYC documents were received and are awaiting review.',
        'kyc.approved'=>'Your identity verification has been approved.',
        'kyc.rejected'=>'Your identity verification was rejected. Please review the requirements and submit again.',
        'account.activated'=>'Your account is active and ready to use.',
        'account.security'=>$data['message'] ?? 'A security-related action occurred on your account.',
    ];
    $message = $messages[$event] ?? (string)($data['message'] ?? 'You have a new account notification.');
    if (!empty($data['reason'])) { $message .= ' Reason: '.htmlspecialchars((string)$data['reason'], ENT_QUOTES, 'UTF-8'); }
    $siteName = htmlspecialchars((string)($site['name'] ?? 'Ruxfund'), ENT_QUOTES, 'UTF-8');
    $html = '<div style="font-family:Arial,sans-serif;max-width:640px;margin:auto"><div style="background:#0b1727;padding:24px;color:#fff"><strong>'.$siteName.'</strong></div><div style="padding:24px;background:#fff"><h2>'.htmlspecialchars($title, ENT_QUOTES, 'UTF-8').'</h2><p>Hello '.$name.',</p><p>'.$message.'</p><p><a href="'.htmlspecialchars((string)($site['site_url'] ?? ''), ENT_QUOTES, 'UTF-8').'">Open your account</a></p></div><div style="padding:18px;color:#666;font-size:12px">You are receiving this transactional message because it concerns your account.</div></div>';
    return ['subject'=>$title, 'html'=>$html];
}

function notification_preferences_allow($con, int $userId, string $event): bool {
    if (!$con || !($con->pdo instanceof PDO)) return true;
    $stmt = $con->pdo->prepare('SELECT enabled FROM notification_preferences WHERE user_id=? AND event_type=? LIMIT 1');
    $stmt->execute([$userId, $event]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return !$row || (bool)$row['enabled'];
}

function notification_enqueue($con, string $event, int $userId, string $entityType='account', int $entityId=0, array $data=[]): bool {
    try {
        if (!$con || !($con->pdo instanceof PDO) || $userId < 1) return false;
        if (!notification_preferences_allow($con, $userId, $event)) return false;
        $userStmt = $con->pdo->prepare('SELECT id, username, email FROM users WHERE id=? LIMIT 1'); $userStmt->execute([$userId]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC); if (!$user || !filter_var($user['email'], FILTER_VALIDATE_EMAIL)) return false;
        $siteStmt = $con->pdo->query('SELECT * FROM site WHERE id=1 LIMIT 1'); $site = $siteStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $tpl = notification_template($event, $data, $site, $user); $key = notification_event_key($event, $userId, $entityType, $entityId); $now = notification_now();
        $con->pdo->beginTransaction();
        $q = $con->pdo->prepare('INSERT INTO notifications (idempotency_key,user_id,event_type,entity_type,entity_id,recipient,subject,payload,status,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?) ON CONFLICT (idempotency_key) DO NOTHING');
        $q->execute([$key,$userId,$event,$entityType,$entityId,$user['email'],$tpl['subject'],json_encode(['data'=>$data,'html'=>$tpl['html']], JSON_UNESCAPED_SLASHES), 'queued',$now,$now]);
        if ($q->rowCount() > 0) {
            $q = $con->pdo->prepare('INSERT INTO notification_outbox (notification_id,next_attempt_at) SELECT id,? FROM notifications WHERE idempotency_key=? ON CONFLICT (notification_id) DO NOTHING');
            $q->execute([$now,$key]);
        }
        $con->pdo->commit(); return true;
    } catch (Throwable $e) { if ($con->pdo->inTransaction()) $con->pdo->rollBack(); error_log('notification enqueue failure event='.bin2hex(random_bytes(8))); return false; }
}

function notification_enqueue_transactional($con, string $event, int $userId, string $entityType, int $entityId, array $data=[]): bool {
    // Call this only after the business transaction has committed.
    return notification_enqueue($con, $event, $userId, $entityType, $entityId, $data);
}

function notification_send_one($con, array $row): bool {
    $payload = json_decode((string)$row['payload'], true) ?: [];
    $site = $con->pdo->query('SELECT * FROM site WHERE id=1 LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
    $sender = (string)($site['name'] ?? 'Ruxfund').' <'.(string)($site['email'] ?? '').'>';
    $html = (string)($payload['html'] ?? '');
    $ok = send_mail($sender, (string)$row['recipient'], (string)$row['subject'], '', $html, '');
    $now = notification_now();
    if ($ok) {
        $q=$con->pdo->prepare("UPDATE notifications SET status='sent',sent_at=?,updated_at=?,failure_reason=NULL WHERE id=?"); $q->execute([$now,$now,$row['id']]);
        $con->pdo->prepare('DELETE FROM notification_outbox WHERE notification_id=?')->execute([$row['id']]); return true;
    }
    $attempts=(int)$row['attempts']+1; $terminal=$attempts>=NOTIFICATION_MAX_ATTEMPTS; $next=$now + min(86400, 60 * (2 ** min($attempts, 10)));
    $q=$con->pdo->prepare("UPDATE notifications SET status=?,attempts=?,updated_at=?,failure_reason=? WHERE id=?"); $q->execute([$terminal?'failed':'queued',$attempts,$now,'Mail transport rejected delivery',$row['id']]);
    if ($terminal) $con->pdo->prepare('DELETE FROM notification_outbox WHERE notification_id=?')->execute([$row['id']]); else $con->pdo->prepare('UPDATE notification_outbox SET next_attempt_at=?,locked_at=NULL WHERE notification_id=?')->execute([$next,$row['id']]);
    return false;
}

function notification_process_queue($con, int $limit=25): int {
    if (!$con || !($con->pdo instanceof PDO)) return 0;
    $q=$con->pdo->prepare("SELECT n.*,o.attempts FROM notifications n JOIN notification_outbox o ON o.notification_id=n.id WHERE n.status='queued' AND o.next_attempt_at<=? ORDER BY n.created_at ASC LIMIT ?"); $q->bindValue(1, notification_now(), PDO::PARAM_INT); $q->bindValue(2, max(1,min(100,$limit)), PDO::PARAM_INT); $q->execute(); $sent=0;
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) if (notification_send_one($con,$row)) $sent++; return $sent;
}

function notification_audit($con, int $adminId, string $action, array $details=[]): void {
    if (!$con || !($con->pdo instanceof PDO)) return;
    $q=$con->pdo->prepare('INSERT INTO notification_audit_logs (admin_id,action,details,created_at) VALUES (?,?,?,?)'); $q->execute([$adminId,$action,json_encode($details,JSON_UNESCAPED_SLASHES),notification_now()]);
}

function notification_admin_id($con): int { return 1; }
?>
