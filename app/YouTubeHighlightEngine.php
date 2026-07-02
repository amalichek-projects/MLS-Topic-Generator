<?php
declare(strict_types=1);

/**
 * MLSForums V3.5.3 World Cup Highlight Engine.
 *
 * Pulls recent YouTube RSS videos from soccer channels and turns actual World Cup
 * match-highlight videos into reviewable forum topics. No YouTube API key is required.
 */
class YouTubeHighlightEngine {
    private const CACHE_DIR = __DIR__ . '/../storage/youtube-cache';

    private const CHANNELS = [
        // v3.8: FIFA videos are intentionally excluded because many FIFA uploads block third-party embeds.
        // FOX Sports has been the most reliable World Cup highlight source for Invision embeds.
        ['handle' => '@foxsports',  'name' => 'FOX Sports', 'priority' => 1, 'channel_id' => 'UCwNqHDsnBCKT-olwJwIFyfg'],
        ['handle' => '@MLS',        'name' => 'MLS',        'priority' => 2],
        ['handle' => '@TSN',        'name' => 'TSN',        'priority' => 3],
        ['handle' => '@OneSoccer',  'name' => 'OneSoccer',  'priority' => 4],
    ];

    private static array $lastDebug = [];

    private const BAD_VIDEO_TERMS = [
        'national anthem', 'national anthems', 'anthem',
        'alt cast', 'alternate cast', 'watchalong', 'watch along',
        'press conference', 'training', 'preview', 'prediction',
        'trailer', 'live stream', 'full match', 'postgame show',
        'pregame', 'behind the scenes', 'stronger than ever',
        'best goals', 'top goals',
        'u.s. soccer insider', 'draw reaction', 'power rankings'
    ];



    private const WORLD_CUP_TEAM_OR_STAR_TERMS = [
        'argentina','austria','belgium','brazil','canada','cape verde','cabo verde','colombia','croatia','czechia','czech republic',
        'dr congo','ecuador','egypt','england','france','germany','ghana','haiti','iran','iraq','ivory coast','japan','jordan',
        'mexico','morocco','netherlands','new zealand','norway','panama','paraguay','portugal','qatar','saudi arabia','scotland',
        'senegal','south africa','south korea','spain','sweden','switzerland','tunisia','turkey','united states','usa','uruguay',
        'uzbekistan','messi','lionel messi','ronaldo','mbappe','haaland','bellingham','pulisic','alphonso davies'
    ];

    private const COUNTRY_NORMALIZATIONS = [
        'IR Iran' => 'Iran',
        'Islamic Republic of Iran' => 'Iran',
        'Cabo Verde' => 'Cape Verde',
        'USA' => 'United States',
        'USMNT' => 'United States',
        'Korea Republic' => 'South Korea',
        'Türkiye' => 'Turkey',
        'Turkiye' => 'Turkey',
        'Czech Republic' => 'Czechia',
        'Côte d’Ivoire' => 'Ivory Coast',
        "Cote d'Ivoire" => 'Ivory Coast',
        'DR Congo' => 'DR Congo',
        'DRC' => 'DR Congo',
    ];

    public static function ensureTable(): void {
        db()->exec("CREATE TABLE IF NOT EXISTS youtube_highlight_topics (
            id INT AUTO_INCREMENT PRIMARY KEY,
            video_id VARCHAR(40) NOT NULL UNIQUE,
            channel_name VARCHAR(120) NULL,
            channel_handle VARCHAR(120) NULL,
            video_title VARCHAR(255) NOT NULL,
            video_url VARCHAR(500) NOT NULL,
            published_at DATETIME NULL,
            draft_id INT NULL,
            remote_topic_id VARCHAR(80) NULL,
            status ENUM('detected','draft','approval_queue','posted','skipped','failed') DEFAULT 'detected',
            error_message TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )");

        if (!is_dir(self::CACHE_DIR)) {
            @mkdir(self::CACHE_DIR, 0775, true);
        }
    }

