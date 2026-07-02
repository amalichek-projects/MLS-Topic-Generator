<?php
declare(strict_types=1);

class InvisionApi {
    private string $siteUrl;
    private string $apiKey;

    public function __construct(string $siteUrl, string $apiKey) {
        $this->siteUrl = rtrim($siteUrl, '/');
        $this->apiKey = $apiKey;
    }

    /**
     * Return every forum available to the REST API.
     *
     * IC4 can paginate /api/forums/forums, and some installs return a tree with
     * child/sub-forums nested under parent forums. Earlier builds only read the
     * first API response, so newly-created MLS club forums could be missing from
     * Settings > Forum Intelligence after sync.
     */
    public function forums(): array {
        $all = [];
        $seen = [];
        $perPage = 100;

        for ($page = 1; $page <= 50; $page++) {
            $separator = (strpos('/api/forums/forums', '?') === false) ? '?' : '&';
            $path = '/api/forums/forums' . $separator . 'perPage=' . $perPage . '&page=' . $page;
            $raw = $this->request('GET', $path);

            $items = self::extractListItems($raw);
            $flat = self::flattenForumItems($items);

            $newThisPage = 0;
            foreach ($flat as $forum) {
                $id = $forum['id'] ?? $forum['forum_id'] ?? $forum['node_id'] ?? null;
                if (!$id) continue;
                $id = (int)$id;
                if (isset($seen[$id])) continue;
                $seen[$id] = true;
                $all[] = $forum;
                $newThisPage++;
            }

            // If the endpoint ignores page=, page 2 will return all duplicates.
            if ($page > 1 && $newThisPage === 0) break;

            // Stop when the API clearly says there are no more pages.
            $totalPages = (int)($raw['totalPages'] ?? $raw['total_pages'] ?? $raw['pages'] ?? 0);
            if ($totalPages > 0 && $page >= $totalPages) break;

            $hasNext = $raw['next'] ?? $raw['nextPage'] ?? $raw['next_page'] ?? $raw['nextPageUrl'] ?? null;
            if ($hasNext === false || $hasNext === '' || $hasNext === null) {
                // If no pagination metadata exists and fewer than perPage items
                // came back, assume this was the last page.
                if (count($items) < $perPage) break;
            }
        }

        return ['results' => $all];
    }

    private static function extractListItems(array $raw): array {
        foreach (['results', 'forums', 'items', 'data'] as $key) {
            if (isset($raw[$key]) && is_array($raw[$key])) return $raw[$key];
        }

        // Some IC endpoints return a plain numeric array.
        $isList = array_keys($raw) === range(0, count($raw) - 1);
        return $isList ? $raw : [];
    }

    private static function flattenForumItems(array $items): array {
        $out = [];
        foreach ($items as $item) {
            if (!is_array($item)) continue;

            if (isset($item['id']) || isset($item['forum_id']) || isset($item['node_id'])) {
                $out[] = $item;
            }

            foreach (['children', 'subforums', 'forums', 'nodes', 'items'] as $childKey) {
                if (!empty($item[$childKey]) && is_array($item[$childKey])) {
                    $out = array_merge($out, self::flattenForumItems($item[$childKey]));
                }
            }
        }
        return $out;
    }



    /**
     * Best-effort pull of recent topics for duplicate checking. Different IC4
     * versions expose slightly different filters, so failures are swallowed by
     * the cron generator and local draft duplicate checks still run.
     */
    public function recentTopics(int $forumId, int $limit = 50): array {
        $limit = max(1, min(100, $limit));
        $queries = [
            '/api/forums/topics?forums=' . urlencode((string)$forumId) . '&perPage=' . $limit,
            '/api/forums/topics?forum=' . urlencode((string)$forumId) . '&perPage=' . $limit,
        ];
        $last = null;
        foreach ($queries as $path) {
            try {
                $raw = $this->request('GET', $path);
                $items = $raw['results'] ?? $raw;
                if (is_array($items)) return $items;
            } catch (Throwable $e) {
                $last = $e;
            }
        }
        if ($last) throw $last;
        return [];
    }

