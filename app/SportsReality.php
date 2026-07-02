<?php
declare(strict_types=1);

/**
 * MLSForums V3.4 Sports Reality Validation Layer.
 *
 * This layer prevents the generator from inventing recent MLS matches or
 * treating paused competitions as active. It is deliberately conservative:
 * when MLS is paused for the 2026 FIFA World Cup, MLS club topics should be
 * roster, transfer, midseason-review, World Cup-player, or return-from-break
 * discussions unless verified match data has been injected.
 */
class SportsReality {
    public const MLS_PAUSE_START = '2026-05-25';
    public const MLS_RESUME_DATE = '2026-07-16';

    private const MLS_CLUB_TERMS = [
        'atlanta united','austin fc','cf montreal','charlotte fc','chicago fire','colorado rapids','columbus crew',
        'dc united','d.c. united','fc cincinnati','fc dallas','houston dynamo','inter miami','la galaxy','lafc',
        'los angeles fc','minnesota united','nashville sc','new england revolution','new york city fc','nycfc',
        'new york red bulls','orlando city','philadelphia union','portland timbers','real salt lake','san diego fc',
        'san jose earthquakes','seattle sounders','sporting kansas city','st. louis city','st louis city',
        'toronto fc','vancouver whitecaps'
    ];

    public static function mlsStatus(): string {
        $today = date('Y-m-d');
        if ($today >= self::MLS_PAUSE_START && $today < self::MLS_RESUME_DATE) {
            return 'paused_for_world_cup';
        }
        return 'active_or_offseason';
    }

    public static function mlsStatusLabel(): string {
        if (self::mlsStatus() === 'paused_for_world_cup') {
            return 'MLS league play is temporarily on hold while World Cup 2026 is actively underway. Do not create MLS match previews, match reactions, last-night recaps, yesterday result posts, or upcoming MLS opponent posts unless the seed contains verified fixture/result data. Avoid generic MLS pause/break framing. Preferred non-video topics during this window: World Cup match previews/reactions, USMNT/Canada match discussion, MLS players at the World Cup, transfer window discussion, and player-stock discussions tied to the tournament.';
        }
        return 'MLS status is not marked as paused. You may discuss MLS fixtures/results only when supplied by reliable seed/context data; otherwise avoid claiming specific recent scores, opponents, or dates.';
    }

    public static function promptBlock(): string {
        return "Sports reality validation rules:\n"
            . self::mlsStatusLabel() . "\n"
            . "Keep normal MLS club, roster, transfer, supporter, standings, and playoff topics MLS-first. Do not automatically frame them around World Cup context just because the tournament is happening, and do not use placeholders. Avoid repeated break/pause wording. Never use bracketed placeholder names.\n"
            . "Never start a post with 'With the World Cup currently in full swing', 'With World Cup 2026 in full swing', 'With the World Cup 2026 underway', or close variants. Start with the specific MLS club/player/roster/match angle instead.\n"
            . "Only mention World Cup 2026 when the selected forum/topic directly concerns World Cup 2026, USMNT, Canada Soccer, Mexico, international duty, or an MLS player involved in the tournament. Otherwise avoid World Cup references entirely.\n"
            . "Do not invent match facts. If the seed/context does not provide a verified opponent, score, date, or highlight, do not claim one.\n"
            . "Never say a team played last night, lost yesterday, faces a specific next opponent, is on a current winning streak, or sits in an exact standings position unless that detail is present in provided SportsDB/verified seed context.\n"
            . "When MLS is paused, avoid generic MLS club filler topics entirely if the YouTube World Cup highlight engine is enabled. Do not use phrases like World Cup break, World Cup pause, MLS paused for the World Cup, playoff push after the break, or roster decisions during the break. Prefer official World Cup highlight recap topics instead.\n";
    }

    public static function hasMlsClubTerm(string $text): bool {
        $lower = strtolower($text);
        foreach (self::MLS_CLUB_TERMS as $term) {
            if (str_contains($lower, $term)) return true;
        }
        return false;
    }

    public static function rejectReason(string $text): ?string {
        $text = trim($text);
        if ($text === '') return null;
        $lower = strtolower($text);

        if (preg_match('/^\s*(with\s+(?:the\s+)?(?:2026\s+)?world\s+cup\s+(?:currently\s+|now\s+)?(?:in\s+full\s+swing|underway)|as\s+(?:the\s+)?world\s+cup\s+2026\s+continues|with\s+(?:the\s+)?mls\s+paused\s+for\s+the\s+world\s+cup|during\s+the\s+world\s+cup\s+break|as\s+we\s+(?:sit|find\s+ourselves)\s+in\s+(?:this\s+)?(?:the\s+)?world\s+cup\s+(?:pause|break))/i', $text)) {
            return 'Repetitive World Cup pause/break opener detected. Use official World Cup highlight topics or keep MLS club topics MLS-first.';
        }

        if (self::mlsStatus() === 'paused_for_world_cup') {
            $isMlsClub = self::hasMlsClubTerm($lower) || preg_match('/\bmls\b|major league soccer/i', $text);
            if ($isMlsClub) {
                $badPatterns = [
                    '/\blast\s+night(?:\'s)?\b/i',
                    '/\byesterday(?:\'s)?\b/i',
                    '/\brecent\s+(?:match|game|loss|win|draw|result)\b/i',
                    '/\bafter\s+(?:last\s+night\'s\s+)?(?:a\s+)?(?:tough\s+)?(?:loss|win|draw|defeat|victory)\b/i',
                    '/\bafter\s+(?:beating|defeating|losing\s+to|falling\s+to|drawing\s+with)\b/i',
                    '/\bupcoming\s+match\s+against\b/i',
                    '/\bnext\s+(?:match|game|fixture)\s+against\b/i',
                    '/\b(?:faces?|host(?:s)?|visits?|travels?\s+to)\s+[A-Z][A-Za-z .]+\s+(?:this\s+week|tonight|tomorrow|next\s+week|on\s+Saturday|on\s+Sunday)\b/i',
                    '/\bwinning\s+streak\b/i',
                    '/\blosing\s+streak\b/i',
                    '/\bsitting\s+(?:just\s+)?(?:outside|inside|near|in)\s+the\s+playoff\s+spots\b/i',
                    '/\bstandings\s+are\s+shaping\s+up\b/i',
                    '/\bevery\s+match\s+feels\s+crucial\s+now\b/i',
                ];
                foreach ($badPatterns as $rx) {
                    if (preg_match($rx, $text)) {
                        return 'MLS reality mismatch: MLS is paused for the World Cup, but generated content claims a recent/upcoming MLS match or unverified standings context.';
                    }
                }
            }
        }

        return null;
    }
}