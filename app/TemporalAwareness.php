<?php
declare(strict_types=1);

/**
 * MLSForums V3.4 Temporal Awareness Layer.
 * Keeps sports topics aligned with the actual date: future events are future,
 * live/current competitions are current, completed matches are past, and
 * historical discussions identify the timeframe clearly.
 */
class TemporalAwareness {
    public const WORLD_CUP_START = '2026-06-11';
    public const WORLD_CUP_FINAL = '2026-07-19';

    public static function currentDateLabel(): string {
        return date('F j, Y');
    }

    public static function worldCupStatus(): string {
        $today = date('Y-m-d');
        if ($today < self::WORLD_CUP_START) return 'not_started';
        if ($today > self::WORLD_CUP_FINAL) return 'completed';
        return 'underway';
    }

    public static function worldCupStatusLabel(): string {
        return match (self::worldCupStatus()) {
            'not_started' => 'The 2026 FIFA World Cup has not started yet. World Cup tournament-wide content may discuss upcoming fixtures and preparation, but only for dates still in the future.',
            'completed' => 'The 2026 FIFA World Cup is complete. World Cup content should be framed as recap, reaction, historical review, legacy discussion, or looking ahead from completed results.',
            default => 'The 2026 FIFA World Cup is underway. Do not describe the tournament itself as upcoming, around the corner, before kickoff, or in final preparations. Discuss matches already played, current group situations, today/next fixtures, highlights, reactions, and what results mean going forward.'
        };
    }

    public static function mlsSeasonStatusLabel(): string {
        $today = date('Y-m-d');
        if ($today >= '2026-05-25' && $today < '2026-07-16') return 'MLS is paused for the 2026 FIFA World Cup. Do not write MLS club posts as if matches happened last night, yesterday, or are happening next week. Focus on the World Cup break, transfers, roster reset, playoff push after MLS resumes, or MLS players at the World Cup.';
        $m = (int)date('n');
        if ($m >= 2 && $m <= 10) return 'The MLS regular season is active. Do not write as if the season has not started. Use current-season context only when it is supported by verified seed data. Do not invent recent scores, opponents, streaks, or standings positions.';
        if ($m === 11 || $m === 12) return 'MLS is in the late-season/playoff/offseason transition window depending on club status. Be careful to distinguish completed regular-season results, playoff matches, offseason roster decisions, and next-season planning.';
        return 'MLS is in preseason/offseason context. Future-season language is allowed only for matches, roster moves, and events actually still ahead.';
    }

    public static function promptBlock(): string {
        return "Temporal awareness rules for sports content:\n"
            . "Today's date is " . self::currentDateLabel() . ".\n"
            . self::mlsSeasonStatusLabel() . "\n"
            . self::worldCupStatusLabel() . "\n"
            . "Before writing, classify the topic internally as ONE of: Future Event, Current/Ongoing Event, Past Event/Match Reaction, or Historical Discussion. Do not print the classification.\n"
            . "Future events: use future wording such as upcoming, next match, scheduled for, heading into, or looking ahead only when the event date is still ahead of today's date.\n"
            . "Current/ongoing events: use language such as currently, so far, after the opening matches, through the group stage, today's match, next fixture, and what it means going forward.\n"
            . "Past events and completed matches: use past/reaction wording such as after the match, following the result, yesterday's game, the final score, highlights, turning point, and what this result changes next.\n"
            . "Historical topics: clearly identify the historical timeframe and do not confuse older seasons with the current season.\n"
            . "Prefer forward-looking fan discussion even when reviewing a past result: what changes next, who should start next, how the table/playoff race/group changes, or what supporters should watch for.\n"
            . "Never describe an ongoing tournament as not yet started. Never describe a completed match as upcoming. Never describe a future match as already completed. Never describe 2024 or 2025 as a future MLS season.\n";
    }

    public static function rejectReason(string $text): ?string {
        $text = trim($text);
        if ($text === '') return null;
        $wcStarted = self::worldCupStatus() !== 'not_started';
        if ($wcStarted && preg_match('/world\s+cup/i', $text)) {
            $bad = [
                '/world\s+cup\s+2026\s+(?:is\s+)?(?:just\s+)?around\s+the\s+corner/i',
                '/(?:with\s+)?the\s+world\s+cup\s+2026\s+(?:just\s+)?around\s+the\s+corner/i',
                '/upcoming\s+world\s+cup(?!\s+(?:match|fixture|game))/i',
                '/ahead\s+of\s+the\s+world\s+cup(?!\s+(?:match|fixture|game))/i',
                '/leading\s+up\s+to\s+the\s+(?:world\s+cup|tournament)/i',
                '/before\s+the\s+(?:world\s+cup|tournament)\s+(?:starts|begins|kicks\s+off)/i',
                '/final\s+preparations?\s+(?:for|ahead\s+of)\s+the\s+(?:world\s+cup|tournament)/i',
                '/prepar(?:e|ing|ation|ations)\s+(?:for|ahead\s+of)\s+the\s+(?:world\s+cup|tournament)(?!\s+(?:match|fixture|game))/i',
                '/host\s+cities\s+(?:are\s+)?(?:set\s+to\s+host|will\s+host)\s+some\s+key\s+games/i',
                '/selection\s+of\s+host\s+cities\s+is\s+(?:also\s+)?intriguing/i',
            ];
            foreach ($bad as $rx) {
                if (preg_match($rx, $text)) return 'World Cup temporal mismatch: tournament is already underway, but generated content treats it as not started.';
            }
        }
        if (preg_match('/\b(?:2024|2025)\s+(?:MLS\s+)?season\b/i', $text) && preg_match('/\b(?:upcoming|next|future|look(?:ing)?\s+ahead|prepar(?:e|ing|ation|ations))\b/i', $text)) {
            return 'MLS season temporal mismatch: old season referenced as future/upcoming.';
        }
        if (preg_match('/\b(?:2020|2021|2022|2023|2024|2025)\s+season\b/i', $text) && preg_match('/\b(?:upcoming|next|future)\b/i', $text)) {
            return 'Outdated season reference detected.';
        }
        return null;
    }

    public static function cleanTemporalLanguage(string $text): string {
        if (self::worldCupStatus() !== 'not_started') {
            $text = preg_replace('/With\s+the\s+World\s+Cup\s+2026\s+just\s+around\s+the\s+corner,?/i', 'With the World Cup 2026 underway,', $text);
            $text = preg_replace('/the\s+upcoming\s+World\s+Cup(?!\s+(?:match|fixture|game))/i', 'the ongoing World Cup', $text);
            $text = preg_replace('/leading\s+up\s+to\s+the\s+tournament/i', 'as the tournament continues', $text);
            $text = preg_replace('/final\s+preparations?\s+(?:for|ahead\s+of)\s+the\s+tournament/i', 'adjustments during the tournament', $text);
            $text = preg_replace('/preparing\s+for\s+the\s+World\s+Cup(?!\s+(?:match|fixture|game))/i', 'adjusting during the World Cup', $text);
        }
        return $text;
    }
}