    /**
     * Create an Invision topic.
     *
     * Moderation/approval is intentionally handled by Invision member group settings.
     */
    public function createTopic(int $forumId, string $title, string $body, array $tags = [], ?int $authorId = null, string $mode = 'standard'): array {
        $payload = [
            'forum' => $forumId,
            'title' => self::cleanPlainText($title),
            'post'  => self::renderInvisionPost($body),
        ];
        if ($authorId) $payload['author'] = $authorId;
        if ($tags) $payload['tags'] = implode(',', array_map([self::class, 'cleanPlainText'], $tags));

        // Approval mode intentionally sends NO hidden/moderation flag.
        // MLSForums should rely on the posting author's Invision group settings:
        //   Require approval before content shows = YES
        //   Bypass content moderation = NO
        //
        // Important: On this IC4 install, sending hidden=1 creates a hidden topic
        // with an Unhide action instead of the normal approval workflow.
        // Therefore post_approval uses a standard create-topic request and lets
        // Invision place the author's content into pending approval.
        if ($mode === 'hidden') {
            // Manual hidden mode only, not the approval queue.
            $payload['hidden'] = -1;
        }
        return $this->request('POST', '/api/forums/topics', $payload);
    }

    /**
     * Update an existing Invision topic instead of creating a duplicate.
     * Most IC4 installs use POST /api/forums/topics/{id} for item updates.
     * Some integrations expose this as PUT, so we fall back to PUT if POST fails.
     */
    public function updateTopic(int $topicId, string $title, string $body, array $tags = []): array {
        $payload = [
            'title' => self::cleanPlainText($title),
            'post'  => self::renderInvisionPost($body),
        ];
        if ($tags) $payload['tags'] = implode(',', array_map([self::class, 'cleanPlainText'], $tags));

        $path = '/api/forums/topics/' . urlencode((string)$topicId);
        try {
            return $this->request('POST', $path, $payload);
        } catch (Throwable $postError) {
            try {
                return $this->request('PUT', $path, $payload);
            } catch (Throwable $putError) {
                throw new RuntimeException('Topic update failed. POST error: ' . $postError->getMessage() . ' | PUT error: ' . $putError->getMessage());
            }
        }
    }

