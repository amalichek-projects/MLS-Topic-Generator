<?php
declare(strict_types=1);

/**
 * MLSForums V3.5 TheSportsDB Context Engine.
 *
 * Uses verified match data before the AI writes. This prevents invented matches,
 * fake "last night" references, and stale World Cup/MLS timing language.
 */
class SportsDBClient {
    private string $apiKey;
    private string $baseV1;
    private string $baseV2;
    private int $cacheMinutes;

    public function __construct(string $apiKey, int $cacheMinutes = 10) {
        $this->apiKey = trim($apiKey);
        $this->baseV1 = 'https://www.thesportsdb.com/api/v1/json/' . rawurlencode($this->apiKey);
        $this->baseV2 = 'https://www.thesportsdb.com/api/v2/json';
        $this->cacheMinutes = max(1, min(120, $cacheMinutes));
    }

    public function hasKey(): bool { return $this->apiKey !== ''; }

    public function latestSoccerLivescore(): array {
        if (!$this->hasKey()) return [];
        return $this->getCached($this->baseV2 . '/livescore/soccer', ['X-API-KEY: ' . $this->apiKey], 2);
    }

    public function recentEventsByLeague(string $leagueId): array {
        if (!$this->hasKey() || $leagueId === '') return [];
        return $this->getCached($this->baseV1 . '/eventspastleague.php?id=' . rawurlencode($leagueId), [], $this->cacheMinutes);
    }

    public function nextEventsByLeague(string $leagueId): array {
        if (!$this->hasKey() || $leagueId === '') return [];
        return $this->getCached($this->baseV1 . '/eventsnextleague.php?id=' . rawurlencode($leagueId), [], $this->cacheMinutes);
    }

    public function nextEventsByLeagueV2(string $leagueId): array {
        if (!$this->hasKey() || $leagueId === '') return [];
        return $this->getCached($this->baseV2 . '/schedule/next/league/' . rawurlencode($leagueId), ['X-API-KEY: ' . $this->apiKey], $this->cacheMinutes);
    }

    public function eventDetails(string $eventId): array {
        if (!$this->hasKey() || $eventId === '') return [];
        return $this->getCached($this->baseV1 . '/lookupevent.php?id=' . rawurlencode($eventId), [], $this->cacheMinutes);
    }

    public function eventTimeline(string $eventId): array {
        if (!$this->hasKey() || $eventId === '') return [];
        return $this->getCached($this->baseV1 . '/lookuptimeline.php?id=' . rawurlencode($eventId), [], $this->cacheMinutes);
    }

    public function eventStats(string $eventId): array {
        if (!$this->hasKey() || $eventId === '') return [];
        return $this->getCached($this->baseV1 . '/lookupeventstats.php?id=' . rawurlencode($eventId), [], $this->cacheMinutes);
    }

    public function eventLineups(string $eventId): array {
        if (!$this->hasKey() || $eventId === '') return [];
        return $this->getCached($this->baseV1 . '/lookuplineup.php?id=' . rawurlencode($eventId), [], $this->cacheMinutes);
    }

    public function eventTv(string $eventId): array {
        if (!$this->hasKey() || $eventId === '') return [];
        return $this->getCached($this->baseV1 . '/lookuptv.php?id=' . rawurlencode($eventId), [], $this->cacheMinutes);
    }

    public function eventHighlights(string $eventId): array {
        if (!$this->hasKey() || $eventId === '') return [];
        $urls = [
            $this->baseV2 . '/event/highlights/' . rawurlencode($eventId),
            $this->baseV2 . '/highlights/event/' . rawurlencode($eventId),
            $this->baseV1 . '/lookupevent.php?id=' . rawurlencode($eventId),
        ];
        foreach ($urls as $idx => $url) {
            try {
                return $this->getCached($url, $idx < 2 ? ['X-API-KEY: ' . $this->apiKey] : [], $this->cacheMinutes);
            } catch (Throwable $e) {
                continue;
            }
        }
        return [];
    }

    public static function topicSeedsFromEvents(array $payload, string $type = 'match_reaction'): array {
        $events = self::extractEvents($payload);
        $seeds = [];
        foreach ($events as $e) {
            $event = self::normalizeEvent($e);
            if (!$event['home'] || !$event['away']) continue;
            $score = $event['score'] ? ' ' . $event['score'] : '';
            $date = $event['date'] ? ' on ' . $event['date'] : '';
            $id = $event['id'] ? ' | Event ID ' . $event['id'] : '';
            if ($type === 'highlight' || $event['video']) {
                $seeds[] = "VERIFIED SportsDB HIGHLIGHT: {$event['home']} vs {$event['away']}{$score}{$date}{$id}";
            } elseif ($type === 'preview') {
                $seeds[] = "VERIFIED SportsDB MATCH PREVIEW: {$event['home']} vs {$event['away']}{$date}{$id}";
            } else {
                $seeds[] = "VERIFIED SportsDB MATCH REACTION: {$event['home']} vs {$event['away']}{$score}{$date}{$id}";
            }
        }
        return array_values(array_unique(array_filter($seeds)));
    }