    public static function discoverRecentWorldCupHighlights(array $settings = []): array {
        self::ensureTable();

        $lookbackHours = max(1, min(336, (int)($settings['youtube_highlight_lookback_hours'] ?? 168)));
        $maxPerRun = max(1, min(50, (int)($settings['youtube_highlights_max_per_run'] ?? 25)));
        $cutoff = time() - ($lookbackHours * 3600);

        $videos = [];
        $debug = ['channels_checked' => 0, 'channels_resolved' => 0, 'feed_entries' => 0, 'candidate_matches' => 0, 'skipped_seen' => 0, 'skipped_old' => 0, 'skipped_filter' => 0];
        foreach (self::CHANNELS as $channel) {
            if (self::isBlockedChannel((string)($channel['name'] ?? ''), (string)($channel['handle'] ?? ''))) continue;
            $debug['channels_checked']++;
            try {
                $channelId = !empty($channel['channel_id']) ? (string)$channel['channel_id'] : self::resolveChannelId($channel['handle']);
                if (!$channelId) continue;
                $debug['channels_resolved']++;

                $feedXml = self::httpGet('https://www.youtube.com/feeds/videos.xml?channel_id=' . rawurlencode($channelId), 15);
                if ($feedXml === '') continue;

                $items = self::parseFeed($feedXml, $channel);
                $debug['feed_entries'] += count($items);
                foreach ($items as $item) {
                    if (empty($item['video_id']) || empty($item['title'])) continue;
                    if (!self::isWorldCupHighlight($item)) { $debug['skipped_filter']++; continue; }
                    $debug['candidate_matches']++;

                    $publishedTs = $item['published_ts'] ?? 0;
                    if ($publishedTs && $publishedTs < $cutoff) { $debug['skipped_old']++; continue; }
                    if (self::alreadySeen((string)$item['video_id'])) { $debug['skipped_seen']++; continue; }

                    $videos[] = $item;
                }
            } catch (Throwable $e) {
                // Channel fetch failures should not stop cron.
                continue;
            }
        }

        usort($videos, function($a, $b) {
            $pa = (int)($a['priority'] ?? 99);
            $pb = (int)($b['priority'] ?? 99);
            if ($pa !== $pb) return $pa <=> $pb;
            return (int)($b['published_ts'] ?? 0) <=> (int)($a['published_ts'] ?? 0);
        });

        $deduped = [];
        $seen = [];
        foreach ($videos as $video) {
            $id = (string)$video['video_id'];
            if (isset($seen[$id])) continue;
            $seen[$id] = true;
            $deduped[] = $video;
            if (count($deduped) >= $maxPerRun) break;
        }

        self::$lastDebug = $debug + ['returned' => count($deduped), 'lookback_hours' => $lookbackHours];
        return $deduped;
    }

    public static function lastDebugSummary(): string {
        $d = self::$lastDebug;
        if (!$d) return 'YouTube scan diagnostics unavailable.';
        return 'YouTube scan: checked ' . (int)($d['channels_checked'] ?? 0) . ' channels, resolved ' . (int)($d['channels_resolved'] ?? 0) . ', read ' . (int)($d['feed_entries'] ?? 0) . ' feed entries, matched ' . (int)($d['candidate_matches'] ?? 0) . ' highlight candidates, skipped seen ' . (int)($d['skipped_seen'] ?? 0) . ', skipped old ' . (int)($d['skipped_old'] ?? 0) . ', returned ' . (int)($d['returned'] ?? 0) . '.';
    }

