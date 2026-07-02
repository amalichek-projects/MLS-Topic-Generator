<?php require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/ContentGuard.php'; require __DIR__ . '/app/layout.php'; require __DIR__ . '/app/InvisionApi.php'; require __DIR__ . '/app/SeoGenerator.php'; require __DIR__ . '/app/OpenAIClient.php'; require __DIR__ . '/app/SportsDBClient.php'; require __DIR__ . '/app/ForumIntelligence.php'; require_login();
$s=settings(); if(!$s) redirect('/settings.php'); $api=new InvisionApi($s['site_url'], decrypt_secret($s['api_key_enc'])); $error=''; $forums=[];

if(is_post() && ($_POST['action']??'')==='delete_failed'){ verify_csrf(); $did=(int)($_POST['draft_id']??0); $stmt=db()->prepare("DELETE FROM topic_drafts WHERE id=? AND status='failed'"); $stmt->execute([$did]); redirect('/index.php'); }

try { $forumsRaw=$api->forums(); $items=$forumsRaw['results'] ?? $forumsRaw; foreach($items as $f){ $forums[]=['id'=>$f['id']??$f['forum_id']??$f['node_id']??null,'name'=>html_entity_decode($f['name']??$f['title']??('Forum '.($f['id']??'')))]; }} catch(Throwable $e){ $error=$e->getMessage(); }
if(is_post() && ($_POST['action']??'')==='generate'){
    verify_csrf();
    $fid=(int)($_POST['forum_id']??0);
    $fname=$_POST['forum_name']??'';
    $keyword = trim((string)($_POST['keyword'] ?? ''));
    if (($s['generation_mode'] ?? 'template') === 'openai' && !empty($s['openai_key_enc'])) {
        $client = new OpenAIClient(decrypt_secret($s['openai_key_enc']));
        $forumContext = $fname;
        try {
            ForumIntelligence::ensureTable();
            $fi = db()->prepare('SELECT * FROM forum_intelligence WHERE forum_id=? LIMIT 1');
            $fi->execute([$fid]);
            $row = $fi->fetch();
            if ($row) $forumContext = ForumIntelligence::describe($row);
        } catch (Throwable $e) {}
        $verifiedSportsContext = (!empty($s['enable_sportsdb_topics']) && !empty($s['sportsdb_api_key'])) ? SportsDBClient::buildVerifiedPromptContext($s, $forumContext, $keyword) : '';
        $gen = $client->generateTopic($keyword, $forumContext, (int)($s['word_count']??700), !empty($s['enable_image_suggestions']), !empty($s['enable_video_suggestions']) || !empty($s['include_video_prompt']), $s['content_style'] ?? 'forum_discussion', '', 'low', OpenAIClient::randomOpeningStyle($s['opener_variations'] ?? ''), $verifiedSportsContext);
    } else {
        $gen=SeoGenerator::generate($keyword, $fname, (int)($s['word_count']??700), !empty($s['include_images']), !empty($s['include_video_prompt']));
    }
    $gen['title'] = ContentGuard::cleanOutdatedSeasonLanguage((string)($gen['title'] ?? ''));
    $gen['body'] = ContentGuard::cleanOutdatedSeasonLanguage((string)($gen['body'] ?? ''));
    $gen['meta'] = ContentGuard::cleanOutdatedSeasonLanguage((string)($gen['meta'] ?? ''));
    ContentGuard::validateGenerated($gen);
    $stmt=db()->prepare('INSERT INTO topic_drafts (forum_id,forum_name,seed_keyword,title,body,meta_description,tags) VALUES (?,?,?,?,?,?,?)');
    $stmt->execute([$fid,$fname,$keyword,$gen['title'],$gen['body'],$gen['meta'],implode(',',$gen['tags'])]);
    redirect('/edit.php?id='.db()->lastInsertId());
}
$drafts=db()->query('SELECT * FROM topic_drafts ORDER BY id DESC LIMIT 25')->fetchAll();
$logs=db()->query('SELECT * FROM cron_runs ORDER BY id DESC LIMIT 5')->fetchAll();
page_header('Dashboard'); ?>
<?php if($error): ?><div class="alert alert-danger"><strong>API error:</strong> <?=h($error)?></div><?php endif; ?>
<?php if(isset($_GET['cron'])): ?><?php if($_GET['cron']==='1'): ?><?php $cr = $_SESSION['cron_result'] ?? null; unset($_SESSION['cron_result']); $crStatus = is_array($cr) ? (string)($cr['status'] ?? 'success') : 'success'; $crDrafts = is_array($cr) ? (int)($cr['drafts_created'] ?? 0) : 0; $crPosted = is_array($cr) ? (int)($cr['topics_posted'] ?? 0) : 0; $crMsg = is_array($cr) ? (string)($cr['message'] ?? '') : ''; ?><div class="alert <?=($crStatus==='failed')?'alert-danger':(($crDrafts<=0 && $crPosted<=0)?'alert-warning':'alert-success')?>"><strong><?=($crDrafts<=0 && $crPosted<=0)?'Cron completed, but no eligible topic was created.':'Cron generation completed.'?></strong><?php if($crMsg): ?><div class="small mt-1"><?=nl2br(h(substr($crMsg,0,800)))?></div><?php endif; ?></div><?php else: ?><div class="alert alert-danger">Cron error: <?=h($_SESSION['cron_error'] ?? 'Unknown error')?><?php unset($_SESSION['cron_error']); ?></div><?php endif; ?><?php endif; ?>

