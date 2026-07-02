<?php
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/layout.php';
require __DIR__ . '/app/InvisionApi.php';
require __DIR__ . '/app/ForumIntelligence.php';
require __DIR__ . '/app/AuthorPersonas.php';
require __DIR__ . '/app/TemporalAwareness.php';
require __DIR__ . '/app/NewsCollector.php';
require_login();

ForumIntelligence::ensureTable();
AuthorPersonas::ensureTable();
NewsCollector::ensureTablesAndSettings();
$msg='';
$s=settings();

if (isset($_GET['sync_forums'])) {
    try {
        if (!$s) throw new RuntimeException('Save the Invision URL/API key first.');
        $apiKey = decrypt_secret($s['api_key_enc'] ?? '');
        $api = new InvisionApi($s['site_url'], $apiKey);
        $count = ForumIntelligence::syncFromApi($api);
        $msg = "Synced {$count} forums from Invision. Review and enable the forums AI should use.";
    } catch (Throwable $e) {
        $msg = 'Forum sync failed: ' . $e->getMessage();
    }
}

if(is_post()){
    verify_csrf();
    $site=trim($_POST['site_url']??'');
    $api=trim($_POST['api_key']??'');
    $openai=trim($_POST['openai_key']??'');
    $author=(int)($_POST['author_member_id']??0);
    $authorIds=trim($_POST['author_member_ids']??'');
    $fallbackBehavior = in_array($_POST['fallback_behavior']??'stop',['stop','template'],true) ? $_POST['fallback_behavior'] : 'stop';
    $personaInfluence = in_array($_POST['persona_influence']??'low',['low','medium','high'],true) ? $_POST['persona_influence'] : 'low';
    $enableOpenerVariations = !empty($_POST['enable_opener_variations']) ? 1 : 0;
    $openerVariations = trim((string)($_POST['opener_variations'] ?? ''));
    $generateFollowupReplies = !empty($_POST['generate_followup_replies']) ? 1 : 0;
    $repliesPerTopic = max(0, min(3, (int)($_POST['replies_per_topic'] ?? 0)));
    $replyProbability = max(0, min(100, (int)($_POST['reply_probability'] ?? 35)));
    $replyDelayMin = max(1, min(168, (int)($_POST['reply_delay_min_hours'] ?? 8)));
    $replyDelayMax = max($replyDelayMin, min(336, (int)($_POST['reply_delay_max_hours'] ?? 36)));
    $repliesPerCronRun = max(1, min(3, (int)($_POST['replies_per_cron_run'] ?? 1)));
    $enableLengthVariation = !empty($_POST['enable_length_variation']) ? 1 : 0;
    $shortTopicChance = max(0, min(100, (int)($_POST['short_topic_chance'] ?? 35)));
    $shortTopicWords = max(250, min(600, (int)($_POST['short_topic_words'] ?? 375)));
    $sportsDbEnableLiveScores = !empty($_POST['sportsdb_enable_live_scores']) ? 1 : 0;
    $sportsDbEnableHighlights = !empty($_POST['sportsdb_enable_highlights']) ? 1 : 0;
    $sportsDbUseEventDetails = !empty($_POST['sportsdb_use_event_details']) ? 1 : 0;
    $sportsDbUseV2Schedule = !empty($_POST['sportsdb_use_v2_schedule']) ? 1 : 0;
    $sportsDbCacheMinutes = max(2, min(120, (int)($_POST['sportsdb_cache_minutes'] ?? 10)));
    $enableCurrentNewsTopics = !empty($_POST['enable_current_news_topics']) ? 1 : 0;
    $currentNewsChance = max(0, min(100, (int)($_POST['current_news_chance'] ?? 70)));
    $newsLookbackHours = max(1, min(168, (int)($_POST['news_lookback_hours'] ?? 48)));
    $newsMinScore = max(0, min(20, (int)($_POST['news_min_score'] ?? 5)));
    $newsSources = trim((string)($_POST['news_sources'] ?? ''));
    $newsEmbedImages = !empty($_POST['news_embed_images']) ? 1 : 0;
    $newsEmbedVideos = !empty($_POST['news_embed_videos']) ? 1 : 0;
    $enableFeaturedPlayerNews = !empty($_POST['enable_featured_player_news']) ? 1 : 0;
    $featuredPlayerNewsList = trim((string)($_POST['featured_player_news_list'] ?? ''));
    $newsSkipLowValue = !empty($_POST['news_skip_low_value']) ? 1 : 0;
    $newsRequireHighValue = !empty($_POST['news_require_high_value']) ? 1 : 0;
    $worldcupHighlightChance = max(0, min(100, (int)($_POST['worldcup_highlight_chance'] ?? 35)));
    $newsMixMlsNews = max(0, min(100, (int)($_POST['news_mix_mls_news'] ?? 40)));
    $newsMixWorldcupHighlight = max(0, min(100, (int)($_POST['news_mix_worldcup_highlight'] ?? 20)));
    $newsMixPlayerNews = max(0, min(100, (int)($_POST['news_mix_player_news'] ?? 15)));
    $newsMixTransferNews = max(0, min(100, (int)($_POST['news_mix_transfer_news'] ?? 10)));
    $newsMixClubDiscussion = max(0, min(100, (int)($_POST['news_mix_club_discussion'] ?? 10)));
    $newsMixEvergreen = max(0, min(100, (int)($_POST['news_mix_evergreen'] ?? 5)));
    $newsSourcePriority = trim((string)($_POST['news_source_priority'] ?? ''));
    $cronKey=trim($_POST['cron_key']??'') ?: bin2hex(random_bytes(24));
    if(!$site || !filter_var($site,FILTER_VALIDATE_URL)) $msg='Enter a valid community URL.';
    else {
        $apiEnc=$api?encrypt_secret($api):($s['api_key_enc']??'');
        $openaiEnc=$openai?encrypt_secret($openai):($s['openai_key_enc']??null);
        $stmt=db()->prepare('REPLACE INTO settings (id,site_url,api_key_enc,openai_key_enc,author_member_id,author_member_ids,cron_key,cron_enabled,topics_per_run,word_count,topic_cooldown_days,enabled_forum_ids,posting_mode,generation_mode,content_style,duplicate_check_enabled,include_images,include_video_prompt,default_topic_seeds,fallback_behavior,persona_influence,enable_image_suggestions,enable_video_suggestions,enable_opener_variations,opener_variations,generate_followup_replies,replies_per_topic,reply_probability,reply_delay_min_hours,reply_delay_max_hours,replies_per_cron_run,enable_length_variation,short_topic_chance,short_topic_words,sportsdb_api_key,sportsdb_mls_league_id,sportsdb_worldcup_league_id,enable_sportsdb_topics,enable_highlight_topics,enable_worldcup_topics,enable_mls_match_topics,enable_reply_generation,sportsdb_enable_live_scores,sportsdb_enable_highlights,sportsdb_use_event_details,sportsdb_use_v2_schedule,sportsdb_cache_minutes,enable_current_news_topics,current_news_chance,news_lookback_hours,news_min_score,news_sources,news_embed_images,news_embed_videos) VALUES (1,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $stmt->execute([
            $site,$apiEnc,$openaiEnc,$author ?: null,$authorIds,$cronKey,
            !empty($_POST['cron_enabled']) ? 1 : 0,
            max(1,min(5,(int)($_POST['topics_per_run']??1))),
            max(350,min(1500,(int)($_POST['word_count']??700))),
            max(1,(int)($_POST['topic_cooldown_days']??90)),
            trim($_POST['enabled_forum_ids']??''),
            in_array($_POST['posting_mode']??'draft_only',['draft_only','post_approval','post_public','post_hidden'],true) ? $_POST['posting_mode'] : 'draft_only',
            in_array($_POST['generation_mode']??'template',['template','openai'],true) ? $_POST['generation_mode'] : 'template',
            in_array($_POST['content_style']??'forum_discussion',['forum_discussion','research_post','news_discussion','theory_discussion'],true) ? $_POST['content_style'] : 'forum_discussion',
            !empty($_POST['duplicate_check_enabled']) ? 1 : 0,
            0,
            !empty($_POST['include_video_prompt']) ? 1 : 0,
            trim($_POST['default_topic_seeds']??''),
            $fallbackBehavior,
            $personaInfluence,
            !empty($_POST['enable_image_suggestions']) ? 1 : 0,
            !empty($_POST['enable_video_suggestions']) ? 1 : 0,
            $enableOpenerVariations,
            $openerVariations,
            $generateFollowupReplies,
            $repliesPerTopic,
            $replyProbability,
            $replyDelayMin,
            $replyDelayMax,
            $repliesPerCronRun,
            $enableLengthVariation,
            $shortTopicChance,
            $shortTopicWords,
            trim($_POST['sportsdb_api_key'] ?? ($s['sportsdb_api_key'] ?? '')),
            trim($_POST['sportsdb_mls_league_id'] ?? ($s['sportsdb_mls_league_id'] ?? '')),
            trim($_POST['sportsdb_worldcup_league_id'] ?? ($s['sportsdb_worldcup_league_id'] ?? '')),
            !empty($_POST['enable_sportsdb_topics']) ? 1 : 0,
            !empty($_POST['enable_highlight_topics']) ? 1 : 0,
            !empty($_POST['enable_worldcup_topics']) ? 1 : 0,
            !empty($_POST['enable_mls_match_topics']) ? 1 : 0,
            !empty($_POST['enable_reply_generation']) ? 1 : 0,
            $sportsDbEnableLiveScores,
            $sportsDbEnableHighlights,
            $sportsDbUseEventDetails,
            $sportsDbUseV2Schedule,
            $sportsDbCacheMinutes,
            $enableCurrentNewsTopics,
            $currentNewsChance,
            $newsLookbackHours,
            $newsMinScore,
            $newsSources,
            $newsEmbedImages,
            $newsEmbedVideos
        ]);
        db()->prepare('UPDATE settings SET enable_featured_player_news=?, featured_player_news_list=?, news_skip_low_value=?, news_require_high_value=?, worldcup_highlight_chance=?, news_mix_mls_news=?, news_mix_worldcup_highlight=?, news_mix_player_news=?, news_mix_transfer_news=?, news_mix_club_discussion=?, news_mix_evergreen=?, news_source_priority=? WHERE id=1')->execute([$enableFeaturedPlayerNews, $featuredPlayerNewsList, $newsSkipLowValue, $newsRequireHighValue, $worldcupHighlightChance, $newsMixMlsNews, $newsMixWorldcupHighlight, $newsMixPlayerNews, $newsMixTransferNews, $newsMixClubDiscussion, $newsMixEvergreen, $newsSourcePriority]);
        ForumIntelligence::saveFromPost($_POST);
        AuthorPersonas::saveFromPost($_POST);
        $msg='Settings saved.';
        $s=settings();
    }
}