    public static function buildForumTopic(array $video): array {
        $matchTitle = self::cleanMatchTitle((string)$video['title']);
        $channel = (string)($video['channel_name'] ?? 'YouTube');
        $videoId = (string)($video['video_id'] ?? '');
        $published = !empty($video['published_at']) ? date('M j, Y', strtotime((string)$video['published_at'])) : '';

        $isMomentClip = self::isWorldCupMomentClip((string)$video['title']);
        $suffix = $isMomentClip ? ' | World Cup Moment & Discussion' : ' | Match Highlights & Discussion';
        $title = self::cleanDisplayTitle($matchTitle . $suffix);
        if (mb_strlen($title) > 120) {
            $title = mb_substr($title, 0, 116) . '...';
        }

        $embed = self::youtubeEmbedHtml($videoId, $matchTitle);
        $safeMatch = htmlspecialchars($matchTitle, ENT_QUOTES, 'UTF-8');
        $safeChannel = htmlspecialchars($channel, ENT_QUOTES, 'UTF-8');
        $safePublished = htmlspecialchars($published, ENT_QUOTES, 'UTF-8');

        $body = [];
        if ($isMomentClip) {
            $body[] = '<p>New World Cup clip from ' . $safeChannel . ': ' . $safeMatch . '.</p>';
            $body[] = '<p>This is one of those moments that can change how people remember a match, even if it is only one play from the full game.</p>';
            $body[] = '<h2>World Cup Moment</h2>';
            if ($embed !== '') $body[] = $embed;
            $body[] = '<h2>Discussion</h2>';
            $body[] = '<p>What did you make of this moment? Was it a real turning point, or just one highlight from a bigger performance?</p>';
            $body[] = '<ul>'
                . '<li>How important was this play in the match?</li>'
                . '<li>Did the player deserve more credit or criticism?</li>'
                . '<li>Does this change the way you see the group or knockout picture?</li>'
                . '</ul>';
        } else {
            $body[] = '<p>Official World Cup match highlights are up for ' . $safeMatch . '.</p>';
            $body[] = '<p>A match like this usually comes down to a few key moments: finishing, defending, goalkeeping, substitutions, and the decision that changes the game.</p>';
            $body[] = '<h2>Match Highlights</h2>';
            if ($embed !== '') $body[] = $embed;
            $body[] = '<h2>Match Discussion</h2>';
            $body[] = '<p>For anyone who watched the full match, did these highlights capture the real story, or did they miss one of the bigger turning points?</p>';
            $body[] = '<ul>'
                . '<li>What was the biggest moment?</li>'
                . '<li>Which player impressed you most?</li>'
                . '<li>Was the final result fair?</li>'
                . '<li>What does this mean for the group or knockout picture?</li>'
                . '</ul>';
        }

        $tags = $isMomentClip ? ['World Cup 2026', 'World Cup moment', 'soccer highlights'] : ['World Cup 2026', 'match highlights', 'soccer highlights'];
        $lower = mb_strtolower($matchTitle);
        foreach (['united states' => 'USMNT', 'usa' => 'USMNT', 'canada' => 'Canada Soccer', 'mexico' => 'Mexico Soccer'] as $needle => $tag) {
            if (mb_strpos($lower, $needle) !== false) $tags[] = $tag;
        }

        return [
            'title' => $title,
            'body' => implode("\n\n", array_filter($body)),
            'meta' => mb_substr($matchTitle . ($isMomentClip ? ' World Cup moment and fan discussion.' : ' World Cup match highlights and fan discussion.'), 0, 155),
            'tags' => array_values(array_unique($tags)),
            'image_search' => '',
            'image_caption' => '',
            'video_search' => (string)$video['title'],
            'video_reason' => 'Detected official World Cup video from ' . $channel,
            'quality_score' => 96,
            'forum_match_score' => 98,
            'specificity_score' => 98,
            'duplicate_risk_score' => 5,
        ];
    }

    private static function cleanDisplayTitle(string $title): string {
        $title = html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $title = str_replace(['🔥','😱','🚨','⭐','⚽'], '', $title);
        $title = preg_replace('/\s*\?\s*/u', ' ', $title);
        $title = preg_replace('/\s+/', ' ', $title);
        $title = str_replace('Mens', "Men's", $title);
        return trim($title);
    }

