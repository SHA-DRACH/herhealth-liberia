<?php
declare(strict_types=1);

/** Public JSON API. No sessions, no cookies required, same-origin only, rate limited. */
function api_dispatch(string $path, string $method): void
{
    no_store();
    same_origin_check();

    if ($path === '/api/ask' && $method === 'POST') {
        if (!rate_limit('ask', 30, 600)) json_out(['error' => 'Too many questions in a short time. Please wait a few minutes.'], 429);
        $in = json_input();
        $q = is_string($in['question'] ?? null) ? $in['question'] : '';
        $lang = in_array($in['lang'] ?? 'en', array_column(I18n::publicLanguages(), 'code'), true) ? $in['lang'] : 'en';
        $session = is_string($in['session'] ?? null) ? substr($in['session'], 0, 64) : null;
        $res = AskPipeline::run($q, $lang, $session, ($in['mode'] ?? '') === 'VOICE' ? 'VOICE' : 'TEXT');
        json_out($res, isset($res['error']) ? 422 : 200);
    }

    if ($path === '/api/event' && $method === 'POST') {
        if (!rate_limit('event', 300, 600)) json_out(['ok' => false], 429);
        $in = json_input();
        $type = (string) ($in['type'] ?? '');
        if (!in_array($type, Analytics::CLIENT_EVENTS, true)) json_out(['error' => 'Unknown event'], 422);
        $articleId = null;
        if (!empty($in['article'])) $articleId = Db::val('SELECT id FROM articles WHERE slug = ?', [(string) $in['article']]) ?: null;
        Analytics::record($type, [
            'device' => is_string($in['device'] ?? null) ? substr($in['device'], 0, 64) : null,
            'session' => is_string($in['session'] ?? null) ? substr($in['session'], 0, 64) : null,
            'lang' => is_string($in['lang'] ?? null) ? $in['lang'] : null,
            'article' => $articleId ? (int) $articleId : null,
        ]);
        json_out(['ok' => true]);
    }

    if ($path === '/api/feedback' && $method === 'POST') {
        if (!rate_limit('feedback', 20, 600)) json_out(['error' => 'Please wait before sending more feedback.'], 429);
        $in = json_input();
        $target = in_array($in['target'] ?? 'APP', ['ARTICLE', 'ANSWER', 'APP'], true) ? $in['target'] : 'APP';
        $useful = in_array($in['useful'] ?? null, ['YES', 'NO'], true) ? $in['useful'] : null;
        $comment = is_string($in['comment'] ?? null) ? trim(strip_identifiers(mb_substr($in['comment'], 0, 1000))) : '';
        $articleId = !empty($in['article']) ? (Db::val('SELECT id FROM articles WHERE slug = ?', [(string) $in['article']]) ?: null) : null;
        if (!$useful && $comment === '') json_out(['error' => 'Empty feedback'], 422);
        Db::insert('feedback', ['environment' => app_env(), 'target_type' => $target, 'article_id' => $articleId, 'useful' => $useful,
            'comment' => $comment ?: null, 'language_code' => substr((string) ($in['lang'] ?? 'en'), 0, 16)]);
        Analytics::record('feedback_submitted', ['session' => is_string($in['session'] ?? null) ? $in['session'] : null,
            'lang' => (string) ($in['lang'] ?? 'en'), 'meta' => $target]);
        json_out(['ok' => true]);
    }

    if ($path === '/api/facilities' && $method === 'GET') {
        $county = in_array($_GET['county'] ?? '', Content::COUNTIES, true) ? $_GET['county'] : null;
        $rows = Content::facilities($county, null, null);
        json_out(['facilities' => array_map(fn($f) => array_intersect_key($f, array_flip(['id', 'name', 'facility_type', 'county', 'district',
            'location_detail', 'telephone', 'verification_date', 'last_reverified_date', 'services'])), $rows)]);
    }

    if ($path === '/api/impact' && $method === 'GET') {
        $m = Analytics::metrics(Analytics::impactEnvironments());
        unset($m['safety_run']['lexicon_hash'], $m['safety_run']['triggered_by']);
        json_out($m);
    }

    // Offline library: everything the phone needs to answer without internet. Contains ONLY published,
    // clinically approved content and the active safety rules — no user data. Cached by the service worker.
    if ($path === '/api/offline-pack' && $method === 'GET') {
        $want = (string) ($_GET['lang'] ?? 'en');
        $lang = in_array($want, array_column(I18n::publicLanguages(), 'code'), true) ? $want : 'en';
        $arts = Db::all("SELECT a.id, a.slug, a.title, a.summary, a.body, a.key_points, a.when_to_get_help, a.version, c.slug AS category
            FROM articles a JOIN categories c ON c.id = a.category_id
            WHERE a.clinical_review_status = 'APPROVED' AND a.content_status IN ('APPROVED','PUBLISHED') ORDER BY a.id");
        $ids = array_column($arts, 'id');
        $sources = [];
        foreach ($arts as $a) $sources[$a['id']] = Content::sourcesFor((int) $a['id']);
        $chunks = $ids ? Db::all('SELECT article_id, question, tags, answer FROM knowledge_chunks WHERE article_id IN (' . implode(',', array_map('intval', $ids)) . ') ORDER BY article_id, sort_order') : [];
        $messages = [];
        foreach (['EMERGENCY', 'PROTECTION', 'MENTAL_HEALTH_CRISIS', 'MEDICATION', 'OUT_OF_SCOPE', 'FALLBACK'] as $p) $messages[$p] = Content::safetyMessage($p, $lang);
        $pack = [
            'version' => 2,
            'lang' => $lang,
            'articles' => array_map(fn($a) => [
                'id' => (int) $a['id'], 'slug' => $a['slug'], 'title' => $a['title'], 'summary' => $a['summary'], 'version' => $a['version'],
                'category' => $a['category'], 'paragraphs' => paragraphs($a['body']), 'keyPoints' => lines($a['key_points']),
                'whenToGetHelp' => lines($a['when_to_get_help']), 'sources' => $sources[$a['id']],
                'published' => true], $arts),
            'qa' => array_map(fn($c) => ['a' => (int) $c['article_id'], 'q' => $c['question'], 't' => $c['tags'], 'ans' => $c['answer']], $chunks),
            'terms' => Safety::activeTerms(),
            'domain' => Safety::domainWords(),
            'messages' => $messages,
            'amberNote' => t('ask.amberNote'),
            'minConfidence' => AskPipeline::MIN_CONFIDENCE,
        ];
        $pack['hash'] = substr(hash('sha256', json_encode([$pack['articles'], $pack['qa'], $pack['terms'], $pack['messages']])), 0, 16);
        header_remove('Pragma'); header_remove('Expires');
        header('Cache-Control: no-cache');                 // revalidate, but allow the service worker to keep a copy
        header('ETag: "' . $pack['hash'] . '-' . $lang . '"');
        if (trim((string) ($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''), '"') === $pack['hash'] . '-' . $lang) { http_response_code(304); exit; }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($pack, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    json_out(['error' => 'Not found'], 404);
}