<?php
$todayCount = (int)(db()->query("SELECT COUNT(*) c FROM topic_drafts WHERE DATE(created_at)=CURDATE()")->fetch()['c'] ?? 0);
$pendingCount = (int)(db()->query("SELECT COUNT(*) c FROM topic_drafts WHERE status IN ('approval_queue','approval_queue','pending_invision')")->fetch()['c'] ?? 0);
$failedCount = (int)(db()->query("SELECT COUNT(*) c FROM topic_drafts WHERE status='failed'")->fetch()['c'] ?? 0);
$lastCron = db()->query('SELECT * FROM cron_runs ORDER BY id DESC LIMIT 1')->fetch();
$openAiStored = !empty($s['openai_key_enc']); $usingOpenAi = (($s['generation_mode']??'template')==='openai');
?>
<div class="row g-3 mb-4">
<div class="col-md-3"><div class="card border-<?=($usingOpenAi&&$openAiStored)?'success':($usingOpenAi?'warning':'secondary')?> shadow-sm"><div class="card-body"><div class="small text-muted">OpenAI Status</div><strong><?=($usingOpenAi&&$openAiStored)?'Connected / Enabled':($usingOpenAi?'Missing Key':'Template Mode')?></strong><div class="small text-muted">Fallback: <?=h($s['fallback_behavior']??'stop')?></div></div></div></div>
<div class="col-md-3"><div class="card shadow-sm"><div class="card-body"><div class="small text-muted">Topics Today</div><strong><?=h((string)$todayCount)?></strong><div class="small text-muted">Cron topics generated</div></div></div></div>
<div class="col-md-3"><div class="card shadow-sm"><div class="card-body"><div class="small text-muted">Pending / Queued</div><strong><?=h((string)$pendingCount)?></strong><div class="small text-muted">Generator records</div></div></div></div>
<div class="col-md-3"><?php $lastDrafts=(int)($lastCron['drafts_created']??0); $lastPosted=(int)($lastCron['topics_posted']??0); $lastStatus=(string)($lastCron['status']??'None'); $lastLabel=($lastStatus==='partial' && $lastDrafts<=0 && $lastPosted<=0)?'no eligible topic':$lastStatus; ?><div class="card <?= $failedCount?'border-danger':'' ?> shadow-sm"><div class="card-body"><div class="small text-muted">Last Cron</div><strong><?=h($lastLabel)?></strong><div class="small text-muted"><?=h(substr((string)($lastCron['message']??''),0,90))?></div></div></div></div>
</div>
<div class="row g-4">
<div class="col-lg-5"><div class="card shadow-sm"><div class="card-body"><h1 class="h4">MLSForums</h1><div class="text-muted small mb-3">Topic Generator v<?=h(defined('MLS_APP_VERSION') ? MLS_APP_VERSION : '3.5')?></div><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="generate"><div class="mb-3"><label class="form-label">Forum</label><select class="form-select" name="forum_id" required onchange="this.form.forum_name.value=this.options[this.selectedIndex].dataset.name"><?php foreach($forums as $f): if(!$f['id']) continue; ?><option value="<?=h((string)$f['id'])?>" data-name="<?=h($f['name'])?>"><?=h($f['name'])?> #<?=h((string)$f['id'])?></option><?php endforeach; ?></select><input type="hidden" name="forum_name" value="<?=h($forums[0]['name']??'')?>"></div><div class="mb-3"><label class="form-label">Seed keyword/topic</label><input class="form-control" name="keyword" placeholder="Messi Inter Miami, MLS transfers, matchday preview, World Cup 2026, etc." required></div><button class="btn btn-primary">Generate Draft</button></form></div></div>
<div class="card shadow-sm mt-4"><div class="card-body"><h2 class="h5">Cron Controls</h2><p class="small text-muted mb-2">Current mode: <strong><?=h($s['posting_mode']??'draft_only')?></strong> · Generation: <strong><?=h($s['generation_mode']??'template')?></strong> · Topics/run: <strong><?=h((string)($s['topics_per_run']??1))?></strong> · Words: <strong><?=h((string)($s['word_count']??700))?></strong></p><?php if($usingOpenAi && !$openAiStored): ?><div class="alert alert-warning small">OpenAI mode is selected, but no OpenAI API key is saved. Cron will stop instead of creating fallback template topics.</div><?php elseif($usingOpenAi): ?><div class="alert alert-success small">OpenAI mode is selected and an encrypted OpenAI API key is saved.</div><?php else: ?><div class="alert alert-secondary small">Built-in fallback generator is selected. For better, more specific topics, switch Generation Mode to OpenAI after adding your OpenAI API key.</div><?php endif; ?><form method="post" action="run-cron-now.php"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><button class="btn btn-outline-success btn-sm">Run Cron Generation Now</button> <a class="btn btn-outline-secondary btn-sm" href="settings.php">Cron Settings</a></form><div class="small mt-3">Cron URL:<br><code><?=h(app_config('base_path','').'/cron.php?key='.($s['cron_key']??''))?></code></div></div></div>
</div>
<div class="col-lg-7"><div class="card shadow-sm"><div class="card-body"><h2 class="h5">Recent Drafts</h2><div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Title</th><th>Forum</th><th>Score</th><th>Status</th><th></th></tr></thead><tbody><?php foreach($drafts as $d): ?><tr><td><?=h($d['title'])?></td><td class="small"><?=h($d['forum_name'])?></td><td class="small"><?=h((string)($d['quality_score']??0))?> / <?=h((string)($d['forum_match_score']??0))?></td><td><span class="badge text-bg-<?= $d['status']==='posted'?'success':($d['status']==='failed'?'danger':($d['status']==='rejected'?'dark':(in_array($d['status'],['approval_queue','approval_queue','hidden_posted','pending_invision'],true)?'warning':'secondary'))) ?>"><?=h($d['status'] ?: 'unknown')?></span></td><td><a class="btn btn-sm btn-outline-primary" href="edit.php?id=<?=$d['id']?>">Edit</a><?php if($d['status']==='failed'): ?> <form method="post" class="d-inline" onsubmit="return confirm('Delete this failed draft record?')"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="delete_failed"><input type="hidden" name="draft_id" value="<?=$d['id']?>"><button class="btn btn-sm btn-outline-danger">Delete</button></form><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></div></div>
<div class="card shadow-sm mt-4"><div class="card-body"><h2 class="h5">Recent Cron Runs</h2><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Ran</th><th>Status</th><th>Drafts</th><th>Posted</th><th>Message</th></tr></thead><tbody><?php foreach($logs as $l): ?><?php $ld=(int)($l['drafts_created']??0); $lp=(int)($l['topics_posted']??0); $ls=(string)($l['status']??''); $ll=($ls==='partial' && $ld<=0 && $lp<=0)?'no eligible topic':$ls; ?><tr><td><?=h($l['ran_at'])?></td><td><?=h($ll)?></td><td><?=h((string)$ld)?></td><td><?=h((string)$lp)?></td><td class="small"><?=h(substr((string)$l['message'],0,180))?></td></tr><?php endforeach; ?></tbody></table></div></div></div>
</div></div><?php page_footer(); ?>