$forums = ForumIntelligence::all();
$personas = AuthorPersonas::all();
$personaOptions = AuthorPersonas::personaOptions();
$cronUrl = app_config('base_path','') . '/cron.php?key=' . h((string)($s['cron_key']??''));
$hasOpenAIKey = !empty($s['openai_key_enc']);
$hasInvisionKey = !empty($s['api_key_enc']);
page_header('Settings'); ?>
<div class="card shadow-sm"><div class="card-body"><h1 class="h4">Settings</h1><div class="alert alert-secondary small mb-3">Application Version: <strong><?=h(defined('MLS_APP_VERSION') ? MLS_APP_VERSION : '3.5.1')?></strong> · Database Schema: <strong><?=h(defined('MLS_DB_VERSION') ? MLS_DB_VERSION : '3.5')?></strong></div><?php if($msg): ?><div class="alert alert-info"><?=h($msg)?></div><?php endif; ?>
<form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>">
<h2 class="h5 mt-3">Invision REST API</h2>
<div class="mb-3"><label class="form-label">Invision Community URL</label><input class="form-control" name="site_url" value="<?=h($s['site_url']??'https://mlsforums.com')?>" required></div>
<div class="mb-3"><label class="form-label">Invision REST API Key</label><input class="form-control" name="api_key" placeholder="Leave blank to keep existing"><div class="form-text"><?= $hasInvisionKey ? 'Invision API key is saved/encrypted. Leave blank to keep it.' : 'No Invision API key is saved yet.' ?></div></div>
<div class="mb-3"><label class="form-label">Default Invision Author Member ID</label><input class="form-control" name="author_member_id" value="<?=h((string)($s['author_member_id']??''))?>" placeholder="Example: 123"><div class="form-text">Numeric member ID for the forum account that appears as author. For Approval Queue mode, use a member in a group that requires content approval.</div></div>
<div class="mb-3"><label class="form-label">Rotating Invision Author Member IDs</label><textarea class="form-control" rows="2" name="author_member_ids" placeholder="Example: 123,124,125,126,127"><?=h($s['author_member_ids']??'')?></textarea><div class="form-text">Optional. Enter multiple dedicated posting member IDs to randomly rotate cron posts. Each member should belong to the same Invision group that requires content approval. If blank, the Default Author Member ID is used.</div></div>


