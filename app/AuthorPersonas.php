<?php
declare(strict_types=1);

class AuthorPersonas {
    public static function ensureTable(): void {
        db()->exec("CREATE TABLE IF NOT EXISTS author_personas (
            id INT AUTO_INCREMENT PRIMARY KEY,
            member_id INT NOT NULL UNIQUE,
            display_name VARCHAR(190) NULL,
            persona_key VARCHAR(80) NOT NULL DEFAULT 'forum_member',
            persona_notes TEXT NULL,
            enabled TINYINT(1) NOT NULL DEFAULT 1,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )");
    }

    public static function all(): array {
        self::ensureTable();
        return db()->query('SELECT * FROM author_personas ORDER BY member_id ASC')->fetchAll();
    }

    public static function saveFromPost(array $post): void {
        self::ensureTable();
        $idsRaw = trim((string)($post['persona_member_ids'] ?? ''));
        $seen = [];
        foreach (preg_split('/[\r\n,]+/', $idsRaw) as $chunk) {
            $id = (int)trim($chunk);
            if ($id > 0) $seen[] = $id;
        }
        foreach (($post['persona_existing_id'] ?? []) as $idx => $memberId) {
            $memberId = (int)$memberId;
            if ($memberId <= 0) continue;
            $seen[] = $memberId;
            $stmt = db()->prepare('INSERT INTO author_personas (member_id, display_name, persona_key, persona_notes, enabled) VALUES (?,?,?,?,?)
                ON DUPLICATE KEY UPDATE display_name=VALUES(display_name), persona_key=VALUES(persona_key), persona_notes=VALUES(persona_notes), enabled=VALUES(enabled)');
            $stmt->execute([
                $memberId,
                trim((string)($post['persona_display_name'][$idx] ?? '')),
                self::validKey((string)($post['persona_key'][$idx] ?? 'forum_member')),
                trim((string)($post['persona_notes'][$idx] ?? '')),
                !empty($post['persona_enabled'][$memberId]) ? 1 : 0
            ]);
        }
        foreach (array_unique($seen) as $id) {
            $stmt = db()->prepare('INSERT IGNORE INTO author_personas (member_id, display_name, persona_key, persona_notes, enabled) VALUES (?,?,?,?,1)');
            $stmt->execute([$id, self::defaultNameForId($id), self::defaultKeyForId($id), '']);
        }
    }

    public static function choose(array $settings): array {
        self::ensureTable();
        $rows = db()->query('SELECT * FROM author_personas WHERE enabled=1 ORDER BY RAND() LIMIT 1')->fetchAll();
        if ($rows) return self::normalize($rows[0]);
        $ids = [];
        if (!empty($settings['author_member_ids'])) {
            foreach (preg_split('/[,\s]+/', (string)$settings['author_member_ids']) as $id) {
                $id = (int)trim($id);
                if ($id > 0) $ids[] = $id;
            }
        }
        if (!$ids && !empty($settings['author_member_id'])) $ids[] = (int)$settings['author_member_id'];
        $ids = array_values(array_unique(array_filter($ids)));
        $memberId = $ids ? $ids[array_rand($ids)] : null;
        $key = $memberId ? self::defaultKeyForId((int)$memberId) : 'forum_member';
        return [
            'member_id' => $memberId,
            'display_name' => $memberId ? self::defaultNameForId((int)$memberId) : '',
            'persona_key' => $key,
            'persona_notes' => '',
            'prompt' => self::personaPrompt($key, '')
        ];
    }

    public static function normalize(array $row): array {
        $key = self::validKey((string)($row['persona_key'] ?? 'forum_member'));
        $notes = (string)($row['persona_notes'] ?? '');
        return [
            'member_id' => (int)($row['member_id'] ?? 0),
            'display_name' => (string)($row['display_name'] ?? ''),
            'persona_key' => $key,
            'persona_notes' => $notes,
            'prompt' => self::personaPrompt($key, $notes)
        ];
    }

    public static function personaOptions(): array {
        return [
            'forum_member' => 'General MLS forum member',
            'matchday_mike' => 'MatchdayMike - match reactions and lineups',
            'transfer_tracker' => 'TransferTracker - rumors/signings/contracts',
            'mls_insider' => 'MLSInsider - league news/expansion/business',
            'supporters_section' => 'SupportersSection - fan culture/away days/atmosphere',
            'usmnt_fan' => 'USMNTFan - USMNT and American prospects',
            'canadian_footy' => 'CanadianFooty - Canada Soccer and Canadian clubs',
            'worldcup_watcher' => 'WorldCupWatcher - World Cup 2026/international soccer'
        ];
    }

    private static function validKey(string $key): string {
        return array_key_exists($key, self::personaOptions()) ? $key : 'forum_member';
    }

    private static function defaultKeyForId(int $id): string {
        return match ($id) {
            3 => 'matchday_mike',
            4 => 'transfer_tracker',
            5 => 'mls_insider',
            6 => 'supporters_section',
            7 => 'usmnt_fan',
            8 => 'canadian_footy',
            9 => 'worldcup_watcher',
            default => 'forum_member'
        };
    }

    private static function defaultNameForId(int $id): string {
        return match ($id) {
            3 => 'MatchdayMike',
            4 => 'TransferTracker',
            5 => 'MLSInsider',
            6 => 'SupportersSection',
            7 => 'USMNTFan',
            8 => 'CanadianFooty',
            9 => 'WorldCupWatcher',
            default => ''
        };
    }

    private static function personaPrompt(string $key, string $notes): string {
        $base = match ($key) {
            'matchday_mike' => 'Write like a regular MLS supporter reacting to matches, lineups, tactics, form, managers, big moments, and what fans noticed during the game. Keep it conversational and matchday-focused.',
            'transfer_tracker' => 'Write like a member who closely follows MLS roster moves, transfer rumors, contracts, salary cap implications, loans, DP spots, U22 initiative signings, and club depth charts. Stay grounded and avoid presenting rumors as confirmed.',
            'mls_insider' => 'Write like a league-wide MLS observer interested in expansion, stadiums, league rules, club strategy, playoffs, scheduling, Apple/TV coverage, and overall MLS growth. Keep it useful for fans, not corporate.',
            'supporters_section' => 'Write like a supporters-section regular who cares about chants, tifos, rivalries, atmosphere, away travel, stadium experience, and fan culture. Keep it passionate but respectful.',
            'usmnt_fan' => 'Write like a fan following the USMNT, American MLS players, youth development, World Cup roster battles, and how MLS form affects national team chances.',
            'canadian_footy' => 'Write like a Canadian soccer supporter following Canadian MLS clubs, the CanMNT, Canadian players, CPL connections, and World Cup 2026 interest in Canada.',
            'worldcup_watcher' => 'Write like a fan tracking World Cup 2026, host cities, qualifying, groups, international teams, US/Canada/Mexico angles, travel, stadiums, and tournament storylines.',
            default => 'Write like a regular MLSForums member who is genuinely curious and wants replies from other soccer fans. Keep it natural, specific, and discussion-oriented.'
        };
        if (trim($notes) !== '') $base .= "\nAdditional persona notes: " . trim($notes);
        return $base;
    }
}
