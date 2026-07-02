<?php require __DIR__ . '/app/bootstrap.php'; require __DIR__ . '/app/CronGenerator.php'; require_login(); verify_csrf();
try { $_SESSION['cron_result'] = CronGenerator::run(true); redirect('/index.php?cron=1'); }
catch(Throwable $e){ $_SESSION['cron_error']=$e->getMessage(); redirect('/index.php?cron=0'); }