    /**
     * Convert saved draft body to safe Invision-ready HTML.
     * - Generated drafts are plain text with blank lines: convert to <p> blocks.
     * - WYSIWYG edits may already contain simple HTML: sanitize and keep basic formatting.
     */
    private static function renderInvisionPost(string $text): string {
        $text = trim($text);
        if ($text === '') return '';

        if (self::looksLikeHtml($text)) {
            return self::sanitizeEditorHtml($text);
        }

        $text = self::cleanPlainText($text);
        $parts = preg_split('/\n\s*\n+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        if (!$parts) {
            return '<p>' . htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
        }
        $html = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') continue;
            $safe = htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $safe = nl2br($safe, false);
            $html[] = '<p>' . $safe . '</p>';
        }
        return implode("\n", $html);
    }

    private static function looksLikeHtml(string $text): bool {
        return (bool)preg_match('/<\s*(p|br|strong|b|em|i|ul|ol|li|a|h2|div|iframe|img)\b/i', $text);
    }

    private static function sanitizeEditorHtml(string $html): string {
        $html = str_replace(["\r\n", "\r"], "\n", $html);

        // Preserve only the same YouTube no-cookie embed format used by the MLS match topics.
        $embeds = [];
        $html = preg_replace_callback(
            '#<div\s+class=(?:["\x27])ipsEmbeddedVideo(?:["\x27])>\s*<iframe\b[^>]*src=(?:["\x27])(https://www\.youtube-nocookie\.com/embed/[A-Za-z0-9_-]+)(?:["\x27])[^>]*>\s*</iframe>\s*</div>#i',
            function($m) use (&$embeds) {
                $key = '%%MLS_YT_EMBED_' . count($embeds) . '%%';
                $src = htmlspecialchars($m[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $embeds[$key] = '<div class="ipsEmbeddedVideo"><iframe width="560" height="315" src="' . $src . '" frameborder="0" allowfullscreen></iframe></div>';
                return $key;
            },
            $html
        );

        // Remove all dangerous blocks, including non-approved iframes.
        $html = preg_replace('/<\s*(script|style|iframe|object|embed)[^>]*>.*?<\s*\/\s*\1\s*>/is', '', $html);

        // Allow basic forum editor tags and the headings used by match highlight topics.
        $allowed = '<p><br><strong><b><em><i><ul><ol><li><a><h2><div><img>';
        $html = strip_tags($html, $allowed);

        // Strip event handlers and inline styles/classes/ids from normal content.
        $html = preg_replace('/\s(on\w+|style|class|id)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);

        // Clean hrefs, allowing only http(s) and mailto.
        $html = preg_replace_callback('/<a\s+([^>]*?)href\s*=\s*(["\x27])([^"\x27]*)\2([^>]*)>/i', function($m) {
            $href = trim(html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (!preg_match('#^(https?://|mailto:)#i', $href)) {
                return '<a>';
            }
            return '<a href="' . htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" rel="nofollow noopener" target="_blank">';
        }, $html);

        // Clean remote images. Images are linked only; the generator does not download or rehost them.
        $html = preg_replace_callback('/<img\s+([^>]*?)>/i', function($m) {
            $attrs = $m[1];
            if (!preg_match('/\bsrc\s*=\s*(["\x27])([^"\x27]+)\1/i', $attrs, $srcM)) return '';
            $src = trim(html_entity_decode($srcM[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (!preg_match('#^https?://#i', $src)) return '';
            $alt = '';
            if (preg_match('/\balt\s*=\s*(["\x27])([^"\x27]*)\1/i', $attrs, $altM)) $alt = $altM[2];
            $out = '<img src="' . htmlspecialchars($src, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
            if ($alt !== '') $out .= ' alt="' . htmlspecialchars($alt, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
            $out .= ' loading="lazy">';
            return $out;
        }, $html);

        // Remove other attributes from ordinary allowed tags.
        $html = preg_replace('/<(p|br|strong|b|em|i|ul|ol|li|h2|div)\s+[^>]*>/i', '<$1>', $html);

        foreach ($embeds as $key => $embedHtml) {
            $html = str_replace($key, $embedHtml, $html);
        }

        $html = preg_replace('/\n{3,}/', "\n\n", $html);
        return trim($html);
    }

    private static function cleanPlainText(string $text): string {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/<\s*br\s*\/?>/i', "\n", $text);
        $text = preg_replace('/<\s*\/p\s*>/i', "\n\n", $text);
        $text = preg_replace('/<\s*p[^>]*>/i', '', $text);
        $text = preg_replace('/<[^>]+>/', '', $text);
        $text = preg_replace('/\[(\/)?(b|i|u|url|quote|size|color|font)[^\]]*\]/i', '', $text);
        $text = preg_replace('/^\s{0,3}#{1,6}\s+/m', '', $text);
        $text = str_replace(['**','__','`'], '', $text);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);
        return trim($text);
    }

    private function request(string $method, string $path, array $data = []): array {
        $url = $this->siteUrl . $path;
        $ch = curl_init($url);
        $headers = ['Accept: application/json'];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERPWD => $this->apiKey . ':',
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_TIMEOUT => 30,
        ]);
        if (in_array($method, ['POST','PUT','PATCH'], true)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($response === false) throw new RuntimeException('cURL error: ' . $err);
        $json = json_decode($response, true);
        if ($status < 200 || $status >= 300) {
            $message = is_array($json) ? json_encode($json) : $response;
            throw new RuntimeException("Invision API HTTP {$status}: {$message}");
        }
        return is_array($json) ? $json : ['raw' => $response];
    }
}