<h2 class="h5 mt-4">Author Personas</h2>
<p class="text-muted small mb-2">Optional V2 feature. Enter the same Invision member IDs used for rotation, then assign each one a persona. Cron will randomly choose an enabled persona and pass that writing style to OpenAI.</p>
<div class="mb-3"><label class="form-label">Add persona member IDs</label><input class="form-control" name="persona_member_ids" placeholder="Example: 45,46,47,48,49"><div class="form-text">Save once to create rows below. Existing rows are preserved.</div></div>
<div class="mb-3"><label class="form-label">Persona influence</label><select class="form-select" name="persona_influence"><option value="low" <?=($s['persona_influence']??'low')==='low'?'selected':''?>>Low — forum/category stays dominant, persona is subtle</option><option value="medium" <?=($s['persona_influence']??'low')==='medium'?'selected':''?>>Medium — balanced persona flavor</option><option value="high" <?=($s['persona_influence']??'low')==='high'?'selected':''?>>High — stronger author voice</option></select><div class="form-text">Recommended for MLSForums: Medium or Low. Forum Topic Rules should stay dominant, while personas add soccer-fan voice.</div></div>

<?php if($personas): ?>
<div class="table-responsive mb-3"><table class="table table-sm align-middle"><thead><tr><th>Use</th><th>Member ID</th><th>Display Name</th><th>Persona</th><th>Notes</th></tr></thead><tbody>
<?php foreach($personas as $idx=>$p): ?>
<tr>
<td><input type="hidden" name="persona_existing_id[]" value="<?=h((string)$p['member_id'])?>"><input class="form-check-input" type="checkbox" name="persona_enabled[<?=h((string)$p['member_id'])?>]" value="1" <?=!empty($p['enabled'])?'checked':''?>></td>
<td>#<?=h((string)$p['member_id'])?></td>
<td><input class="form-control form-control-sm" name="persona_display_name[]" value="<?=h($p['display_name']??'') ?>" placeholder="SpaceObserver"></td>
<td><select class="form-select form-select-sm" name="persona_key[]"><?php foreach($personaOptions as $key=>$label): ?><option value="<?=h($key)?>" <?=($p['persona_key']??'')===$key?'selected':''?>><?=h($label)?></option><?php endforeach; ?></select></td>
<td><textarea class="form-control form-control-sm" rows="2" name="persona_notes[]" placeholder="Optional style notes"><?=h($p['persona_notes']??'')?></textarea></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>