    public static function buildVerifiedPromptContext(array $settings, string $forumContext, string $keyword = ''): string {
        $apiKey = trim((string)($settings['sportsdb_api_key'] ?? ''));
        if ($apiKey === '' || empty($settings['enable_sportsdb_topics'])) return '';
        $cacheMinutes = (int)($settings['sportsdb_cache_minutes'] ?? 10);
        $client = new self($apiKey, $cacheMinutes);
        $mlsLeagueId = trim((string)($settings['sportsdb_mls_league_id'] ?? ''));
        $worldCupLeagueId = trim((string)($settings['sportsdb_worldcup_league_id'] ?? ''));
        $useLive = !isset($settings['sportsdb_enable_live_scores']) || (int)$settings['sportsdb_enable_live_scores'] === 1;
        $useDetails = !empty($settings['sportsdb_use_event_details']);
        $useHighlights = !isset($settings['sportsdb_enable_highlights']) || (int)$settings['sportsdb_enable_highlights'] === 1;
        $useV2Schedule = !isset($settings['sportsdb_use_v2_schedule']) || (int)$settings['sportsdb_use_v2_schedule'] === 1;

        $events = [];
        $sources = [];
        try {
            if ($useLive) {
                foreach (self::extractEvents($client->latestSoccerLivescore()) as $e) { $events[] = ['source' => 'V2 live soccer', 'event' => $e]; }
                $sources[] = 'V2 livescore/soccer enabled';
            }
            if (!empty($settings['enable_mls_match_topics']) && $mlsLeagueId !== '') {
                foreach (self::extractEvents($client->recentEventsByLeague($mlsLeagueId)) as $e) { $events[] = ['source' => 'MLS recent', 'event' => $e]; }
                foreach (self::extractEvents($client->nextEventsByLeague($mlsLeagueId)) as $e) { $events[] = ['source' => 'MLS next', 'event' => $e]; }
                if ($useV2Schedule) foreach (self::extractEvents($client->nextEventsByLeagueV2($mlsLeagueId)) as $e) { $events[] = ['source' => 'MLS V2 next schedule', 'event' => $e]; }
            }
            if (!empty($settings['enable_worldcup_topics']) && $worldCupLeagueId !== '') {
                foreach (self::extractEvents($client->recentEventsByLeague($worldCupLeagueId)) as $e) { $events[] = ['source' => 'World Cup recent', 'event' => $e]; }
                foreach (self::extractEvents($client->nextEventsByLeague($worldCupLeagueId)) as $e) { $events[] = ['source' => 'World Cup next', 'event' => $e]; }
                if ($useV2Schedule) foreach (self::extractEvents($client->nextEventsByLeagueV2($worldCupLeagueId)) as $e) { $events[] = ['source' => 'World Cup V2 next schedule', 'event' => $e]; }
            }
        } catch (Throwable $e) {
            return "\nVERIFIED SportsDB CONTEXT: API lookup failed: " . $e->getMessage() . "\nDo not invent match facts. Use evergreen/forward-looking non-specific soccer discussion only.\n";
        }

        $dedup = [];
        $normalized = [];
        foreach ($events as $row) {
            $ev = self::normalizeEvent($row['event']);
            if (!$ev['home'] || !$ev['away']) continue;
            $key = $ev['id'] ?: strtolower($ev['home'].'|'.$ev['away'].'|'.$ev['date']);
            if (isset($dedup[$key])) continue;
            $dedup[$key] = true;
            $ev['source'] = $row['source'];
            $normalized[] = $ev;
        }

        $terms = strtolower($keyword . ' ' . $forumContext);
        $scored = [];
        foreach ($normalized as $ev) {
            $score = 0;
            foreach ([$ev['home'], $ev['away'], $ev['league'], $ev['event_name']] as $term) {
                $t = strtolower((string)$term);
                if ($t && str_contains($terms, $t)) $score += 10;
                foreach (preg_split('/\s+/', $t) as $piece) if (strlen($piece) > 4 && str_contains($terms, $piece)) $score += 2;
            }
            if ($ev['status'] === 'live') $score += 8;
            if ($ev['status'] === 'complete') $score += 4;
            if ($ev['status'] === 'scheduled') $score += 3;
            if ($ev['video']) $score += 5;
            $scored[] = [$score, $ev];
        }
        usort($scored, fn($a,$b) => $b[0] <=> $a[0]);
        $selected = array_slice(array_map(fn($x) => $x[1], $scored), 0, 8);

        $lines = [];
        $lines[] = "\nVERIFIED SportsDB CONTEXT ENGINE (V3.5):";
        $lines[] = "Use ONLY these verified match facts for match-specific claims. If a team/match is not listed below, do not say it played last night, won/lost recently, faces a specific next opponent, has a current streak, or sits in a specific standings position.";
        $lines[] = "Data sources: " . ($sources ? implode('; ', array_unique($sources)) : 'configured league endpoints') . ".";
        if (!$selected) {
            $lines[] = "No matching SportsDB events were available. Create a non-specific, forward-looking discussion. Avoid exact scores, dates, opponents, lineups, standings, injuries, or highlights.";
            return implode("\n", $lines) . "\n";
        }

        foreach ($selected as $ev) {
            $status = strtoupper($ev['status'] ?: 'unknown');
            $score = $ev['score'] ? ' Score: ' . $ev['score'] . '.' : '';
            $date = $ev['datetime'] ?: $ev['date'];
            $parts = [
                "- [{$status}] {$ev['home']} vs {$ev['away']}",
                $date ? "Date/time: {$date}." : '',
                $ev['league'] ? "Competition: {$ev['league']}." : '',
                $ev['round'] ? "Round/group: {$ev['round']}." : '',
                $ev['venue'] ? "Venue: {$ev['venue']}." : '',
                $score,
                $ev['id'] ? "Event ID: {$ev['id']}." : '',
                $ev['video'] ? "Verified video/highlight URL: {$ev['video']}." : '',
                "Source: {$ev['source']}."
            ];
            $lines[] = trim(implode(' ', array_filter($parts)));
            if ($useDetails && $ev['id']) {
                $detailBits = self::eventExtraSummary($client, $ev['id'], $useHighlights);
                if ($detailBits) $lines[] = "  Details: " . $detailBits;
            }
        }
        $lines[] = "Timing rules: scheduled events can be previews/match threads; live events can be live threads; complete events can be reactions/highlight/what-next topics. Do not call an unlisted MLS match recent or upcoming.";
        return implode("\n", $lines) . "\n";
    }

