<?php
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';
require __DIR__ . '/app/InvisionApi.php';
require __DIR__ . '/app/ForumIntelligence.php';
require __DIR__ . '/app/OpenAIClient.php';
require_login();

ForumIntelligence::ensureTable();
$s = settings();
$forumId = (int)($_GET['forum_id'] ?? 0);
$msg = '';
$ideas = [];
$forum = null;
foreach (ForumIntelligence::all() as $row) {
    if ((int)$row['forum_id'] === $forumId) { $forum = $row; break; }
}

page_header('Test Topic Ideas');
?>
<div class="card shadow-sm"><div class="card-body">
<h1 class="h4">Test Topic Ideas</h1>
<p class="text-muted">Preview OpenAI topic ideas for one forum without creating drafts or posting to Invision.</p>
<p><a href="settings.php" class="btn btn-outline-secondary btn-sm">Back to Settings</a></p>
<?php if(!$s): ?>
<div class="alert alert-danger">Settings are not configured.</div>
<?php elseif(!$forum): ?>
<div class="alert alert-danger">Forum not found in Forum Intelligence. Sync forums and try again.</div>
<?php else: ?>
<?php
try {
    $openAiKey = decrypt_secret($s['openai_key_enc'] ?? '');
    if (!$openAiKey) throw new RuntimeException('OpenAI API key is not saved.');
    $apiKey = decrypt_secret($s['api_key_enc'] ?? '');
    $api = new InvisionApi($s['site_url'], $apiKey);
    $existing = [];
    try {
        foreach ($api->recentTopics($forumId, 50) as $topic) {
            $title = $topic['title'] ?? $topic['name'] ?? '';
            if ($title) $existing[] = html_entity_decode((string)$title);
        }
    } catch (Throwable $e) { /* best effort */ }
    $client = new OpenAIClient($openAiKey);
    $ideas = $client->suggestTopicIdeas(ForumIntelligence::describe([
        'forum_id' => $forum['forum_id'],
        'forum_name' => $forum['forum_name'],
        'forum_description' => $forum['forum_description'] ?? '',
        'ai_focus' => $forum['ai_focus'] ?? '',
        'seed_keywords' => $forum['seed_keywords'] ?? '',
        'avoid_topics' => $forum['avoid_topics'] ?? '',
        'topic_rules' => $forum['topic_rules'] ?? '',
    ]), $existing, ($forum['seed_keywords'] ?? '') . "\n" . ($s['default_topic_seeds'] ?? ''), 5);
} catch (Throwable $e) {
    $msg = $e->getMessage();
}
?>
<h2 class="h5"><?=h($forum['forum_name'])?> <span class="text-muted">#<?=h((string)$forumId)?></span></h2>
<?php if(!empty($forum['topic_rules'])): ?>
<div class="alert alert-info"><strong>Topic Rules:</strong><br><?=nl2br(h($forum['topic_rules']))?></div>
<?php endif; ?>
<?php if($msg): ?><div class="alert alert-danger"><?=h($msg)?></div><?php endif; ?>
<?php if($ideas): ?>
<ol class="list-group list-group-numbered">
<?php foreach($ideas as $idea): ?>
<li class="list-group-item"><strong><?=h($idea['title'])?></strong><?php if(!empty($idea['reason'])): ?><div class="text-muted small mt-1"><?=h($idea['reason'])?></div><?php endif; ?></li>
<?php endforeach; ?>
</ol>
<?php endif; ?>
<?php endif; ?>
</div></div>
<?php page_footer(); ?>
