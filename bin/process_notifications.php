#!/usr/bin/env php
<?php
require_once dirname(__DIR__).'/includes/server.php';
require_once dirname(__DIR__).'/includes/functions.php';

$limit = isset($argv[1]) ? max(1, min(100, (int)$argv[1])) : 25;
if (!$con || !($con->pdo instanceof PDO)) { fwrite(STDERR, "Database unavailable\n"); exit(1); }
$sent = notification_process_queue($con, $limit);
printf("Processed notification queue: %d delivered\n", $sent);