    private static function eventExtraSummary(self $client, string $eventId, bool $useHighlights): string {
        $bits = [];
        try {
            if ($useHighlights) {
                $h = $client->eventHighlights($eventId);
                $videos = self::extractVideoUrls($h);
                if ($videos) $bits[] = 'highlights=' . implode(', ', array_slice($videos, 0, 2));
            }
            $tl = self::extractEvents($client->eventTimeline($eventId));
            $timeline = [];
            foreach (array_slice($tl, 0, 8) as $item) {
                $name = $item['strPlayer'] ?? $item['player'] ?? $item['strEvent'] ?? $item['event'] ?? '';
                $type = $item['strTimeline'] ?? $item['type'] ?? $item['strType'] ?? '';
                $time = $item['intTime'] ?? $item['time'] ?? '';
                $team = $item['strTeam'] ?? $item['team'] ?? '';
                $label = trim(($time ? $time . "' " : '') . ($type ? $type . ' ' : '') . $name . ($team ? ' (' . $team . ')' : ''));
                if ($label) $timeline[] = $label;
            }
            if ($timeline) $bits[] = 'timeline=' . implode('; ', $timeline);
            $statsPayload = $client->eventStats($eventId);
            $stats = [];
            foreach (self::extractEvents($statsPayload) as $st) {
                $name = $st['strStat'] ?? $st['stat'] ?? $st['name'] ?? '';
                $home = $st['intHome'] ?? $st['home'] ?? $st['homeValue'] ?? '';
                $away = $st['intAway'] ?? $st['away'] ?? $st['awayValue'] ?? '';
                if ($name && ($home !== '' || $away !== '')) $stats[] = "$name $home-$away";
            }
            if ($stats) $bits[] = 'stats=' . implode('; ', array_slice($stats, 0, 5));
        } catch (Throwable $e) {}
        return implode(' | ', array_filter($bits));
    }

