<?php
declare(strict_types=1);

require_once __DIR__ . '/TemporalAwareness.php';
require_once __DIR__ . '/SportsReality.php';

class OpenAIClient {
    private string $apiKey;
    private string $model;

    public function __construct(string $apiKey, string $model = 'gpt-4o-mini') {
        $this->apiKey = $apiKey;
        $this->model = $model;
    }

    public function chooseTopic(string $forumContext = '', array $existingTitles = [], string $seedText = ''): string {
        if (!$this->apiKey) throw new RuntimeException('OpenAI API key is not configured.');
        $existing = array_slice(array_values(array_filter(array_map('trim', $existingTitles))), 0, 40);
        $seedLines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $seedText))));
        $prompt = "Choose ONE strong original SEO forum topic idea for MLSForums.com.\n"
            . TemporalAwareness::promptBlock()
            . SportsReality::promptBlock()
            . "Never treat 2024 or 2025 as upcoming/future seasons. Use current MLS/World Cup 2026 context only. Prefer timely, forward-looking topics tied to current matches/results when seed data supports it.\n"
            . "Forum intelligence/context:\n{$forumContext}\n"
            . "Use the forum intelligence to choose a topic that clearly belongs in that forum. The Forum Topic Rules, if present, are mandatory and higher priority than author/persona style. If seed ideas are provided, use them only as inspiration, not as a required exact title. Respect avoid topics and topic rules.\n"
            . "Avoid duplicates and near-duplicates of these existing titles: " . json_encode($existing) . "\n"
            . "Seed ideas, optional: " . json_encode(array_slice($seedLines, 0, 50)) . "\n"
            . "Return ONLY valid JSON with key seed_keyword. Use a short specific case/event/discovery/topic phrase, not a complete title and not a question. Avoid broad umbrella topics. Avoid starting with Why, What, Could, Do, Is, or Has. Good examples: Inter Miami playoff chances, Messi workload discussion, LAFC transfer target, Seattle Sounders match preview, USMNT roster debate, Canada Soccer World Cup 2026 outlook, MLS Cup contender rankings.";
        $data = $this->chatJson([
            ['role' => 'system', 'content' => 'You are an SEO topic strategist for a Major League Soccer, World Cup 2026, USMNT, Canada Soccer, and soccer forum. Pick original topics that invite discussion and are likely to match search interest.'],
            ['role' => 'user', 'content' => $prompt]
        ], 0.85);
        $seed = self::cleanSeed(trim((string)($data['seed_keyword'] ?? '')));
        return $seed !== '' ? $seed : 'MLS matchday discussion';
    }



    public function suggestTopicIdeas(string $forumContext = '', array $existingTitles = [], string $seedText = '', int $count = 5): array {
        if (!$this->apiKey) throw new RuntimeException('OpenAI API key is not configured.');
        $count = max(3, min(10, $count));
        $existing = array_slice(array_values(array_filter(array_map('trim', $existingTitles))), 0, 60);
        $seedLines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $seedText))));
        $prompt = "Suggest {$count} specific MLSForums.com forum topic ideas for this forum.\n"
            . TemporalAwareness::promptBlock()
            . SportsReality::promptBlock()
            . "Forum intelligence/context:\n{$forumContext}\n"
            . "Forum Topic Rules, if present, are mandatory and higher priority than persona or general SEO ideas.\n"
            . "Avoid duplicates and near-duplicates of these existing titles: " . json_encode($existing) . "\n"
            . "Optional seed ideas: " . json_encode(array_slice($seedLines, 0, 50)) . "\n"
            . "Return ONLY valid JSON with key ideas. ideas must be an array of objects with title and reason.\n"
            . "Each title should be specific, natural, and likely to get forum replies. Avoid broad umbrella topics and avoid pure article titles.";
        $data = $this->chatJson([
            ['role' => 'system', 'content' => 'You are an SEO topic strategist for a Major League Soccer, World Cup 2026, USMNT, Canada Soccer, and soccer forum. Topic ideas must obey forum-specific rules.'],
            ['role' => 'user', 'content' => $prompt]
        ], 0.8);
        $ideas = $data['ideas'] ?? [];
        if (!is_array($ideas)) return [];
        $out = [];
        foreach ($ideas as $idea) {
            if (is_string($idea)) {
                $title = self::cleanTitle($idea);
                $reason = '';
            } else {
                $title = self::cleanTitle((string)($idea['title'] ?? ''));
                $reason = self::cleanPlainText((string)($idea['reason'] ?? ''));
            }
            if ($title !== '') $out[] = ['title' => $title, 'reason' => $reason];
        }
        return array_slice($out, 0, $count);
    }

    public function generateTopic(string $keyword, string $forumContext = '', int $wordCount = 700, bool $includeImages = false, bool $includeVideo = false, string $contentStyle = 'forum_discussion', string $personaPrompt = '', string $personaInfluence = 'low', string $openingStyle = '', string $verifiedSportsContext = ''): array {
        if (!$this->apiKey) throw new RuntimeException('OpenAI API key is not configured.');
        // Images are intentionally NOT embedded. The app creates plain-text forum posts only.
        $styleNote = match ($contentStyle) {
            'research_post' => 'Use a slightly more evidence-focused member tone, but still write like a forum post, not an article.',
            'news_discussion' => 'Start from something that feels timely or recently noticed, then ask what others think.',
            'theory_discussion' => 'Explore a theory as speculation only. Do not claim it is true.',
            default => 'Use a natural discussion-starter tone, like a regular member asking the forum what they think.'
        };
        $personaInfluence = in_array($personaInfluence, ['low','medium','high'], true) ? $personaInfluence : 'low';
        $personaWeightNote = match ($personaInfluence) {
            'high' => 'Persona influence is high: use the author voice clearly, but never override forum/category relevance.',
            'medium' => 'Persona influence is medium: use the author voice as flavor while keeping the forum/topic dominant.',
            default => 'Persona influence is low: the forum/category and topic are dominant. Use the persona only as subtle writing style. Do not force persona-specific subjects such as transfers, USMNT, Canada Soccer, World Cup, supporters culture, or matchday reactions unless they directly fit the selected forum and topic.'
        };
        $openingStyle = trim($openingStyle) ?: self::randomOpeningStyle();
        $openingInstruction = "Human Forum Mode opening guidance: do not use a fixed opener template. Use this only as loose inspiration for the kind of opening move: '{$openingStyle}'. Start in whatever way a real soccer forum member naturally would for this exact topic: observation, recent result, lineup concern, transfer angle, direct question, comparison, quick reaction, or supporter perspective. Never start with repeated stock phrases like 'Thoughts on', 'What do you think about', 'I have been following', 'I recently came across', 'I was watching', 'I have been researching', 'I have been looking into', or 'Looking ahead to the 2024 season'.";
        $prompt = "Create an original plain-text forum discussion starter for MLSForums.com.\n"
            . "Forum intelligence/context:\n{$forumContext}\n"
            . "Topic idea: {$keyword}\n"
            . "Content style: {$contentStyle}. {$styleNote}\n"
            . ($personaPrompt ? "Author persona style guidance:\n{$personaPrompt}\nPersona influence rule: {$personaWeightNote}\n" : "")
            . "Priority order: 1) selected forum/category relevance, 2) specific topic idea, 3) author persona style. If persona guidance conflicts with the forum, ignore the persona subject matter and keep only a subtle tone.\n"
            . "Target about {$wordCount} words.\n"
            . TemporalAwareness::promptBlock()
            . SportsReality::promptBlock()
            . "Never output placeholder text such as [Player Name], [National Team], [Club], [Star Player], [Another Player Name], or bracketed fill-in variables. If you cannot name a real player/team from provided context, write a broader topic without placeholders.\n"
            . "For normal non-video AI topics, do not make the World Cup the default frame. Avoid phrases like during the World Cup, World Cup in full swing, MLS pause, World Cup break, after the World Cup, and when MLS resumes. Prefer current MLS club/league discussion that stands on its own.\n"
            . "The 2026 FIFA World Cup is current context when World Cup content is requested. Never write as if the 2024 or 2025 MLS season is upcoming or future. Never say 'looking ahead to the 2024 season' or any past season. If a season reference is needed, use current season, this season, next match, next transfer window, or World Cup 2026.\n"
            . "Allowed content types include MLS match previews, MLS match reactions, latest MLS highlight topics, World Cup 2026 previews for future matches, live match threads for matches not yet completed, World Cup match reactions for completed matches, World Cup highlights, USMNT/Canada Soccer discussions, transfer discussions, and club-specific fan topics.\n"
            . "Date accuracy is mandatory. For any match or tournament reference, make the wording match its timing. A future match can be previewed. A completed match must be a reaction/highlight/what-next discussion. An ongoing tournament must be discussed as underway, not upcoming. When unsure, avoid specific date claims and frame the topic around what happens next. For MLS club topics during the World Cup pause, do not mention last night, yesterday, a specific next opponent, recent MLS result, playoff spot, or standings claim unless provided in verified SportsDB seed context.\n"
            . $openingInstruction . "\n"
            . "Return ONLY valid JSON with keys: title, meta, tags array, body_text, image_search, image_caption, video_search, video_reason, quality_score, forum_match_score, specificity_score, duplicate_risk_score.\n"
            . ($includeImages ? "For image_search and image_caption, suggest a useful soccer image search phrase and caption for the reviewer. Prefer club, player, stadium, supporter, match, or World Cup image searches when relevant. Do not mention this image in the body_text.\n" : "Set image_search and image_caption to empty strings. Do not mention images in the body_text.\n")
            . ($includeVideo ? "For video_search and video_reason, suggest a useful YouTube search phrase and why it fits. Do not create a video section and do not force video wording into the body_text.\n" : "Set video_search and video_reason to empty strings. Do not mention videos in the body_text.\n")
            . "Use body_text as an array of 5 to 8 short paragraphs OR as a string with blank lines between paragraphs. Each paragraph should be 2 to 4 sentences.\n"
            . "The body_text must be plain forum text only. Do not use HTML, BBCode, Markdown, headings, bullet lists, numbered lists, bold, italics, or section labels.\n"
            . "Do not use tags such as <strong>, <b>, <i>, <p>, <br>, <h1>, <h2>, <ul>, <li>, [b], [i], or markdown like **bold** or ## headings.\n"
            . "Write like a real soccer forum member starting a conversation, not like an SEO writer, moderator, editor, article writer, journalist, assistant, or site owner.\n"
            . "Do not explain why the topic matters. Do not tell members how to reply. Do not mention SEO, long-term usefulness, future readers, community opinions, or instructions to members.\n"
            . "Do not use template headings or phrases such as: Why this topic matters, What makes this worth discussing, Questions for the community, key takeaways, conclusion, summary, join the discussion, when replying, this thread should.\n"
            . "Avoid generic filler. Write about a specific MLS/soccer angle connected to the topic: a match, club, player, coach, roster move, transfer rumor, lineup decision, tactic, supporter issue, playoff race, rivalry, World Cup 2026 storyline, USMNT/Canada question, or credible league news. Prefer specific club/player/match/event topics over broad abstract topics.\n"
            . "The title must be natural and not duplicated. Never create titles like 'Why Are Why...', 'What Is What...', 'Could Could...', 'Do Do...', or repeat the same phrase twice.\n"
            . "Use natural paragraphs only, about 4-10 paragraphs. Start with a thought, observation, question, or something the member recently read/saw. End naturally with 1-3 conversational questions.\n"
            . "Keep uncertainty clear. Do not present rumors as confirmed. Distinguish between official reports, credible rumors, and fan speculation.\n"
            . "Never insert image or video suggestion text into body_text. Suggestion fields are for the reviewer only.\n";
        $data = $this->chatJson([
            ['role' => 'system', 'content' => 'You write plain-text forum posts as a real member of a Major League Soccer, World Cup 2026, USMNT, Canada Soccer, and soccer forum. Never use HTML, BBCode, Markdown, headings, or SEO/editorial filler. Do not invent sources. Never use bracketed placeholders like [Player Name].'],
            ['role' => 'user', 'content' => $prompt]
        ], 0.82);
        $rawBody = $data['body_text'] ?? $data['body_html'] ?? $data['body'] ?? '';
        if (is_array($rawBody)) {
            $body = implode("\n\n", array_map('strval', $rawBody));
        } else {
            $body = (string)$rawBody;
        }
        $body = self::cleanPlainText($body);
        $body = self::ensureParagraphs($body);
        return [
            'title' => self::cleanTitle(trim((string)($data['title'] ?? $keyword))),
            'body' => $body,
            'meta' => self::cleanMeta($data['meta'] ?? '', $keyword),
            'tags' => array_values(array_filter(array_map(fn($t) => trim(strip_tags((string)$t)), (array)($data['tags'] ?? [])))),
            'image_search' => self::cleanPlainText((string)($data['image_search'] ?? '')),
            'image_caption' => self::cleanPlainText((string)($data['image_caption'] ?? '')),
            'video_search' => self::cleanPlainText((string)($data['video_search'] ?? '')),
            'video_reason' => self::cleanPlainText((string)($data['video_reason'] ?? '')),
            'quality_score' => self::clampScore($data['quality_score'] ?? 0),
            'forum_match_score' => self::clampScore($data['forum_match_score'] ?? 0),
            'specificity_score' => self::clampScore($data['specificity_score'] ?? 0),
            'duplicate_risk_score' => self::clampScore($data['duplicate_risk_score'] ?? 0),
        ];
    }


    public function generateNewsTopic(array $news, string $forumContext = '', int $wordCount = 550, string $personaPrompt = '', string $personaInfluence = 'low', bool $embedImage = true, bool $embedVideo = true): array {
        if (!$this->apiKey) throw new RuntimeException('OpenAI API key is not configured.');
        $headline = self::cleanTitle((string)($news['title'] ?? ''));
        $source = self::cleanPlainText((string)($news['source_name'] ?? ''));
        $summary = self::cleanPlainText((string)($news['summary'] ?? ''));
        $published = self::cleanPlainText((string)($news['published_at'] ?? ''));
        $url = trim((string)($news['url'] ?? ''));
        $imageUrl = trim((string)($news['image_url'] ?? ''));
        $videoUrl = trim((string)($news['video_url'] ?? ''));
        $intel = is_array($news['intelligence'] ?? null) ? $news['intelligence'] : [];
        $newsType = self::cleanPlainText((string)($intel['type'] ?? 'current news'));
        $players = implode(', ', array_slice(array_map('strval', (array)($intel['players'] ?? [])), 0, 6));
        $teams = implode(', ', array_slice(array_map('strval', (array)($intel['teams'] ?? [])), 0, 6));
        $primaryPlayer = self::cleanPlainText((string)($intel['primary_player'] ?? ''));
        $primaryTeam = self::cleanPlainText((string)($intel['primary_team'] ?? ''));
        $primaryNation = self::cleanPlainText((string)($intel['primary_nation'] ?? ''));
        $route = self::cleanPlainText((string)($intel['route'] ?? ''));
        $routingConfidence = (int)($intel['routing_confidence'] ?? 0);
        $personaInfluence = in_array($personaInfluence, ['low','medium','high'], true) ? $personaInfluence : 'low';
        $prompt = "Create an original MLSForums.com current-news discussion topic from the factual news seed below.\n"
            . "Forum intelligence/context:\n{$forumContext}\n"
            . "News headline: {$headline}\n"
            . "Source name: {$source}\n"
            . "Published at: {$published}\n"
            . "Source URL: {$url}\n"
            . "RSS/source summary excerpt, if available: {$summary}\n"
            . ($personaPrompt ? "Author persona style guidance:\n{$personaPrompt}\nPersona influence: {$personaInfluence}. Keep the news facts and forum/category relevance dominant.\n" : "")
            . TemporalAwareness::promptBlock()
            . SportsReality::promptBlock()
            . "Write original content from the facts only. Do not copy the source wording sentence-by-sentence. Do not invent quotes, contract terms, injury details, fees, scores, dates, lineups, goal scorers, or rumors not present in the seed.\n"
            . "Make it feel current and specific around MLS teams, players, coaches, roster moves, injuries, match results, stadium/development news, USMNT, Canada Soccer, or World Cup 2026 when relevant.\n"
            . "Use a natural forum discussion tone, but make it news-driven and specific rather than speculative. Do not write generic match-preview, key-takeaway, or hype filler. If the seed lacks a score or match details, do not pretend a completed match happened. Do not include a public source attribution line, publisher credit, URL, or 'Source:' footer in the body.\n"
            . "Target about {$wordCount} words. Use 4-7 short natural paragraphs. The first paragraph must clearly state the actual news item in plain language and center the primary subject, not a passing mention. Add a specific why-it-matters angle for the club, player, roster, standings, fanbase, or tournament. Use concrete names from the seed where possible. End with 1-3 direct discussion questions that invite replies about the specific player, team, match, roster impact, or tournament angle.\n"
            . "Avoid repetitive AI phrases such as 'it will be interesting to see', 'this exciting development', 'fans are buzzing', 'only time will tell', and 'as fans of'. Sound like a knowledgeable soccer fan, not a wire-service recap.\n"
            . "Return ONLY valid JSON with keys: title, body_text, meta, tags, image_alt, quality_score, forum_match_score, specificity_score, duplicate_risk_score.\n"
            . "Title should be original and SEO-friendly, not copied exactly from the source headline. Avoid vague titles like \"Key Takeaways\" unless the seed provides concrete takeaways. No HTML, Markdown, headings, bullet lists, or placeholder text in body_text.";
        $data = $this->chatJson([
            ['role' => 'system', 'content' => 'You write original soccer news discussion topics for MLSForums.com. Use only provided facts, avoid copying source wording, never invent unsupported details, and do not include public source attribution footers.'],
            ['role' => 'user', 'content' => $prompt]
        ], 0.72);
        $rawBody = $data['body_text'] ?? $data['body'] ?? '';
        if (is_array($rawBody)) $rawBody = implode("\n\n", array_map('strval', $rawBody));
        $body = self::ensureParagraphs(self::cleanPlainText((string)$rawBody));
        // v3.7: keep news source data internally only. Public topics should read like natural forum posts,
        // not syndicated articles with a visible "Source:" footer. The original URL/publisher remains stored in
        // news_topic_sources through NewsCollector::mark() for diagnostics and duplicate detection.
        $sourceHtml = '';
        $mediaHtml = '';
        if ($embedImage && $imageUrl && preg_match('#^https?://#i', $imageUrl)) {
            $alt = self::cleanPlainText((string)($data['image_alt'] ?? $headline));
            $mediaHtml .= '<p><img src="' . htmlspecialchars($imageUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" alt="' . htmlspecialchars($alt, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" loading="lazy"></p>' . "\n";
        }
        if ($embedVideo && $videoUrl && preg_match('#^https://www\.youtube-nocookie\.com/embed/[A-Za-z0-9_-]+$#', $videoUrl)) {
            $mediaHtml .= '<div class="ipsEmbeddedVideo"><iframe width="560" height="315" src="' . htmlspecialchars($videoUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" frameborder="0" allowfullscreen></iframe></div>' . "\n";
        }
        if ($mediaHtml || $sourceHtml) {
            $paragraphs = array_values(array_filter(array_map('trim', preg_split('/\n\s*\n+/', $body))));
            $htmlParts = [];
            foreach ($paragraphs as $para) $htmlParts[] = '<p>' . htmlspecialchars($para, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
            $body = trim($mediaHtml . implode("\n", $htmlParts) . "\n" . $sourceHtml);
        }
        return [
            'title' => self::cleanTitle(trim((string)($data['title'] ?? $headline))),
            'body' => $body,
            'meta' => self::cleanMeta($data['meta'] ?? '', $headline),
            'tags' => array_values(array_filter(array_map(fn($t) => trim(strip_tags((string)$t)), (array)($data['tags'] ?? [])))),
            'image_search' => $imageUrl,
            'image_caption' => self::cleanPlainText((string)($data['image_alt'] ?? '')),
            'video_search' => $videoUrl,
            'video_reason' => $videoUrl ? 'Embedded source video' : '',
            'quality_score' => self::clampScore($data['quality_score'] ?? 0),
            'forum_match_score' => self::clampScore($data['forum_match_score'] ?? 0),
            'specificity_score' => self::clampScore($data['specificity_score'] ?? 0),
            'duplicate_risk_score' => self::clampScore($data['duplicate_risk_score'] ?? 0),
        ];
    }


    public function generateReply(string $topicTitle, string $topicBody, string $forumContext = '', string $personaPrompt = '', string $openingStyle = ''): array {
        if (!$this->apiKey) throw new RuntimeException('OpenAI API key is not configured.');
        $openingStyle = trim($openingStyle) ?: self::randomOpeningStyle();
        $topicExcerpt = mb_substr(self::cleanPlainText($topicBody), 0, 1800);
        $prompt = "Create one short plain-text forum reply for MLSForums.com.\n"
            . TemporalAwareness::promptBlock()
            . SportsReality::promptBlock()
            . "Never refer to 2024 or 2025 as upcoming seasons. Match the reply timing to the topic: preview future matches, react to completed matches, and discuss ongoing tournaments as underway.\n"
            . "Forum intelligence/context:\n{$forumContext}\n"
            . ($personaPrompt ? "Reply author persona guidance:\n{$personaPrompt}\n" : "")
            . "Topic title: {$topicTitle}\n"
            . "Topic body excerpt:\n{$topicExcerpt}\n"
            . "Reply angle inspiration: {$openingStyle}\n"
            . "Return ONLY valid JSON with keys: body_text, quality_score.\n"
            . "The reply must sound like a different forum member joining the conversation, not the same author continuing the post. Write 1 to 2 short paragraphs, 50 to 150 words. It can agree, disagree, add another angle, mention a player/club/tactic/standings angle, or ask a follow-up question. Do not use generic phrases like 'Great post' unless followed by a specific point. No HTML, no headings, no bullet lists, no SEO language. Do not invent hard facts, sources, dates, quotes, injuries, or transfer claims.";
        $data = $this->chatJson([
            ['role' => 'system', 'content' => 'You write natural plain-text soccer forum replies. Never use HTML, Markdown, headings, or SEO filler.'],
            ['role' => 'user', 'content' => $prompt]
        ], 0.78);
        $body = $data['body_text'] ?? $data['body'] ?? '';
        if (is_array($body)) $body = implode("\n\n", array_map('strval', $body));
        return ['body' => self::ensureParagraphs(self::cleanPlainText((string)$body)), 'quality_score' => self::clampScore($data['quality_score'] ?? 0)];
    }


    public static function randomOpeningStyle(?string $customPool = null): string {
        $defaults = [
            'Lead with the latest result or match detail, without sounding like a recap article.',
            'Start with a quick supporter reaction to one part of the match or roster situation.',
            'Open with a direct, natural question that a soccer forum member would actually ask.',
            'Begin with a comparison to an earlier match, club, player, or season trend.',
            'Start with a small tactical detail that seems easy to overlook.',
            'Open with a cautious transfer or lineup theory, but make uncertainty clear.',
            'Begin with a brief personal reaction, not a polished introduction.',
            'Start as if replying to something MLS fans have probably seen already.',
            'Open with the part of the performance or rumor that does not quite add up.',
            'Begin with why this match, club, or player situation feels different from similar ones.',
            'Start with a casual newsy reaction to MLS, World Cup 2026, USMNT, or Canada Soccer.',
            'Open with a contrarian soccer angle that could start discussion.',
            'Begin with an observation instead of a question.',
            'Start with a specific goal, lineup decision, substitution, transfer rumor, standings issue, or highlight.',
            'Open like a real matchday thread or club forum post, not an article.'
        ];
        $pool = $defaults;
        if ($customPool) {
            $custom = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $customPool))));
            if ($custom) $pool = $custom;
        }
        return $pool[array_rand($pool)];
    }


    private static function cleanMeta($value, string $fallback = ''): string {
        if (is_array($value)) {
            $flat = [];
            array_walk_recursive($value, function($v) use (&$flat) {
                if (is_scalar($v)) $flat[] = (string)$v;
            });
            $value = implode(' ', $flat);
        }
        $text = self::cleanPlainText((string)$value);
        if ($text === '' || strtolower($text) === 'array') {
            $text = self::cleanPlainText($fallback);
        }
        $text = preg_replace('/\bSource\s*:\s*[^.]+\.?/i', '', $text);
        $text = trim(preg_replace('/\s+/', ' ', (string)$text));
        if (mb_strlen($text) > 158) {
            $text = rtrim(mb_substr($text, 0, 157), " \t\n\r\0\x0B.,;:-") . '…';
        }
        return $text;
    }

    private static function cleanSeed(string $seed): string {
        $seed = self::cleanPlainText($seed);
        $seed = trim(preg_replace('/\s+/', ' ', $seed));
        $seed = preg_replace('/^(why|what|could|do|does|is|are|has|have)\s+/i', '', $seed);
        $seed = preg_replace('/\?+$/', '', $seed);
        return trim($seed);
    }

    private static function cleanPlainText(string $text): string {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/<\s*br\s*\/?>/i', "\n", $text);
        $text = preg_replace('/<\s*\/p\s*>/i', "\n\n", $text);
        $text = preg_replace('/<\s*p[^>]*>/i', '', $text);
        $text = preg_replace('/<\s*\/div\s*>/i', "\n\n", $text);
        $text = preg_replace('/<\s*div[^>]*>/i', '', $text);
        $text = preg_replace('/<\/ ?[^>]+>/', '', $text);
        $text = preg_replace('/<[^>]+>/', '', $text);
        $text = preg_replace('/\[(\/)?(b|i|u|url|quote|size|color|font)[^\]]*\]/i', '', $text);
        $text = preg_replace('/^\s{0,3}#{1,6}\s+/m', '', $text);
        $text = str_replace(['**','__','`'], '', $text);

        $lines = explode("\n", $text);
        $clean = [];
        foreach ($lines as $line) {
            $line = trim(preg_replace('/[ \t]+/', ' ', $line));
            $clean[] = $line;
        }
        $text = implode("\n", $clean);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);
        return trim($text);
    }

    private static function ensureParagraphs(string $text): string {
        $text = self::cleanPlainText($text);
        if (substr_count($text, "\n\n") >= 2) {
            return $text;
        }

        $sentences = preg_split('/(?<=[.!?])\s+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (!$sentences || count($sentences) < 5) {
            return $text;
        }

        $paragraphs = [];
        $current = [];
        foreach ($sentences as $i => $sentence) {
            $sentence = trim($sentence);
            if ($sentence === '') continue;
            $current[] = $sentence;
            $count = count($current);
            $remaining = count($sentences) - $i - 1;
            if ($count >= 3 || ($count >= 2 && $remaining >= 3)) {
                $paragraphs[] = implode(' ', $current);
                $current = [];
            }
        }
        if ($current) $paragraphs[] = implode(' ', $current);

        return implode("\n\n", array_filter($paragraphs));
    }

    private static function cleanTitle(string $title): string {
        $title = self::cleanPlainText($title);
        $title = trim(preg_replace('/\s+/', ' ', $title));
        $title = preg_replace('/\s+[\-–—|]\s+[^\-–—|]{2,90}$/u', '', $title);
        $badPatterns = [
            '/\bWhy\s+Are\s+Why\b/i' => 'Why',
            '/\bWhat\s+Is\s+What\b/i' => 'What',
            '/\bCould\s+Could\b/i' => 'Could',
            '/\bDo\s+Do\b/i' => 'Do',
            '/\bIs\s+Is\b/i' => 'Is',
            '/\bThe\s+The\b/i' => 'The'
        ];
        foreach ($badPatterns as $pattern => $replacement) {
            $title = preg_replace($pattern, $replacement, $title);
        }
        $title = preg_replace('/\bReports\s+Reports\b/i', 'Reports', $title);
        $title = preg_replace('/\bSightings\s+Sightings\b/i', 'Sightings', $title);
        return trim($title);
    }

    private static function clampScore($value): int {
        $n = (int)$value;
        if ($n < 0) return 0;
        if ($n > 100) return 100;
        return $n;
    }

    private function chatJson(array $messages, float $temperature): array {
        $payload = [
            'model' => $this->model,
            'messages' => $messages,
            'temperature' => $temperature,
            'response_format' => ['type' => 'json_object']
        ];
        $ch = curl_init('https://api.openai.com/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->apiKey,
                'Content-Type: application/json'
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_TIMEOUT => 60,
        ]);
        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($response === false) throw new RuntimeException('OpenAI cURL error: ' . $err);
        $json = json_decode($response, true);
        if ($status < 200 || $status >= 300) throw new RuntimeException('OpenAI HTTP ' . $status . ': ' . $response);
        $content = $json['choices'][0]['message']['content'] ?? '';
        $data = json_decode($content, true);
        if (!is_array($data)) throw new RuntimeException('OpenAI returned invalid JSON.');
        return $data;
    }
}
