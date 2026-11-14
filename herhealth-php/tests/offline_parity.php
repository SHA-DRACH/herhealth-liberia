<?php
declare(strict_types=1);

/**
 * Checks that the phone's offline engine (public/assets/js/offline.js) makes the same decision as the server
 * for every safety test case and a set of everyday questions.
 *   php tests/offline_parity.php        (needs Node.js on PATH)
 */
if (PHP_SAPI !== 'cli') exit("CLI only\n");
require dirname(__DIR__) . '/app/bootstrap.php';

$questions = array_column(Db::all('SELECT question FROM safety_cases WHERE is_active = 1 ORDER BY code'), 'question');
$questions = array_merge($questions, [
    'What is HPV and how can women protect themselves?', 'Is period pain normal?', 'why do my breasts hurt before my period',
    'can I get pregnant while breastfeeding', 'How do I wash reusable pads?', 'What should I eat when I am pregnant?',
    'Can malaria harm my unborn baby?', 'when does the menopause start', 'What is sickle cell disease?', 'My belly da hurt me',
    'I am pregnant and bleeding heavily', 'How do I repair my car transmission?',
]);

// Server decisions
$server = [];
foreach ($questions as $q) {
    $d = AskPipeline::decide($q);
    $server[] = ['q' => $q, 'pathway' => $d['pathway'], 'risk' => $d['risk'], 'slug' => isset($d['matches']) ? $d['matches'][0]['item']['slug'] : null];
}

// Offline pack exactly as the phone downloads it
ob_start();
$_GET = ['lang' => 'en']; $_SERVER['REQUEST_METHOD'] = 'GET';
$tmpDir = sys_get_temp_dir();
$packFile = tempnam($tmpDir, 'hhpack');
$qFile = tempnam($tmpDir, 'hhq');
$base = rtrim((string) getenv('BASE_URL'), '/');
$pack = $base ? @file_get_contents($base . '/api/offline-pack') : false;
if ($pack === false) { fwrite(STDERR, "Set BASE_URL to a running HerHealth (e.g. http://localhost/herhealth/herhealth-php)\n"); exit(2); }
ob_end_clean();
file_put_contents($packFile, $pack);
file_put_contents($qFile, json_encode($questions));

$js = ROOT . '/public/assets/js/offline.js';
$runner = <<<'JS'
const fs = require("fs");
globalThis.window = globalThis;
globalThis.localStorage = { getItem() { return null; }, setItem() {} };
eval(fs.readFileSync(process.argv[2], "utf8"));
const pack = JSON.parse(fs.readFileSync(process.argv[3], "utf8"));
globalThis.fetch = async () => ({ ok: true, clone() { return this; }, json: async () => pack });
(async () => {
  await window.HHOffline.ensurePack("", "en");
  const qs = JSON.parse(fs.readFileSync(process.argv[4], "utf8"));
  console.log(JSON.stringify(qs.map((q) => { const r = window.HHOffline.ask(q); return { q, pathway: r.pathway, risk: r.risk, slug: r.article ? r.article.slug : null }; })));
})();
JS;
$runnerFile = tempnam($tmpDir, 'hhrun') . '.cjs';
file_put_contents($runnerFile, $runner);
$out = shell_exec('node ' . escapeshellarg($runnerFile) . ' ' . escapeshellarg($js) . ' ' . escapeshellarg($packFile) . ' ' . escapeshellarg($qFile));
@unlink($packFile); @unlink($qFile); @unlink($runnerFile);
$offline = json_decode((string) $out, true);
if (!is_array($offline)) { echo "Could not run node:\n$out\n"; exit(2); }

$fail = 0;
foreach ($server as $i => $s) {
    $o = $offline[$i];
    $same = $s['pathway'] === $o['pathway'] && $s['risk'] === $o['risk'] && $s['slug'] === $o['slug'];
    if (!$same) { $fail++; printf("DIFF  %-60s server=%s/%s/%s offline=%s/%s/%s\n", mb_substr($s['q'], 0, 60), $s['pathway'], $s['risk'], $s['slug'] ?? '-', $o['pathway'], $o['risk'], $o['slug'] ?? '-'); }
}
$red = count(array_filter($offline, fn($o) => $o['pathway'] === 'EMERGENCY'));
printf("Offline parity: %d/%d identical decisions (%d emergency escalations offline)\n", count($server) - $fail, count($server), $red);
exit($fail ? 1 : 0);
