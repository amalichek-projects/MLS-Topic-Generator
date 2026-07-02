<?php require __DIR__ . '/app/bootstrap.php'; require __DIR__ . '/app/layout.php'; require_login();
$msg='';
if(is_post()){
    verify_csrf();
    $action=$_POST['action']??'';
    try{
        if($action==='delete_failed'){
            $n=db()->exec("DELETE FROM topic_drafts WHERE status='failed'");
            $msg="Deleted {$n} failed draft record(s).";
        } elseif($action==='purge_posted'){
            $days=max(1,(int)($_POST['days']??30));
            $stmt=db()->prepare("DELETE FROM topic_drafts WHERE status IN ('posted','approval_queue','approval_required','hidden_posted','pending_invision') AND created_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
            $stmt->execute([$days]);
            $msg='Purged '.$stmt->rowCount()." posted/queued record(s) older than {$days} day(s).";
        } elseif($action==='purge_failed'){
            $days=max(1,(int)($_POST['days']??7));
            $stmt=db()->prepare("DELETE FROM topic_drafts WHERE status='failed' AND created_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
            $stmt->execute([$days]);
            $msg='Purged '.$stmt->rowCount()." failed record(s) older than {$days} day(s).";
        } elseif($action==='delete_rejected'){
            $n=db()->exec("DELETE FROM topic_drafts WHERE status='rejected'");
            $msg="Deleted {$n} rejected draft record(s).";
        } elseif($action==='purge_cron_logs'){
            $days=max(1,(int)($_POST['days']??30));
            $stmt=db()->prepare("DELETE FROM cron_runs WHERE ran_at < DATE_SUB(NOW(), INTERVAL ? DAY)");
            $stmt->execute([$days]);
            $msg='Purged '.$stmt->rowCount()." cron log(s) older than {$days} day(s).";
        } elseif($action==='delete_recent_drafts_crons'){
            $days=max(1,(int)($_POST['days']??1));
            $stmt=db()->prepare("DELETE FROM topic_drafts WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)");
            $stmt->execute([$days]);
            $drafts=$stmt->rowCount();
            $stmt=db()->prepare("DELETE FROM cron_runs WHERE ran_at >= DATE_SUB(NOW(), INTERVAL ? DAY)");
            $stmt->execute([$days]);
            $crons=$stmt->rowCount();
            $msg="Deleted {$drafts} recent draft record(s) and {$crons} recent cron run record(s) from the last {$days} day(s).";
        } elseif($action==='delete_all_drafts_crons'){
            $drafts=db()->exec("DELETE FROM topic_drafts");
            $crons=db()->exec("DELETE FROM cron_runs");
            $msg="Deleted {$drafts} draft record(s) and {$crons} cron run record(s) from the generator database.";
        }
    }catch(Throwable $e){ $msg='Maintenance error: '.$e->getMessage(); }
}
$counts=[];
foreach(db()->query("SELECT status, COUNT(*) c FROM topic_drafts GROUP BY status ORDER BY status") as $r){ $counts[$r['status']]=$r['c']; }
page_header('Database Maintenance'); ?>
<div class="card shadow-sm"><div class="card-body"><h1 class="h4">Database Maintenance</h1>
<?php if($msg): ?><div class="alert alert-info"><?=h($msg)?></div><?php endif; ?>
<p class="text-muted">These actions only clean the Topic Generator database. They do not delete topics from Invision.</p>
<h2 class="h6">Current draft records</h2><ul><?php foreach($counts as $st=>$c): ?><li><strong><?=h($st)?></strong>: <?=h((string)$c)?></li><?php endforeach; if(!$counts): ?><li>No draft records found.</li><?php endif; ?></ul>
<form method="post" class="mb-3" onsubmit="return confirm('Delete all failed draft records from the generator database?')"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="delete_failed"><button class="btn btn-outline-danger">Delete All Failed Draft Records</button></form>
<form method="post" class="mb-3" onsubmit="return confirm('Delete all rejected draft records from the generator database?')"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="delete_rejected"><button class="btn btn-outline-danger">Delete All Rejected Draft Records</button></form>
<form method="post" class="row g-2 align-items-end mb-3" onsubmit="return confirm('Purge posted/queued records older than the selected days?')"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="purge_posted"><div class="col-auto"><label class="form-label">Purge posted/queued older than days</label><input class="form-control" type="number" name="days" value="30" min="1"></div><div class="col-auto"><button class="btn btn-outline-warning">Purge Posted/Queued Records</button></div></form>
<form method="post" class="row g-2 align-items-end mb-3" onsubmit="return confirm('Purge failed records older than the selected days?')"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="purge_failed"><div class="col-auto"><label class="form-label">Purge failed older than days</label><input class="form-control" type="number" name="days" value="7" min="1"></div><div class="col-auto"><button class="btn btn-outline-warning">Purge Failed Records</button></div></form>
<form method="post" class="row g-2 align-items-end mb-4" onsubmit="return confirm('Purge old cron logs?')"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="purge_cron_logs"><div class="col-auto"><label class="form-label">Purge cron logs older than days</label><input class="form-control" type="number" name="days" value="30" min="1"></div><div class="col-auto"><button class="btn btn-outline-secondary">Purge Cron Logs</button></div></form>
<hr>
<h2 class="h6 text-danger">Recent test cleanup</h2>
<p class="text-muted mb-2">Use this after testing cron runs. This only removes records from the Topic Generator database; it does not delete topics already created in Invision.</p>
<form method="post" class="row g-2 align-items-end mb-3" onsubmit="return confirm('Delete recent drafts and cron run records from the generator database? This does not delete Invision topics.')"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="delete_recent_drafts_crons"><div class="col-auto"><label class="form-label">Delete drafts and cron runs from last days</label><input class="form-control" type="number" name="days" value="1" min="1"></div><div class="col-auto"><button class="btn btn-danger">Delete Recent Drafts + Cron Runs</button></div></form>
<form method="post" onsubmit="return confirm('DANGER: Delete ALL draft and cron run records from the generator database? This cannot be undone and does not delete Invision topics.')"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="delete_all_drafts_crons"><button class="btn btn-outline-danger">Delete ALL Drafts + Cron Runs</button></form>
</div></div><?php page_footer(); ?>
