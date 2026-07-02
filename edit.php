<?php require __DIR__ . '/app/bootstrap.php'; require __DIR__ . '/app/layout.php'; require __DIR__ . '/app/InvisionApi.php'; require_login();
$id=(int)($_GET['id']??$_POST['id']??0); $stmt=db()->prepare('SELECT * FROM topic_drafts WHERE id=?'); $stmt->execute([$id]); $d=$stmt->fetch(); if(!$d) exit('Draft not found'); $msg='';
if(is_post()){
    verify_csrf();
    $action=$_POST['action']??'';
    if($action==='save'){
        $stmt=db()->prepare('UPDATE topic_drafts SET title=?, body=?, meta_description=?, tags=?, image_suggestion=?, image_caption=?, video_suggestion=?, video_reason=?, updated_at=NOW() WHERE id=?');
        $stmt->execute([$_POST['title'],$_POST['body'],$_POST['meta_description'],$_POST['tags'],$_POST['image_suggestion']??'',$_POST['image_caption']??'',$_POST['video_suggestion']??'',$_POST['video_reason']??'',$id]);
        $msg='Draft saved.';
    }
    if($action==='reject'){
        $reason=trim((string)($_POST['rejection_reason']??'Rejected'));
        $stmt=db()->prepare("UPDATE topic_drafts SET status='rejected', rejection_reason=?, updated_at=NOW() WHERE id=?");
        $stmt->execute([$reason,$id]);
        $msg='Draft marked rejected.';
    }
    if($action==='post'){
        $stmt=db()->prepare('UPDATE topic_drafts SET title=?, body=?, meta_description=?, tags=?, image_suggestion=?, image_caption=?, video_suggestion=?, video_reason=? WHERE id=?');
        $stmt->execute([$_POST['title'],$_POST['body'],$_POST['meta_description'],$_POST['tags'],$_POST['image_suggestion']??'',$_POST['image_caption']??'',$_POST['video_suggestion']??'',$_POST['video_reason']??'',$id]);
        $s=settings(); $api=new InvisionApi($s['site_url'], decrypt_secret($s['api_key_enc']));
        try {
            $tags=array_filter(array_map('trim', explode(',', $_POST['tags']??'')));
            $remoteTopicId = (int)($d['remote_topic_id'] ?? 0);
            if ($remoteTopicId > 0) {
                $res=$api->updateTopic($remoteTopicId, $_POST['title'], $_POST['body'], $tags);
                $url=$d['remote_url'] ?: ($res['url']??$res['link']??'');
                $updatedStatus = in_array(($d['status'] ?? ''), ['posted','hidden_posted','approval_queue','approval_queue'], true) ? $d['status'] : 'approval_queue';
                $stmt=db()->prepare("UPDATE topic_drafts SET status=?, remote_url=?, error_message=NULL, updated_at=NOW() WHERE id=?");
                $stmt->execute([$updatedStatus,(string)$url,$id]);
                $msg='Existing Invision topic updated successfully.';
            } else {
                $authorId = !empty($d['author_member_id']) ? (int)$d['author_member_id'] : (!empty($s['author_member_id']) ? (int)$s['author_member_id'] : null);
                $apiMode = (($s['posting_mode'] ?? 'draft_only') === 'post_hidden') ? 'hidden' : 'standard';
                $res=$api->createTopic((int)$d['forum_id'], $_POST['title'], $_POST['body'], $tags, $authorId, $apiMode);
                $remoteId=$res['id']??$res['tid']??$res['topic_id']??''; $url=$res['url']??$res['link']??'';
                $newStatus = (($s['posting_mode'] ?? '') === 'post_hidden') ? 'hidden_posted' : ((($s['posting_mode'] ?? '') === 'post_approval') ? 'approval_queue' : 'posted');
                $stmt=db()->prepare("UPDATE topic_drafts SET status=?, remote_topic_id=?, remote_url=?, error_message=NULL, updated_at=NOW() WHERE id=?");
                $stmt->execute([$newStatus,(string)$remoteId,(string)$url,$id]);
                $msg='Posted successfully.';
            }
        } catch(Throwable $e){ $stmt=db()->prepare("UPDATE topic_drafts SET status='failed', error_message=? WHERE id=?"); $stmt->execute([$e->getMessage(),$id]); $msg='Post/update failed: '.$e->getMessage(); }
    }
    $stmt=db()->prepare('SELECT * FROM topic_drafts WHERE id=?'); $stmt->execute([$id]); $d=$stmt->fetch();
}
$forumLabel = trim((string)($d['forum_name'] ?? ''));
$forumIdLabel = '#' . (string)($d['forum_id'] ?? '');
if ($forumLabel === '') { $forumLabel = 'Forum ' . $forumIdLabel; }
elseif (!preg_match('/\s#' . preg_quote((string)$d['forum_id'], '/') . '$/', $forumLabel)) { $forumLabel .= ' ' . $forumIdLabel; }
$generatedReplies = [];
try {
    db()->exec("CREATE TABLE IF NOT EXISTS topic_replies (id INT AUTO_INCREMENT PRIMARY KEY, draft_id INT NOT NULL, remote_topic_id VARCHAR(80) NOT NULL, remote_post_id VARCHAR(80) NULL, author_member_id INT NULL, author_persona VARCHAR(255) NULL, body MEDIUMTEXT NULL, status ENUM('queued','created','failed','approval_queue','posted','skipped') DEFAULT 'queued', error_message TEXT NULL, eligible_after DATETIME NULL, posted_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
    $rstmt = db()->prepare('SELECT * FROM topic_replies WHERE draft_id=? ORDER BY id ASC');
    $rstmt->execute([$id]);
    $generatedReplies = $rstmt->fetchAll();
} catch (Throwable $e) { $generatedReplies = []; }
function score_badge($score, $inverse=false){ $score=(int)$score; $good=$inverse ? $score<=3 : $score>=8; $warn=$inverse ? $score<=5 : $score>=6; return $good?'success':($warn?'warning':'danger'); }
function score_value($score): string { $score=(int)$score; return $score . '/10'; }
$newsSource = null;
try {
    $ns = db()->prepare('SELECT source_name, source_url, headline, published_at, score, status, image_url, error_message FROM news_topic_sources WHERE draft_id=? LIMIT 1');
    $ns->execute([$id]);
    $newsSource = $ns->fetch() ?: null;
    if ($newsSource && empty($newsSource['image_url']) && !empty($newsSource['source_url']) && class_exists('NewsCollector')) {
        $foundImage = NewsCollector::findOgImage((string)$newsSource['source_url']);
        if ($foundImage) {
            $newsSource['image_url'] = $foundImage;
            try { db()->prepare('UPDATE news_topic_sources SET image_url=? WHERE draft_id=?')->execute([$foundImage, $id]); } catch (Throwable $e) {}
        }
    }
} catch (Throwable $e) { $newsSource = null; }
$reviewImageUrl = '';
if (!empty($d['image_suggestion']) && filter_var((string)$d['image_suggestion'], FILTER_VALIDATE_URL)) $reviewImageUrl = (string)$d['image_suggestion'];
if (!$reviewImageUrl && !empty($newsSource['image_url']) && filter_var((string)$newsSource['image_url'], FILTER_VALIDATE_URL)) $reviewImageUrl = (string)$newsSource['image_url'];

function editor_body_html(string $body): string {
    $body = trim($body);
    if ($body === '') return '';
    if (preg_match('/<\s*(p|br|strong|b|em|i|ul|ol|li|a)\b/i', $body)) {
        return $body;
    }
    $body = str_replace(["\r\n", "\r"], "\n", $body);
    $parts = preg_split('/\n\s*\n+/', $body, -1, PREG_SPLIT_NO_EMPTY);
    if (!$parts) $parts = [$body];
    $out = [];
    foreach ($parts as $part) {
        $safe = h(trim($part));
        if ($safe !== '') $out[] = '<p>' . nl2br($safe, false) . '</p>';
    }
    return implode("\n", $out);
}
page_header('Edit Draft'); ?>
<div class="card shadow-sm"><div class="card-body"><h1 class="h4">Edit Before Posting</h1><?php if($msg): ?><div class="alert alert-info"><?=h($msg)?></div><?php endif; ?><?php if($d['remote_url']): ?><p><a href="<?=h($d['remote_url'])?>" target="_blank">View posted topic</a></p><?php endif; ?>
<div class="alert alert-primary"><h2 class="h6 mb-2">🤖 AI Review Info</h2><div class="row g-2"><div class="col-md-3"><strong>Author / Persona</strong><br><?=h($d['author_persona'] ?: 'Not saved')?></div><div class="col-md-2"><strong>Quality</strong><br><span class="badge text-bg-<?=score_badge($d['quality_score']??0)?>"><?=h(score_value($d['quality_score']??0))?></span></div><div class="col-md-2"><strong>Forum Match</strong><br><span class="badge text-bg-<?=score_badge($d['forum_match_score']??0)?>"><?=h(score_value($d['forum_match_score']??0))?></span></div><div class="col-md-2"><strong>Specificity</strong><br><span class="badge text-bg-<?=score_badge($d['specificity_score']??0)?>"><?=h(score_value($d['specificity_score']??0))?></span></div><div class="col-md-3"><strong>Duplicate Risk</strong><br><span class="badge text-bg-<?=score_badge($d['duplicate_risk_score']??0,true)?>"><?=h(score_value($d['duplicate_risk_score']??0))?></span></div></div></div>
<?php if(!empty($newsSource)): ?>
<div class="alert alert-secondary border"><h2 class="h6 mb-2">📰 Internal News Source</h2><p class="small mb-1">Reviewer-only tracking. This source is <strong>not</strong> added to the public topic body.</p><div class="small"><strong>Publisher:</strong> <?=h($newsSource['source_name'] ?: 'News source')?><?php if(!empty($newsSource['published_at'])): ?> · <strong>Published:</strong> <?=h($newsSource['published_at'])?><?php endif; ?><?php if(isset($newsSource['score'])): ?> · <strong>Score:</strong> <?=h((string)$newsSource['score'])?><?php endif; ?></div><div class="small mt-1"><strong>Original headline:</strong> <?=h($newsSource['headline'] ?? '')?></div><?php if(!empty($newsSource['source_url'])): ?><div class="small mt-1"><a href="<?=h($newsSource['source_url'])?>" target="_blank" rel="noopener">Open source URL</a></div><?php endif; ?><?php if(!empty($newsSource['image_url'])): ?><div class="small mt-1"><strong>Detected image:</strong> <a href="<?=h($newsSource['image_url'])?>" target="_blank" rel="noopener">Open image</a></div><?php endif; ?><?php if(!empty($newsSource['error_message'])): ?><details class="small mt-2"><summary><strong>Image diagnostics</strong></summary><pre class="small bg-light border rounded p-2 mt-2" style="white-space:pre-wrap;max-height:320px;overflow:auto"><?=h($newsSource['error_message'])?></pre></details><?php endif; ?></div>
<?php endif; ?>
<?php if(!empty($generatedReplies)): ?>
<div class="alert alert-warning border border-warning"><h2 class="h5 mb-2">💬 Generated Follow-Up Replies</h2><p class="small mb-2">These replies are queued or posted through Invision after the topic. Review/approve them with the topic.</p><?php foreach($generatedReplies as $reply): ?><div class="border rounded bg-white p-2 mb-2"><div class="small text-muted mb-1"><strong><?=h($reply['author_persona'] ?: ('Member #' . ($reply['author_member_id'] ?? ''))) ?></strong> · <?=h($reply['status'])?><?php if(!empty($reply['remote_post_id'])): ?> · Post #<?=h($reply['remote_post_id'])?><?php endif; ?><?php if(!empty($reply['eligible_after'])): ?> · Eligible <?=h($reply['eligible_after'])?><?php endif; ?></div><?php if(!empty($reply['error_message'])): ?><div class="text-danger small"><?=h($reply['error_message'])?></div><?php else: ?><div class="small"><?=nl2br(h(mb_substr((string)$reply['body'],0,600)))?></div><?php endif; ?></div><?php endforeach; ?></div>
<?php endif; ?>
<?php if(!empty($d['image_suggestion']) || !empty($d['image_caption']) || !empty($reviewImageUrl)): ?>
<div class="alert alert-success border border-success"><h2 class="h5 mb-2">🖼 IMAGE SUGGESTION CARD</h2><p class="small mb-2">Reviewer-only suggestion. Use Insert Image to place the detected Open Graph image into the topic body.</p><?php if(!empty($reviewImageUrl)): ?><div class="mb-2"><img src="<?=h($reviewImageUrl)?>" alt="" style="max-width:320px;max-height:180px;border-radius:6px;border:1px solid #9cc;object-fit:cover"></div><p class="mb-1 small text-break"><strong>Image URL:</strong> <?=h($reviewImageUrl)?></p><?php else: ?><p class="mb-1"><strong>Search:</strong> <?=h($d['image_suggestion'])?></p><?php endif; ?><?php if(!empty($d['image_caption'])): ?><p class="mb-1"><strong>Caption:</strong> <?=h($d['image_caption'])?></p><?php endif; ?><?php if(!empty($reviewImageUrl)): ?><button type="button" class="btn btn-sm btn-success" id="insertSuggestedImageBtn" data-img="<?=h($reviewImageUrl)?>">Insert Image</button> <a class="btn btn-sm btn-outline-success" target="_blank" rel="noopener" href="<?=h($reviewImageUrl)?>">Open Image</a><?php elseif(!empty($d['image_suggestion'])): ?><a class="btn btn-sm btn-outline-success" target="_blank" href="https://www.google.com/search?tbm=isch&q=<?=urlencode((string)$d['image_suggestion'])?>">Search Web Images</a><?php endif; ?></div>
<?php endif; ?>
<?php if(!empty($d['video_suggestion']) || !empty($d['video_reason'])): ?>
<div class="alert alert-danger border border-danger"><h2 class="h5 mb-2">🎥 VIDEO SUGGESTION CARD</h2><p class="small mb-2">Reviewer-only suggestion. This is not inserted into the topic body.</p><p class="mb-1"><strong>YouTube Search:</strong> <?=h($d['video_suggestion'])?></p><?php if(!empty($d['video_reason'])): ?><p class="mb-1"><strong>Reason:</strong> <?=h($d['video_reason'])?></p><?php endif; ?><a class="btn btn-sm btn-outline-danger" target="_blank" href="https://www.youtube.com/results?search_query=<?=urlencode((string)$d['video_suggestion'])?>">Search YouTube</a> <button type="button" class="btn btn-sm btn-danger" id="insertSuggestedVideoBtn">Insert Suggested Video</button><div class="form-text mt-2">Tip: paste a specific YouTube URL into the Video Search Suggestion field first, then click Insert Suggested Video.</div></div>
<?php endif; ?>
<form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="id" value="<?=$id?>">
<div class="mb-3"><label class="form-label">Forum</label><input class="form-control" value="<?=h($forumLabel)?>" disabled></div>
<div class="mb-3"><label class="form-label">Title</label><input class="form-control" name="title" value="<?=h($d['title'])?>" required></div>
<div class="mb-3"><label class="form-label">Meta Description</label><input class="form-control" maxlength="160" name="meta_description" value="<?=h($d['meta_description'])?>"></div>
<div class="mb-3"><label class="form-label">Tags, comma-separated</label><input class="form-control" name="tags" value="<?=h($d['tags'])?>"></div>
<div class="row"><div class="col-md-6 mb-3"><label class="form-label">Image Search Suggestion</label><input class="form-control" id="imageSuggestionInput" name="image_suggestion" value="<?=h($reviewImageUrl ?: ($d['image_suggestion']??'')) ?>"></div><div class="col-md-6 mb-3"><label class="form-label">Image Caption</label><div class="input-group"><input class="form-control" id="imageCaptionInput" name="image_caption" value="<?=h($d['image_caption']??'') ?>"><button class="btn btn-outline-success" type="button" id="insertImageCaptionBtn">Insert Caption</button></div></div></div>
<div class="row"><div class="col-md-6 mb-3"><label class="form-label">Video Search Suggestion or YouTube URL</label><div class="input-group"><input class="form-control" id="videoSuggestionInput" name="video_suggestion" value="<?=h($d['video_suggestion']??'') ?>"><button class="btn btn-outline-danger" type="button" id="insertSuggestedVideoInputBtn">Insert Video</button></div><div class="form-text">For an embed-friendly update, paste the exact YouTube URL here, then click Insert Video.</div></div><div class="col-md-6 mb-3"><label class="form-label">Video Reason</label><input class="form-control" name="video_reason" value="<?=h($d['video_reason']??'') ?>"></div></div>
<div class="mb-3"><label class="form-label">Body</label>
<div class="border rounded bg-white p-2 mb-2">
  <div class="btn-toolbar gap-1 mb-2" role="toolbar" aria-label="Editor toolbar">
    <button type="button" class="btn btn-sm btn-outline-secondary" data-cmd="bold"><strong>B</strong></button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-cmd="italic"><em>I</em></button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-cmd="insertUnorderedList">• List</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-cmd="insertOrderedList">1. List</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" id="editorLinkBtn">Link</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-cmd="removeFormat">Clear</button>
  </div>
  <div id="bodyEditor" class="form-control" contenteditable="true" style="min-height:360px; overflow:auto; white-space:normal;"><?=editor_body_html((string)$d['body'])?></div>
</div>
<textarea class="form-control d-none" rows="16" id="bodyField" name="body" required><?=h($d['body'])?></textarea>
<div class="form-text">Edits are saved as safe forum HTML. Existing generated paragraphs are preserved.</div></div>
<button class="btn btn-secondary" name="action" value="save">Save Draft</button> <button class="btn btn-success" name="action" value="post" onclick="return confirm('<?=!empty($d['remote_topic_id'])?'Update the existing Invision topic?':'Post this topic to Invision now?'?>')"><?=!empty($d['remote_topic_id'])?'Update Existing Invision Topic':'Post to Invision'?></button>
<div class="border rounded p-3 mt-4 bg-light"><h2 class="h6">Reject / learning note</h2><div class="row g-2"><div class="col-md-8"><select class="form-select" name="rejection_reason"><option value="Duplicate">Duplicate</option><option value="Too generic">Too generic</option><option value="Wrong forum">Wrong forum</option><option value="Low quality">Low quality</option><option value="Not interesting">Not interesting</option></select></div><div class="col-md-4"><button class="btn btn-outline-danger w-100" name="action" value="reject" onclick="return confirm('Mark this draft rejected?')">Reject Draft</button></div></div></div>
</form></div></div>
<script>
(function(){
  const editor = document.getElementById('bodyEditor');
  const field = document.getElementById('bodyField');
  if (!editor || !field) return;
  document.querySelectorAll('[data-cmd]').forEach(btn => {
    btn.addEventListener('click', function(){
      editor.focus();
      document.execCommand(this.dataset.cmd, false, null);
      field.value = editor.innerHTML.trim();
    });
  });
  const linkBtn = document.getElementById('editorLinkBtn');
  if (linkBtn) {
    linkBtn.addEventListener('click', function(){
      editor.focus();
      const url = prompt('Enter URL beginning with https://');
      if (url && /^https?:\/\//i.test(url)) document.execCommand('createLink', false, url);
      field.value = editor.innerHTML.trim();
    });
  }
  function appendEditorParagraph(html) {
    editor.focus();
    const div = document.createElement('div');
    div.innerHTML = html;
    editor.appendChild(div);
    editor.appendChild(document.createElement('br'));
    field.value = editor.innerHTML.trim();
  }
  function esc(s) {
    return String(s || '').replace(/[&<>"']/g, function(c){
      return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c];
    });
  }
  function insertSuggestedVideo() {
    const input = document.getElementById('videoSuggestionInput') || document.querySelector('[name="video_suggestion"]');
    const value = (input ? input.value : '').trim();
    if (!value) { alert('Add a YouTube URL or video search phrase first.'); return; }
    if (/^https?:\/\//i.test(value)) {
      appendEditorParagraph('<p><a href="' + esc(value) + '">' + esc(value) + '</a></p>');
    } else {
      appendEditorParagraph('<p>Suggested video search: ' + esc(value) + '</p>');
    }
  }
  const insertVideoBtn = document.getElementById('insertSuggestedVideoBtn');
  if (insertVideoBtn) insertVideoBtn.addEventListener('click', insertSuggestedVideo);
  const insertVideoInputBtn = document.getElementById('insertSuggestedVideoInputBtn');
  if (insertVideoInputBtn) insertVideoInputBtn.addEventListener('click', insertSuggestedVideo);
  const insertSuggestedImageBtn = document.getElementById('insertSuggestedImageBtn');
  if (insertSuggestedImageBtn) insertSuggestedImageBtn.addEventListener('click', function(){
    const imgUrl = (this.dataset.img || '').trim();
    const captionInput = document.getElementById('imageCaptionInput');
    const caption = (captionInput ? captionInput.value : '').trim();
    if (!/^https?:\/\//i.test(imgUrl)) { alert('No valid image URL found.'); return; }
    const alt = caption || 'MLS soccer news image';
    appendEditorParagraph('<p><img src="' + esc(imgUrl) + '" alt="' + esc(alt) + '" loading="lazy"></p>');
  });
  const insertImageCaptionBtn = document.getElementById('insertImageCaptionBtn');
  if (insertImageCaptionBtn) insertImageCaptionBtn.addEventListener('click', function(){
    const input = document.getElementById('imageCaptionInput');
    const value = (input ? input.value : '').trim();
    if (!value) { alert('Add an image caption first.'); return; }
    appendEditorParagraph('<p><em>Image caption: ' + esc(value) + '</em></p>');
  });
  editor.addEventListener('input', () => { field.value = editor.innerHTML.trim(); });
  editor.closest('form').addEventListener('submit', () => { field.value = editor.innerHTML.trim(); });
})();
</script>
<?php page_footer(); ?>