<h2 class="h5 mt-4">Daily Cron Generation</h2>
<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="cron_enabled" value="1" <?=!empty($s['cron_enabled'])?'checked':''?>><label class="form-check-label">Enable cron generation</label></div>
<div class="row"><div class="col-md-4 mb-3"><label class="form-label">Topics per cron run</label><input class="form-control" type="number" min="1" max="5" name="topics_per_run" value="<?=h((string)($s['topics_per_run']??1))?>"></div><div class="col-md-4 mb-3"><label class="form-label">Target word count</label><input class="form-control" type="number" min="350" max="1500" step="50" name="word_count" value="<?=h((string)($s['word_count']??700))?>"></div><div class="col-md-4 mb-3"><label class="form-label">Repeat topic cooldown days</label><input class="form-control" type="number" min="1" name="topic_cooldown_days" value="<?=h((string)($s['topic_cooldown_days']??90))?>"></div></div>
<div class="mb-3"><label class="form-label">Legacy enabled forum IDs, comma-separated</label><input class="form-control" name="enabled_forum_ids" value="<?=h($s['enabled_forum_ids']??'')?>" placeholder="Example: 7,15,20"><div class="form-text">Fallback only. Recommended: use Forum Intelligence below and enable forums there.</div></div>
<div class="mb-3"><label class="form-label">Posting mode</label><select class="form-select" name="posting_mode"><option value="draft_only" <?=($s['posting_mode']??'draft_only')==='draft_only'?'selected':''?>>Draft only inside generator dashboard</option><option value="post_approval" <?=($s['posting_mode']??'')==='post_approval'?'selected':''?>>Post to Invision Approval Queue, using author group moderation</option><option value="post_hidden" <?=($s['posting_mode']??'')==='post_hidden'?'selected':''?>>Post as hidden, not approval queue</option><option value="post_public" <?=($s['posting_mode']??'')==='post_public'?'selected':''?>>Post public/live immediately</option></select><div class="form-text">Recommended: Post to Approval Queue. Configure the posting member group in Invision to require approval.</div></div>
<div class="mb-3"><label class="form-label">Cron secret key</label><input class="form-control" name="cron_key" value="<?=h($s['cron_key']??bin2hex(random_bytes(24)))?>"><div class="form-text">Cron URL: <code><?=h($cronUrl)?></code></div></div>

<h2 class="h5 mt-4">Topic Content Settings</h2>
<div class="mb-3"><label class="form-label">Generation mode</label><select class="form-select" name="generation_mode"><option value="template" <?=($s['generation_mode']??'template')==='template'?'selected':''?>>Built-in fallback generator</option><option value="openai" <?=($s['generation_mode']??'')==='openai'?'selected':''?>>OpenAI auto-topic mode, recommended</option></select><div class="form-text">OpenAI mode uses Forum Intelligence below to make topics relevant to the selected forum. If OpenAI mode is selected but no key is saved, cron will stop instead of silently using fallback templates.</div></div>
<div class="mb-3"><label class="form-label">OpenAI failure behavior</label><select class="form-select" name="fallback_behavior"><option value="stop" <?=($s['fallback_behavior']??'stop')==='stop'?'selected':''?>>Stop generation, recommended</option><option value="template" <?=($s['fallback_behavior']??'')==='template'?'selected':''?>>Use built-in template fallback</option></select><div class="form-text">Recommended: stop. This prevents low-quality fallback topics if OpenAI quota/billing fails.</div></div>
<div class="mb-3"><label class="form-label">Content style</label><select class="form-select" name="content_style"><option value="forum_discussion" <?=($s['content_style']??'forum_discussion')==='forum_discussion'?'selected':''?>>Forum Discussion Starter, recommended</option><option value="research_post" <?=($s['content_style']??'')==='research_post'?'selected':''?>>Research-minded member post</option><option value="news_discussion" <?=($s['content_style']??'')==='news_discussion'?'selected':''?>>News/current-event discussion</option><option value="theory_discussion" <?=($s['content_style']??'')==='theory_discussion'?'selected':''?>>Theory/speculation discussion</option></select><div class="form-text">All styles output plain text only: no HTML, BBCode, Markdown, headings, or article-style sections.</div></div>
<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="duplicate_check_enabled" value="1" <?=(!isset($s['duplicate_check_enabled']) || !empty($s['duplicate_check_enabled']))?'checked':''?>><label class="form-check-label">Enable duplicate and near-duplicate topic checking</label><div class="form-text">Checks recent generator drafts and best-effort recent Invision topics using the cooldown days setting.</div></div>
<div class="mb-3"><label class="form-label">OpenAI API Key</label><input class="form-control" name="openai_key" placeholder="Paste new key here; leave blank to keep existing"><div class="form-text"><?= $hasOpenAIKey ? 'OpenAI API key is saved/encrypted. Leave blank to keep it.' : 'No OpenAI API key is saved. OpenAI mode cannot run until you add one.' ?></div></div>
<div class="alert alert-secondary small">Generated post bodies remain plain text. Image/video suggestions are stored separately and shown as highlighted review cards on the edit screen.</div>
<div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="enable_image_suggestions" value="1" <?=!empty($s['enable_image_suggestions'])?'checked':''?>> <label class="form-check-label">Enable image suggestion cards</label><div class="form-text">AI will suggest a search phrase and caption, but will not insert an image into the topic body.</div></div>
<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="enable_video_suggestions" value="1" <?=(!empty($s['enable_video_suggestions']) || !empty($s['include_video_prompt']))?'checked':''?>><label class="form-check-label">Enable video suggestion cards</label><div class="form-text">AI will suggest a YouTube search phrase and reason, but will not insert a video section into the topic body.</div></div>

