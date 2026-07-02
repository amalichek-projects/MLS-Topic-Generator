<?php
declare(strict_types=1);

class NewsCollector {
    private static string $lastDebug = '';
    private static string $lastResolveDebug = '';
    private static string $lastImageDebug = '';

    public static function ensureTablesAndSettings(): void {
        db()->exec("CREATE TABLE IF NOT EXISTS news_topic_sources (
            id INT AUTO_INCREMENT PRIMARY KEY,
            source_url_hash CHAR(40) NOT NULL UNIQUE,
            source_url VARCHAR(700) NOT NULL,
            source_name VARCHAR(190) NULL,
            headline VARCHAR(500) NOT NULL,
            published_at DATETIME NULL,
            image_url VARCHAR(700) NULL,
            video_url VARCHAR(700) NULL,
            score INT NOT NULL DEFAULT 0,
            draft_id INT NULL,
            remote_topic_id VARCHAR(80) NULL,
            status ENUM('detected','draft','approval_queue','posted','skipped','failed') DEFAULT 'detected',
            error_message TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )");
        self::ensureColumn('settings', 'enable_current_news_topics', 'TINYINT(1) NOT NULL DEFAULT 1');
        self::ensureColumn('settings', 'current_news_chance', 'INT NOT NULL DEFAULT 70');
        self::ensureColumn('settings', 'news_lookback_hours', 'INT NOT NULL DEFAULT 48');
        self::ensureColumn('settings', 'news_min_score', 'INT NOT NULL DEFAULT 5');
        self::ensureColumn('settings', 'news_sources', 'TEXT NULL');
        self::ensureColumn('settings', 'news_embed_images', 'TINYINT(1) NOT NULL DEFAULT 1');
        self::ensureColumn('settings', 'news_embed_videos', 'TINYINT(1) NOT NULL DEFAULT 1');
        self::ensureColumn('settings', 'news_last_debug', 'TEXT NULL');
        self::ensureColumn('settings', 'enable_featured_player_news', 'TINYINT(1) NOT NULL DEFAULT 1');
        self::ensureColumn('settings', 'featured_player_news_list', 'TEXT NULL');
        self::ensureColumn('settings', 'news_skip_low_value', 'TINYINT(1) NOT NULL DEFAULT 1');
        self::ensureColumn('settings', 'worldcup_highlight_chance', 'INT NOT NULL DEFAULT 35');
        self::ensureColumn('settings', 'news_require_high_value', 'TINYINT(1) NOT NULL DEFAULT 1');
        // v4.0 weighted queue mix. These are weights, not percentages that must total 100.
        self::ensureColumn('settings', 'news_mix_mls_news', 'INT NOT NULL DEFAULT 40');
        self::ensureColumn('settings', 'news_mix_worldcup_highlight', 'INT NOT NULL DEFAULT 20');
        self::ensureColumn('settings', 'news_mix_player_news', 'INT NOT NULL DEFAULT 15');
        self::ensureColumn('settings', 'news_mix_transfer_news', 'INT NOT NULL DEFAULT 10');
        self::ensureColumn('settings', 'news_mix_club_discussion', 'INT NOT NULL DEFAULT 10');
        self::ensureColumn('settings', 'news_mix_evergreen', 'INT NOT NULL DEFAULT 5');
        self::ensureColumn('settings', 'news_source_priority', 'TEXT NULL');
        self::ensureColumn('news_topic_sources', 'story_fingerprint', 'VARCHAR(190) NULL');
        try { db()->exec("CREATE INDEX idx_news_story_fingerprint ON news_topic_sources (story_fingerprint)"); } catch (Throwable $e) {}
    }

    private static function ensureColumn(string $table, string $column, string $definition): void {
        $stmt = db()->prepare("SHOW COLUMNS FROM {$table} LIKE ?");
        $stmt->execute([$column]);
        if (!$stmt->fetch()) db()->exec("ALTER TABLE {$table} ADD COLUMN {$column} {$definition}");
    }

    public static function defaultSources(): string {
        return implode("\n", [
            'MLSsoccer.com News|https://rss.app/feeds/YB85RaPQoE42PTrO.xml',
            'Google News MLS|https://news.google.com/rss/search?q=MLS%20soccer%20news%20OR%20Major%20League%20Soccer%20when:2d&hl=en-US&gl=US&ceid=US:en',
            'Google News MLS teams A-M|https://news.google.com/rss/search?q=Inter%20Miami%20OR%20LAFC%20OR%20LA%20Galaxy%20OR%20Seattle%20Sounders%20OR%20Atlanta%20United%20OR%20Columbus%20Crew%20OR%20FC%20Cincinnati%20OR%20Austin%20FC%20OR%20Orlando%20City%20OR%20Minnesota%20United%20OR%20New%20York%20Red%20Bulls%20OR%20Nashville%20SC%20OR%20Charlotte%20FC%20OR%20Philadelphia%20Union%20OR%20Portland%20Timbers%20when:2d&hl=en-US&gl=US&ceid=US:en',
            'Google News MLS teams N-V|https://news.google.com/rss/search?q=St.%20Louis%20CITY%20SC%20OR%20Chicago%20Fire%20OR%20CF%20Montreal%20OR%20Colorado%20Rapids%20OR%20D.C.%20United%20OR%20FC%20Dallas%20OR%20Houston%20Dynamo%20OR%20New%20England%20Revolution%20OR%20New%20York%20City%20FC%20OR%20Real%20Salt%20Lake%20OR%20San%20Diego%20FC%20OR%20San%20Jose%20Earthquakes%20OR%20Sporting%20Kansas%20City%20OR%20Toronto%20FC%20OR%20Vancouver%20Whitecaps%20when:2d&hl=en-US&gl=US&ceid=US:en',
            'Google News USMNT Canada Soccer|https://news.google.com/rss/search?q=USMNT%20OR%20Canada%20Soccer%20OR%20World%20Cup%202026%20soccer%20when:2d&hl=en-US&gl=US&ceid=US:en'
        ]);
    }

    public static function defaultFeaturedPlayers(): string {
        return implode("\n", [
            'Lionel Messi', 'Luis Suarez', 'Sergio Busquets', 'Jordi Alba',
            'Cristiano Ronaldo', 'Neymar', 'Robert Lewandowski', 'Koke',
            'Christian Pulisic', 'Weston McKennie', 'Gio Reyna', 'Diego Luna', 'Cavan Sullivan',
            'Alphonso Davies', 'Jonathan David', 'Stephen Eustaquio', 'Tajon Buchanan',
            'Denis Bouanga', 'Evander', 'Christian Benteke', 'Luciano Acosta', 'Cucho Hernandez',
            'Hany Mukhtar', 'Riqui Puig', 'Miguel Almiron', 'Hirving Lozano', 'Carles Gil',
            'Wilfried Nancy', 'Javier Mascherano', 'Mauricio Pochettino', 'Jesse Marsch'
        ]);
    }

    private static function oldDefaultSources358(): string {
        return implode("\n", [
            'Google News MLS|https://news.google.com/rss/search?q=MLS%20soccer%20news%20OR%20Major%20League%20Soccer%20when:2d&hl=en-US&gl=US&ceid=US:en',
            'Google News MLS teams|https://news.google.com/rss/search?q=Inter%20Miami%20OR%20LAFC%20OR%20LA%20Galaxy%20OR%20Seattle%20Sounders%20OR%20Atlanta%20United%20OR%20Columbus%20Crew%20OR%20FC%20Cincinnati%20when:2d&hl=en-US&gl=US&ceid=US:en',
            'Google News USMNT Canada Soccer|https://news.google.com/rss/search?q=USMNT%20OR%20Canada%20Soccer%20OR%20World%20Cup%202026%20soccer%20when:2d&hl=en-US&gl=US&ceid=US:en'
        ]);
    }

