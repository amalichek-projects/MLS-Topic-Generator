<?php
declare(strict_types=1);

require_once __DIR__ . '/InvisionApi.php';
require_once __DIR__ . '/SeoGenerator.php';
require_once __DIR__ . '/OpenAIClient.php';
require_once __DIR__ . '/ForumIntelligence.php';
require_once __DIR__ . '/AuthorPersonas.php';
require_once __DIR__ . '/ContentGuard.php';
require_once __DIR__ . '/SportsDBClient.php';
require_once __DIR__ . '/TemporalAwareness.php';
require_once __DIR__ . '/SportsReality.php';
require_once __DIR__ . '/YouTubeHighlightEngine.php';
require_once __DIR__ . '/NewsCollector.php';

class CronGenerator {
    public static function run(bool $force = false): array {
        $s = settings();
        if (!$s) throw new RuntimeException('Settings are not configured.');
        AuthorPersonas::ensureTable();
        NewsCollector::ensureTablesAndSettings();
        if (!$force && empty($s['cron_enabled'])) throw new RuntimeException('Cron generation is disabled in Settings.');

        $count = max(1, min(5, (int)($s['topics_per_run'] ?? 1)));
        $wordCount = max(350, min(1500, (int)($s['word_count'] ?? 700)));
        $lengthVariationEnabled = !empty($s['enable_length_variation']);
        $shortTopicChance = max(0, min(100, (int)($s['short_topic_chance'] ?? 35)));
        $shortTopicWords = max(250, min(600, (int)($s['short_topic_words'] ?? 375)));
        // Suggestions are stored separately as review cards. They are never inserted into the post body.
        $includeImages = !empty($s['enable_image_suggestions']);
        $includeVideo = !empty($s['enable_video_suggestions']) || !empty($s['include_video_prompt']);
        $contentStyle = $s['content_style'] ?? 'forum_discussion';
        $personaInfluence = $s['persona_influence'] ?? 'low';
        $openingVariationsEnabled = !isset($s['enable_opener_variations']) || (int)$s['enable_opener_variations'] === 1;
        $openingPool = (string)($s['opener_variations'] ?? '');
        $generateReplies = !empty($s['generate_followup_replies']);
        $repliesPerTopic = max(0, min(3, (int)($s['replies_per_topic'] ?? 0)));
        $replyProbability = max(0, min(100, (int)($s['reply_probability'] ?? 35)));
        $replyDelayMin = max(1, min(168, (int)($s['reply_delay_min_hours'] ?? 8)));
        $replyDelayMax = max($replyDelayMin, min(336, (int)($s['reply_delay_max_hours'] ?? 36)));
        $repliesPosted = 0;
        if ($generateReplies) self::ensureReplyTable();
        $duplicateCheck = !isset($s['duplicate_check_enabled']) || (int)$s['duplicate_check_enabled'] === 1;
        $postingMode = $s['posting_mode'] ?? 'draft_only';
        $generationMode = $s['generation_mode'] ?? 'template';
        $fallbackBehavior = $s['fallback_behavior'] ?? 'stop';
        $enableImageSuggestions = !empty($s['enable_image_suggestions']);
        $enableVideoSuggestions = !empty($s['enable_video_suggestions']) || !empty($s['include_video_prompt']);
        $sportsDbKey = trim((string)($s['sportsdb_api_key'] ?? ''));
        $sportsDbMlsLeagueId = trim((string)($s['sportsdb_mls_league_id'] ?? ''));
        $sportsDbWorldCupLeagueId = trim((string)($s['sportsdb_worldcup_league_id'] ?? ''));
        $enableSportsDbSeeds = !empty($s['enable_sportsdb_topics']);
        $openAiKey = decrypt_secret($s['openai_key_enc'] ?? '');
        $apiKey = decrypt_secret($s['api_key_enc'] ?? '');
        $api = new InvisionApi($s['site_url'], $apiKey);
        if ($generationMode === 'openai' && !$openAiKey && $fallbackBehavior === 'stop') {
            throw new RuntimeException('OpenAI mode is selected, but no OpenAI API key is saved. Cron stopped because fallback behavior is set to stop.');
        }
        $forums = ForumIntelligence::enabled($s, $api);
        if (!$forums) throw new RuntimeException('No enabled forums found. Configure enabled forum IDs in Settings, or verify the API can pull forums.');

        $created = 0; $posted = 0; $messages = [];

        // V4.1.0 Queue Mix Scheduler: each content type has an independent weight.
        // This replaces the old single "News chance" behavior with a balanced queue.
        $newsEnabled = !array_key_exists('enable_current_news_topics', $s) || (int)($s['enable_current_news_topics'] ?? 1) === 1;
        $youtubeHighlightEnabled = !array_key_exists('enable_youtube_highlight_topics', $s) || (int)($s['enable_youtube_highlight_topics'] ?? 1) === 1;
        $queueOrder = self::weightedQueueOrder($s, $newsEnabled, $youtubeHighlightEnabled);
        $messages[] = 'v4.1.0 queue order: ' . implode(' → ', $queueOrder);

        foreach ($queueOrder as $queueType) {
            if ($created >= $count || $posted >= $count) break;
            if ($queueType === 'worldcup_highlight') {
                $highlightRun = self::processYouTubeHighlightTopics($api, $s, $forums, $postingMode, 1);
                $created += (int)($highlightRun['drafts_created'] ?? 0);
                $posted += (int)($highlightRun['topics_posted'] ?? 0);
                if (!empty($highlightRun['messages'])) $messages = array_merge($messages, $highlightRun['messages']);
            } elseif (in_array($queueType, ['mls_news','worldcup_news','player_news','transfer_news','club_discussion'], true)) {
                if ($newsEnabled && $generationMode === 'openai' && $openAiKey) {
                    $newsRun = self::processCurrentNewsTopics($api, $s, $forums, $postingMode, 1, $queueType);
                    $created += (int)($newsRun['drafts_created'] ?? 0);
                    $posted += (int)($newsRun['topics_posted'] ?? 0);
                    if (!empty($newsRun['messages'])) $messages = array_merge($messages, $newsRun['messages']);
                }
            } elseif ($queueType === 'evergreen') {
                // Evergreen fallback is intentionally conservative. It only runs if both news and highlight queues fail,
                // and only when explicitly weighted above zero.
                continue;
            }
            if ($created || $posted) {
                $status = $messages ? 'partial' : 'success';
                $msg = $messages ? implode("\n", $messages) : 'v4.1.0 queue topic processed.';
                self::insertCronRun($status, $msg, $created, $posted, $repliesPosted);
                return ['status'=>$status,'message'=>$msg,'drafts_created'=>$created,'topics_posted'=>$posted,'replies_posted'=>$repliesPosted];
            }
        }

        // v4.1.0: If weighted queues produce no eligible topic, record a non-error no-candidate result instead of a scary failed run.
        // First try a broad current-news fallback that ignores the selected queue category.
        if (($newsEnabled || $youtubeHighlightEnabled) && $generationMode === 'openai' && $created <= 0 && $posted <= 0) {
            if ($newsEnabled && $openAiKey) {
                $messages[] = 'v4.1.0 fallback: trying broad news queue because weighted queues produced no topic.';
                $fallbackNews = self::processCurrentNewsTopics($api, $s, $forums, $postingMode, 1, 'news');
                $created += (int)($fallbackNews['drafts_created'] ?? 0);
                $posted += (int)($fallbackNews['topics_posted'] ?? 0);
                if (!empty($fallbackNews['messages'])) $messages = array_merge($messages, $fallbackNews['messages']);
            }
            if ($created <= 0 && $posted <= 0 && $youtubeHighlightEnabled) {
                $messages[] = 'v4.1.0 fallback: trying approved-channel World Cup highlight queue.';
                $fallbackHighlight = self::processYouTubeHighlightTopics($api, $s, $forums, $postingMode, 1);
                $created += (int)($fallbackHighlight['drafts_created'] ?? 0);
                $posted += (int)($fallbackHighlight['topics_posted'] ?? 0);
                if (!empty($fallbackHighlight['messages'])) $messages = array_merge($messages, $fallbackHighlight['messages']);
            }
            if ($created > 0 || $posted > 0) {
                $status = 'partial';
                $msg = implode("\n", array_filter($messages));
                self::insertCronRun($status, $msg, $created, $posted, $repliesPosted);
                return ['status'=>$status,'message'=>$msg,'drafts_created'=>$created,'topics_posted'=>$posted,'replies_posted'=>$repliesPosted];
            }

            $evergreenWeight = max(0, (int)($s['news_mix_evergreen'] ?? 0));
            if ($evergreenWeight <= 0) {
                $messages[] = 'No eligible v4.1.0 queue topic created. This is not a PHP error: sources may be exhausted, duplicated, below score threshold, or already used. Evergreen fallback weight is 0.';
                $msg = implode("\n", array_filter($messages));
                self::insertCronRun('partial', $msg, $created, $posted, $repliesPosted);
                return ['status'=>'partial','message'=>$msg,'drafts_created'=>$created,'topics_posted'=>$posted,'replies_posted'=>$repliesPosted];
            }
            $messages[] = 'v4.1.0 fallback: entering evergreen generator because all news/highlight queues produced no topic.';
        }

        if ($generateReplies && $generationMode === 'openai' && $openAiKey) {
            $clientForReplies = new OpenAIClient($openAiKey);
            $replyRun = self::processDueReplies($api, $clientForReplies, $s, $openingVariationsEnabled ? $openingPool : '');
            $repliesPosted += (int)($replyRun['posted'] ?? 0);
            if (!empty($replyRun['messages'])) $messages = array_merge($messages, $replyRun['messages']);
        }
        for ($i = 0; $i < $count; $i++) {
            $forum = $forums[array_rand($forums)];
            try {
                $existingTitles = self::existingTitles((int)$forum['id'], (int)($s['topic_cooldown_days'] ?? 90), $api);
                $persona = AuthorPersonas::choose($s);

                if ($generationMode === 'openai' && $openAiKey) {
                    $client = new OpenAIClient($openAiKey);
                    $forumDescription = ForumIntelligence::describe($forum);
                    $sportsSeeds = ($enableSportsDbSeeds && $sportsDbKey) ? self::sportsDbSeeds($sportsDbKey, $sportsDbMlsLeagueId, $sportsDbWorldCupLeagueId, $s) : [];
                    $seedPool = trim(($forum['seed_keywords'] ?? '') . "\n" . ($s['default_topic_seeds'] ?? '') . "\n" . implode("\n", $sportsSeeds));
                    if (SportsReality::mlsStatus() === 'paused_for_world_cup') {
                        $seedPool = self::tournamentSafeMlsSeedPool($forum, $seedPool);
                        $forumDescription .= "\nTournament Mode v3.5.6 rules: For non-YouTube AI topics, do not create generic World Cup break, MLS pause, after the World Cup, when MLS resumes, playoff push after the break, roster decisions during the World Cup, transfer targets during the World Cup, or Who's Shining topics. Generate a current MLS club/league discussion instead.";
                    }
                    $keyword = self::uniqueAiSeed($client, $forumDescription, $existingTitles, $seedPool, (int)($s['topic_cooldown_days'] ?? 90));
                    $verifiedSportsContext = ($enableSportsDbSeeds && $sportsDbKey) ? SportsDBClient::buildVerifiedPromptContext($s, $forumDescription, $keyword) : '';
                    $openingStyle = $openingVariationsEnabled ? OpenAIClient::randomOpeningStyle($openingPool) : '';
                    $effectiveWordCount = self::chooseEffectiveWordCount($wordCount, $lengthVariationEnabled, $shortTopicChance, $shortTopicWords);
                    $gen = null;
                    $lastGuardError = null;
                    for ($guardTry = 0; $guardTry < 3; $guardTry++) {
                        $candidate = $client->generateTopic($keyword, $forumDescription, $effectiveWordCount, $includeImages, $includeVideo, $contentStyle, $persona['prompt'] ?? '', $personaInfluence, $openingStyle, $verifiedSportsContext);
                        $candidate['title'] = ContentGuard::cleanOutdatedSeasonLanguage((string)($candidate['title'] ?? ''));
                        $candidate['body'] = ContentGuard::cleanOutdatedSeasonLanguage((string)($candidate['body'] ?? ''));
                        $candidate['meta'] = ContentGuard::cleanOutdatedSeasonLanguage((string)($candidate['meta'] ?? ''));
                        try { ContentGuard::validateGenerated($candidate); $gen = $candidate; break; }
                        catch (Throwable $guardError) { $lastGuardError = $guardError; $keyword .= ' specific current MLS or soccer discussion no placeholders no World Cup break no MLS pause no during the World Cup no after the World Cup'; }
                    }
                    if (!$gen) throw $lastGuardError ?: new RuntimeException('Generated content failed current-season validation.');
                } else {
                    $templateSeedPool = ($forum['seed_keywords'] ?? '') . "\n" . ($s['default_topic_seeds'] ?? '');
                    if (SportsReality::mlsStatus() === 'paused_for_world_cup') {
                        $templateSeedPool = self::tournamentSafeMlsSeedPool($forum, $templateSeedPool);
                    }
                    $keyword = self::uniqueSeed($templateSeedPool, (int)($s['topic_cooldown_days'] ?? 90));
                    $effectiveWordCount = self::chooseEffectiveWordCount($wordCount, $lengthVariationEnabled, $shortTopicChance, $shortTopicWords);
                    $gen = SeoGenerator::generate($keyword, $forum['name'] . ' - ' . ($forum['ai_focus'] ?? ''), $effectiveWordCount, $includeImages, $includeVideo, $contentStyle);
                    $gen['title'] = ContentGuard::cleanOutdatedSeasonLanguage((string)($gen['title'] ?? ''));
                    $gen['body'] = ContentGuard::cleanOutdatedSeasonLanguage((string)($gen['body'] ?? ''));
                    $gen['meta'] = ContentGuard::cleanOutdatedSeasonLanguage((string)($gen['meta'] ?? ''));
                    ContentGuard::validateGenerated($gen);
                }

                if ($duplicateCheck && self::isDuplicateTitle($gen['title'], array_merge($existingTitles, self::localTitles((int)$s['topic_cooldown_days'] ?? 90)))) {
                    throw new RuntimeException('Duplicate-looking topic skipped: ' . $gen['title']);
                }

                $stmt = db()->prepare('INSERT INTO topic_drafts (forum_id,forum_name,seed_keyword,title,body,meta_description,tags,status,image_suggestion,image_caption,video_suggestion,video_reason,quality_score,forum_match_score,specificity_score,duplicate_risk_score,author_member_id,author_persona) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $stmt->execute([
                    (int)$forum['id'],$forum['name'],$keyword,$gen['title'],$gen['body'],$gen['meta'],implode(',', $gen['tags']),'draft',
                    $gen['image_search'] ?? '', $gen['image_caption'] ?? '', $gen['video_search'] ?? '', $gen['video_reason'] ?? '',
                    (int)($gen['quality_score'] ?? 0), (int)($gen['forum_match_score'] ?? 0), (int)($gen['specificity_score'] ?? 0), (int)($gen['duplicate_risk_score'] ?? 0),
                    $persona['member_id'] ?? null, trim(($persona['display_name'] ?? '') . ' ' . ($persona['persona_key'] ?? ''))
                ]);
                $draftId = (int)db()->lastInsertId();
                $created++;

                if ($postingMode !== 'draft_only') {
                    $authorId = !empty($persona['member_id']) ? (int)$persona['member_id'] : self::chooseAuthorId($s);
                    $apiMode = ($postingMode === 'post_hidden') ? 'hidden' : 'standard';
                    $res = $api->createTopic((int)$forum['id'], $gen['title'], $gen['body'], $gen['tags'], $authorId, $apiMode);
                    $remoteId = $res['id'] ?? $res['tid'] ?? $res['topic_id'] ?? '';
                    $url = $res['url'] ?? $res['link'] ?? '';
                    $status = ($postingMode === 'post_hidden') ? 'hidden_posted' : (($postingMode === 'post_approval') ? 'approval_queue' : 'posted');
                    db()->prepare('UPDATE topic_drafts SET status=?, remote_topic_id=?, remote_url=?, error_message=NULL WHERE id=?')->execute([$status,(string)$remoteId,(string)$url,$draftId]);
                    $posted++;

                    if ($generateReplies && $repliesPerTopic > 0 && $remoteId && random_int(1, 100) <= $replyProbability) {
                        self::queueFollowUpReplies((int)$draftId, (int)$remoteId, (int)$forum['id'], (int)($persona['member_id'] ?? 0), $repliesPerTopic, $replyDelayMin, $replyDelayMax);
                    }
                }
            } catch (Throwable $e) {
                $messages[] = $e->getMessage();
            }
        }
        $status = $messages ? ($created || $posted ? 'partial' : 'partial') : 'success';
        $msg = $messages ? implode("\n", $messages) : 'Cron run completed.';
        if ($created <= 0 && $posted <= 0 && $messages) {
            $msg = "No eligible topic created on this run. This usually means the available candidates were duplicates, below the score threshold, already used, or blocked by safety/source filters.\n" . $msg;
        }
        self::insertCronRun($status, $msg, $created, $posted, $repliesPosted);
        return ['status'=>$status,'message'=>$msg,'drafts_created'=>$created,'topics_posted'=>$posted,'replies_posted'=>$repliesPosted];
    }



    private static function weightedQueueOrder(array $settings, bool $newsEnabled, bool $youtubeHighlightEnabled): array {
        $weights = [];
        if ($newsEnabled) {
            $weights['mls_news'] = max(0, min(100, (int)($settings['news_mix_mls_news'] ?? 40)));
            $weights['player_news'] = max(0, min(100, (int)($settings['news_mix_player_news'] ?? 15)));
            $weights['transfer_news'] = max(0, min(100, (int)($settings['news_mix_transfer_news'] ?? 10)));
            $weights['club_discussion'] = max(0, min(100, (int)($settings['news_mix_club_discussion'] ?? 10)));
        }
        if ($youtubeHighlightEnabled) {
            $weights['worldcup_highlight'] = max(0, min(100, (int)($settings['news_mix_worldcup_highlight'] ?? ($settings['worldcup_highlight_chance'] ?? 20))));
        }
        $weights['evergreen'] = max(0, min(100, (int)($settings['news_mix_evergreen'] ?? 5)));
        $weights = array_filter($weights, fn($v) => $v > 0);
        if (!$weights) return ['mls_news','worldcup_highlight'];
        $first = self::weightedPick($weights);
        $remaining = array_keys($weights);
        $remaining = array_values(array_filter($remaining, fn($q) => $q !== $first));
        usort($remaining, fn($a,$b) => ($weights[$b] ?? 0) <=> ($weights[$a] ?? 0));
        return array_values(array_unique(array_merge([$first], $remaining)));
    }

    private static function weightedPick(array $weights): string {
        $total = array_sum($weights);
        if ($total <= 0) return (string)array_key_first($weights);
        $roll = random_int(1, (int)$total);
        $running = 0;
        foreach ($weights as $key => $weight) {
            $running += (int)$weight;
            if ($roll <= $running) return (string)$key;
        }
        return (string)array_key_first($weights);
    }

    private static function processCurrentNewsTopics(InvisionApi $api, array $settings, array $forums, string $postingMode, int $limit = 1, string $queueType = "news"): array {
        if (empty($settings['enable_current_news_topics']) && array_key_exists('enable_current_news_topics', $settings)) return ['drafts_created'=>0,'topics_posted'=>0,'messages'=>[]];
        $openAiKey = decrypt_secret($settings['openai_key_enc'] ?? '');
        if (!$openAiKey) return ['drafts_created'=>0,'topics_posted'=>0,'messages'=>['Current news mode skipped: OpenAI key is required.']];
        $client = new OpenAIClient($openAiKey);
        $items = NewsCollector::discover($settings, max(1, min(5, $limit * 5)), $queueType);
        $debug = NewsCollector::lastDebugSummary();
        if (!$items) return ['drafts_created'=>0,'topics_posted'=>0,'messages'=>['Current news queue ' . $queueType . ' found no fresh unused stories above the score threshold.', $debug]];
        $created = 0; $posted = 0; $messages = ['Current news diagnostics [' . $queueType . ']:
' . $debug];
        foreach ($items as $item) {
            if ($created >= $limit) break;
            try {
                $forum = self::chooseForumForNews($item, $forums);
                if (!$forum) throw new RuntimeException('No forum available for current news topic.');
                $existingTitles = array_merge(self::localTitles((int)($settings['topic_cooldown_days'] ?? 90)), self::existingTitles((int)$forum['id'], (int)($settings['topic_cooldown_days'] ?? 90), $api));
                $storyFingerprint = (string)($item['story_fingerprint'] ?? NewsCollector::storyFingerprint($item));
                if ($storyFingerprint !== '' && NewsCollector::alreadyUsed((string)$item['url'], (string)$item['title'], $storyFingerprint)) {
                    throw new RuntimeException('Duplicate current news story skipped by story fingerprint: ' . $storyFingerprint);
                }
                $persona = AuthorPersonas::choose($settings);
                $forumDescription = ForumIntelligence::describe($forum);
                $wordCount = max(350, min(900, (int)($settings['short_topic_words'] ?? 500) + 125));
                $gen = $client->generateNewsTopic($item, $forumDescription, $wordCount, $persona['prompt'] ?? '', $settings['persona_influence'] ?? 'low', !empty($settings['news_embed_images']), !empty($settings['news_embed_videos']));
                $gen['title'] = ContentGuard::cleanOutdatedSeasonLanguage((string)($gen['title'] ?? ''));
                $gen['body'] = ContentGuard::cleanOutdatedSeasonLanguage((string)($gen['body'] ?? ''));
                $gen['meta'] = ContentGuard::cleanOutdatedSeasonLanguage((string)($gen['meta'] ?? ''));
                ContentGuard::validateGenerated($gen);
                if (self::isDuplicateTitle($gen['title'], $existingTitles)) throw new RuntimeException('Duplicate-looking current news topic skipped: ' . $gen['title']);
                $tags = $gen['tags'] ?: self::newsTags($item);
                $stmt = db()->prepare('INSERT INTO topic_drafts (forum_id,forum_name,seed_keyword,title,body,meta_description,tags,status,image_suggestion,image_caption,video_suggestion,video_reason,quality_score,forum_match_score,specificity_score,duplicate_risk_score,author_member_id,author_persona) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $stmt->execute([
                    (int)$forum['id'], (string)$forum['name'], 'NEWSKEY:' . $storyFingerprint . ' NEWS:' . mb_substr((string)$item['title'], 0, 170), $gen['title'], $gen['body'], $gen['meta'], implode(',', $tags), 'draft',
                    $gen['image_search'] ?? '', $gen['image_caption'] ?? '', $gen['video_search'] ?? '', $gen['video_reason'] ?? '',
                    (int)($gen['quality_score'] ?? 0), (int)($gen['forum_match_score'] ?? 0), (int)($gen['specificity_score'] ?? 0), (int)($gen['duplicate_risk_score'] ?? 0),
                    $persona['member_id'] ?? null, trim(($persona['display_name'] ?? '') . ' ' . ($persona['persona_key'] ?? ''))
                ]);
                $draftId = (int)db()->lastInsertId();
                $created++;
                $remoteId = '';
                $status = 'draft';
                if ($postingMode !== 'draft_only') {
                    $authorId = !empty($persona['member_id']) ? (int)$persona['member_id'] : self::chooseAuthorId($settings);
                    $apiMode = ($postingMode === 'post_hidden') ? 'hidden' : 'standard';
                    $res = $api->createTopic((int)$forum['id'], $gen['title'], $gen['body'], $tags, $authorId, $apiMode);
                    $remoteId = (string)($res['id'] ?? $res['tid'] ?? $res['topic_id'] ?? '');
                    $url = (string)($res['url'] ?? $res['link'] ?? '');
                    $status = ($postingMode === 'post_hidden') ? 'hidden_posted' : (($postingMode === 'post_approval') ? 'approval_queue' : 'posted');
                    db()->prepare('UPDATE topic_drafts SET status=?, remote_topic_id=?, remote_url=?, error_message=NULL WHERE id=?')->execute([$status,$remoteId,$url,$draftId]);
                    $posted++;
                }
                NewsCollector::mark($item, $status === 'draft' ? 'draft' : $status, $draftId, $remoteId, (string)($item['image_debug'] ?? ''));
            } catch (Throwable $e) {
                $err = $e->getMessage();
                $isSkip = stripos($err, 'duplicate') !== false || stripos($err, 'skipped') !== false;
                NewsCollector::mark($item, $isSkip ? 'skipped' : 'failed', null, '', $err);
                $messages[] = $isSkip ? ('Current news topic skipped: ' . $err) : ('Current news topic failed: ' . $err);
            }
        }
        return ['drafts_created'=>$created,'topics_posted'=>$posted,'messages'=>$messages];
    }

    private static function chooseForumForNews(array $item, array $forums): ?array {
        if (!$forums) return null;
        $intel = is_array($item['intelligence'] ?? null) ? $item['intelligence'] : NewsCollector::classify($item);
        $preferredRoute = trim((string)($intel['route'] ?? ''));
        $confidence = (int)($intel['routing_confidence'] ?? 0);

        if ($preferredRoute !== '' && $confidence >= 50) {
            $matched = self::findForumByRouteName($preferredRoute, $forums);
            if ($matched) return $matched;
        }

        $text = ' ' . mb_strtolower(($item['title'] ?? '') . ' ' . ($item['summary'] ?? '')) . ' ';
        $aliases = NewsCollector::teamExplicitAliases();
        $best = null; $bestScore = 0;
        foreach ($forums as $forum) {
            $name = trim((string)($forum['name'] ?? ''));
            $lname = mb_strtolower($name);
            $score = 0;
            if ($lname && str_contains($text, ' ' . $lname . ' ')) $score += 16;
            foreach ($aliases as $team => $teamAliases) {
                $teamLower = mb_strtolower($team);
                $forumLooksLikeTeam = str_contains($lname, $teamLower) || str_contains($teamLower, $lname) || str_contains($lname, trim((string)preg_replace('/\b(fc|cf|sc|city|united|soccer|club)\b/i', '', $teamLower)));
                if (!$forumLooksLikeTeam) continue;
                foreach ($teamAliases as $alias) {
                    $aliasLower = mb_strtolower($alias);
                    if ($aliasLower && str_contains($text, ' ' . $aliasLower . ' ')) { $score += 20; break; }
                }
            }
            if (str_contains($lname, 'world cup') && preg_match('/\b(world cup|fifa|ronaldo|portugal|argentina|brazil|france|spain|england|germany|knockout|round of 16)\b/i', $text)) $score += 18;
            if (str_contains($lname, 'usmnt') && (str_contains($text, ' usmnt ') || str_contains($text, ' u.s. men ') || str_contains($text, ' united states men '))) $score += 18;
            if (str_contains($lname, 'canada') && str_contains($text, ' canada ')) $score += 18;
            if ($score > $bestScore) { $bestScore = $score; $best = $forum; }
        }
        if ($bestScore >= 12) return $best;
        foreach ($forums as $forum) {
            $name = mb_strtolower((string)($forum['name'] ?? ''));
            if (str_contains($name, 'news') || str_contains($name, 'rumors') || str_contains($name, 'discussion')) return $forum;
        }
        return $forums[array_rand($forums)];
    }

    private static function findForumByRouteName(string $route, array $forums): ?array {
        $routeLower = mb_strtolower($route);
        $routeCore = trim((string)preg_replace('/\b(fc|cf|sc|city|united|soccer|club)\b/i', '', $routeLower));
        foreach ($forums as $forum) {
            $name = mb_strtolower((string)($forum['name'] ?? ''));
            if ($name === $routeLower || str_contains($name, $routeLower) || ($routeCore && str_contains($name, $routeCore))) return $forum;
        }
        if (str_contains($routeLower, 'world cup')) {
            foreach ($forums as $forum) if (str_contains(mb_strtolower((string)($forum['name'] ?? '')), 'world cup')) return $forum;
        }
        if (str_contains($routeLower, 'usmnt')) {
            foreach ($forums as $forum) if (str_contains(mb_strtolower((string)($forum['name'] ?? '')), 'usmnt')) return $forum;
        }
        if (str_contains($routeLower, 'canada')) {
            foreach ($forums as $forum) if (str_contains(mb_strtolower((string)($forum['name'] ?? '')), 'canada')) return $forum;
        }
        return null;
    }

    private static function newsTags(array $item): array {
        $text = ' ' . mb_strtolower((string)($item['title'] ?? '') . ' ' . (string)($item['summary'] ?? '')) . ' ';
        $tags = ['MLS News'];
        $intel = is_array($item['intelligence'] ?? null) ? $item['intelligence'] : NewsCollector::classify($item);
        foreach ((array)($intel['players'] ?? []) as $player) {
            if ($player) $tags[] = (string)$player;
        }
        foreach ((array)($intel['teams'] ?? []) as $team) {
            if ($team) $tags[] = (string)$team;
        }
        foreach (NewsCollector::teamAliases() as $team => $aliases) {
            foreach ($aliases as $alias) {
                if ($alias && str_contains($text, ' ' . mb_strtolower($alias) . ' ')) { $tags[] = $team; break; }
            }
        }
        foreach (['Transfer','Signing','Injury','Suspension','Coach','Stadium','Expansion','Roster','Playoffs','Highlights','Goal','Golden Boot','World Cup 2026','USMNT','Canada Soccer'] as $tag) {
            if (str_contains($text, mb_strtolower($tag))) $tags[] = $tag;
        }
        return array_slice(array_values(array_unique($tags)), 0, 12);
    }


    private static function processYouTubeHighlightTopics(InvisionApi $api, array $settings, array $forums, string $postingMode, int $limit = 0): array {
        $enabled = !array_key_exists('enable_youtube_highlight_topics', $settings) || (int)($settings['enable_youtube_highlight_topics'] ?? 1) === 1;
        if (!$enabled) return ['drafts_created' => 0, 'topics_posted' => 0, 'messages' => []];

        YouTubeHighlightEngine::ensureTable();

        $worldCupForum = self::chooseWorldCupForum($forums);
        if (!$worldCupForum) return ['drafts_created' => 0, 'topics_posted' => 0, 'messages' => ['YouTube highlight engine skipped: no enabled World Cup forum found.']];

        $videos = YouTubeHighlightEngine::discoverRecentWorldCupHighlights($settings);
        if ($limit > 0 && $videos) $videos = array_slice($videos, 0, $limit);
        if (!$videos) return ['drafts_created' => 0, 'topics_posted' => 0, 'messages' => [YouTubeHighlightEngine::lastDebugSummary()]];

        $created = 0;
        $posted = 0;
        $messages = [];
        // YouTube highlight/moment topics are automated data-driven posts, so use the MLS Data service account.
        $youtubeAuthorId = 10;
        $youtubeAuthorPersona = 'MLS Data';

        foreach ($videos as $video) {
            try {
                $gen = YouTubeHighlightEngine::buildForumTopic($video);
                $gen['title'] = ContentGuard::cleanOutdatedSeasonLanguage((string)($gen['title'] ?? ''));
                $gen['body'] = ContentGuard::cleanOutdatedSeasonLanguage((string)($gen['body'] ?? ''));
                $gen['meta'] = ContentGuard::cleanOutdatedSeasonLanguage((string)($gen['meta'] ?? ''));
                ContentGuard::validateGenerated($gen);

                $existingTitles = array_merge(
                    self::localTitles((int)($settings['topic_cooldown_days'] ?? 90)),
                    self::existingTitles((int)$worldCupForum['id'], (int)($settings['topic_cooldown_days'] ?? 90), $api)
                );

                // Keep video-id dedupe strict, but allow multiple official channels to post their own
                // highlight videos for the same match by adding the source channel when needed.
                if (self::isDuplicateTitle($gen['title'], $existingTitles)) {
                    $channel = trim((string)($video['channel_name'] ?? 'YouTube'));
                    $gen['title'] = preg_replace('/\s*\|\s*Match Highlights & Discussion$/i', '', $gen['title']);
                    $gen['title'] .= ' | ' . $channel . ' Highlights & Discussion';
                }

                $stmt = db()->prepare('INSERT INTO topic_drafts (forum_id,forum_name,seed_keyword,title,body,meta_description,tags,status,image_suggestion,image_caption,video_suggestion,video_reason,quality_score,forum_match_score,specificity_score,duplicate_risk_score,author_member_id,author_persona) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                $stmt->execute([
                    (int)$worldCupForum['id'],
                    (string)$worldCupForum['name'],
                    'YOUTUBE_HIGHLIGHT:' . (string)$video['video_id'],
                    $gen['title'],
                    $gen['body'],
                    $gen['meta'],
                    implode(',', $gen['tags']),
                    'draft',
                    $gen['image_search'] ?? '',
                    $gen['image_caption'] ?? '',
                    $gen['video_search'] ?? '',
                    $gen['video_reason'] ?? '',
                    (int)($gen['quality_score'] ?? 0),
                    (int)($gen['forum_match_score'] ?? 0),
                    (int)($gen['specificity_score'] ?? 0),
                    (int)($gen['duplicate_risk_score'] ?? 0),
                    $youtubeAuthorId,
                    $youtubeAuthorPersona
                ]);

                $draftId = (int)db()->lastInsertId();
                $created++;
                $remoteId = '';
                $status = 'draft';

                if ($postingMode !== 'draft_only') {
                    $authorId = $youtubeAuthorId;
                    $apiMode = ($postingMode === 'post_hidden') ? 'hidden' : 'standard';
                    $res = $api->createTopic((int)$worldCupForum['id'], $gen['title'], $gen['body'], $gen['tags'], $authorId, $apiMode);
                    $remoteId = (string)($res['id'] ?? $res['tid'] ?? $res['topic_id'] ?? '');
                    $url = (string)($res['url'] ?? $res['link'] ?? '');
                    $status = ($postingMode === 'post_hidden') ? 'hidden_posted' : (($postingMode === 'post_approval') ? 'approval_queue' : 'posted');
                    db()->prepare('UPDATE topic_drafts SET status=?, remote_topic_id=?, remote_url=?, error_message=NULL WHERE id=?')->execute([$status,$remoteId,$url,$draftId]);
                    $posted++;
                }

                YouTubeHighlightEngine::markCreated($video, $draftId, $status, $remoteId);
            } catch (Throwable $e) {
                YouTubeHighlightEngine::markSkipped($video, $e->getMessage());
                $messages[] = 'YouTube highlight skipped: ' . (($video['title'] ?? '') ?: ($video['video_id'] ?? 'unknown')) . ' - ' . $e->getMessage();
            }
        }

        return ['drafts_created' => $created, 'topics_posted' => $posted, 'messages' => $messages];
    }

    private static function chooseWorldCupForum(array $forums): ?array {
        foreach ($forums as $forum) {
            $name = strtolower((string)($forum['name'] ?? ''));
            if (str_contains($name, 'world cup') || str_contains($name, 'fifa world cup')) {
                return $forum;
            }
        }
        foreach ($forums as $forum) {
            $name = strtolower((string)($forum['name'] ?? ''));
            if (str_contains($name, 'usmnt') || str_contains($name, 'canada soccer')) {
                return $forum;
            }
        }
        return $forums[0] ?? null;
    }



    private static function tournamentSafeMlsSeedPool(array $forum, string $existingPool = ''): string {
        $forumName = trim((string)($forum['name'] ?? 'MLS'));
        $lower = strtolower($forumName);

        $clubLike = !str_contains($lower, 'world cup')
            && !str_contains($lower, 'usmnt')
            && !str_contains($lower, 'canada')
            && !str_contains($lower, 'matchday')
            && !str_contains($lower, 'major league soccer');

        if ($clubLike) {
            $seeds = [
                "Biggest surprise player for {$forumName} this season",
                "Most improved player for {$forumName} so far",
                "Biggest concern for {$forumName} right now",
                "Best match of the season so far for {$forumName}",
                "Should {$forumName} add another signing this summer",
                "Which position should {$forumName} strengthen next",
                "Unsung hero for {$forumName} this season",
                "What should {$forumName} improve most in the second half of the season",
                "Which young player deserves more minutes for {$forumName}",
                "Biggest tactical question facing {$forumName}"
            ];
        } elseif (str_contains($lower, 'world cup')) {
            $seeds = [
                "Best match of World Cup 2026 so far",
                "Biggest surprise team at World Cup 2026 so far",
                "Best goal of World Cup 2026 so far",
                "Most impressive goalkeeper performance at World Cup 2026",
                "Which team has looked most dangerous at World Cup 2026",
                "Most underrated player at World Cup 2026",
                "Which group has been most entertaining at World Cup 2026",
                "Biggest tactical trend at World Cup 2026",
                "Best atmosphere from the World Cup host cities so far",
                "Which underdog has made the strongest impression at World Cup 2026"
            ];
        } elseif (str_contains($lower, 'usmnt')) {
            $seeds = [
                "USMNT biggest question after the latest World Cup match",
                "Which USMNT player has helped his stock the most",
                "USMNT lineup questions for the next match",
                "USMNT player who deserves more attention",
                "USMNT biggest strength in the tournament so far"
            ];
        } elseif (str_contains($lower, 'canada')) {
            $seeds = [
                "Canada Soccer biggest question after the latest World Cup match",
                "Which Canada player has helped his stock the most",
                "Canada lineup questions for the next match",
                "Canada player who deserves more attention",
                "Canada biggest strength in the tournament so far"
            ];
        } else {
            $seeds = [
                "Early MLS MVP race discussion",
                "Best MLS signing of 2026 so far",
                "Biggest surprise club in MLS this season",
                "Most disappointing club in MLS this season",
                "Most underrated MLS player right now",
                "Strongest attack in MLS right now",
                "Strongest defense in MLS right now",
                "Best supporter atmosphere in MLS this season",
                "Which MLS club should be most aggressive in the summer window",
                "Which MLS team has the most to prove next"
            ];
        }

        return implode("\n", $seeds);
    }

    private static function chooseEffectiveWordCount(int $defaultWordCount, bool $lengthVariationEnabled, int $shortTopicChance, int $shortTopicWords): int {
        if (!$lengthVariationEnabled) return $defaultWordCount;
        if (random_int(1, 100) <= $shortTopicChance) return $shortTopicWords;
        // Add a small natural variation to longer topics so every post is not the same size.
        $spread = max(50, (int)round($defaultWordCount * 0.15));
        return max(350, min(1500, $defaultWordCount + random_int(-$spread, $spread)));
    }

    private static function ensureReplyTable(): void {
        db()->exec("CREATE TABLE IF NOT EXISTS topic_replies (
            id INT AUTO_INCREMENT PRIMARY KEY,
            draft_id INT NOT NULL,
            remote_topic_id VARCHAR(80) NOT NULL,
            remote_post_id VARCHAR(80) NULL,
            author_member_id INT NULL,
            author_persona VARCHAR(255) NULL,
            body MEDIUMTEXT NULL,
            status ENUM('queued','created','failed','approval_queue','posted','skipped') DEFAULT 'queued',
            error_message TEXT NULL,
            eligible_after DATETIME NULL,
            posted_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
        self::ensureColumn('topic_replies', 'eligible_after', 'DATETIME NULL');
        self::ensureColumn('topic_replies', 'posted_at', 'DATETIME NULL');
        self::ensureColumn('topic_replies', 'forum_id', 'INT NULL');
        self::ensureColumn('topic_replies', 'topic_author_member_id', 'INT NULL');
        self::ensureColumn('topic_replies', 'reply_number', 'INT NOT NULL DEFAULT 1');
        self::modifyTopicRepliesStatus();
    }

    private static function queueFollowUpReplies(int $draftId, int $remoteTopicId, int $forumId, int $topicAuthorId, int $count, int $delayMinHours, int $delayMaxHours): void {
        self::ensureReplyTable();
        for ($i = 1; $i <= $count; $i++) {
            $hours = random_int($delayMinHours, $delayMaxHours);
            if ($i > 1) $hours += random_int(2, 12) * ($i - 1);
            db()->prepare("INSERT INTO topic_replies (draft_id,remote_topic_id,forum_id,topic_author_member_id,reply_number,status,eligible_after) VALUES (?,?,?,?,?,'queued',DATE_ADD(NOW(), INTERVAL ? HOUR))")
                ->execute([$draftId,(string)$remoteTopicId,$forumId,$topicAuthorId,$i,$hours]);
        }
    }

    private static function processDueReplies(InvisionApi $api, OpenAIClient $client, array $settings, string $openingPool = ''): array {
        self::ensureReplyTable();
        $messages = [];
        $posted = 0;
        $limit = max(1, min(3, (int)($settings['replies_per_cron_run'] ?? 1)));
        $stmt = db()->prepare("SELECT r.*, d.title, d.body, d.forum_name, d.forum_id AS draft_forum_id, d.author_member_id AS draft_author_member_id
            FROM topic_replies r
            JOIN topic_drafts d ON d.id = r.draft_id
            WHERE r.status='queued' AND r.eligible_after IS NOT NULL AND r.eligible_after <= NOW()
            ORDER BY r.eligible_after ASC, r.id ASC
            LIMIT ?");
        $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        $stmt->execute();
        foreach ($stmt->fetchAll() as $row) {
            try {
                $topicAuthorId = (int)($row['topic_author_member_id'] ?: $row['draft_author_member_id'] ?: 0);
                $replyPersona = AuthorPersonas::chooseExcept($settings, $topicAuthorId);
                $replyAuthorId = !empty($replyPersona['member_id']) ? (int)$replyPersona['member_id'] : self::chooseAuthorId($settings);
                if ($replyAuthorId && $topicAuthorId && $replyAuthorId === $topicAuthorId) {
                    $replyPersona = AuthorPersonas::chooseExcept($settings, $replyAuthorId);
                    $replyAuthorId = !empty($replyPersona['member_id']) ? (int)$replyPersona['member_id'] : $replyAuthorId;
                }
                $forumContext = (string)($row['forum_name'] ?? '');
                $openingStyle = OpenAIClient::randomOpeningStyle($openingPool);
                $reply = $client->generateReply((string)$row['title'], (string)$row['body'], $forumContext, $replyPersona['prompt'] ?? '', $openingStyle);
                $res = $api->createPost((int)$row['remote_topic_id'], $reply['body'], $replyAuthorId, 'standard');
                $postId = $res['id'] ?? $res['pid'] ?? $res['post_id'] ?? '';
                db()->prepare("UPDATE topic_replies SET remote_post_id=?, author_member_id=?, author_persona=?, body=?, status='approval_queue', error_message=NULL, posted_at=NOW() WHERE id=?")
                    ->execute([(string)$postId,$replyAuthorId,trim(($replyPersona['display_name'] ?? '') . ' ' . ($replyPersona['persona_key'] ?? '')),$reply['body'],(int)$row['id']]);
                $posted++;
            } catch (Throwable $e) {
                db()->prepare("UPDATE topic_replies SET status='failed', error_message=? WHERE id=?")->execute([$e->getMessage(), (int)$row['id']]);
                $messages[] = 'Delayed reply failed: ' . $e->getMessage();
            }
        }
        return ['posted' => $posted, 'messages' => $messages];
    }


    private static function sportsDbSeeds(string $apiKey, string $mlsLeagueId = '', string $worldCupLeagueId = '', array $settings = []): array {
        $seeds = [];
        try {
            $client = new SportsDBClient($apiKey, (int)($settings['sportsdb_cache_minutes'] ?? 10));
            if (!empty($settings['enable_mls_match_topics']) && $mlsLeagueId !== '') {
                $seeds = array_merge($seeds, SportsDBClient::topicSeedsFromEvents($client->recentEventsByLeague($mlsLeagueId), 'match_reaction'));
                $seeds = array_merge($seeds, SportsDBClient::topicSeedsFromEvents($client->nextEventsByLeague($mlsLeagueId), 'preview'));
                if (!isset($settings['sportsdb_use_v2_schedule']) || (int)$settings['sportsdb_use_v2_schedule'] === 1) $seeds = array_merge($seeds, SportsDBClient::topicSeedsFromEvents($client->nextEventsByLeagueV2($mlsLeagueId), 'preview'));
            }
            if (!empty($settings['enable_worldcup_topics']) && $worldCupLeagueId !== '') {
                $seeds = array_merge($seeds, SportsDBClient::topicSeedsFromEvents($client->recentEventsByLeague($worldCupLeagueId), !empty($settings['enable_highlight_topics']) ? 'highlight' : 'match_reaction'));
                $seeds = array_merge($seeds, SportsDBClient::topicSeedsFromEvents($client->nextEventsByLeague($worldCupLeagueId), 'preview'));
                if (!isset($settings['sportsdb_use_v2_schedule']) || (int)$settings['sportsdb_use_v2_schedule'] === 1) $seeds = array_merge($seeds, SportsDBClient::topicSeedsFromEvents($client->nextEventsByLeagueV2($worldCupLeagueId), 'preview'));
            }
            if (!isset($settings['sportsdb_enable_live_scores']) || (int)$settings['sportsdb_enable_live_scores'] === 1) {
                $live = $client->latestSoccerLivescore();
                $seeds = array_merge($seeds, SportsDBClient::topicSeedsFromEvents($live, 'match_reaction'));
            }
        } catch (Throwable $e) {
            // SportsDB is optional. If it fails, keep normal seed generation running.
        }
        $fallback = [
            'World Cup 2026 current match reaction and key moments',
            'World Cup 2026 latest highlights and what happens next',
            'World Cup 2026 group stage reaction and next fixtures',
            'World Cup 2026 match preview and discussion',
            'USMNT World Cup 2026 match reaction',
            'USMNT World Cup 2026 next match discussion',
            'Canada Soccer World Cup 2026 match reaction',
            'Canada Soccer World Cup 2026 next match discussion',
            'MLS players making an impact at World Cup 2026',
            'MLS transfer window discussion',
            'Which MLS players improved their stock at World Cup 2026',
            'World Cup 2026 surprise team discussion'
        ];
        return array_slice(array_values(array_unique(array_filter(array_merge($seeds, $fallback)))), 0, 75);
    }

    private static function chooseAuthorId(array $s): ?int {
        $ids = [];
        if (!empty($s['author_member_ids'])) {
            foreach (preg_split('/[,\s]+/', (string)$s['author_member_ids']) as $id) {
                $id = (int)trim($id);
                if ($id > 0) $ids[] = $id;
            }
        }
        if (!$ids && !empty($s['author_member_id'])) $ids[] = (int)$s['author_member_id'];
        $ids = array_values(array_unique(array_filter($ids)));
        if (!$ids) return null;
        return $ids[array_rand($ids)];
    }

    private static function availableForums(array $s, InvisionApi $api): array {
        $raw = $api->forums();
        $items = $raw['results'] ?? $raw;
        $allowed = array_filter(array_map('trim', explode(',', (string)($s['enabled_forum_ids'] ?? ''))));
        $forums = [];
        foreach ($items as $f) {
            $id = $f['id'] ?? $f['forum_id'] ?? $f['node_id'] ?? null;
            if (!$id) continue;
            if ($allowed && !in_array((string)$id, $allowed, true)) continue;
            $forums[] = ['id'=>(int)$id, 'name'=>html_entity_decode((string)($f['name'] ?? $f['title'] ?? ('Forum '.$id)))];
        }
        return $forums;
    }

    private static function uniqueSeed(string $seedText, int $cooldownDays): string {
        for ($try = 0; $try < 20; $try++) {
            $seed = SeoGenerator::randomSeed($seedText);
            $stmt = db()->prepare('SELECT COUNT(*) c FROM topic_drafts WHERE seed_keyword=? AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)');
            $stmt->execute([$seed, max(1, $cooldownDays)]);
            if ((int)($stmt->fetch()['c'] ?? 0) === 0) return $seed;
        }
        return SeoGenerator::randomSeed($seedText) . ' ' . date('M Y');
    }

    private static function uniqueAiSeed(OpenAIClient $client, string $forumName, array $existingTitles, string $seedText, int $cooldownDays): string {
        for ($try = 0; $try < 5; $try++) {
            $seed = $client->chooseTopic($forumName, $existingTitles, $seedText);
            $stmt = db()->prepare('SELECT COUNT(*) c FROM topic_drafts WHERE (seed_keyword=? OR title LIKE ?) AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)');
            $stmt->execute([$seed, '%' . $seed . '%', max(1, $cooldownDays)]);
            if ((int)($stmt->fetch()['c'] ?? 0) === 0) return $seed;
            $existingTitles[] = $seed;
        }
        return $client->chooseTopic($forumName, $existingTitles, $seedText) . ' ' . date('M Y');
    }

    private static function existingTitles(int $forumId, int $cooldownDays, InvisionApi $api): array {
        $titles = self::localTitles($cooldownDays);
        try {
            foreach ($api->recentTopics($forumId, 50) as $topic) {
                $title = $topic['title'] ?? $topic['name'] ?? '';
                if ($title) $titles[] = html_entity_decode((string)$title);
            }
        } catch (Throwable $e) {
            // Best effort only. Local generator history is still used.
        }
        return array_values(array_unique(array_filter(array_map('trim', $titles))));
    }

    private static function localTitles(int $cooldownDays): array {
        $stmt = db()->prepare('SELECT title FROM topic_drafts WHERE created_at >= DATE_SUB(NOW(), INTERVAL ? DAY) ORDER BY id DESC LIMIT 200');
        $stmt->execute([max(1, $cooldownDays)]);
        return array_map(fn($r) => (string)$r['title'], $stmt->fetchAll());
    }

    private static function isDuplicateTitle(string $title, array $existingTitles): bool {
        $norm = self::normalize($title);
        if ($norm === '') return false;
        $normWords = self::meaningfulTitleWords($norm);
        foreach ($existingTitles as $existing) {
            $e = self::normalize((string)$existing);
            if ($e === '') continue;
            if ($e === $norm) return true;
            similar_text($norm, $e, $pct);
            if ($pct >= 88) return true;

            // v4.0: catch near-duplicates where the wording changes but the same key
            // teams/players/story terms remain. This helps prevent repeated Google News
            // articles from different publishers from generating essentially the same topic.
            $existingWords = self::meaningfulTitleWords($e);
            if (count($normWords) >= 4 && count($existingWords) >= 4) {
                $overlap = array_intersect($normWords, $existingWords);
                $ratio = count($overlap) / max(1, min(count($normWords), count($existingWords)));
                if ($ratio >= 0.78 && count($overlap) >= 4) return true;
            }
        }
        return false;
    }

    private static function meaningfulTitleWords(string $normalizedTitle): array {
        static $stop = [
            'the'=>true,'and'=>true,'for'=>true,'with'=>true,'from'=>true,'this'=>true,'that'=>true,'after'=>true,'before'=>true,
            'what'=>true,'why'=>true,'how'=>true,'when'=>true,'where'=>true,'into'=>true,'about'=>true,'over'=>true,'under'=>true,
            'mls'=>true,'major'=>true,'league'=>true,'soccer'=>true,'forum'=>true,'forums'=>true,'discussion'=>true,'news'=>true,
            'match'=>true,'matches'=>true,'highlights'=>true,'highlight'=>true,'reaction'=>true,'rumors'=>true,'rumours'=>true
        ];
        $words = preg_split('/\s+/', $normalizedTitle) ?: [];
        $out = [];
        foreach ($words as $word) {
            $word = trim($word);
            if ($word === '' || strlen($word) < 3 || isset($stop[$word])) continue;
            $out[$word] = true;
        }
        return array_keys($out);
    }

    private static function ensureColumn(string $table, string $column, string $definition): void {
        try {
            $stmt = db()->prepare("SELECT COUNT(*) c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
            $stmt->execute([$table, $column]);
            if ((int)($stmt->fetch()['c'] ?? 0) === 0) {
                db()->exec("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}");
            }
        } catch (Throwable $e) {
            // Best effort auto-upgrade. The SQL update file should be used on production.
        }
    }

    private static function modifyTopicRepliesStatus(): void {
        try {
            db()->exec("ALTER TABLE topic_replies MODIFY status ENUM('queued','created','failed','approval_queue','posted','skipped') DEFAULT 'queued'");
        } catch (Throwable $e) {}
    }

    private static function insertCronRun(string $status, string $message, int $draftsCreated, int $topicsPosted, int $repliesPosted): void {
        try {
            self::ensureColumn('cron_runs', 'replies_posted', 'INT NOT NULL DEFAULT 0');
            db()->prepare('INSERT INTO cron_runs (status,message,drafts_created,topics_posted,replies_posted) VALUES (?,?,?,?,?)')->execute([$status,$message,$draftsCreated,$topicsPosted,$repliesPosted]);
        } catch (Throwable $e) {
            db()->prepare('INSERT INTO cron_runs (status,message,drafts_created,topics_posted) VALUES (?,?,?,?)')->execute([$status,$message,$draftsCreated,$topicsPosted]);
        }
    }

    private static function normalize(string $v): string {
        $v = strtolower(strip_tags(html_entity_decode($v)));
        $v = preg_replace('/[^a-z0-9 ]+/', ' ', $v);
        $v = preg_replace('/\s+/', ' ', $v);
        return trim($v ?? '');
    }
}