<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="enable_opener_variations" value="1" <?=(!isset($s['enable_opener_variations']) || !empty($s['enable_opener_variations']))?'checked':''?>><label class="form-check-label">Use randomized human-style opening lines</label><div class="form-text">Helps avoid every generated topic starting the same way. MLS examples include match reaction, supporter angle, transfer angle, lineup concern, or highlight reaction openers.</div></div>
<div class="mb-3"><label class="form-label">Optional custom opener pool, one per line</label><textarea class="form-control" rows="5" name="opener_variations" placeholder="Have you noticed...&#10;One thing worth discussing...&#10;The latest match raised a question for me...&#10;A question for supporters...&#10;Fans seem divided on..."><?=h($s['opener_variations']??'')?></textarea><div class="form-text">Leave blank to use the built-in MLS/World Cup opener pool.</div></div>
<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="enable_length_variation" value="1" <?=!empty($s['enable_length_variation'])?'checked':''?>><label class="form-check-label">Vary topic length naturally</label><div class="form-text">Recommended. Mixes occasional shorter member-style posts with normal-length discussion starters.</div></div>
<div class="row"><div class="col-md-6 mb-3"><label class="form-label">Short topic chance %</label><input class="form-control" type="number" min="0" max="100" name="short_topic_chance" value="<?=h((string)($s['short_topic_chance']??35))?>"><div class="form-text">Recommended: 25–40.</div></div><div class="col-md-6 mb-3"><label class="form-label">Short topic word target</label><input class="form-control" type="number" min="250" max="600" step="25" name="short_topic_words" value="<?=h((string)($s['short_topic_words']??375))?>"><div class="form-text">Recommended: 350–425.</div></div></div>
<h2 class="h5 mt-4">Delayed Follow-Up Replies</h2>
<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="generate_followup_replies" value="1" <?=!empty($s['generate_followup_replies'])?'checked':''?>><label class="form-check-label">Generate delayed follow-up replies</label><div class="form-text">Replies are queued for a later cron run and use different enabled personas when possible.</div></div>
<div class="row"><div class="col-md-3 mb-3"><label class="form-label">Replies per topic</label><input class="form-control" type="number" min="0" max="3" name="replies_per_topic" value="<?=h((string)($s['replies_per_topic']??0))?>"></div><div class="col-md-3 mb-3"><label class="form-label">Reply probability %</label><input class="form-control" type="number" min="0" max="100" name="reply_probability" value="<?=h((string)($s['reply_probability']??35))?>"></div><div class="col-md-3 mb-3"><label class="form-label">Delay min hours</label><input class="form-control" type="number" min="1" max="168" name="reply_delay_min_hours" value="<?=h((string)($s['reply_delay_min_hours']??8))?>"></div><div class="col-md-3 mb-3"><label class="form-label">Delay max hours</label><input class="form-control" type="number" min="1" max="336" name="reply_delay_max_hours" value="<?=h((string)($s['reply_delay_max_hours']??36))?>"></div></div>
<div class="mb-3"><label class="form-label">Replies to post per cron run</label><input class="form-control" style="max-width:160px" type="number" min="1" max="3" name="replies_per_cron_run" value="<?=h((string)($s['replies_per_cron_run']??1))?>"><div class="form-text">Keeps reply posting gradual instead of all at once.</div></div>



