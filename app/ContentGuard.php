<?php
declare(strict_types=1);

require_once __DIR__ . '/TemporalAwareness.php';
require_once __DIR__ . '/SportsReality.php';

class ContentGuard {
    public static function currentYear(): int { return (int)date('Y'); }

    public static function hasOutdatedSeasonReference(string $text): bool {
        // Historical references are allowed. Reject only when old seasons are described as future/upcoming.
        $patterns = [
            '/look(?:ing)?\s+ahead\s+to\s+(?:the\s+)?(?:2020|2021|2022|2023|2024|2025)\s+season/i',
            '/upcoming\s+(?:2020|2021|2022|2023|2024|2025)\s+season/i',
            '/ahead\s+of\s+(?:the\s+)?(?:2020|2021|2022|2023|2024|2025)\s+season/i',
            '/next\s+season\s+in\s+(?:2020|2021|2022|2023|2024|2025)/i'
        ];
        foreach ($patterns as $p) if (preg_match($p, $text)) return true;
        return false;
    }

    public static function cleanOutdatedSeasonLanguage(string $text): string {
        $text = TemporalAwareness::cleanTemporalLanguage($text);
        $text = self::cleanRepetitiveWorldCupLanguage($text);
        $text = preg_replace('/As\s+we\s+look\s+ahead\s+to\s+the\s+20\d{2}\s+season,?/i', 'As the current MLS season continues,', $text);
        $text = preg_replace('/looking\s+ahead\s+to\s+the\s+20\d{2}\s+season/i', 'looking at the current MLS season', $text);
        $text = preg_replace('/upcoming\s+20\d{2}\s+season/i', 'current season', $text);
        return trim($text);
    }

    public static function cleanRepetitiveWorldCupLanguage(string $text): string {
        $patterns = [
            '/^\s*With\s+the\s+World\s+Cup\s+currently\s+in\s+full\s+swing,?\s*/i',
            '/^\s*With\s+the\s+2026\s+World\s+Cup\s+currently\s+in\s+full\s+swing,?\s*/i',
            '/^\s*With\s+World\s+Cup\s+2026\s+in\s+full\s+swing,?\s*/i',
            '/^\s*With\s+the\s+World\s+Cup\s+2026\s+underway,?\s*/i',
            '/^\s*As\s+the\s+World\s+Cup\s+2026\s+continues,?\s*/i',
            '/^\s*As\s+World\s+Cup\s+2026\s+continues,?\s*/i',
            '/^\s*As\s+the\s+World\s+Cup\s+continues\s+to\s+dominate\s+the\s+soccer\s+conversation,?\s*/i',
            '/^\s*With\s+MLS\s+paused\s+for\s+the\s+World\s+Cup,?\s*/i',
            '/^\s*With\s+the\s+MLS\s+paused\s+for\s+the\s+World\s+Cup,?\s*/i',
            '/^\s*During\s+the\s+World\s+Cup\s+break,?\s*/i',
            '/^\s*As\s+we\s+(?:sit|find\s+ourselves)\s+in\s+(?:this\s+)?(?:the\s+)?World\s+Cup\s+(?:pause|break),?\s*/i',
            '/^\s*With\s+the\s+World\s+Cup\s+now\s+in\s+full\s+swing,?\s*/i'
        ];
        foreach ($patterns as $pattern) {
            $text = preg_replace($pattern, '', $text);
        }
        return trim((string)$text);
    }

    public static function validateGenerated(array $gen): void {
        $combined = trim(($gen['title'] ?? '') . "\n" . ($gen['body'] ?? '') . "\n" . ($gen['meta'] ?? ''));
        if (preg_match('/\[[A-Za-z0-9 _.-]{2,60}\]/', $combined)) {
            throw new RuntimeException('Generated content rejected: placeholder text detected.');
        }
        if ($reason = TemporalAwareness::rejectReason($combined)) {
            throw new RuntimeException('Generated content rejected: ' . $reason . ' The generator will try again next run.');
        }
        if ($reason = SportsReality::rejectReason($combined)) {
            throw new RuntimeException('Generated content rejected: ' . $reason . ' The generator will try again next run.');
        }
        if (self::hasOutdatedSeasonReference($combined)) {
            throw new RuntimeException('Generated content rejected: outdated future-season reference detected. Historical old-season references are allowed only when clearly written as history. The generator will try again next run.');
        }

        $blockedTournamentPhrases = [
            '/\bworld cup break\b/i',
            '/\bworld cup pause\b/i',
            '/\bmls paused for the world cup\b/i',
            '/\bmls pause\b/i',
            '/\bmls on hold\b/i',
            '/\bwith the world cup 2026 in full swing\b/i',
            '/\bwith the world cup currently in full swing\b/i',
            '/\bworld cup 2026 in full swing\b/i',
            '/\bplayoff push after the break\b/i',
            '/\bplayoff race looming after the break\b/i',
            '/\bwhen mls resumes\b/i',
            '/\bleague resumes\b/i',
            '/\bafter the world cup\b/i',
            '/\bduring the break\b/i',
            '/\bduring the world cup\b/i',
            '/\bcapitalize on the break\b/i',
            '/\broster decisions during the world cup/i',
            '/\btransfer targets? for .* during the world cup/i',
            '/\btransfer targets? during the world cup/i',
            '/\byoung talent during the world cup/i',
            '/\bplayers? in world cup 2026/i',
            '/\bmls players impacting the world cup/i',
            '/\bimpacting the world cup so far/i',
            "/\bplayers in world cup 2026:\s*who'?s shining\b/i",
            "/\bwho'?s shining\??\b/i"
        ];
        foreach ($blockedTournamentPhrases as $rx) {
            if (preg_match($rx, $combined)) {
                throw new RuntimeException('Generated content rejected: generic World Cup break/pause wording detected.');
            }
        }
        $stockOpeners = [
            '/^\s*with\s+the\s+world\s+cup\s+currently\s+in\s+full\s+swing/i',
            '/^\s*with\s+the\s+2026\s+world\s+cup\s+currently\s+in\s+full\s+swing/i',
            '/^\s*with\s+world\s+cup\s+2026\s+in\s+full\s+swing/i',
            '/^\s*with\s+the\s+world\s+cup\s+2026\s+underway/i',
            '/^\s*as\s+the\s+world\s+cup\s+2026\s+continues/i',
            '/^\s*as\s+world\s+cup\s+2026\s+continues/i',
            '/^\s*as\s+the\s+world\s+cup\s+continues\s+to\s+dominate\s+the\s+soccer\s+conversation/i',
            '/^\s*with\s+mls\s+in\s+full\s+swing/i',
            '/^\s*with\s+mls\s+paused\s+for\s+the\s+world\s+cup/i',
            '/^\s*with\s+the\s+mls\s+paused\s+for\s+the\s+world\s+cup/i',
            '/^\s*during\s+the\s+world\s+cup\s+break/i',
            '/^\s*as\s+we\s+(?:sit|find\s+ourselves)\s+in\s+(?:this\s+)?(?:the\s+)?world\s+cup\s+(?:pause|break)/i',
            '/^\s*with\s+the\s+world\s+cup\s+now\s+in\s+full\s+swing/i',
        ];
        foreach ($stockOpeners as $rx) {
            if (preg_match($rx, trim((string)($gen['body'] ?? '')))) {
                throw new RuntimeException('Generated content rejected: repetitive stock opener detected. The generator will try again with a more specific MLS-first opening.');
            }
        }
    }
}