    public static function discover(array $settings, int $limit = 10, string $queueType = ""): array {
        self::ensureTablesAndSettings();
        $debug = [];
        $sourcesText = trim((string)($settings['news_sources'] ?? '')) ?: self::defaultSources();
        if ($sourcesText === self::oldDefaultSources358()) $sourcesText = self::defaultSources();
        // v4.1.1: always keep the MLSsoccer.com feed in the pool, even on installs that saved older Google-only defaults.
        $mlsSoccerFeed = 'MLSsoccer.com News|https://rss.app/feeds/YB85RaPQoE42PTrO.xml';
        if (stripos($sourcesText, 'YB85RaPQoE42PTrO.xml') === false) {
            $sourcesText = trim($mlsSoccerFeed . "
" . $sourcesText);
        }
        if (!array_key_exists('enable_featured_player_news', $settings) || !empty($settings['enable_featured_player_news'])) {
            $sourcesText = trim($sourcesText . "
" . self::featuredPlayerNewsSources((string)($settings['featured_player_news_list'] ?? '')));
        }
        $lookbackHours = max(1, min(168, (int)($settings['news_lookback_hours'] ?? 48)));
        $minScore = max(0, min(20, (int)($settings['news_min_score'] ?? 5)));
        $items = [];
        $sourceCount = 0;
        foreach (preg_split('/\r\n|\r|\n/', $sourcesText) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) continue;
            $name = 'News'; $url = $line;
            if (str_contains($line, '|')) { [$name, $url] = array_map('trim', explode('|', $line, 2)); }
            if (!filter_var($url, FILTER_VALIDATE_URL)) { $debug[] = "Skipped invalid RSS URL: {$name}"; continue; }
            $sourceCount++;
            $fetched = self::fetchRss($url, $name, $lookbackHours);
            $kept = 0;
            foreach ($fetched as $item) {
                $item['intelligence'] = self::classify($item);
                $item['story_fingerprint'] = self::storyFingerprint($item);
                $item['score'] = self::score($item);
                if ((!isset($settings['news_require_high_value']) || !empty($settings['news_require_high_value'])) && !self::hasHighValueSignal($item)) {
                    $item['score'] = min($item['score'], 2);
                }
                if ($item['score'] >= $minScore && self::matchesQueueType($item, $queueType)) { $items[] = $item; $kept++; }
            }
            $debug[] = "{$name}: " . count($fetched) . " fresh items, {$kept} scored >= {$minScore}";
        }
        usort($items, fn($a,$b) => (($b['score'] <=> $a['score']) ?: strcmp((string)($b['published_at'] ?? ''), (string)($a['published_at'] ?? ''))));
        $out = [];
        $seen = [];
        $dupes = 0; $used = 0; $images = 0; $videos = 0;
        foreach ($items as $item) {
            $canonical = self::canonicalUrl((string)$item['url']);
            $hash = sha1($canonical);
            $titleKey = self::titleKey((string)$item['title']);
            $storyKey = (string)($item['story_fingerprint'] ?? self::storyFingerprint($item));
            if (isset($seen[$hash]) || isset($seen[$titleKey]) || ($storyKey !== '' && isset($seen['story:' . $storyKey]))) { $dupes++; continue; }
            $seen[$hash] = $seen[$titleKey] = true;
            if ($storyKey !== '') $seen['story:' . $storyKey] = true;
            if (self::alreadyUsed((string)$item['url'], (string)$item['title'], $storyKey)) { $used++; continue; }
            $resolvedUrl = self::resolveArticleUrl((string)$item['url'], (string)($item['source_name'] ?? ''), (string)($item['title'] ?? ''));
            if ($resolvedUrl && $resolvedUrl !== (string)$item['url']) {
                $canonical = self::canonicalUrl($resolvedUrl);
                $item['url'] = $canonical;
            }
            // Prefer the actual article Open Graph image. Ignore Google News/logo thumbnails.
            $imageDebugBefore = '';
            if (!empty($item['image_url'])) {
                $imageDebugBefore = 'RSS image candidate=' . (string)$item['image_url'];
            }
            if (empty($item['image_url']) || !self::imageMatchesArticleSource((string)$item['image_url'], (string)$item['url'], (string)($item['source_name'] ?? ''))) {
                $item['image_url'] = self::findOgImage((string)$item['url'], (string)($item['source_name'] ?? ''), (string)($item['title'] ?? ''));
                $item['image_debug'] = trim($imageDebugBefore . "\n" . self::lastImageDebugSummary());
            }
            if (!empty($item['image_url']) && !self::imageMatchesArticleSource((string)$item['image_url'], (string)$item['url'], (string)($item['source_name'] ?? ''))) {
                $item['image_debug'] = trim(((string)($item['image_debug'] ?? '')) . "\nFinal image validation rejected: " . (string)$item['image_url']);
                $item['image_url'] = '';
            }
            $item['video_url'] = self::findVideoUrl((string)$item['url'], (string)$item['title']);
            $item['url'] = $canonical;
            if (!empty($item['image_url'])) $images++;
            if (!empty($item['video_url'])) $videos++;
            $out[] = $item;
            if (count($out) >= $limit) break;
        }
        $debug[] = "News totals: sources={$sourceCount}, scored=" . count($items) . ", duplicates={$dupes}, already_used={$used}, selected=" . count($out) . ", images={$images}, youtube_videos={$videos}";
        if ($out) {
            foreach (array_slice($out, 0, 5) as $i => $item) {
                $intel = $item['intelligence'] ?? [];
                $debug[] = 'Selected #' . ($i+1) . ': score ' . (int)$item['score'] . ' [' . (string)($intel['type'] ?? 'news') . '] key=' . (string)($item['story_fingerprint'] ?? '') . ' - ' . (string)$item['title'] . ' (' . (string)($item['source_name'] ?? 'News') . ') image=' . (!empty($item['image_url']) ? 'yes' : 'no') . ' url=' . mb_substr((string)$item['url'], 0, 160) . ' ' . self::routingSummary($item) . ' ' . (string)($intel['reason'] ?? '');
                if (!empty($item['image_debug'])) {
                    $debug[] = 'Image diagnostics for selected #' . ($i+1) . ":\n" . (string)$item['image_debug'];
                }
            }
        }
        self::$lastDebug = implode("\n", $debug);
        try { db()->prepare('UPDATE settings SET news_last_debug=? WHERE id=1')->execute([self::$lastDebug]); } catch (Throwable $e) {}
        return $out;
    }

    public static function lastDebugSummary(): string {
        return self::$lastDebug ?: 'News engine has not run in this request yet.';
    }

    public static function lastImageDebugSummary(): string {
        return self::$lastImageDebug ?: '';
    }

    public static function lastResolveDebugSummary(): string {
        return self::$lastResolveDebug ?: '';
    }


    private static function matchesQueueType(array $item, string $queueType): bool {
        $queueType = trim($queueType);
        if ($queueType === '' || $queueType === 'news') return true;
        $intel = is_array($item['intelligence'] ?? null) ? $item['intelligence'] : self::classify($item);
        $type = mb_strtolower((string)($intel['type'] ?? ''));
        $route = mb_strtolower((string)($intel['route'] ?? ''));
        $text = ' ' . mb_strtolower((string)($item['title'] ?? '') . ' ' . (string)($item['summary'] ?? '')) . ' ';
        $hasPlayer = !empty($intel['players']);
        $hasTeam = !empty($intel['teams']) || (bool)preg_match('/\b(inter miami|lafc|la galaxy|seattle sounders|atlanta united|columbus crew|fc cincinnati|vancouver whitecaps|chicago fire|colorado rapids|real salt lake|nycfc|new york city fc|new york red bulls|philadelphia union|portland timbers|charlotte fc|nashville sc|austin fc|orlando city|toronto fc|fc dallas|houston dynamo|dc united|d\.c\. united|sporting kansas city|st\. louis city|san diego fc|san jose earthquakes|new england revolution)\b/i', $text);
        $isWorldCup = str_contains($route, 'world cup') || (bool)preg_match('/\b(world cup|fifa world cup|round of 16|knockout|argentina|brazil|portugal|france|england|germany|canada|usmnt|united states|mexico|spain|croatia)\b/i', $text);
        $isTransfer = str_contains($type, 'transfer') || (bool)preg_match('/\b(signs?|signed|signing|transfer|joins?|joined|loan|trade|deal|linked with|move to|pulls out|talks?)\b/i', $text);

        return match ($queueType) {
            'player_news' => $hasPlayer,
            'transfer_news' => $isTransfer,
            // v4.1.1: treat USMNT/Canada and World Cup match-result news as first-class MLSForums news.
            // Previously these were only reached by broad fallback or player_news, which made fresh national-team stories easy to miss.
            'mls_news' => $hasTeam || $isWorldCup || (bool)preg_match('/\b(mls|major league soccer|usmnt|u\.?s\.? men|united states men|canada soccer|canmnt|bosnia)\b/i', $text),
            'worldcup_news' => $isWorldCup,
            'club_discussion' => $hasTeam && !$isTransfer,
            default => true,
        };
    }

    private static function featuredPlayerNewsSources(string $playersText = ''): string {
        $players = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $playersText ?: self::defaultFeaturedPlayers()))));
        $players = array_slice(array_unique($players), 0, 40);
        if (!$players) return '';
        $chunks = array_chunk($players, 12);
        $lines = [];
        $n = 1;
        foreach ($chunks as $chunk) {
            $parts = [];
            foreach ($chunk as $player) $parts[] = '"' . $player . '"';
            $q = implode(' OR ', $parts) . ' soccer MLS World Cup when:2d';
            $lines[] = 'Google News Featured Players ' . $n . '|https://news.google.com/rss/search?q=' . rawurlencode($q) . '&hl=en-US&gl=US&ceid=US:en';
            $n++;
        }
        return implode("\n", $lines);
    }

    public static function featuredPlayers(string $playersText = ''): array {
        $players = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $playersText ?: self::defaultFeaturedPlayers()))));
        return array_values(array_unique($players));
    }

    public static function classify(array $item): array {
        $title = ' ' . mb_strtolower((string)($item['title'] ?? '')) . ' ';
        $summary = ' ' . mb_strtolower((string)($item['summary'] ?? '')) . ' ';
        $full = $title . ' ' . $summary;

        $players = [];
        $playerScores = [];
        foreach (self::featuredPlayers() as $player) {
            $needle = mb_strtolower($player);
            if ($needle === '') continue;
            $score = 0;
            if (str_contains($title, ' ' . $needle . ' ')) $score += 30;
            if (str_contains($summary, ' ' . $needle . ' ')) $score += 6;
            if ($score > 0) { $players[] = $player; $playerScores[$player] = $score; }
        }
        arsort($playerScores);
        $primaryPlayer = $playerScores ? (string)array_key_first($playerScores) : '';

        $teams = [];
        $teamScores = [];
        foreach (self::teamExplicitAliases() as $team => $aliases) {
            foreach ($aliases as $alias) {
                $aliasLower = mb_strtolower($alias);
                if (!$aliasLower) continue;
                $score = 0;
                if (str_contains($title, ' ' . $aliasLower . ' ')) $score += 28;
                if (str_contains($summary, ' ' . $aliasLower . ' ')) $score += 7;
                if ($score > 0) { $teams[] = $team; $teamScores[$team] = max($teamScores[$team] ?? 0, $score); }
            }
        }
        arsort($teamScores);
        $primaryTeam = $teamScores ? (string)array_key_first($teamScores) : '';

        $nationScores = [];
        foreach (self::nationalTeamAliases() as $nation => $aliases) {
            foreach ($aliases as $alias) {
                $aliasLower = mb_strtolower($alias);
                $score = 0;
                if (str_contains($title, ' ' . $aliasLower . ' ')) $score += 28;
                if (str_contains($summary, ' ' . $aliasLower . ' ')) $score += 7;
                if ($score > 0) $nationScores[$nation] = max($nationScores[$nation] ?? 0, $score);
            }
        }
        arsort($nationScores);
        $primaryNation = $nationScores ? (string)array_key_first($nationScores) : '';

        $type = 'general news';
        $patterns = [
            'transfer/signing' => '/\b(signs?|signed|signing|transfer|joins?|joined|trade|traded|loan|contract|extension|linked with|talks?|move to|deal)\b/i',
            'injury/suspension' => '/\b(injur(?:y|ed)|ruled out|questionable|doubtful|suspend(?:ed|sion)|ban)\b/i',
            'player performance' => '/\b(scores?|scored|goal|brace|hat trick|assist|record|milestone|golden boot|player of the match|award|mvp)\b/i',
            'match result' => '/\b(defeats?|beats?|draws?|wins?|loss|eliminated|advances?|qualif(?:y|ies|ied)|round of 16|knockout)\b/i',
            'coach/club' => '/\b(coach|manager|hired|fired|part ways|appoint(?:ed)?|stadium|expansion|ownership|roster)\b/i',
            'low-value info' => '/\b(streaming|subscription|free trial|viewing options|watch options|tv schedule|how to watch|ticket prices|tickets|merchandise|travel guide|affordable)\b/i',
        ];
        foreach ($patterns as $label => $pattern) {
            if (preg_match($pattern, $full)) { $type = $label; break; }
        }

        $hasWorldCup = (bool)preg_match('/\b(world cup|fifa world cup|round of 16|knockout|portugal|argentina|canada|usmnt|u\.s\. men|united states men|brazil|france|spain|england|germany|mexico)\b/i', $full);
        $route = '';
        $confidence = 0;
        $reasonParts = [];
        if ($primaryTeam && ($teamScores[$primaryTeam] ?? 0) >= 20) {
            $route = $primaryTeam;
            $confidence = min(98, 65 + (int)($teamScores[$primaryTeam] ?? 0));
            $reasonParts[] = "explicit_team={$primaryTeam}";
        } elseif ($primaryPlayer) {
            $clubMap = self::playerClubMap();
            $mappedClub = $clubMap[mb_strtolower($primaryPlayer)] ?? '';
            if ($mappedClub && !$hasWorldCup) {
                $route = $mappedClub;
                $confidence = min(92, 50 + (int)($playerScores[$primaryPlayer] ?? 0));
                $reasonParts[] = "primary_player={$primaryPlayer}";
            } elseif ($mappedClub && preg_match('/\b(mls|major league soccer|inter miami|lafc|atlanta united|chicago fire|fc cincinnati|real salt lake|d\.c\. united)\b/i', $full)) {
                $route = $mappedClub;
                $confidence = min(88, 45 + (int)($playerScores[$primaryPlayer] ?? 0));
                $reasonParts[] = "primary_player_mls_context={$primaryPlayer}";
            } else {
                $route = 'World Cup 2026';
                $confidence = $hasWorldCup ? 88 : 70;
                $reasonParts[] = "primary_player_international={$primaryPlayer}";
            }
        } elseif ($primaryNation || $hasWorldCup) {
            $route = 'World Cup 2026';
            $confidence = $primaryNation ? 86 : 72;
            if ($primaryNation) $reasonParts[] = "national_team={$primaryNation}";
        }

        if ($players) $reasonParts[] = 'players=' . implode(',', array_slice(array_keys($playerScores), 0, 4));
        if ($teams) $reasonParts[] = 'teams=' . implode(',', array_slice(array_keys($teamScores), 0, 3));
        return [
            'type'=>$type,
            'players'=>array_values(array_unique($players)),
            'teams'=>array_values(array_unique($teams)),
            'nations'=>array_keys($nationScores),
            'primary_player'=>$primaryPlayer,
            'primary_team'=>$primaryTeam,
            'primary_nation'=>$primaryNation,
            'entity_scores'=>['players'=>$playerScores,'teams'=>$teamScores,'nations'=>$nationScores],
            'route'=>$route,
            'routing_confidence'=>$confidence,
            'reason'=>trim(implode(' ', $reasonParts)),
        ];
    }

    private static function hasHighValueSignal(array $item): bool {
        $intel = $item['intelligence'] ?? self::classify($item);
        $type = (string)($intel['type'] ?? '');
        if ($type === 'low-value info') return false;
        if (!empty($intel['players']) || !empty($intel['teams'])) return true;
        $text = ' ' . mb_strtolower(($item['title'] ?? '') . ' ' . ($item['summary'] ?? '')) . ' ';
        if (preg_match('/\b(major league soccer|\bmls\b|usmnt|canada soccer|world cup 2026|fifa world cup|golden boot|round of 16|knockout|qualif(?:y|ies|ied)|eliminated|advance|goal|scores?|signed|signing|transfer|injury|suspension|coach|stadium|expansion)\b/i', $text)) return true;
        return false;
    }

    private static function fetchRss(string $url, string $sourceName, int $lookbackHours): array {
        $xml = self::httpGet($url, 1000000);
        if ($xml === '') return [];
        libxml_use_internal_errors(true);
        $sx = simplexml_load_string($xml);
        if (!$sx) return [];
        $items = [];
        $cutoff = time() - ($lookbackHours * 3600);
        foreach ($sx->channel->item ?? [] as $entry) {
            $rawTitle = trim(html_entity_decode((string)$entry->title, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $link = trim((string)$entry->link);
            $pub = strtotime((string)$entry->pubDate) ?: time();
            if ($pub < $cutoff) continue;
            $source = $sourceName;
            if (isset($entry->source)) $source = self::cleanSourceName(trim((string)$entry->source) ?: $sourceName);
            $descHtml = html_entity_decode((string)$entry->description, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $desc = trim(strip_tags($descHtml));
            $media = $entry->children('media', true);
            $image = '';
            if (isset($media->content)) {
                $attrs = $media->content->attributes();
                $image = (string)($attrs['url'] ?? '');
            }
            if (!$image && preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $descHtml, $m)) $image = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (!$image && isset($entry->enclosure)) {
                $attrs = $entry->enclosure->attributes();
                $type = (string)($attrs['type'] ?? '');
                if (str_starts_with($type, 'image/')) $image = (string)($attrs['url'] ?? '');
            }
            if ($rawTitle && $link) {
                $items[] = [
                    'title' => self::cleanTitle($rawTitle),
                    'url' => $link,
                    'source_name' => $source,
                    'summary' => mb_substr($desc, 0, 900),
                    'published_at' => date('Y-m-d H:i:s', $pub),
                    'image_url' => self::isUsableArticleImage($image) ? $image : '',
                    'video_url' => '',
                ];
            }
        }
        return $items;
    }

    private static function httpGet(string $url, int $maxBytes = 300000): string {
        // v4.1.1: use a normal browser user agent and retry once with a Google referer.
        // Some publishers, including Sportskeeda, return incomplete/blocked HTML to obvious bot UAs,
        // which prevents otherwise valid og:image tags from being discovered.
        $attempts = [
            [
                'ua' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36',
                'referer' => '',
            ],
            [
                'ua' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15',
                'referer' => 'https://www.google.com/',
            ],
        ];
        foreach ($attempts as $attempt) {
            $ch = curl_init($url);
            $data = '';
            $headers = [
                'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
                'Accept-Language: en-US,en;q=0.9',
                'Cache-Control: no-cache',
                'Pragma: no-cache',
                'Upgrade-Insecure-Requests: 1',
            ];
            if (!empty($attempt['referer'])) $headers[] = 'Referer: ' . $attempt['referer'];
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 8,
                CURLOPT_TIMEOUT => 18,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_USERAGENT => $attempt['ua'],
                CURLOPT_ENCODING => '',
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_WRITEFUNCTION => function($ch, $chunk) use (&$data, $maxBytes) {
                    if (strlen($data) >= $maxBytes) return 0;
                    $remaining = $maxBytes - strlen($data);
                    $data .= substr($chunk, 0, $remaining);
                    return strlen($chunk);
                }
            ]);
            curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if ($status >= 200 && $status < 400 && is_string($data) && trim($data) !== '') return $data;
        }
        return '';
    }

    private static function score(array $item): int {
        $text = ' ' . mb_strtolower(($item['title'] ?? '') . ' ' . ($item['summary'] ?? '')) . ' ';
        $intel = $item['intelligence'] ?? self::classify($item);
        $score = 1;

        foreach (self::teamAliases() as $team => $aliases) {
            foreach ($aliases as $alias) {
                if ($alias && str_contains($text, ' ' . mb_strtolower($alias) . ' ')) { $score += 7; break; }
            }
        }
        foreach ((array)($intel['players'] ?? []) as $player) $score += 9;

        $featuredBoosts = [
            'lionel messi'=>12, 'cristiano ronaldo'=>11, 'neymar'=>11, 'robert lewandowski'=>10,
            'christian pulisic'=>9, 'alphonso davies'=>9, 'luis suarez'=>8, 'sergio busquets'=>7,
            'denis bouanga'=>8, 'evander'=>8, 'christian benteke'=>8, 'diego luna'=>8, 'cavan sullivan'=>8,
            'stephen eustaquio'=>8, 'miguel almiron'=>8, 'koke'=>8, 'riqui puig'=>7, 'hany mukhtar'=>7,
        ];
        foreach ($featuredBoosts as $needle=>$pts) if (str_contains($text, $needle)) $score += $pts;

        $boosts = [
            'major league soccer'=>6, ' mls '=>6, 'mls cup'=>6, 'supporters shield'=>5,
            'usmnt'=>7, 'u.s. men'=>7, 'united states men'=>7, 'canada soccer'=>7, 'canmnt'=>7, 'world cup 2026'=>6,
            'signs'=>10, 'signed'=>10, 'signing'=>10, 'transfer'=>9, 'trade'=>9, 'loan'=>7, 'contract'=>8, 'extension'=>8,
            'joins'=>9, 'move to'=>8, 'linked with'=>7, 'talks'=>5, 'pulls out'=>8,
            'injury'=>10, 'injured'=>10, 'ruled out'=>10, 'suspended'=>10, 'suspension'=>10,
            'coach'=>7, 'manager'=>5, 'fired'=>10, 'part ways'=>9, 'hired'=>9, 'appoint'=>8,
            'stadium'=>7, 'expansion'=>8, 'ownership'=>5, 'academy'=>4,
            'defeats'=>7, 'beats'=>7, 'draw'=>4, 'win'=>5, 'loss'=>5, 'eliminated'=>8, 'advances'=>8, 'qualifies'=>8,
            'highlights'=>5, 'goal'=>7, 'scored'=>8, 'brace'=>9, 'hat trick'=>10, 'assist'=>6,
            'record'=>8, 'milestone'=>8, 'golden boot'=>9, 'player of the match'=>8, 'award'=>7,
            'roster'=>6, 'designated player'=>9, 'dp signing'=>9, 'playoff'=>5, 'standings'=>3,
        ];
        foreach ($boosts as $needle=>$pts) if (str_contains($text, mb_strtolower($needle))) $score += $pts;

        if (preg_match('/\b(rumou?r|could|prediction|mock|odds|betting)\b/i', $text)) $score -= 4;
        if (preg_match('/\b(power rankings?|rankings?)\b/i', $text) && empty($intel['players']) && empty($intel['teams'])) $score -= 5;
        if (preg_match('/\b(streaming|subscription|free trial|viewing options|watch options|tv schedule|how to watch|ticket prices|tickets|merchandise|where to watch|affordable|travel guide)\b/i', $text)) $score -= 14;
        if (preg_match('/\b(key updates|key takeaways|what to know|preview)\b/i', $text) && empty($intel['players'])) $score -= 4;
        if (!self::hasHighValueSignal($item)) $score -= 8;
        return max(0, min(40, $score));
    }

    public static function alreadyUsed(string $url, string $title, string $storyFingerprint = ''): bool {
        $canonical = self::canonicalUrl($url);
        $hash = sha1($canonical);
        $stmt = db()->prepare("SELECT id FROM news_topic_sources WHERE (source_url_hash=? OR source_url=?) AND status IN ('draft','approval_queue','posted','hidden_posted') LIMIT 1");
        $stmt->execute([$hash, $canonical]);
        if ($stmt->fetch()) return true;

        $storyFingerprint = trim($storyFingerprint);
        if ($storyFingerprint !== '') {
            try {
                $stmt = db()->prepare("SELECT id FROM news_topic_sources WHERE story_fingerprint=? AND status IN ('draft','approval_queue','posted','hidden_posted') LIMIT 1");
                $stmt->execute([$storyFingerprint]);
                if ($stmt->fetch()) return true;
            } catch (Throwable $e) {}
            try {
                $stmt = db()->prepare('SELECT id FROM topic_drafts WHERE seed_keyword LIKE ? LIMIT 1');
                $stmt->execute(['%NEWSKEY:' . $storyFingerprint . '%']);
                if ($stmt->fetch()) return true;
            } catch (Throwable $e) {}
        }

        $key = self::titleKey($title);
        $stmt = db()->prepare("SELECT id FROM news_topic_sources WHERE LOWER(REPLACE(REPLACE(REPLACE(headline,'-',' '),':',' '),'|',' ')) LIKE ? AND status IN ('draft','approval_queue','posted','hidden_posted') LIMIT 1");
        $stmt->execute(['%' . mb_substr($key, 0, 80) . '%']);
        if ($stmt->fetch()) return true;
        $stmt = db()->prepare('SELECT id FROM topic_drafts WHERE seed_keyword LIKE ? OR title=? LIMIT 1');
        $stmt->execute(['NEWS:%' . mb_substr($title, 0, 80) . '%', $title]);
        return (bool)$stmt->fetch();
    }

    public static function mark(array $item, string $status, ?int $draftId = null, string $remoteTopicId = '', string $error = ''): void {
        self::ensureTablesAndSettings();
        $url = self::canonicalUrl((string)$item['url']);
        $storyFingerprint = (string)($item['story_fingerprint'] ?? self::storyFingerprint($item));
        $stmt = db()->prepare('INSERT INTO news_topic_sources (source_url_hash,source_url,source_name,headline,published_at,image_url,video_url,score,draft_id,remote_topic_id,status,error_message,story_fingerprint) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE draft_id=VALUES(draft_id), remote_topic_id=VALUES(remote_topic_id), status=VALUES(status), error_message=VALUES(error_message), story_fingerprint=VALUES(story_fingerprint), updated_at=CURRENT_TIMESTAMP');
        $stmt->execute([
            sha1($url), $url, (string)($item['source_name'] ?? ''), mb_substr((string)$item['title'],0,500),
            !empty($item['published_at']) ? (string)$item['published_at'] : null, (string)($item['image_url'] ?? ''), (string)($item['video_url'] ?? ''),
            (int)($item['score'] ?? 0), $draftId, $remoteTopicId, $status, $error, $storyFingerprint
        ]);
    }

    public static function resolveArticleUrl(string $url, string $sourceName = '', string $title = ''): string {
        self::$lastResolveDebug = '';
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '') return '';
        if (!str_contains($url, 'news.google.com')) {
            self::$lastResolveDebug = 'Publisher resolver: URL is already publisher/direct.';
            return self::canonicalUrl($url);
        }
        self::$lastResolveDebug = 'Publisher resolver original_google_url=' . mb_substr($url, 0, 220);

        // v3.9: Google News intermediate pages contain many unrelated Google asset URLs
        // such as fonts.googleapis.com. Only accept real publisher article URLs.
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 16,
            CURLOPT_CONNECTTIMEOUT => 7,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; MLSForums Topic Generator/4.1.0; +https://mlsforums.com)',
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => [
                'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language: en-US,en;q=0.9',
                'Cache-Control: no-cache',
            ],
        ]);
        $html = curl_exec($ch);
        $final = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);
        if ($final && !str_contains($final, 'news.google.com') && self::looksLikePublisherArticleUrl($final, $sourceName, $title)) {
            self::$lastResolveDebug .= "\n" . 'Publisher resolver method=curl_redirect url=' . mb_substr($final, 0, 220);
            return self::canonicalUrl($final);
        }

        // v4.1.1: some Google News RSS article URLs no longer redirect cleanly with cURL.
        // Use Google's batchexecute article decoder as a fallback so publisher pages like ESPN can be reached
        // and their real og:image tags can be used instead of dropping images entirely.
        $decodedUrl = self::decodeGoogleNewsArticleUrl($url, $sourceName, $title);
        if ($decodedUrl !== '') {
            self::$lastResolveDebug .= "\n" . 'Publisher resolver method=google_decode url=' . mb_substr($decodedUrl, 0, 220);
            return self::canonicalUrl($decodedUrl);
        }

        if (is_string($html) && $html !== '') {
            $decoded = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $candidates = [];

            // 1) Encoded URL parameters sometimes contain the real publisher URL.
            if (preg_match_all('/[?&](?:url|u)=([^&"\'<>]+)/i', $decoded, $m)) {
                foreach ($m[1] as $encoded) $candidates[] = rawurldecode($encoded);
            }

            // 2) Plain publisher URLs embedded in the intermediate page.
            if (preg_match_all("#https?://[^\s\"'<>\\]+#i", $decoded, $m)) {
                foreach ($m[0] as $candidate) $candidates[] = $candidate;
            }

            // 3) Some Google pages escape slashes.
            if (preg_match_all("#https?:\\/\\/[^\s\"'<>]+#i", $decoded, $m)) {
                foreach ($m[0] as $candidate) $candidates[] = str_replace('\\/', '/', $candidate);
            }

            // Prefer candidate matching the RSS publisher name first.
            $ranked = [];
            foreach ($candidates as $candidate) {
                $candidate = trim($candidate, " \t\n\r\0\x0B\"'<>),.;");
                $candidate = preg_replace('/\\\\u003d/i', '=', $candidate);
                $candidate = preg_replace('/\\\\u0026/i', '&', $candidate);
                $candidate = html_entity_decode($candidate, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (!self::looksLikePublisherArticleUrl($candidate, $sourceName, $title)) continue;
                $rank = self::publisherUrlRank($candidate, $sourceName, $title);
                $ranked[$candidate] = max($ranked[$candidate] ?? 0, $rank);
            }
            if ($ranked) {
                arsort($ranked);
                $winner = (string)array_key_first($ranked);
                self::$lastResolveDebug .= "\n" . 'Publisher resolver method=google_html_candidate url=' . mb_substr($winner, 0, 220);
                return self::canonicalUrl($winner);
            }
        }
        // v4.1.1 publisher-first fallback: when Google News RSS article IDs cannot be decoded,
        // search by headline + publisher and use the best matching publisher URL.
        $searchedUrl = self::searchPublisherArticleUrl($title, $sourceName);
        if ($searchedUrl !== '') return self::canonicalUrl($searchedUrl);

        self::$lastResolveDebug = trim(self::$lastResolveDebug . "\n" . 'Publisher resolver failed; keeping Google News URL.');
        return self::canonicalUrl($url);
    }

    private static function searchPublisherArticleUrl(string $title, string $sourceName = ''): string {
        $cleanTitle = trim(self::cleanTitle($title));
        $cleanSource = trim(self::cleanSourceName($sourceName));
        if ($cleanTitle === '') return '';

        $queries = [];
        if ($cleanSource !== '' && !preg_match('/^google news/i', $cleanSource)) {
            $queries[] = '"' . $cleanTitle . '" ' . $cleanSource;
            $queries[] = $cleanTitle . ' ' . $cleanSource;
        }
        $queries[] = '"' . $cleanTitle . '" soccer';
        $queries[] = $cleanTitle . ' soccer';

        $debugLines = [];
        $ranked = [];
        foreach (array_values(array_unique($queries)) as $query) {
            $debugLines[] = 'Publisher resolver search_query=' . mb_substr($query, 0, 180);
            foreach (self::searchPublisherArticleCandidates($query) as $candidate) {
                if (!self::looksLikePublisherArticleUrl($candidate, $sourceName, $title)) continue;
                $rank = self::publisherUrlRank($candidate, $sourceName, $title);
                $rank += self::titleUrlSimilarityRank($candidate, $title);
                $ranked[$candidate] = max($ranked[$candidate] ?? -1000, $rank);
                $debugLines[] = 'Publisher resolver candidate rank=' . $rank . ' url=' . mb_substr($candidate, 0, 220);
            }
            if ($ranked) break;
        }
        if (!$ranked) {
            self::$lastResolveDebug .= "\n" . implode("\n", array_slice($debugLines, 0, 12));
            self::$lastResolveDebug .= "\n" . 'Publisher resolver search_result=none';
            return '';
        }
        arsort($ranked);
        $winner = (string)array_key_first($ranked);
        self::$lastResolveDebug .= "\n" . implode("\n", array_slice($debugLines, 0, 12));
        self::$lastResolveDebug .= "\n" . 'Publisher resolver method=search winner_rank=' . (int)$ranked[$winner] . ' url=' . mb_substr($winner, 0, 240);
        return $winner;
    }

    private static function searchPublisherArticleCandidates(string $query): array {
        $candidates = [];
        $searchUrls = [
            'https://duckduckgo.com/html/?q=' . rawurlencode($query),
            'https://www.bing.com/search?q=' . rawurlencode($query),
        ];
        foreach ($searchUrls as $searchUrl) {
            $html = self::httpGet($searchUrl, 1200000);
            if ($html === '') continue;
            $decoded = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $decoded = str_replace(['\/', '\u002F', '\u002f', '\u003A', '\u003a', '\u0026'], ['/','/','/',':',':','&'], $decoded);

            if (preg_match_all('/<a\b[^>]+href=["\']([^"\']+)["\']/i', $decoded, $links)) {
                foreach ($links[1] as $href) {
                    $href = trim((string)$href);
                    if ($href === '') continue;
                    if (str_starts_with($href, '//')) $href = 'https:' . $href;
                    if (str_starts_with($href, '/l/?') || str_contains($href, 'uddg=')) {
                        $parts = parse_url($href);
                        parse_str((string)($parts['query'] ?? ''), $q);
                        if (!empty($q['uddg'])) $href = (string)$q['uddg'];
                    }
                    if (str_contains($href, 'bing.com/ck/a')) {
                        $parts = parse_url($href);
                        parse_str((string)($parts['query'] ?? ''), $q);
                        foreach (['u','url'] as $key) {
                            if (!empty($q[$key])) {
                                $val = (string)$q[$key];
                                if (str_starts_with($val, 'a1')) $val = substr($val, 2);
                                $maybe = base64_decode(strtr($val, '-_', '+/'), true);
                                $href = is_string($maybe) && str_starts_with($maybe, 'http') ? $maybe : $val;
                            }
                        }
                    }
                    $href = html_entity_decode(rawurldecode($href), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    if (preg_match('#^https?://#i', $href)) $candidates[] = $href;
                }
            }
            if (preg_match_all('#https?://[^\s"\'<>]+#i', $decoded, $urls)) {
                foreach ($urls[0] as $u) $candidates[] = trim((string)$u, " \t\n\r\0\x0B\"'<>),.;");
            }
            if ($candidates) break;
        }
        return array_values(array_unique(array_slice($candidates, 0, 80)));
    }

    private static function titleUrlSimilarityRank(string $candidate, string $title): int {
        $titleWords = self::importantTitleWords($title);
        if (!$titleWords) return 0;
        $urlText = strtolower(rawurldecode((string)(parse_url($candidate, PHP_URL_PATH) ?: '') . ' ' . (string)(parse_url($candidate, PHP_URL_HOST) ?: '')));
        $score = 0;
        foreach ($titleWords as $word) {
            if (strlen($word) >= 4 && str_contains($urlText, $word)) $score += 6;
        }
        return min($score, 54);
    }

    private static function importantTitleWords(string $title): array {
        $title = strtolower(self::cleanTitle($title));
        $words = preg_split('/[^a-z0-9]+/', $title) ?: [];
        $stop = array_flip(['the','and','for','with','from','that','this','what','means','after','ahead','amid','into','over','under','than','they','their','about','will','world','cup','fifa','soccer','football','news','says','said']);
        $out = [];
        foreach ($words as $word) {
            if ($word === '' || isset($stop[$word]) || strlen($word) < 4) continue;
            $out[] = $word;
        }
        return array_values(array_unique(array_slice($out, 0, 10)));
    }

    private static function looksLikePublisherArticleUrl(string $candidate, string $sourceName = '', string $title = ''): bool {
        $candidate = trim(html_entity_decode($candidate, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($candidate === '' || !filter_var($candidate, FILTER_VALIDATE_URL)) return false;
        $host = strtolower((string)(parse_url($candidate, PHP_URL_HOST) ?: ''));
        $path = strtolower((string)(parse_url($candidate, PHP_URL_PATH) ?: ''));
        if ($host === '') return false;

        $blocked = [
            'google.com','news.google.com','googleusercontent.com','gstatic.com','googleapis.com','fonts.googleapis.com','fonts.gstatic.com',
            'doubleclick.net','googletagmanager.com','google-analytics.com','youtube.com','youtu.be','schema.org','w3.org','facebook.com','twitter.com','x.com','angular.dev','angular.io','react.dev','vuejs.org','nodejs.org','npmjs.com','github.com'
        ];
        foreach ($blocked as $bad) {
            if ($host === $bad || str_ends_with($host, '.' . $bad) || str_contains($host, $bad)) return false;
        }
        if (preg_match('/\.(?:css|js|mjs|json|xml|png|jpe?g|webp|gif|svg|ico|woff2?|ttf|eot|mp4|webm|pdf)(?:\?|$)/i', $path)) return false;
        if (preg_match('#/(?:static|assets|asset|css|js|fonts?|images?|img|wp-content/uploads)(?:/|$)#i', $path)) return false;
        if (preg_match('/\b(?:privacy|terms|cookie|login|signin|subscribe|newsletter|advertise|about|contact|license|licenses|legal|developer|docs|documentation|api)\b/i', $candidate)) return false;
        return true;
    }

    private static function decodeGoogleNewsArticleUrl(string $url, string $sourceName = '', string $title = ''): string {
        if (!preg_match('#news\.google\.com/(?:rss/)?articles/([^?/#]+)#i', $url, $m)) return '';
        $articleId = rawurldecode($m[1]);
        if ($articleId === '') return '';

        // v4.1.1: first try direct base64/protobuf extraction. Older Google News IDs embed
        // the publisher URL directly. Newer CBMi IDs usually do not, but this is cheap and safe.
        $directDecoded = self::decodeGoogleNewsBase64ArticleId($articleId, $sourceName, $title);
        if ($directDecoded !== '') return $directDecoded;

        // v4.1.1: newer Google News RSS URLs require a signature + timestamp from the article
        // landing page. v4.1.1 called batchexecute without these values, so CBMi links often stayed
        // unresolved and downstream og:image extraction never reached the publisher page.
        $meta = self::fetchGoogleNewsArticleMeta($articleId, $url);
        $decodedUrl = self::decodeGoogleNewsArticleUrlViaBatch($articleId, $meta['signature'] ?? '', $meta['timestamp'] ?? '', $sourceName, $title);
        if ($decodedUrl !== '') return $decodedUrl;

        // Keep the older unsigned fallback for any Google variants that still accept it.
        $decodedUrl = self::decodeGoogleNewsArticleUrlViaBatch($articleId, '', '', $sourceName, $title);
        if ($decodedUrl !== '') return $decodedUrl;

        return '';
    }

    private static function decodeGoogleNewsBase64ArticleId(string $articleId, string $sourceName = '', string $title = ''): string {
        $b64 = strtr($articleId, '-_', '+/');
        $pad = strlen($b64) % 4;
        if ($pad) $b64 .= str_repeat('=', 4 - $pad);
        $bytes = base64_decode($b64, true);
        if (!is_string($bytes) || $bytes === '') return '';
        if (preg_match_all('#https?://[^\x00\s"\'<>\\]+#i', $bytes, $m)) {
            $ranked = [];
            foreach ($m[0] as $candidate) {
                $candidate = trim($candidate, " \t\n\r\0\x0B\"'<>),.;");
                if (!self::looksLikePublisherArticleUrl($candidate, $sourceName, $title)) continue;
                $ranked[$candidate] = max($ranked[$candidate] ?? 0, self::publisherUrlRank($candidate, $sourceName, $title));
            }
            if ($ranked) { arsort($ranked); return self::canonicalUrl((string)array_key_first($ranked)); }
        }
        return '';
    }

    private static function fetchGoogleNewsArticleMeta(string $articleId, string $originalUrl): array {
        $articlePage = 'https://news.google.com/articles/' . rawurlencode($articleId) . '?hl=en-US&gl=US&ceid=US:en';
        $html = self::httpGet($articlePage, 700000);
        if ($html === '') $html = self::httpGet($originalUrl, 700000);
        if ($html === '') return [];
        $decoded = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $meta = [];
        if (preg_match('/data-n-a-sg=["\']([^"\']+)["\']/i', $decoded, $m)) $meta['signature'] = $m[1];
        if (preg_match('/data-n-a-ts=["\']([^"\']+)["\']/i', $decoded, $m)) $meta['timestamp'] = $m[1];
        if (preg_match('/data-n-a-id=["\']([^"\']+)["\']/i', $decoded, $m) && !empty($m[1])) $meta['id'] = $m[1];
        return $meta;
    }

    private static function decodeGoogleNewsArticleUrlViaBatch(string $articleId, string $signature, string $timestamp, string $sourceName = '', string $title = ''): string {
        $locale = 'en-US';
        $region = 'US';
        $request = [
            'garturlreq',
            [
                [$locale, $region, ['FINANCE_TOP_INDICES','WEB_TEST_1_0_0'], null, null, 1, 1, 'US:en', null, 180, null, null, null, null, null, 0, null, null, [1608992183, 723341000]],
                $locale,
                $region,
                1,
                [2,3,4,8],
                1,
                0,
                '655000234',
                0,
                0,
                null,
                0
            ],
            $articleId
        ];
        if ($timestamp !== '' && $signature !== '') {
            $request[] = (int)$timestamp;
            $request[] = $signature;
        }
        $rpcPayload = json_encode($request, JSON_UNESCAPED_SLASHES);
        if (!is_string($rpcPayload) || $rpcPayload === '') return '';
        $fReq = json_encode([[['Fbv4je', $rpcPayload, null, 'generic']]], JSON_UNESCAPED_SLASHES);
        if (!is_string($fReq) || $fReq === '') return '';

        $endpoint = 'https://news.google.com/_/DotsSplashUi/data/batchexecute?rpcids=Fbv4je';
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => 'f.req=' . rawurlencode($fReq),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => 16,
            CURLOPT_CONNECTTIMEOUT => 7,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36',
            CURLOPT_ENCODING => '',
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/x-www-form-urlencoded;charset=UTF-8',
                'Accept: */*',
                'Accept-Language: en-US,en;q=0.9',
                'Origin: https://news.google.com',
                'Referer: https://news.google.com/',
                'X-Same-Domain: 1',
            ],
        ]);
        $response = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (!is_string($response) || $response === '' || $status < 200 || $status >= 400) return '';

        $decoded = stripcslashes(html_entity_decode($response, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $candidates = [];
        if (preg_match_all('#https?://[^\s"\'<>\\]+#i', $decoded, $matches)) {
            foreach ($matches[0] as $candidate) {
                $candidate = trim($candidate, " \t\n\r\0\x0B\"'<>),.;");
                $candidate = str_replace(['\\u003d','\\u0026'], ['=','&'], $candidate);
                $candidate = html_entity_decode($candidate, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (!self::looksLikePublisherArticleUrl($candidate, $sourceName, $title)) continue;
                $rank = self::publisherUrlRank($candidate, $sourceName, $title);
                $candidates[$candidate] = max($candidates[$candidate] ?? 0, $rank);
            }
        }
        if (!$candidates) return '';
        arsort($candidates);
        return (string)array_key_first($candidates);
    }

    private static function publisherUrlRank(string $candidate, string $sourceName = '', string $title = ''): int {
        $host = strtolower((string)(parse_url($candidate, PHP_URL_HOST) ?: ''));
        $path = strtolower((string)(parse_url($candidate, PHP_URL_PATH) ?: ''));
        $rank = 10;
        if (preg_match('#/(?:news|soccer|mls|sports|football|world-cup|fifa|canmnt|usmnt|article|story|202\d/)#i', $path)) $rank += 25;
        if (preg_match('#/\d{4}/\d{2}/#', $path)) $rank += 15;
        $sourceSlug = preg_replace('/[^a-z0-9]+/', '', strtolower($sourceName));
        $hostSlug = preg_replace('/[^a-z0-9]+/', '', $host);
        if ($sourceSlug && (str_contains($hostSlug, $sourceSlug) || str_contains($sourceSlug, preg_replace('/^(www|m)/', '', $hostSlug)))) $rank += 40;
        foreach (['nypost','cbssports','espn','yahoo','foxsports','mlssoccer','goal','usatoday','reuters','apnews','canadiansoccerdaily','sportsillustrated','talksport'] as $trusted) {
            if (str_contains($host, $trusted)) $rank += 20;
        }
        return $rank;
    }

    public static function isUsableArticleImage(string $url): bool {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url)) return false;
        $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?: ''));
        $path = strtolower((string)(parse_url($url, PHP_URL_PATH) ?: ''));
        $query = strtolower((string)(parse_url($url, PHP_URL_QUERY) ?: ''));

        // Never use search-engine thumbnails, framework docs images, icons, logos, or placeholder assets.
        $blockedHosts = [
            'googleusercontent.com','gstatic.com','google.com','news.google.com',
            'angular.dev','angular.io','react.dev','vuejs.org','nodejs.org','npmjs.com','github.com','githubusercontent.com',
            'schema.org','w3.org','jsdelivr.net','unpkg.com','bootstrapcdn.com','fontawesome.com'
        ];
        foreach ($blockedHosts as $blocked) {
            if ($host === $blocked || str_ends_with($host, '.' . $blocked)) return false;
        }
        if (preg_match('#/(favicon|apple-touch-icon|sprite|placeholder|default|avatar|brand|icon)[^/]*\.(png|jpg|jpeg|webp|gif|svg)(\?|$)#i', $url)) return false;
        if (preg_match('#/(?:license|privacy|terms|legal|docs?|api|guide|reference)(?:/|$)#i', $path)) return false;
        if (preg_match('#\.(svg|ico)(\?|$)#i', $path)) return false;
        if (preg_match('#/(?:css|js|fonts?|icons?)/#i', $path) && !preg_match('#/(uploads?|media|images?|image|photo|photos|article|story|news|sports|soccer|mls|world-cup|fifa|cdn-cgi/image)/#i', $path . ' ' . $query)) return false;

        // Accept normal raster images and common publisher image proxies such as ESPN combiner/i?img=...
        if (preg_match('/\.(jpe?g|png|webp)(\?|$)/i', $path)) return true;
        if (preg_match('#/(?:combiner|image|photo|photos|media|img|cdn-cgi/image)/#i', $path)) return true;
        if (preg_match('/(?:img|image|url|photo)=[^&]+(?:jpg|jpeg|png|webp)/i', $query)) return true;
        return false;
    }

    private static function imageMatchesArticleSource(string $imageUrl, string $articleUrl, string $sourceName = ''): bool {
        if (!self::isUsableArticleImage($imageUrl)) return false;
        return self::imageCandidateRank($imageUrl, $articleUrl, $sourceName, 'validation') > 0;
    }

    private static function imageCandidateRank(string $imageUrl, string $articleUrl, string $sourceName = '', string $kind = 'generic'): int {
        if (!self::isUsableArticleImage($imageUrl)) return -1000;
        $imgHost = strtolower((string)(parse_url($imageUrl, PHP_URL_HOST) ?: ''));
        $articleHost = strtolower((string)(parse_url($articleUrl, PHP_URL_HOST) ?: ''));
        $path = strtolower((string)(parse_url($imageUrl, PHP_URL_PATH) ?: ''));
        $query = strtolower((string)(parse_url($imageUrl, PHP_URL_QUERY) ?: ''));
        if ($imgHost === '') return -1000;

        $rank = match ($kind) {
            'og' => 120,
            'twitter' => 110,
            'jsonld' => 95,
            'image_src' => 85,
            'itemprop' => 80,
            'srcset' => 65,
            'img' => 45,
            default => 25,
        };

        $imgRoot = self::rootDomain($imgHost);
        $articleRoot = self::rootDomain($articleHost);
        if ($imgRoot !== '' && $articleRoot !== '' && $imgRoot === $articleRoot) $rank += 70;

        $sourceSlug = preg_replace('/[^a-z0-9]+/', '', strtolower($sourceName));
        $imgSlug = preg_replace('/[^a-z0-9]+/', '', $imgHost);
        if ($sourceSlug && $imgSlug && (str_contains($imgSlug, $sourceSlug) || str_contains($sourceSlug, $imgSlug))) $rank += 40;

        // Trusted sports/news image CDNs. These often differ from the article domain but are legitimate article images.
        $trustedCdnNeedles = [
            'espncdn','mlssoccer','ussoccer','canadasoccer','fifa','foxsports','yahoo','yimg','apnews','apnewsroom','reuters',
            'cbssports','usatoday','gannett','goal','sportsillustrated','nypost','nypost.com','postimg','nyt.com','washingtonpost',
            'brightspotcdn','cloudfront.net','akamaihd.net','akamaized.net','vox-cdn','nbcsports','turner','bleacherreport','gettyimages',
            'imagn','prosoccerwire','theathletic','paramount','sportingnews','talksport','cdninstagram','twimg','sanity.io','cdn.sanity.io','sportskeeda'
        ];
        foreach ($trustedCdnNeedles as $needle) {
            if (str_contains($imgHost, $needle)) { $rank += 35; break; }
        }

        if (preg_match('#/(photo|photos|image|images|img|media|uploads?|article|story|news|sports|soccer|mls|world-cup|fifa)/#i', $path . '/' . $query)) $rank += 20;
        if (preg_match('/(?:1200|1296|1280|1024|800|768|720|16-9|16_9|x729|x720|x675|x450)/i', $imageUrl)) $rank += 15;
        if (preg_match('#/(logo|logos|favicon|avatar|icon|placeholder|default|sprite|brand)[^/]*\.(png|jpg|jpeg|webp|gif|svg)(\?|$)#i', $imageUrl)) $rank -= 250;
        if (preg_match('#/(?:assets|static)/(?:logo|brand|icons?|images?)/#i', $path) && !preg_match('#/(article|story|news|sports|photo|media)/#i', $path)) $rank -= 160;

        return $rank;
    }

    private static function rootDomain(string $host): string {
        $host = strtolower(preg_replace('/^www\./', '', $host));
        $parts = array_values(array_filter(explode('.', $host)));
        $n = count($parts);
        if ($n < 2) return $host;
        $twoPartTlds = ['co.uk','com.au','com.br','com.mx','co.nz','com.tr'];
        $last2 = $parts[$n-2] . '.' . $parts[$n-1];
        if ($n >= 3 && in_array($last2, $twoPartTlds, true)) return $parts[$n-3] . '.' . $last2;
        return $last2;
    }

    public static function findOgImage(string $url, string $sourceName = '', string $title = ''): string {
        self::$lastImageDebug = '';
        $originalUrl = $url;
        $resolved = self::resolveArticleUrl($url, $sourceName, $title);
        $lines = [];
        $lines[] = 'Image resolver original_url=' . mb_substr($originalUrl, 0, 220);
        $resolveDebug = self::lastResolveDebugSummary();
        if ($resolveDebug !== '') $lines[] = 'Publisher URL diagnostics:
' . $resolveDebug;
        $lines[] = 'Image resolver resolved_url=' . mb_substr($resolved, 0, 220);
        if ($resolved === '' || str_contains($resolved, 'news.google.com')) {
            $lines[] = 'Image resolver stopped: unresolved Google News URL or empty URL.';
            self::$lastImageDebug = implode("\n", $lines);
            return '';
        }

        $html = self::httpGet($resolved, 2200000);
        $lines[] = 'Image resolver html_bytes=' . strlen($html);
        if ($html === '') {
            $lines[] = 'Image resolver stopped: empty article HTML.';
            self::$lastImageDebug = implode("\n", $lines);
            return '';
        }

        $candidates = [];
        $candidateInfo = [];
        $add = function(string $candidate, string $kind) use (&$candidates, &$candidateInfo, $resolved, $sourceName): void {
            $img = self::normalizeMediaUrl($candidate, $resolved);
            if ($img === '') return;
            $rank = self::imageCandidateRank($img, $resolved, $sourceName, $kind);
            $valid = self::isUsableArticleImage($img) ? 'usable' : 'not_usable';
            $short = mb_substr($img, 0, 260);
            $candidateInfo[] = $kind . ' rank=' . $rank . ' ' . $valid . ' url=' . $short;
            if ($rank > 0) $candidates[$img] = max($candidates[$img] ?? -1000, $rank);
        };

        // 1) Direct HTML meta tags. Handles double quotes, single quotes, and reversed attribute order.
        if (preg_match_all('/<meta\b[^>]*>/i', $html, $metaTags)) {
            foreach ($metaTags[0] as $tag) {
                $attrs = self::htmlTagAttributes($tag);
                $name = strtolower((string)($attrs['property'] ?? $attrs['name'] ?? ''));
                $content = (string)($attrs['content'] ?? '');
                if ($content === '') continue;
                if (in_array($name, ['og:image','og:image:url','og:image:secure_url'], true)) $add($content, 'og');
                if (in_array($name, ['twitter:image','twitter:image:src'], true)) $add($content, 'twitter');
                if ($name === 'image' || strtolower((string)($attrs['itemprop'] ?? '')) === 'image') $add($content, 'itemprop');
            }
        }

        // 2) Link rel image_src.
        if (preg_match_all('/<link\b[^>]*>/i', $html, $linkTags)) {
            foreach ($linkTags[0] as $tag) {
                $attrs = self::htmlTagAttributes($tag);
                $rel = strtolower((string)($attrs['rel'] ?? ''));
                if (str_contains($rel, 'image_src') && !empty($attrs['href'])) $add((string)$attrs['href'], 'image_src');
            }
        }

        // 3) JSON-LD blocks.
        if (preg_match_all('/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $blocks)) {
            foreach ($blocks[1] as $json) {
                $decoded = json_decode(trim(html_entity_decode($json, ENT_QUOTES | ENT_HTML5, 'UTF-8')), true);
                foreach (self::jsonLdImages($decoded) as $candidate) $add((string)$candidate, 'jsonld');
            }
        }

        // 4) Escaped JSON/state-data patterns used by Next/Sanity/React sites.
        $decodedHtml = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decodedHtml = str_replace(['\\/','\\u002F','\\u002f','\\u003A','\\u003a','\\u0026'], ['/','/','/',':',':','&'], $decodedHtml);
        $decodedHtml = stripcslashes($decodedHtml);
        $jsonImagePatterns = [
            '/["\'](?:og:image|og:image:url|og:image:secure_url|twitter:image|twitter:image:src|image|thumbnailUrl)["\']\s*[,=:]\s*["\'](https?:\/\/[^"\'<>\s]+?\.(?:jpe?g|png|webp)(?:\?[^"\'<>\s]*)?)["\']/i',
            '/["\']content["\']\s*[,=:]\s*["\'](https?:\/\/[^"\'<>\s]+?\.(?:jpe?g|png|webp)(?:\?[^"\'<>\s]*)?)["\']/i',
            '/https?:\/\/cdn\.sanity\.io\/images\/[^"\'<>\s]+?\.(?:jpe?g|png|webp)(?:\?[^"\'<>\s]*)?/i',
            '/https?:\/\/staticg\.sportskeeda\.com\/[^"\'<>\s]+?\.(?:jpe?g|png|webp)(?:\?[^"\'<>\s]*)?/i',
            '/https?:\/\/(?:a[0-9]\.)?espncdn\.com\/combiner\/i\?img=[^"\'<>\s]+/i',
        ];
        foreach ($jsonImagePatterns as $pattern) {
            if (preg_match_all($pattern, $decodedHtml, $matches)) {
                $vals = count($matches) > 1 ? $matches[1] : $matches[0];
                foreach ($vals as $candidate) $add((string)$candidate, 'state_json');
            }
        }

        // 5) Generic image URLs in article HTML/state data.
        if (preg_match_all('#https?://[^\s"\'<>]+(?:jpg|jpeg|png|webp)(?:\?[^\s"\'<>]*)?#i', $decodedHtml, $urlMatches)) {
            foreach (array_slice(array_unique($urlMatches[0]), 0, 80) as $candidate) $add((string)$candidate, 'generic');
        }

        // 6) Last resort: img/srcset attributes.
        if (preg_match_all('/<img\b[^>]*>/i', $html, $imgTags)) {
            foreach ($imgTags[0] as $tag) {
                $attrs = self::htmlTagAttributes($tag);
                foreach (['src','data-src','data-lazy-src','data-original'] as $key) {
                    if (!empty($attrs[$key])) $add((string)$attrs[$key], 'img');
                }
                foreach (['srcset','data-srcset'] as $key) {
                    if (empty($attrs[$key])) continue;
                    foreach (explode(',', (string)$attrs[$key]) as $part) {
                        $piece = trim(preg_replace('/\s+\d+[wx]$/', '', trim($part)));
                        if ($piece !== '') $add($piece, 'srcset');
                    }
                }
            }
        }

        if (!$candidateInfo) $lines[] = 'Image resolver candidates_found=0';
        else {
            $lines[] = 'Image resolver candidates_found=' . count($candidateInfo);
            foreach (array_slice($candidateInfo, 0, 18) as $line) $lines[] = ' - ' . $line;
            if (count($candidateInfo) > 18) $lines[] = ' - ... ' . (count($candidateInfo) - 18) . ' more candidates omitted';
        }

        if (!$candidates) {
            $lines[] = 'Image resolver chosen=none reason=no candidate passed validation/ranking';
            self::$lastImageDebug = implode("\n", $lines);
            return '';
        }
        arsort($candidates);
        $chosen = (string)array_key_first($candidates);
        $lines[] = 'Image resolver chosen_rank=' . (int)$candidates[$chosen];
        $lines[] = 'Image resolver chosen_url=' . mb_substr($chosen, 0, 320);
        self::$lastImageDebug = implode("\n", $lines);
        return $chosen;
    }

    private static function htmlTagAttributes(string $tag): array {
        $attrs = [];
        if (preg_match_all('/([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+)/', $tag, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $key = strtolower($m[1]);
                $value = trim($m[2]);
                if (($value[0] ?? '') === '"' || ($value[0] ?? '') === "'") $value = substr($value, 1, -1);
                $attrs[$key] = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
        return $attrs;
    }

    private static function normalizeMediaUrl(string $mediaUrl, string $baseUrl): string {
        $mediaUrl = trim(html_entity_decode($mediaUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $mediaUrl = str_replace(['\\/', '\\u002F', '\\u002f', '\\u003A', '\\u003a', '\\u0026'], ['/', '/', '/', ':', ':', '&'], $mediaUrl);
        $mediaUrl = str_replace(['\u002F', '\u002f', '\u003A', '\u003a', '\u0026'], ['/', '/', ':', ':', '&'], $mediaUrl);
        if ($mediaUrl === '') return '';
        if (str_starts_with($mediaUrl, '//')) return 'https:' . $mediaUrl;
        if (str_starts_with($mediaUrl, '/')) {
            $parts = parse_url($baseUrl);
            if (!empty($parts['scheme']) && !empty($parts['host'])) return $parts['scheme'] . '://' . $parts['host'] . $mediaUrl;
        }
        return $mediaUrl;
    }

    private static function jsonLdImages($node): array {
        $out = [];
        if (is_string($node)) return [$node];
        if (!is_array($node)) return [];
        if (isset($node['image'])) $out = array_merge($out, self::jsonLdImages($node['image']));
        if (isset($node['url']) && is_string($node['url']) && preg_match('/\.(jpe?g|png|webp)(\?|$)/i', $node['url'])) $out[] = $node['url'];
        foreach (['@graph','thumbnailUrl','contentUrl'] as $key) {
            if (isset($node[$key])) $out = array_merge($out, self::jsonLdImages($node[$key]));
        }
        if (array_is_list($node)) foreach ($node as $child) $out = array_merge($out, self::jsonLdImages($child));
        return array_values(array_unique($out));
    }

    private static function findVideoUrl(string $url, string $title): string {
        $resolved = self::resolveArticleUrl($url, '', $title);
        if (preg_match('#https?://(?:www\.)?(?:youtube\.com/watch\?v=|youtu\.be/)([A-Za-z0-9_-]{6,})#i', $resolved ?: $url, $m)) {
            if (self::youtubeLooksBlockedByPolicy($resolved ?: $url, $title)) return '';
            return 'https://www.youtube-nocookie.com/embed/' . $m[1];
        }
        $html = self::httpGet($resolved, 800000);
        if ($html) {
            if (preg_match('/(FIFA|FIFA World Cup|FIFA TV)/i', $html) && !preg_match('/(FOX Sports|FOX Soccer|Major League Soccer|MLS|ESPN FC|CBS Sports Golazo|US Soccer|Canada Soccer)/i', $html)) {
                // Avoid likely FIFA embeds. FIFA commonly disables playback on third-party sites.
                return '';
            }
            $patterns = [
                '#youtube(?:-nocookie)?\.com/embed/([A-Za-z0-9_-]{6,})#i',
                '#youtube\.com/watch\?v=([A-Za-z0-9_-]{6,})#i',
                '#youtu\.be/([A-Za-z0-9_-]{6,})#i',
            ];
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $html, $m)) {
                    $context = mb_substr(strip_tags($html), 0, 6000);
                    if (self::youtubeLooksBlockedByPolicy($context, $title)) return '';
                    return 'https://www.youtube-nocookie.com/embed/' . $m[1];
                }
            }
        }
        return '';
    }

    private static function youtubeLooksBlockedByPolicy(string $haystack, string $title = ''): bool {
        $text = mb_strtolower($haystack . ' ' . $title);
        return (bool)preg_match('/(fifa|fifa world cup|fifa tv)/i', $text)
            && !preg_match('/(fox sports|fox soccer|major league soccer|mls|espn fc|cbs sports golazo|us soccer|canada soccer)/i', $text);
    }

    public static function storyFingerprint(array $item): string {
        $intel = is_array($item['intelligence'] ?? null) ? $item['intelligence'] : self::classify($item);
        $title = mb_strtolower(self::cleanTitle((string)($item['title'] ?? '')));
        $summary = mb_strtolower((string)($item['summary'] ?? ''));
        $text = ' ' . $title . ' ' . $summary . ' ';
        $parts = [];

        $primaryPlayer = trim((string)($intel['primary_player'] ?? ''));
        $primaryTeam = trim((string)($intel['primary_team'] ?? ''));
        $primaryNation = trim((string)($intel['primary_nation'] ?? ''));
        if ($primaryPlayer !== '') $parts[] = self::slugKey($primaryPlayer);
        if ($primaryTeam !== '') $parts[] = self::slugKey($primaryTeam);
        if ($primaryNation !== '') $parts[] = self::slugKey($primaryNation);

        $buckets = [
            'contract-extension' => '/\b(contract extension|extension|new contract|through 20\d{2}|lead .* through 20\d{2})\b/i',
            'transfer-signing' => '/\b(signs?|signed|signing|transfer|joins?|joined|move to|linked with|talks?|pulls out|deal|loan|trade)\b/i',
            'injury-suspension' => '/\b(injur(?:y|ed)|ruled out|questionable|doubtful|suspend(?:ed|sion)|ban)\b/i',
            'match-goal-result' => '/\b(scores?|scored|goal|winner|game-winning|defeats?|beats?|draws?|wins?|loss|eliminated|advances?|qualif(?:y|ies|ied)|round of 16|knockout)\b/i',
            'award-record-ranking' => '/\b(record|milestone|golden boot|award|mvp|player of the match|power rankings?|rankings?)\b/i',
            'coach-manager' => '/\b(coach|manager|hired|fired|part ways|appoint(?:ed)?|roberto martinez|pochettino|marsch|nancy)\b/i',
            'stadium-expansion' => '/\b(stadium|expansion|ownership|academy)\b/i',
        ];
        foreach ($buckets as $bucket => $pattern) {
            if (preg_match($pattern, $text)) $parts[] = $bucket;
        }

        if (preg_match('/\b(20\d{2})\b/', $text, $m)) $parts[] = $m[1];
        // v4.1.1: retain the strongest normalized title words for every fingerprint, not only generic/no-entity stories.
        // This prevents distinct USMNT/Canada or World Cup match stories from collapsing into a broad key such as
        // united-states-match-goal-result-coach-manager and being treated as already used.
        $words = preg_split('/\s+/', self::titleKey($title));
        $stop = array_flip(['the','a','an','and','or','for','with','after','amid','through','about','from','into','this','that','what','why','how','world','cup','2026','soccer','said','says','latest']);
        $kept = [];
        foreach ($words as $w) {
            if ($w === '' || isset($stop[$w]) || strlen($w) < 4) continue;
            $kept[] = $w;
            if (count($kept) >= 4) break;
        }
        $parts = array_merge($parts, $kept);

        $parts = array_values(array_unique(array_filter($parts)));
        $key = implode('-', $parts);
        $key = preg_replace('/[^a-z0-9-]+/', '-', mb_strtolower($key));
        $key = trim(preg_replace('/-+/', '-', (string)$key), '-');
        return mb_substr($key, 0, 180);
    }

    private static function slugKey(string $value): string {
        $value = mb_strtolower(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $value = preg_replace('/[^a-z0-9]+/i', '-', (string)$value);
        return trim(preg_replace('/-+/', '-', (string)$value), '-');
    }

    public static function cleanTitle(string $title): string {
        $title = html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $title = preg_replace('/\s+[\-–—|]\s+[^\-–—|]{2,90}$/u', '', $title); // remove Google News publisher suffix
        $title = preg_replace('/\s*\([^)]*?Google News[^)]*?\)\s*/i', '', $title);
        return trim(preg_replace('/\s+/', ' ', (string)$title));
    }

    private static function cleanSourceName(string $source): string {
        $source = trim(preg_replace('/\s+/', ' ', html_entity_decode($source, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        return mb_substr($source, 0, 190);
    }

    private static function canonicalUrl(string $url): string {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $url = preg_replace('/([?&])utm_[^=&]+=[^&]+/i', '$1', $url);
        $url = preg_replace('/([?&])(fbclid|gclid|mc_cid|mc_eid)=[^&]+/i', '$1', $url);
        $url = preg_replace('/[?&]+$/', '', (string)$url);
        return $url;
    }

    private static function titleKey(string $title): string {
        $title = mb_strtolower(self::cleanTitle($title));
        $title = preg_replace('/\b(mls|major league soccer|soccer|football|news|report|says|source)\b/i', ' ', $title);
        $title = preg_replace('/[^a-z0-9]+/i', ' ', (string)$title);
        return trim(preg_replace('/\s+/', ' ', (string)$title));
    }

    public static function teamExplicitAliases(): array {
        return [
            'Inter Miami CF'=>['inter miami','inter miami cf'], 'LAFC'=>['lafc','los angeles fc'], 'LA Galaxy'=>['la galaxy','galaxy'],
            'Seattle Sounders FC'=>['seattle sounders','sounders'], 'Atlanta United FC'=>['atlanta united'], 'FC Cincinnati'=>['fc cincinnati','cincinnati'],
            'Columbus Crew'=>['columbus crew'], 'Austin FC'=>['austin fc'], 'Orlando City SC'=>['orlando city'],
            'Minnesota United FC'=>['minnesota united','mnufc'], 'New York Red Bulls'=>['new york red bulls','red bulls'], 'Nashville SC'=>['nashville sc'],
            'Charlotte FC'=>['charlotte fc'], 'Philadelphia Union'=>['philadelphia union'], 'Portland Timbers'=>['portland timbers','timbers'],
            'St. Louis CITY SC'=>['st. louis city','st louis city','stl city'], 'Chicago Fire FC'=>['chicago fire'], 'CF Montréal'=>['cf montreal','cf montréal','montreal'],
            'Colorado Rapids'=>['colorado rapids','rapids'], 'D.C. United'=>['d.c. united','dc united'], 'FC Dallas'=>['fc dallas'],
            'Houston Dynamo FC'=>['houston dynamo','dynamo'], 'New England Revolution'=>['new england revolution','revolution'], 'New York City FC'=>['new york city fc','nycfc'],
            'Real Salt Lake'=>['real salt lake','rsl'], 'San Diego FC'=>['san diego fc'], 'San Jose Earthquakes'=>['san jose earthquakes','earthquakes'],
            'Sporting Kansas City'=>['sporting kansas city','sporting kc','skc'], 'Toronto FC'=>['toronto fc'], 'Vancouver Whitecaps FC'=>['vancouver whitecaps','whitecaps'],
            'USMNT'=>['usmnt','u.s. men','united states men'], 'Canada Soccer'=>['canada soccer','canmnt','canada men'], 'World Cup 2026'=>['world cup 2026','2026 world cup','fifa world cup']
        ];
    }

    public static function nationalTeamAliases(): array {
        return [
            'Portugal'=>['portugal','ronaldo','cristiano ronaldo'],
            'Argentina'=>['argentina','lionel messi','messi'],
            'Canada'=>['canada','canada soccer','canmnt','stephen eustaquio','alphonso davies','jonathan david'],
            'USMNT'=>['usmnt','u.s. men','united states men','christian pulisic','weston mckennie','gio reyna','diego luna'],
            'Brazil'=>['brazil','neymar'], 'France'=>['france','kylian mbappe','mbappé'], 'England'=>['england','harry kane'],
            'Spain'=>['spain'], 'Germany'=>['germany'], 'Mexico'=>['mexico'], 'South Africa'=>['south africa']
        ];
    }

    public static function playerClubMap(): array {
        return [
            'lionel messi'=>'Inter Miami CF','luis suarez'=>'Inter Miami CF','luis suárez'=>'Inter Miami CF','sergio busquets'=>'Inter Miami CF','jordi alba'=>'Inter Miami CF',
            'denis bouanga'=>'LAFC','evander'=>'FC Cincinnati','christian benteke'=>'D.C. United','diego luna'=>'Real Salt Lake','cavan sullivan'=>'Philadelphia Union',
            'robert lewandowski'=>'Chicago Fire FC','neymar'=>'FC Cincinnati','koke'=>'Atlanta United FC','luciano acosta'=>'FC Cincinnati','cucho hernandez'=>'Columbus Crew','cucho hernández'=>'Columbus Crew',
            'hany mukhtar'=>'Nashville SC','riqui puig'=>'LA Galaxy','miguel almiron'=>'Atlanta United FC','miguel almirón'=>'Atlanta United FC','hirving lozano'=>'San Diego FC','carles gil'=>'New England Revolution',
            'wilfried nancy'=>'Columbus Crew','javier mascherano'=>'Inter Miami CF'
        ];
    }

    public static function routingSummary(array $item): string {
        $intel = $item['intelligence'] ?? self::classify($item);
        $parts = [];
        if (!empty($intel['route'])) $parts[] = 'route=' . $intel['route'];
        if (isset($intel['routing_confidence'])) $parts[] = 'confidence=' . (int)$intel['routing_confidence'] . '%';
        if (!empty($intel['primary_player'])) $parts[] = 'primary_player=' . $intel['primary_player'];
        if (!empty($intel['primary_team'])) $parts[] = 'primary_team=' . $intel['primary_team'];
        if (!empty($intel['primary_nation'])) $parts[] = 'primary_nation=' . $intel['primary_nation'];
        if (!empty($intel['type'])) $parts[] = 'type=' . $intel['type'];
        return implode(' · ', $parts);
    }

    public static function teamAliases(): array {
        // Backward-compatible alias list. v3.7 keeps player names out of team aliases so a passing mention of Messi, Ronaldo, etc. cannot route the story to the wrong club.
        return self::teamExplicitAliases();
    }

}