    public static function extractEvents(array $payload): array {
        foreach (['events','event','livescore','results','schedule','data','timeline','stats','tv','lineup','highlights'] as $key) {
            if (isset($payload[$key]) && is_array($payload[$key])) {
                $v = $payload[$key];
                if (isset($v[0]) && is_array($v[0])) return $v;
                if (isset($v['events']) && is_array($v['events'])) return $v['events'];
                if (isset($v['data']) && is_array($v['data'])) return $v['data'];
                if ($v && !isset($v[0])) return [$v];
            }
        }
        if (isset($payload[0]) && is_array($payload[0])) return $payload;
        return [];
    }

    public static function normalizeEvent(array $e): array {
        $home = self::first($e, ['strHomeTeam','homeTeam','home','strHome','home_name','homeTeamName']);
        $away = self::first($e, ['strAwayTeam','awayTeam','away','strAway','away_name','awayTeamName']);
        $hs = self::first($e, ['intHomeScore','homeScore','home_score','intHomeScoreLive']);
        $as = self::first($e, ['intAwayScore','awayScore','away_score','intAwayScoreLive']);
        $statusRaw = strtolower((string)self::first($e, ['strStatus','status','strProgress','progress','statusDescription']));
        $status = 'scheduled';
        if (preg_match('/live|in.?play|half|\d+\s*min|1h|2h/i', $statusRaw)) $status = 'live';
        if (preg_match('/match finished|finished|complete|ft|aet|pen|final/i', $statusRaw)) $status = 'complete';
        if (($hs !== '' && $hs !== null) && ($as !== '' && $as !== null) && preg_match('/past|complete|finished|ft|final/i', $statusRaw)) $status = 'complete';
        $date = self::first($e, ['dateEvent','date','eventDate','strDate']);
        $time = self::first($e, ['strTime','timeEvent','time','strTimestamp']);
        $dt = trim(($date ?: '') . ($time ? ' ' . $time : ''));
        $video = self::first($e, ['strVideo','strHighlights','video','youtube','urlVideo','strYoutube']);
        return [
            'id' => (string)self::first($e, ['idEvent','eventId','id','idAPIfootball']),
            'event_name' => (string)self::first($e, ['strEvent','event','name']),
            'league' => (string)self::first($e, ['strLeague','league','leagueName']),
            'round' => (string)self::first($e, ['intRound','strRound','round','group']),
            'home' => (string)$home,
            'away' => (string)$away,
            'score' => (($hs !== '' && $hs !== null) && ($as !== '' && $as !== null)) ? (string)$hs . '-' . (string)$as : '',
            'date' => (string)$date,
            'datetime' => (string)$dt,
            'status' => $status,
            'status_raw' => $statusRaw,
            'venue' => (string)self::first($e, ['strVenue','venue','venueName']),
            'video' => (string)$video,
        ];
    }

    private static function extractVideoUrls(array $payload): array {
        $urls = [];
        $walk = function($v) use (&$walk, &$urls) {
            if (is_array($v)) { foreach ($v as $vv) $walk($vv); return; }
            if (!is_string($v)) return;
            if (preg_match_all('~https?://[^\s"\']+~', $v, $m)) foreach ($m[0] as $u) if (preg_match('~youtu|video|highlight~i', $u)) $urls[] = $u;
        };
        $walk($payload);
        return array_values(array_unique($urls));
    }

    private static function first(array $arr, array $keys) {
        foreach ($keys as $k) if (array_key_exists($k, $arr) && $arr[$k] !== null && $arr[$k] !== '') return $arr[$k];
        return '';
    }

    private function getCached(string $url, array $headers = [], ?int $minutes = null): array {
        $minutes = $minutes ?? $this->cacheMinutes;
        $dir = dirname(__DIR__) . '/storage/sportsdb-cache';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $file = $dir . '/' . sha1($url . '|' . implode(',', $headers)) . '.json';
        if (is_file($file) && (time() - filemtime($file)) < ($minutes * 60)) {
            $json = json_decode((string)file_get_contents($file), true);
            if (is_array($json)) return $json;
        }
        $json = $this->get($url, $headers);
        @file_put_contents($file, json_encode($json));
        return $json;
    }

    private function get(string $url, array $headers = []): array {
        $headers = $headers ?: ['Accept: application/json'];
        if (!in_array('Accept: application/json', $headers, true)) $headers[] = 'Accept: application/json';
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER=>true, CURLOPT_TIMEOUT=>25, CURLOPT_HTTPHEADER=>$headers, CURLOPT_USERAGENT=>'MLSForumsTopicGenerator/3.5']);
        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($response === false) throw new RuntimeException('TheSportsDB cURL error: ' . $err);
        if ($status < 200 || $status >= 300) throw new RuntimeException('TheSportsDB HTTP ' . $status . ': ' . $response);
        $json = json_decode($response, true);
        return is_array($json) ? $json : [];
    }
}