<h2 class="h5 mt-4">Current News Mode</h2>
<div class="alert alert-info small">V4.0 adds a true weighted content mix. The old News Chance setting is no longer the main control; cron now chooses between MLS news, World Cup highlights, player stories, transfers, club discussion, and evergreen fallback based on the weights below. FIFA YouTube videos remain blocked because they often disable third-party embeds.</div>
<div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="enable_current_news_topics" value="1" <?=(!isset($s['enable_current_news_topics']) || !empty($s['enable_current_news_topics']))?'checked':''?>><label class="form-check-label">Enable current MLS/soccer news topics</label></div>
<div class="border rounded p-3 mb-3 bg-light"><h3 class="h6">V4.1.0 Content Mix Weights</h3><p class="small text-muted mb-2">These are weights, not required percentages. Recommended starting point: 40 / 20 / 15 / 10 / 10 / 5. If the selected queue has no usable item, cron tries the next strongest queues automatically.</p><div class="row"><div class="col-md-2 mb-3"><label class="form-label">MLS News</label><input class="form-control" type="number" min="0" max="100" name="news_mix_mls_news" value="<?=h((string)($s['news_mix_mls_news']??40))?>"></div><div class="col-md-2 mb-3"><label class="form-label">World Cup Highlights</label><input class="form-control" type="number" min="0" max="100" name="news_mix_worldcup_highlight" value="<?=h((string)($s['news_mix_worldcup_highlight']??20))?>"><div class="form-text">FOX/approved channels only.</div></div><div class="col-md-2 mb-3"><label class="form-label">Player News</label><input class="form-control" type="number" min="0" max="100" name="news_mix_player_news" value="<?=h((string)($s['news_mix_player_news']??15))?>"></div><div class="col-md-2 mb-3"><label class="form-label">Transfers</label><input class="form-control" type="number" min="0" max="100" name="news_mix_transfer_news" value="<?=h((string)($s['news_mix_transfer_news']??10))?>"></div><div class="col-md-2 mb-3"><label class="form-label">Club Discussion</label><input class="form-control" type="number" min="0" max="100" name="news_mix_club_discussion" value="<?=h((string)($s['news_mix_club_discussion']??10))?>"></div><div class="col-md-2 mb-3"><label class="form-label">Evergreen</label><input class="form-control" type="number" min="0" max="100" name="news_mix_evergreen" value="<?=h((string)($s['news_mix_evergreen']??5))?>"></div></div></div>
<div class="row"><div class="col-md-3 mb-3"><label class="form-label">Legacy news chance %</label><input class="form-control" type="number" min="0" max="100" name="current_news_chance" value="<?=h((string)($s['current_news_chance']??70))?>"><div class="form-text">Kept for compatibility; v4.1.0 uses the content mix above.</div></div><div class="col-md-3 mb-3"><label class="form-label">Legacy highlight chance %</label><input class="form-control" type="number" min="0" max="100" name="worldcup_highlight_chance" value="<?=h((string)($s['worldcup_highlight_chance']??35))?>"><div class="form-text">Fallback if World Cup Highlights weight is unset.</div></div><div class="col-md-3 mb-3"><label class="form-label">Lookback hours</label><input class="form-control" type="number" min="1" max="168" name="news_lookback_hours" value="<?=h((string)($s['news_lookback_hours']??48))?>"></div><div class="col-md-3 mb-3"><label class="form-label">Minimum news score</label><input class="form-control" type="number" min="0" max="20" name="news_min_score" value="<?=h((string)($s['news_min_score']??5))?>"><div class="form-text">Higher = fewer but stronger stories.</div></div></div>
<div class="row"><div class="col-md-6"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="news_embed_images" value="1" <?=(!isset($s['news_embed_images']) || !empty($s['news_embed_images']))?'checked':''?>><label class="form-check-label">Use remote article/Open Graph image when available</label><div class="form-text">Image is linked remotely and sanitized. It is not downloaded or rehosted.</div></div></div><div class="col-md-6"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="news_embed_videos" value="1" <?=(!isset($s['news_embed_videos']) || !empty($s['news_embed_videos']))?'checked':''?>><label class="form-check-label">Embed videos only when YouTube-compatible</label><div class="form-text">Normal news articles are not iframe embedded.</div></div></div></div>
<div class="row"><div class="col-md-6"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="enable_featured_player_news" value="1" <?=(!isset($s['enable_featured_player_news']) || !empty($s['enable_featured_player_news']))?'checked':''?>><label class="form-check-label">Enable featured player news monitoring</label><div class="form-text">Adds Google News feeds for star players and MLS-linked players so player stories beat generic topics.</div></div></div><div class="col-md-6"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="news_skip_low_value" value="1" <?=(!isset($s['news_skip_low_value']) || !empty($s['news_skip_low_value']))?'checked':''?>><label class="form-check-label">Skip low-value news topics</label><div class="form-text">Demotes streaming, tickets, merchandise, travel, and broad generic update stories unless they include a strong player/team hook.</div></div></div></div>
<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="news_require_high_value" value="1" <?=(!isset($s['news_require_high_value']) || !empty($s['news_require_high_value']))?'checked':''?>> <label class="form-check-label">Require high-value player/team/news signal</label><div class="form-text">Recommended. Prevents generic club/player filler when Google News has stories but no strong factual hook.</div></div>
<div class="mb-3"><label class="form-label">Featured players / coaches to monitor, one per line</label><textarea class="form-control" rows="5" name="featured_player_news_list"><?=h($s['featured_player_news_list'] ?? NewsCollector::defaultFeaturedPlayers())?></textarea><div class="form-text">Examples: Lionel Messi, Neymar, Cristiano Ronaldo, Robert Lewandowski, Christian Pulisic, Alphonso Davies, Diego Luna, Cavan Sullivan, Denis Bouanga, Evander, Christian Benteke.</div></div>
<div class="mb-3"><label class="form-label">News RSS sources, one per line</label><textarea class="form-control" rows="5" name="news_sources" placeholder="Source Name|https://example.com/feed.xml"><?=h($s['news_sources'] ?? NewsCollector::defaultSources())?></textarea><div class="form-text">Format: Source Name|RSS URL. Defaults use MLSsoccer.com plus Google News RSS for MLS, MLS teams, USMNT, Canada Soccer, and World Cup 2026. Featured player feeds are added automatically when enabled.</div></div>
<div class="mb-3"><label class="form-label">Preferred news sources, one per line</label><textarea class="form-control" rows="3" name="news_source_priority"><?=h((string)($s['news_source_priority'] ?? "MLSsoccer.com
FOX Sports
FOX Soccer
ESPN
Reuters
AP
The Athletic
CBS Sports Golazo"))?></textarea><div class="form-text">Used for editorial diagnostics and future tie-breaking when multiple sources cover the same story.</div></div>
<?php if (!empty($s['news_last_debug'])): ?><div class="alert alert-secondary small"><strong>Last news diagnostics</strong><pre class="mb-0" style="white-space:pre-wrap"><?=h((string)$s['news_last_debug'])?></pre></div><?php endif; ?>

<h2 class="h5 mt-4">MLS / World Cup Sports Content Engine</h2>
<div class="alert alert-warning small"><strong>Temporal Awareness / Sports Reality Status:</strong><br><?=h(TemporalAwareness::worldCupStatusLabel())?><br><?=h(TemporalAwareness::mlsSeasonStatusLabel())?></div>

<div class="alert alert-info small">V3.5 adds TheSportsDB verified context injection. Live scores, real recent/next fixtures, highlights, event details, stats, lineups, and TV data can be passed to OpenAI so topics do not invent matches or stale timing.</div>
<div class="row"><div class="col-md-4 mb-3"><label class="form-label">TheSportsDB API Key</label><input class="form-control" name="sportsdb_api_key" value="<?=h($s['sportsdb_api_key']??'8959712763')?>" placeholder="8959712763"><div class="form-text">Your premium key enables V2 livescores/highlights.</div></div><div class="col-md-4 mb-3"><label class="form-label">MLS League ID</label><input class="form-control" name="sportsdb_mls_league_id" value="<?=h($s['sportsdb_mls_league_id']??'4346')?>" placeholder="Example: 4346"></div><div class="col-md-4 mb-3"><label class="form-label">World Cup League ID</label><input class="form-control" name="sportsdb_worldcup_league_id" value="<?=h($s['sportsdb_worldcup_league_id']??'')?>" placeholder="Find in TheSportsDB league/event data"></div></div>
<div class="row"><div class="col-md-6">
<div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="sportsdb_enable_live_scores" value="1" <?=(!isset($s['sportsdb_enable_live_scores']) || !empty($s['sportsdb_enable_live_scores']))?'checked':''?>><label class="form-check-label">Use V2 2-minute live scores</label><div class="form-text">Seeds live match threads/reactions only from verified live data.</div></div>
<div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="sportsdb_enable_highlights" value="1" <?=(!isset($s['sportsdb_enable_highlights']) || !empty($s['sportsdb_enable_highlights']))?'checked':''?>><label class="form-check-label">Use SportsDB video highlights when available</label></div>
<div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="sportsdb_use_v2_schedule" value="1" <?=(!isset($s['sportsdb_use_v2_schedule']) || !empty($s['sportsdb_use_v2_schedule']))?'checked':''?>><label class="form-check-label">Use V2 schedule/next league endpoints</label></div>
</div><div class="col-md-6">
<div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="sportsdb_use_event_details" value="1" <?=!empty($s['sportsdb_use_event_details'])?'checked':''?>><label class="form-check-label">Pull event details, timeline, stats, lineups, and TV when available</label><div class="form-text">Uses more API calls. Recommended only with caching.</div></div>
<div class="mb-3"><label class="form-label">SportsDB cache minutes</label><input class="form-control" type="number" min="2" max="120" name="sportsdb_cache_minutes" value="<?=h((string)($s['sportsdb_cache_minutes']??10))?>"><div class="form-text">Live scores are cached for 2 minutes; other calls use this setting.</div></div>
</div></div>
<div class="row"><div class="col-md-6">
<div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="enable_sportsdb_topics" value="1" <?=!empty($s['enable_sportsdb_topics'])?'checked':''?>><label class="form-check-label">Use TheSportsDB to seed current match topics</label></div>
<div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="enable_mls_match_topics" value="1" <?=(!isset($s['enable_mls_match_topics']) || !empty($s['enable_mls_match_topics']))?'checked':''?>><label class="form-check-label">Enable MLS match preview and reaction topics</label></div>
<div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="enable_worldcup_topics" value="1" <?=(!isset($s['enable_worldcup_topics']) || !empty($s['enable_worldcup_topics']))?'checked':''?>><label class="form-check-label">Enable World Cup 2026 match threads and reactions</label></div>
</div><div class="col-md-6">
<div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="enable_highlight_topics" value="1" <?=(!isset($s['enable_highlight_topics']) || !empty($s['enable_highlight_topics']))?'checked':''?>><label class="form-check-label">Enable latest match highlight topic ideas</label></div>
<div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="enable_reply_generation" value="1" <?=!empty($s['enable_reply_generation'])?'checked':''?>><label class="form-check-label">Enable optional first-reply generation support</label><div class="form-text">Legacy toggle for reply support. Use the Delayed Follow-Up Replies settings above for actual queued replies.</div></div>
</div></div>

<div class="mb-3"><label class="form-label">Global optional seed idea pool, one per line</label><textarea class="form-control" rows="5" name="default_topic_seeds" placeholder="Optional. Forum-specific seeds below are preferred.&#10;Inter Miami match reaction&#10;MLS transfer rumors&#10;World Cup 2026 host cities&#10;USMNT roster battles"><?=h($s['default_topic_seeds']??'')?></textarea></div>

<h2 class="h5 mt-4">Forum Intelligence</h2>
<p class="text-muted small mb-2">Sync forums from Invision, enable only the forums cron should use, then tell AI what each forum is about. This prevents a team topic from landing in the wrong club or category.</p>
<p><a class="btn btn-outline-secondary btn-sm" href="<?=h(app_config('base_path',''))?>/settings.php?sync_forums=1">Sync forums from Invision</a></p>
<?php if(!$forums): ?>
<div class="alert alert-warning small">No forum intelligence records yet. Save your API settings, then click <strong>Sync forums from Invision</strong>.</div>
<?php else: ?>
<div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th style="width:70px">Use</th><th>Forum</th><th>AI Focus</th><th>Topic Rules</th><th>Seed Keywords</th><th>Avoid</th><th>Test</th></tr></thead><tbody>
<?php foreach($forums as $idx=>$f): ?>
<tr>
<td><input type="hidden" name="fi_forum_id[]" value="<?=h((string)$f['forum_id'])?>"><input class="form-check-input" type="checkbox" name="fi_enabled[<?=h((string)$f['forum_id'])?>]" value="1" <?=!empty($f['enabled'])?'checked':''?>></td>
<td><strong><?=h($f['forum_name'])?></strong><br><span class="text-muted small">#<?=h((string)$f['forum_id'])?></span><?php if(!empty($f['forum_description'])): ?><div class="small text-muted"><?=h(mb_substr($f['forum_description'],0,180))?></div><?php endif; ?></td>
<td><textarea class="form-control form-control-sm" rows="4" name="fi_focus[]"><?=h($f['ai_focus']??'')?></textarea></td>
<td><textarea class="form-control form-control-sm" rows="5" name="fi_rules[]" placeholder="Focus on:
- match reactions
- roster moves
- supporters

Avoid:
- unrelated leagues
- politics"><?=h($f['topic_rules']??'')?></textarea><div class="form-text small">Highest-priority forum guidance. Use Focus/Avoid lines.</div></td>
<td><textarea class="form-control form-control-sm" rows="4" name="fi_seeds[]" placeholder="One per line or comma-separated"><?=h($f['seed_keywords']??'')?></textarea></td>
<td><textarea class="form-control form-control-sm" rows="4" name="fi_avoid[]" placeholder="Topics, angles, or claims to avoid"><?=h($f['avoid_topics']??'')?></textarea></td>
<td><a class="btn btn-outline-primary btn-sm" target="_blank" href="<?=h(app_config('base_path',''))?>/test-topics.php?forum_id=<?=h((string)$f['forum_id'])?>">Test ideas</a></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>

<button class="btn btn-primary">Save Settings</button>
</form>
<p class="text-muted mt-3 small">Approval Queue mode sends a normal REST topic as the selected author. Invision queues it when that author belongs to a group requiring content approval and not bypassing moderation.</p></div></div><?php page_footer(); ?>
