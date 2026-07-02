<?php
declare(strict_types=1);

require_once __DIR__ . '/InvisionApi.php';

class ForumIntelligence {
    public static function ensureTable(): void {
        db()->exec("CREATE TABLE IF NOT EXISTS forum_intelligence (
            id INT AUTO_INCREMENT PRIMARY KEY,
            forum_id INT NOT NULL UNIQUE,
            forum_name VARCHAR(255) NOT NULL,
            forum_description TEXT NULL,
            ai_focus TEXT NULL,
            seed_keywords TEXT NULL,
            avoid_topics TEXT NULL,
            topic_rules TEXT NULL,
            enabled TINYINT(1) NOT NULL DEFAULT 0,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )");
    }

    public static function syncFromApi(InvisionApi $api): int {
        self::ensureTable();
        $raw = $api->forums();
        $items = $raw['results'] ?? $raw;
        $count = 0;
        foreach ($items as $f) {
            $id = $f['id'] ?? $f['forum_id'] ?? $f['node_id'] ?? null;
            if (!$id) continue;
            $name = html_entity_decode((string)($f['name'] ?? $f['title'] ?? ('Forum ' . $id)));
            $desc = strip_tags(html_entity_decode((string)($f['description'] ?? $f['desc'] ?? '')));
            $stmt = db()->prepare('INSERT INTO forum_intelligence (forum_id, forum_name, forum_description, ai_focus, enabled) VALUES (?,?,?,?,0)
                ON DUPLICATE KEY UPDATE forum_name=VALUES(forum_name), forum_description=VALUES(forum_description)');
            $stmt->execute([(int)$id, $name, $desc, self::defaultFocus($name, $desc)]);
            $count++;
        }
        return $count;
    }

    public static function all(): array {
        self::ensureTable();
        return db()->query('SELECT * FROM forum_intelligence ORDER BY forum_name ASC')->fetchAll();
    }

    public static function enabled(array $settings, ?InvisionApi $api = null): array {
        self::ensureTable();
        $rows = db()->query('SELECT * FROM forum_intelligence WHERE enabled=1 ORDER BY forum_name ASC')->fetchAll();
        if ($rows) return array_map([self::class, 'normalizeRow'], $rows);

        // Backward-compatible fallback for installs that have not configured intelligence yet.
        if ($api) {
            $raw = $api->forums();
            $items = $raw['results'] ?? $raw;
            $allowed = array_filter(array_map('trim', explode(',', (string)($settings['enabled_forum_ids'] ?? ''))));
            $forums = [];
            foreach ($items as $f) {
                $id = $f['id'] ?? $f['forum_id'] ?? $f['node_id'] ?? null;
                if (!$id) continue;
                if ($allowed && !in_array((string)$id, $allowed, true)) continue;
                $name = html_entity_decode((string)($f['name'] ?? $f['title'] ?? ('Forum '.$id)));
                $desc = strip_tags(html_entity_decode((string)($f['description'] ?? '')));
                $forums[] = self::normalizeRow([
                    'forum_id'=>(int)$id,
                    'forum_name'=>$name,
                    'forum_description'=>$desc,
                    'ai_focus'=>self::defaultFocus($name, $desc),
                    'seed_keywords'=>'',
                    'avoid_topics'=>'',
                    'topic_rules'=>'',
                    'enabled'=>1
                ]);
            }
            return $forums;
        }
        return [];
    }

    public static function saveFromPost(array $post): void {
        self::ensureTable();
        $ids = $post['fi_forum_id'] ?? [];
        foreach ($ids as $idx => $forumId) {
            $forumId = (int)$forumId;
            if (!$forumId) continue;
            $stmt = db()->prepare('UPDATE forum_intelligence SET enabled=?, ai_focus=?, seed_keywords=?, avoid_topics=?, topic_rules=? WHERE forum_id=?');
            $stmt->execute([
                !empty($post['fi_enabled'][$forumId]) ? 1 : 0,
                trim((string)($post['fi_focus'][$idx] ?? '')),
                trim((string)($post['fi_seeds'][$idx] ?? '')),
                trim((string)($post['fi_avoid'][$idx] ?? '')),
                trim((string)($post['fi_rules'][$idx] ?? '')),
                $forumId
            ]);
        }
    }

    public static function describe(array $forum): string {
        $parts = [];
        $parts[] = 'Forum ID: ' . (int)($forum['id'] ?? $forum['forum_id'] ?? 0);
        $parts[] = 'Forum name: ' . (string)($forum['name'] ?? $forum['forum_name'] ?? '');
        if (!empty($forum['description'])) $parts[] = 'Forum description: ' . (string)$forum['description'];
        if (!empty($forum['ai_focus'])) $parts[] = 'AI focus: ' . (string)$forum['ai_focus'];
        if (!empty($forum['seed_keywords'])) $parts[] = 'Preferred keywords/topics: ' . (string)$forum['seed_keywords'];
        if (!empty($forum['avoid_topics'])) $parts[] = 'Avoid topics/angles: ' . (string)$forum['avoid_topics'];
        if (!empty($forum['topic_rules'])) {
            $parts[] = "Forum Topic Rules (must follow): " . (string)$forum['topic_rules'];
            $parts[] = 'These forum topic rules are higher priority than author persona style. If a persona suggests an angle that conflicts with these rules, ignore the persona angle.';
        }
        return implode("\n", $parts);
    }

    private static function normalizeRow(array $row): array {
        return [
            'id' => (int)($row['forum_id'] ?? $row['id'] ?? 0),
            'name' => (string)($row['forum_name'] ?? $row['name'] ?? ''),
            'description' => (string)($row['forum_description'] ?? $row['description'] ?? ''),
            'ai_focus' => (string)($row['ai_focus'] ?? ''),
            'seed_keywords' => (string)($row['seed_keywords'] ?? ''),
            'avoid_topics' => (string)($row['avoid_topics'] ?? ''),
            'topic_rules' => (string)($row['topic_rules'] ?? ''),
            'enabled' => !empty($row['enabled']) ? 1 : 0,
        ];
    }

    private static function defaultFocus(string $name, string $desc = ''): string {
        $hay = strtolower($name . ' ' . $desc);
        if (str_contains($hay, 'inter miami')) return 'Inter Miami CF discussion including Messi, match reactions, transfers, lineups, playoff chances, stadium news, supporters, and MLS results.';
        if (str_contains($hay, 'lafc') || str_contains($hay, 'los angeles fc')) return 'LAFC discussion including match results, tactics, transfers, supporters, rivalry games, and MLS Cup ambitions.';
        if (str_contains($hay, 'la galaxy')) return 'LA Galaxy discussion including roster moves, match reactions, rivals, club history, stadium atmosphere, and MLS standings.';
        if (str_contains($hay, 'seattle sounders')) return 'Seattle Sounders discussion including matches, tactics, roster moves, CONCACAF, supporters, and playoff expectations.';
        if (str_contains($hay, 'atlanta united')) return 'Atlanta United discussion including match reactions, transfers, coaching, supporters, Mercedes-Benz Stadium atmosphere, and MLS form.';
        if (str_contains($hay, 'cincinnati')) return 'FC Cincinnati discussion including MLS form, roster moves, tactics, supporters, and playoff expectations.';
        if (str_contains($hay, 'columbus crew')) return 'Columbus Crew discussion including match tactics, roster moves, supporters, rivals, and MLS Cup expectations.';
        if (str_contains($hay, 'austin fc')) return 'Austin FC discussion including match reactions, roster moves, supporters, stadium atmosphere, and MLS form.';
        if (str_contains($hay, 'orlando city')) return 'Orlando City SC discussion including match reactions, transfers, supporters, rivalries, and MLS standings.';
        if (str_contains($hay, 'minnesota united')) return 'Minnesota United discussion including match form, roster moves, supporters, tactics, and MLS results.';
        if (str_contains($hay, 'new york red bulls')) return 'New York Red Bulls discussion including matches, academy players, tactics, roster moves, and rivalry games.';
        if (str_contains($hay, 'nashville sc')) return 'Nashville SC discussion including match reactions, roster moves, tactics, supporters, and MLS standings.';
        if (str_contains($hay, 'charlotte fc')) return 'Charlotte FC discussion including match reactions, roster moves, supporters, stadium atmosphere, and MLS growth.';
        if (str_contains($hay, 'philadelphia union')) return 'Philadelphia Union discussion including academy talent, match tactics, roster moves, supporters, and playoff chances.';
        if (str_contains($hay, 'portland timbers')) return 'Portland Timbers discussion including supporters, rivalries, match reactions, roster moves, and MLS form.';
        if (str_contains($hay, 'st. louis') || str_contains($hay, 'st louis')) return 'St. Louis CITY SC discussion including match reactions, supporters, roster moves, stadium atmosphere, and MLS growth.';
        if (str_contains($hay, 'world cup')) return 'World Cup 2026 discussion including host cities, match schedules, teams, stadiums, travel, USA, Canada, Mexico, and tournament storylines.';
        if (str_contains($hay, 'usmnt') || str_contains($hay, 'canada soccer') || str_contains($hay, 'canmnt')) return 'USMNT and Canada Soccer discussion including national teams, MLS players, prospects, World Cup roster battles, qualifying, and international matches.';
        if (str_contains($hay, 'transfer') || str_contains($hay, 'roster')) return 'MLS transfers and roster discussion including rumors, confirmed signings, DP/U22 slots, trades, loans, contracts, depth charts, and salary-cap implications.';
        if (str_contains($hay, 'matchday') || str_contains($hay, 'central')) return 'MLS matchday discussion including previews, live reactions, lineups, tactics, player performances, referee moments, and post-match takeaways.';
        if (str_contains($hay, 'news') || str_contains($hay, 'rumor')) return 'MLS news and rumors including club updates, league announcements, credible transfer reports, injuries, coaching news, and stadium developments.';
        if (str_contains($hay, 'supporter') || str_contains($hay, 'travel')) return 'MLS supporters culture including chants, tifos, away travel, stadium atmosphere, rivalries, tailgates, and fan experiences.';
        if (str_contains($hay, 'playoff') || str_contains($hay, 'mls cup')) return 'MLS Cup and playoff discussion including contenders, brackets, seeding, knockout matches, tactics, and championship storylines.';
        if (str_contains($hay, 'fantasy') || str_contains($hay, 'gaming')) return 'Fantasy MLS and soccer gaming discussion including picks, player values, strategy, matchups, and MLS-related games.';
        if (str_contains($hay, 'off topic')) return 'Light off-topic soccer-adjacent discussion for MLSForums members. Keep it community-friendly and relevant where possible.';
        return 'Major League Soccer discussion including MLS clubs, players, match results, transfers, supporters, rivalries, playoffs, and soccer fan conversation.';
    }
}