    public static function markCreated(array $video, int $draftId, string $status = 'draft', string $remoteTopicId = ''): void {
        self::ensureTable();
        db()->prepare("INSERT INTO youtube_highlight_topics
            (video_id, channel_name, channel_handle, video_title, video_url, published_at, draft_id, remote_topic_id, status)
            VALUES (?,?,?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE draft_id=VALUES(draft_id), remote_topic_id=VALUES(remote_topic_id), status=VALUES(status), updated_at=NOW()")
            ->execute([
                (string)$video['video_id'],
                (string)($video['channel_name'] ?? ''),
                (string)($video['channel_handle'] ?? ''),
                mb_substr((string)($video['title'] ?? ''), 0, 255),
                (string)($video['url'] ?? ''),
                !empty($video['published_at']) ? date('Y-m-d H:i:s', strtotime((string)$video['published_at'])) : null,
                $draftId,
                $remoteTopicId,
                $status,
            ]);
    }

    public static function markSkipped(array $video, string $reason): void {
        self::ensureTable();
        db()->prepare("INSERT INTO youtube_highlight_topics
            (video_id, channel_name, channel_handle, video_title, video_url, published_at, status, error_message)
            VALUES (?,?,?,?,?,?, 'skipped', ?)
            ON DUPLICATE KEY UPDATE status='skipped', error_message=VALUES(error_message), updated_at=NOW()")
            ->execute([
                (string)$video['video_id'],
                (string)($video['channel_name'] ?? ''),
                (string)($video['channel_handle'] ?? ''),
                mb_substr((string)($video['title'] ?? ''), 0, 255),
                (string)($video['url'] ?? ''),
                !empty($video['published_at']) ? date('Y-m-d H:i:s', strtotime((string)$video['published_at'])) : null,
                $reason,
            ]);
    }

    private static function alreadySeen(string $videoId): bool {
        self::ensureTable();
        $stmt = db()->prepare('SELECT COUNT(*) c FROM youtube_highlight_topics WHERE video_id = ?');
        $stmt->execute([$videoId]);
        return (int)($stmt->fetch()['c'] ?? 0) > 0;
    }

    private static function resolveChannelId(string $handle): ?string {
        $cacheFile = self::CACHE_DIR . '/channel-' . preg_replace('/[^a-z0-9]+/i', '-', strtolower($handle)) . '.json';
        if (is_file($cacheFile)) {
            $cached = json_decode((string)file_get_contents($cacheFile), true);
            if (!empty($cached['channel_id']) && !empty($cached['cached_at']) && (time() - (int)$cached['cached_at']) < 86400 * 7) {
                return (string)$cached['channel_id'];
            }
        }

        $html = self::httpGet('https://www.youtube.com/' . ltrim($handle, '/'), 15);
        $channelId = null;

        foreach ([
            '/"channelId":"(UC[^"]+)"/',
            '/"externalId":"(UC[^"]+)"/',
            '/<meta itemprop="channelId" content="(UC[^"]+)"/',
            '/https:\/\/www\.youtube\.com\/channel\/(UC[A-Za-z0-9_-]+)/'
        ] as $rx) {
            if (preg_match($rx, $html, $m)) {
                $channelId = $m[1];
                break;
            }
        }

        if ($channelId) {
            @file_put_contents($cacheFile, json_encode(['channel_id' => $channelId, 'cached_at' => time()], JSON_PRETTY_PRINT));
        }
        return $channelId;
    }

    private static function parseFeed(string $xml, array $channel): array {
        $out = [];
        $doc = @simplexml_load_string($xml);
        if (!$doc) return $out;
        $namespaces = $doc->getNamespaces(true);

        foreach ($doc->entry as $entry) {
            $yt = isset($namespaces['yt']) ? $entry->children($namespaces['yt']) : null;
            $media = isset($namespaces['media']) ? $entry->children($namespaces['media']) : null;
            $videoId = $yt ? (string)$yt->videoId : '';
            $title = (string)$entry->title;
            $url = 'https://www.youtube.com/watch?v=' . rawurlencode($videoId);
            $publishedAt = (string)$entry->published;
            $description = '';
            if ($media && isset($media->group->description)) {
                $description = (string)$media->group->description;
            }

            $out[] = [
                'video_id' => $videoId,
                'title' => html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'description' => html_entity_decode($description, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'url' => $url,
                'published_at' => $publishedAt,
                'published_ts' => $publishedAt ? strtotime($publishedAt) : 0,
                'channel_name' => (string)($channel['name'] ?? ''),
                'channel_handle' => (string)($channel['handle'] ?? ''),
                'priority' => (int)($channel['priority'] ?? 99),
            ];
        }
        return $out;
    }

    private static function isWorldCupHighlight(array $video): bool {
        $titleOriginal = trim((string)($video['title'] ?? ''));
        $title = mb_strtolower($titleOriginal);
        $description = mb_strtolower(trim((string)($video['description'] ?? '')));
        $channel = mb_strtolower((string)($video['channel_name'] ?? ''));
        if ($title === '') return false;

        foreach (self::BAD_VIDEO_TERMS as $bad) {
            if (str_contains($title, $bad)) return false;
        }

        // Exclude reserve/club matches that sneak in from MLS feeds.
        if (preg_match('/\b(fc\s+ii|cf\s+ii|city\s+b|united\s+ii|revolution\s+ii|red\s+bull\s+new\s+york\s+ii|toronto\s+fc\s+ii|real\s+monarchs|tacoma\s+defiance|carolina\s+core|chattanooga\s+fc|mls\s+next|mlsnext)\b/i', $titleOriginal)) {
            return false;
        }

        // Must look like a soccer clip/match: Team vs Team or Player action vs Team.
        if (!preg_match('/\b([\p{L} .\'-]{2,})\s+(vs\.?|v)\s+([\p{L} .\'-]{2,})\b/iu', $titleOriginal, $m)) {
            return false;
        }

        $titleOrDescription = $title . ' ' . $description;
        $hasExplicitWorldCup = str_contains($titleOrDescription, 'world cup') || str_contains($titleOrDescription, 'fifa world cup') || str_contains($titleOrDescription, 'worldcup');

        $hasWorldCupTeamOrStar = false;
        foreach (self::WORLD_CUP_TEAM_OR_STAR_TERMS as $term) {
            if (str_contains($title, $term)) { $hasWorldCupTeamOrStar = true; break; }
        }

        $trustedWorldCupChannel = in_array($channel, ['fox sports', 'fifa', 'tsn', 'onesoccer'], true);
        $hasHighlightSignal = str_contains($title, 'highlight') || str_contains($title, 'recap') || str_contains($title, 'extended highlights');
        $hasMomentSignal = self::isWorldCupMomentClip($titleOriginal);

        // Accept full match-highlight style videos.
        if (($hasExplicitWorldCup || ($trustedWorldCupChannel && $hasWorldCupTeamOrStar)) && $hasHighlightSignal) {
            return true;
        }

        // Accept current World Cup moment clips: goals, penalty misses/saves, red cards, assists, etc.
        // These should become "World Cup Moment & Discussion" topics, not full match recap topics.
        if (($hasExplicitWorldCup || ($trustedWorldCupChannel && $hasWorldCupTeamOrStar)) && $hasMomentSignal) {
            return true;
        }

        return false;
    }


    private static function isWorldCupMomentClip(string $title): bool {
        return (bool)preg_match('/\b(scores?|scored|miss(?:es|ed)?|saves?|saved|assist(?:s|ed)?|goal|penalty|red card|yellow card|free kick|header|volley)\b/i', $title);
    }

    private static function cleanMatchTitle(string $title): string {
        $title = html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $title = str_replace(["\xE2\x84\xA2", '™', '®'], '', $title);
        $title = preg_replace('/\s+/', ' ', $title);

        // Remove common network / competition suffixes.
        $title = preg_replace('/\s*\|\s*(FOX Soccer|FOX Sports|FIFA|TSN|OneSoccer|Major League Soccer|MLS).*$/i', '', $title);
        $title = preg_replace('/\s*-\s*(FOX Soccer|FOX Sports|FIFA|TSN|OneSoccer|MLS).*$/i', '', $title);
        $title = preg_replace('/\b(extended\s+)?match\s+highlights?\b/i', '', $title);
        $title = preg_replace('/\b(extended\s+)?highlights?\b/i', '', $title);
        $title = preg_replace('/\brecap\b/i', '', $title);
        $title = preg_replace('/\b2026\s+FIFA\s+World\s+Cup\b/i', '', $title);
        $title = preg_replace('/\bFIFA\s+World\s+Cup\s+2026\b/i', '', $title);
        $title = preg_replace('/\bWorld\s+Cup\s+2026\b/i', '', $title);
        $title = preg_replace('/\bFIFA\s+World\s+Cup\b/i', '', $title);
        $title = preg_replace('/\s*[:|-]\s*$/', '', $title);

        // Keep star-player moment clips readable instead of forcing them into a team-vs-team match title.
        if (self::isWorldCupMomentClip($title)) {
            $clipTitle = trim(preg_replace('/\s{2,}/', ' ', $title));
            $clipTitle = trim($clipTitle, " \t\n\r\0\x0B-|:");
            return $clipTitle !== '' ? $clipTitle : 'World Cup Moment';
        }

        // Extract the clean match if title contains extra words.
        if (preg_match('/([\p{L} .\'-]{2,})\s+(?:vs\.?|v)\s+([\p{L} .\'-]{2,})/iu', $title, $m)) {
            $home = self::normalizeTeamName($m[1]);
            $away = self::normalizeTeamName($m[2]);
            if ($home !== '' && $away !== '') {
                return $home . ' vs ' . $away;
            }
        }

        if (preg_match('/([\p{L} .\'-]{2,})\s+-\s+([\p{L} .\'-]{2,})/iu', $title, $m)) {
            $home = self::normalizeTeamName($m[1]);
            $away = self::normalizeTeamName($m[2]);
            if ($home !== '' && $away !== '') {
                return $home . ' vs ' . $away;
            }
        }

        $title = trim(preg_replace('/\s{2,}/', ' ', $title));
        $title = trim($title, " \t\n\r\0\x0B-|:");
        return $title !== '' ? $title : 'World Cup Match Highlights';
    }

    private static function normalizeTeamName(string $team): string {
        $team = trim($team);
        $team = preg_replace('/\s+/', ' ', $team);
        $team = trim($team, " \t\n\r\0\x0B-|:.,");
        $team = preg_replace('/^(Alt Cast|Highlights?|Recap|Match Highlights|Extended Highlights)\s*:\s*/i', '', $team);
        $team = trim($team, " \t\n\r\0\x0B-|:.,");
        foreach (self::COUNTRY_NORMALIZATIONS as $from => $to) {
            if (strcasecmp($team, $from) === 0) return $to;
        }
        return $team;
    }

    private static function youtubeEmbedHtml(string $videoId, string $title = 'YouTube video'): string {
        $videoId = preg_replace('/[^A-Za-z0-9_-]/', '', $videoId);
        if ($videoId === '') return '';
        $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $src = 'https://www.youtube-nocookie.com/embed/' . $videoId;
        return '<div class="ipsEmbeddedVideo"><iframe width="560" height="315" src="' . $src . '" title="' . $safeTitle . '" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen></iframe></div>';
    }

    private static function httpGet(string $url, int $timeout = 15): string {
        $cacheKey = sha1($url);
        $cacheFile = self::CACHE_DIR . '/' . $cacheKey . '.txt';
        if (is_file($cacheFile) && filesize($cacheFile) > 0 && (time() - filemtime($cacheFile)) < 300) {
            return (string)file_get_contents($cacheFile);
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_USERAGENT => 'Mozilla/5.0 MLSForumsTopicGenerator/3.5.3',
        ]);
        $body = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if (!is_string($body) || $body === '' || $status < 200 || $status >= 400) {
            return '';
        }

        @file_put_contents($cacheFile, $body);
        return $body;
    }

    private static function isBlockedChannel(string $name, string $handle = ''): bool {
        $hay = mb_strtolower(trim($name . ' ' . $handle));
        return (bool)preg_match('/\b(fifa|fifa world cup|fifatv)\b/i', $hay);
    }

}
