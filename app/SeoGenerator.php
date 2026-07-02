<?php
declare(strict_types=1);

class SeoGenerator {
    public static function generate(string $keyword, string $forumName = '', int $wordCount = 700, bool $includeImages = false, bool $includeVideo = false, string $contentStyle = 'forum_discussion'): array {
        $kw = trim($keyword) ?: self::randomSeed();
        $naturalKw = self::naturalPhrase($kw);
        $title = self::title($naturalKw, $contentStyle);
        $meta = substr("A soccer forum discussion about {$naturalKw}, with MLS fan opinions, match context, roster questions, and supporter reactions.", 0, 155);
        $tags = self::tags($kw, $forumName);
        $body = self::body($naturalKw, $wordCount, $includeVideo, $contentStyle);
        return array_merge(compact('title', 'body', 'meta', 'tags'), [
            'image_search'=>'', 'image_caption'=>'', 'video_search'=>'', 'video_reason'=>'',
            'quality_score'=>55, 'forum_match_score'=>60, 'specificity_score'=>45, 'duplicate_risk_score'=>50
        ]);
    }

    public static function randomSeed(?string $seedText = null): string {
        $defaults = [
            'Inter Miami playoff chances', 'Lionel Messi minutes management', 'LAFC transfer rumors',
            'Seattle Sounders match preview', 'MLS Cup contender debate', 'USMNT MLS player form',
            'Canada Soccer World Cup 2026 outlook', 'MLS expansion clubs', 'supporters section atmosphere',
            'MLS roster rules and DP spots', 'young MLS prospects to watch', 'World Cup 2026 host cities',
            'MLS transfer window needs', 'matchday lineup debate', 'MLS rivalry weekend'
        ];
        $custom = [];
        if ($seedText) {
            foreach (preg_split('/\r\n|\r|\n/', $seedText) as $line) {
                $line = trim($line);
                if ($line !== '') $custom[] = $line;
            }
        }
        $pool = $custom ?: $defaults;
        return $pool[array_rand($pool)];
    }

    private static function naturalPhrase(string $value): string {
        $value = trim(preg_replace('/\s+/', ' ', $value));
        $value = ucwords(strtolower($value));
        $replacements = ['Mls'=>'MLS','Usmnt'=>'USMNT','Canmnt'=>'CanMNT','Lafc'=>'LAFC','La Galaxy'=>'LA Galaxy','Fc'=>'FC','Cf'=>'CF','Sc'=>'SC','City Sc'=>'CITY SC'];
        return str_replace(array_keys($replacements), array_values($replacements), $value);
    }

    private static function title(string $kw, string $contentStyle): string {
        $kw = self::cleanSeedPhrase($kw);
        $templates = [
            "What Do MLS Fans Make of {$kw}?",
            "Is {$kw} Getting Enough Attention?",
            "How Big of a Factor Could {$kw} Be This Season?",
            "What Would You Change About {$kw}?",
            "Is {$kw} a Bigger Story Than People Think?",
            "What Are You Watching Closely With {$kw}?"
        ];
        return self::cleanTitle($templates[array_rand($templates)]);
    }

    private static function tags(string $kw, string $forumName): array {
        $base = strtolower(trim($kw));
        $tags = [$base, str_replace(' ', '-', $base), 'mls', 'soccer'];
        if ($forumName) $tags[] = strtolower(html_entity_decode($forumName));
        return array_values(array_unique(array_filter(array_slice($tags, 0, 8))));
    }

    private static function body(string $kw, int $wordCount, bool $includeVideo, string $contentStyle): string {
        $target = max(250, min(1200, $wordCount));
        $paragraphs = [];
        $paragraphs[] = "I was looking at {$kw} again and thought it could make for a good MLS discussion here.";
        $paragraphs[] = "The part I keep coming back to is how much context matters. A roster move, lineup choice, injury update, or run of form can look very different depending on the club, schedule, and expectations around the season.";
        $paragraphs[] = "I also think MLS conversations are better when people look past the headline and get into the details. Sometimes the real question is not whether something is good or bad, but whether it actually fits the team and the way they want to play.";
        if ($includeVideo) $paragraphs[] = "If anyone has a good highlight clip, press conference, or match recap related to this, it would be interesting to compare what we saw.";
        $extras = [
            "Another angle is how supporters are reacting. Sometimes the fan base sees something before it shows up clearly in the standings.",
            "The timing could also matter. What looks like a small issue in May can become a much bigger deal once the playoff race tightens up.",
            "I would be curious how fans of other clubs see it too, because MLS teams often deal with similar problems in very different ways.",
            "This is also where the league's roster rules make things interesting. One decision can affect depth, cap flexibility, and how aggressive a club can be later."
        ];
        $i=0; while (self::wordCount(implode("\n\n", $paragraphs)) < $target && $i < count($extras)) $paragraphs[]=$extras[$i++];
        $paragraphs[] = "What do you think is the most important thing to watch here? Is this something that could really affect the season, or is it getting more attention than it deserves?";
        return self::cleanPlainText(implode("\n\n", $paragraphs));
    }

    public static function cleanPlainText(string $text): string {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/<\s*br\s*\/?>/i', "\n", $text);
        $text = preg_replace('/<\s*\/p\s*>/i', "\n\n", $text);
        $text = preg_replace('/<\s*p[^>]*>/i', '', $text);
        $text = preg_replace('/<[^>]+>/', '', $text);
        $text = preg_replace('/\[(\/)?(b|i|u|url|quote|size|color|font)[^\]]*\]/i', '', $text);
        $text = preg_replace('/^\s{0,3}#{1,6}\s+/m', '', $text);
        $text = str_replace(['**','__','`'], '', $text);
        $lines = explode("\n", $text);
        $clean = [];
        foreach ($lines as $line) $clean[] = trim(preg_replace('/[ \t]+/', ' ', $line));
        $text = implode("\n", $clean);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);
        return trim($text);
    }

    private static function cleanSeedPhrase(string $seed): string {
        $seed = self::cleanPlainText($seed);
        $seed = trim(preg_replace('/\s+/', ' ', $seed));
        $seed = preg_replace('/^(why|what|could|do|does|is|are|has|have)\s+/i', '', $seed);
        $seed = preg_replace('/\?+$/', '', $seed);
        return trim($seed);
    }

    private static function cleanTitle(string $title): string {
        $title = self::cleanPlainText($title);
        $title = trim(preg_replace('/\s+/', ' ', $title));
        $badPatterns = [
            '/\bWhy\s+Are\s+Why\b/i' => 'Why',
            '/\bWhat\s+Is\s+What\b/i' => 'What',
            '/\bCould\s+Could\b/i' => 'Could',
            '/\bDo\s+Do\b/i' => 'Do',
            '/\bIs\s+Is\b/i' => 'Is',
            '/\bThe\s+The\b/i' => 'The'
        ];
        foreach ($badPatterns as $pattern => $replacement) $title = preg_replace($pattern, $replacement, $title);
        return trim($title);
    }

    private static function wordCount(string $text): int { return str_word_count(strip_tags($text)); }
}
