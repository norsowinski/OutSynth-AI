<?php
declare(strict_types=1);
$e = self::escape(...);
$nav = self::NAVIGATION;
$pretty = fn ($v) => $e(json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
$form = '<form method="post"><input type="hidden" name="csrf" value="' . $e($csrf) . '">';
$button = fn ($action, $label) => '<button name="action" value="' . $action . '">' . $label . '</button>';
$download = fn ($what, $id = '') => '<a href="?export=' . $what . '&amp;id=' . rawurlencode($id) . '">Export JSON</a>';
$time = fn ($t) => gmdate('Y-m-d H:i', (int) $t);
$logo = '<a class="brand" href="/dashboard"><span aria-hidden="true"></span>OutSynth AI</a>';
$url = static fn (array $changes): string => '?' . $e(http_build_query(array_replace($queryState, $changes)));
$pages = [];
$paginate = static function (string $key, string|array $source, array $bindings = [], int $size = 20) use ($db, &$pages, $queryState): array {
    $number = filter_var($queryState[$key] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => intdiv(PHP_INT_MAX, $size)]]) ?: 1;
    $offset = ($number - 1) * $size;
    $rows = is_array($source)
        ? array_slice($source, $offset, $size + 1)
        : $db->query($source . ' LIMIT ' . ($size + 1) . ' OFFSET ' . $offset, $bindings);
    $pages[$key] = [$number, count($rows) > $size];

    return array_slice($rows, 0, $size);
};
$pager = static function (string $key, string $label) use (&$pages, $url, $e): void {
    [$number, $hasNext] = $pages[$key];
    if ($number === 1 && !$hasNext) {
        return;
    }
    ?>
    <div class="pagination" role="navigation" aria-label="<?= $e($label) ?>">
        <?php if ($number > 1): ?><a href="<?= $url([$key => $number - 1]) ?>#<?= $key ?>">Previous</a><?php endif ?>
        <span>Page <?= $number ?></span>
        <?php if ($hasNext): ?><a href="<?= $url([$key => $number + 1]) ?>#<?= $key ?>">Next</a><?php endif ?>
    </div>
    <?php
};
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= $logged ? $nav[$view] : 'Sign in' ?> · OutSynth Dashboard</title>
<meta name="robots" content="noindex, nofollow, nosnippet, noimageindex, noarchive">
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
<link rel="stylesheet" href="/dashboard.css"><script defer src="/dashboard.js"></script></head>
<body>
<?php if (!$logged): ?>
<main class="welcome"><?= $logo ?><p>Detect the synthetic.</p><h1>OutSynth Dashboard</h1>
<p role="alert"><?= $e($error) ?></p>
<?= $form ?><label>Administrator<input name="name" autocomplete="username" required></label><label>Password<input type="password" name="password" autocomplete="current-password" required></label><?= $button('login', 'Sign in') ?></form></main>
<?php else: ?>
<aside><?= $logo ?><nav aria-label="Dashboard">
<?php foreach ($nav as $key => $name): ?><a href="?view=<?= $key ?>" <?= $key === $view ? 'aria-current="page"' : '' ?>><?= $name ?></a><?php endforeach ?>
</nav><footer>Detect the synthetic.</footer></aside>
<main><header><span>OutSynth Dashboard</span><div><button id="theme" type="button">Theme</button><?= $form ?><?= $button('logout', 'Sign out') ?></form></div></header>
<h1><?= $nav[$view] ?></h1>
<?php if ($error): ?><p role="alert"><?= $e($error) ?></p><?php elseif ($notice): ?><p role="status"><?= $e($notice) ?></p><?php endif ?>
<?php if ($preview): ?><section><h2>Risk <?= round($preview['risk'], 1) ?> / 100 · <?= $e($preview['category']) ?> · <?= $e($preview['decision']) ?></h2>
<p>Coverage <?= round($preview['coverage'] * 100) ?>% · Rules <?= round($preview['rule'], 1) ?> · Corroboration <?= round($preview['corroboration'], 1) ?> · AI <?= $preview['ai'] === null ? 'Unavailable' : round($preview['ai'] * 100, 1) ?></p>
<table><thead><tr><th>Detector</th><th>Status</th><th>Contribution</th></tr></thead><tbody><?php foreach ($preview['detectors'] as $d): ?><tr><td><?= $e($d['id']) ?></td><td><?= $e($d['status']) ?></td><td><?= round($d['contribution'], 2) ?></td></tr><?php endforeach ?></tbody></table></section><?php endif ?>
<?php if ($view === 'overview'):
    $stats = $db->query("SELECT COUNT(*) AS requests,AVG(risk) AS average,SUM(CASE WHEN decision='block' THEN 1 ELSE 0 END) AS blocked,SUM(CASE WHEN decision='challenge' THEN 1 ELSE 0 END) AS challenged,SUM(CASE WHEN decision='rate_limit' THEN 1 ELSE 0 END) AS limited FROM @requests")[0];
    $counts = $db->query('SELECT category,COUNT(DISTINCT sid) AS n FROM @requests GROUP BY category');
    $categories = array_column($counts, 'n', 'category');
    $days = $db->query('SELECT (at_time-at_time%86400-?)/86400 AS day_index,COUNT(*) AS n FROM @requests WHERE at_time>=? GROUP BY day_index', [strtotime('today UTC') - 6 * 86400, strtotime('today UTC') - 6 * 86400]);
    foreach ($days as &$day) {
        $day['day_index'] = (int) $day['day_index'];
    }
    unset($day);
    $trend = array_column($days, 'n', 'day_index');
    $active = $db->query('SELECT current_id FROM @active_model WHERE id=1')[0]['current_id'] ?? null;
    ?>
<div class="grid"><?php foreach (['Sessions' => $db->query('SELECT COUNT(*) AS n FROM @sessions')[0]['n'], 'Requests' => $stats['requests'], 'Average risk' => $stats['average'] === null ? '—' : round($stats['average'], 1), 'Blocked' => $stats['blocked'] ?? 0] as $label => $value): ?><section><span><?= $label ?></span><strong><?= $e($value) ?></strong></section><?php endforeach ?></div>
<div class="split"><section><h2>Requests · Last 7 days</h2><div class="chart">
<?php for ($i = 0; $i < 7; $i++): ?><div><?= (int) ($trend[$i] ?? 0) ?><meter min="0" max="<?= max(1, ...array_values($trend)) ?>" value="<?= (int) ($trend[$i] ?? 0) ?>"></meter><?= gmdate('D', time() - (6 - $i) * 86400) ?></div><?php endfor ?></div></section>
<section><h2>Sessions by observed risk</h2><?php foreach (['low', 'medium', 'high', 'inconclusive'] as $cat): ?><p class="row"><span class="<?= $cat ?>"><?= ucfirst($cat) ?></span><b><?= (int) ($categories[$cat] ?? 0) ?></b></p><?php endforeach ?></section></div>
<section><h2>Enforcement and system</h2><p>Challenged <?= (int) $stats['challenged'] ?> · Rate limited <?= (int) $stats['limited'] ?> · <?= $e($c['mode']) ?> mode</p><p>Database connected · <?= $active ? 'Active model ' . $e($active) : 'Rules only' ?></p></section>
<?php elseif ($view === 'sessions'):
    $q = $queryState['q'] ?? '';
    $filter = $queryState['risk'] ?? '';
    $order = ($queryState['sort'] ?? '') === 'oldest' ? 'ASC' : 'DESC';
    $where = ' WHERE s.id LIKE ?';
    $params = [$q . '%'];
    if (in_array($filter, ['low', 'medium', 'high', 'inconclusive'], true)) {
        $where .= ' AND r.category=?';
        $params[] = $filter;
    }
    $rows = $paginate('page', "SELECT s.id,s.last_seen,s.label,r.risk,r.category,r.decision,r.assessment FROM @sessions s LEFT JOIN @requests r ON r.id=(SELECT id FROM @requests WHERE sid=s.id ORDER BY at_time DESC,recorded DESC,id DESC LIMIT 1) $where ORDER BY s.last_seen $order,s.id", $params);
    ?>
<section id="page"><form method="get" class="row"><input type="hidden" name="view" value="sessions"><input name="q" placeholder="Session ID prefix" value="<?= $e($q) ?>"><select name="risk"><option value="">All risks</option><?php foreach (['low', 'medium', 'high', 'inconclusive'] as $cat): ?><option <?= $cat === $filter ? 'selected' : '' ?>><?= $cat ?></option><?php endforeach ?></select><select name="sort"><option value="latest">Latest</option><option value="oldest" <?= $order === 'ASC' ? 'selected' : '' ?>>Oldest</option></select><button>Search</button></form>
<?= $form ?><div class="table"><table><thead><tr><th>Session</th><th>Last seen UTC</th><th>Risk</th><th>Decision</th><th>Label</th></tr></thead><tbody>
<?php foreach ($rows as $row):
    $assessment = json_decode($row['assessment'] ?? 'null', true);
    $pending = $assessment['pending'] ?? true;
    ?>
<tr>
<td><input type="checkbox" name="ids[]" value="<?= $e($row['id']) ?>" aria-label="Select session"><a href="<?= $url(['id' => $row['id'], 'timeline' => null]) ?>#timeline"><?= $e(substr($row['id'], 0, 12)) ?></a></td>
<td><?= $time($row['last_seen']) ?></td>
<td><?= $e($row['category']) ?> <?= round((float) $row['risk'], 1) ?><?= $pending ? ' · Pending' : '' ?></td>
<td><?= $e($row['decision']) ?></td><td><?= $e($row['label']) ?></td>
</tr><?php endforeach ?></tbody></table></div>
<?php if (!$rows): ?><p>No matching sessions.</p><?php else: ?><div class="row"><select name="label" aria-label="Label"><option>human</option><option>bot</option><option value="legitimate">Legitimate automation</option><option>unknown</option></select><?= $button('label', 'Label selected') ?></div><?php endif ?></form>
<?php $pager('page', 'Session pages') ?><?= $download('sessions') ?></section>
<?php if (isset($queryState['id'])):
    $id = $queryState['id'];
    $session = $db->query('SELECT * FROM @sessions WHERE id=?', [$id])[0] ?? null;
    if ($session): ?>
<section id="timeline"><h2>Session timeline</h2><p><?= $e($id) ?> · First seen <?= $time($session['created']) ?> UTC</p><p>Fingerprint <?= $e($session['fingerprint'] ?? 'Unavailable') ?></p>
<pre><?= $pretty(json_decode($session['telemetry'] ?? 'null', true)) ?></pre>
<?= $download('session', $id) ?><?= $form ?><input type="hidden" name="id" value="<?= $e($id) ?>"><?= $button('delete', 'Delete session') ?></form>
<?php foreach ($paginate('timeline', 'SELECT * FROM @requests WHERE sid=? ORDER BY at_time DESC,recorded DESC,id DESC', [$id]) as $request): ?><details><summary><?= $time($request['at_time']) ?> · <?= $e($request['route']) ?> · <?= $e($request['decision']) ?> · <?= round($request['risk'], 1) ?></summary><pre><?= $pretty(json_decode($request['assessment'], true)) ?></pre></details><?php endforeach ?>
<?php $pager('timeline', 'Timeline pages') ?></section>
<?php endif; endif ?>
<?php elseif (in_array($view, ['detectors', 'policies', 'simulator', 'privacy'], true)):
    $settings = match($view) {
        'detectors' => ['detection' => $c['detection'], 'benchmark' => $c['benchmark']],
        'privacy' => ['privacy' => $c['privacy'], 'storage' => array_intersect_key($c['storage'], array_flip(['logging', 'raw', 'days', 'audit_days', 'sample_days', 'ip', 'fields']))],
        'policies' => array_intersect_key($c, array_flip(['mode', 'missing', 'failure', 'challenge_pass', 'protected', 'excluded', 'allow', 'deny', 'trusted_proxies', 'session_seconds', 'refresh_seconds', 'evidence_seconds', 'challenge_seconds', 'limit', 'window', 'scoring', 'ml'])),
        default => ['mode' => $c['mode'], 'detection' => $c['detection'], 'scoring' => $c['scoring']]
    };
    ?>
<section><?= $form ?>
<?php if ($view === 'policies'): ?><p role="alert">Enforcement is experimental. Blocking can deny legitimate visitors. Missing-data and deny-list policies can independently deny access. Models run only in monitor mode.</p><?php endif ?>
<?php if ($view === 'detectors'): ?>
<div class="table"><table><thead><tr><th>Detector</th><th>Enabled</th><th>Weight</th><th>Threshold</th><th>Maximum</th></tr></thead><tbody>
<?php foreach ($c['detection'] as $key => $option): ?>
<tr><td><?= $e($key) ?></td>
<td><input data-enabled="<?= $key ?>" type="checkbox" <?= $option['enabled'] ? 'checked' : '' ?> aria-label="<?= $key ?> enabled"></td>
<?php foreach (['weight', 'threshold', 'max'] as $field): ?>
<td><input type="number" min="<?= $field === 'threshold' ? 1 : 0 ?>" max="<?= $field === 'threshold' ? 100000 : 10000 ?>" data-detector="<?= $key ?>" data-field="<?= $field ?>" value="<?= $option[$field] ?>" aria-label="<?= $key ?> <?= $field ?>"></td>
<?php endforeach ?></tr>
<?php endforeach ?></tbody></table></div>
<?php endif ?>
<?php if ($view === 'simulator'): ?>
<div class="table"><table><thead><tr><th>Signal</th><th>Value</th><th>Quality</th><th>Weight</th><th>Enabled</th></tr></thead><tbody>
<?php foreach ($c['detection'] as $key => $option): ?><tr><td><?= $e($key) ?></td><td><input type="number" step="any" min="0" name="value[<?= $key ?>]" value="<?= $e($_POST['value'][$key] ?? '') ?>" aria-label="<?= $key ?> value"></td><td><input type="number" step=".01" min="0" max="1" name="quality[<?= $key ?>]" value="<?= $e($_POST['quality'][$key] ?? 1) ?>" aria-label="<?= $key ?> quality"></td><td><input data-weight="<?= $key ?>" type="number" min="0" max="10000" value="<?= $option['weight'] ?>" aria-label="<?= $key ?> weight"></td><td><input data-enabled="<?= $key ?>" type="checkbox" <?= $option['enabled'] ? 'checked' : '' ?> aria-label="<?= $key ?> enabled"></td></tr><?php endforeach ?></tbody></table></div>
<div class="row"><label><input type="checkbox" name="headless" value="1" <?= isset($_POST['headless']) ? 'checked' : '' ?>> Headless signature</label><label><input type="checkbox" name="webdriver" value="1" <?= isset($_POST['webdriver']) ? 'checked' : '' ?>> WebDriver observed</label></div>
<label>AI score (0–1, optional)<input type="number" step=".01" min="0" max="1" name="ai" value="<?= $e($_POST['ai'] ?? '') ?>"></label>
<?php endif ?>
<label>Configuration JSON<textarea name="body" rows="18" spellcheck="false"><?= $pretty($settings) ?></textarea></label>
<?= $view === 'simulator' ? $button('simulate', 'Calculate risk') : $button('settings', 'Save configuration') ?>
<?php if ($view === 'detectors') {
    echo $button('preview', 'Preview latest assessment');
} ?></form></section>
<?php if ($view === 'privacy'): ?><section><?= $form ?><?= $button('cleanup', 'Run retention cleanup') ?></form><?= $download('sessions') ?></section><?php endif ?>
<?php elseif ($view === 'ml'): ?>
<section><h2>Synthetic comparison</h2>
<p>Compare the rules with the active model and hybrid score on 1,000 generated sessions. Threshold selection uses a separate validation seed.</p>
<?= $form ?><?= $button('compare', 'Run comparison') ?></form>
<?php if ($comparison): ?>
<p>Mean evidence coverage <?= round($comparison['coverage'] * 100, 2) ?>% · <?= (int) ($comparison['counts']['inconclusive'] ?? 0) ?> inconclusive · <?= $e($comparison['source'] ?? 'No active model') ?></p>
<div class="table"><table><thead><tr><th>Classifier</th><th>Threshold</th><th>TP</th><th>TN</th><th>FP</th><th>FN</th><th>Abstained</th><th>Recall</th><th>Conclusive recall</th></tr></thead><tbody>
<?php foreach ($comparison['metrics'] as $name => $metrics): $op = $metrics['operating']; ?>
<tr><td><?= $e($name) ?></td><td><?= $op['threshold'] ?></td><td><?= $op['tp'] ?></td><td><?= $op['tn'] ?></td><td><?= $op['fp'] ?></td><td><?= $op['fn'] ?></td><td><?= $op['abstained'] ?></td><td><?= round($op['recall'] * 100, 2) ?>%</td><td><?= $op['conclusive_recall'] === null ? '—' : round($op['conclusive_recall'] * 100, 2) . '%' ?></td></tr>
<?php endforeach ?></tbody></table></div>
<details><summary>Thresholds, ranking and detector contributions</summary><pre><?= $pretty($comparison) ?></pre></details>
<?php endif ?></section>
<section id="datasets"><h2>Training datasets</h2><?php foreach ($paginate('datasets', 'SELECT dataset,COUNT(*) AS n FROM @samples GROUP BY dataset ORDER BY dataset') as $set): ?><p><?= $e($set['dataset']) ?> · <?= $set['n'] ?> samples · <?= $download('dataset', $set['dataset']) ?></p><?php endforeach ?>
<?php $pager('datasets', 'Dataset pages') ?>
<?= $form ?><label>Dataset name<input name="dataset" required></label><label>Training options JSON<textarea name="body" rows="6"><?= $pretty(['type' => $c['ml']['type'], 'hidden' => [64, 32, 16], 'epochs' => 40, 'rate' => .01, 'batch' => 32]) ?></textarea></label><?= $button('queue', 'Queue training') ?></form>
<p id="jobs">Run queued jobs with <code>php bin/outsynth model:run JOB</code>.</p>
<?php foreach ($paginate('jobs', 'SELECT id,status,progress FROM @jobs ORDER BY created DESC,id DESC') as $job): ?><?= $form ?><input type="hidden" name="id" value="<?= $e($job['id']) ?>"><p><?= $e($job['id']) ?> · <?= $e($job['status']) ?> · <?= $e($job['progress']) ?></p><?= in_array($job['status'], ['queued', 'running'], true) ? $button('cancel', 'Cancel') : '' ?></form><?php endforeach ?>
<?php $pager('jobs', 'Training job pages') ?></section>
<section id="models"><h2>Model history</h2><p>All models are restricted to monitor mode. Synthetic evaluations describe generated traffic only.</p><?= $form ?><?= $button('rollback', 'Roll back') ?><?= $button('deactivate', 'Deactivate') ?></form>
<?php foreach ($paginate('models', 'SELECT id,validated FROM @models ORDER BY created DESC,id DESC') as $row):
    $id = $row['id'];

    try {
        $model = $models->get($id, (bool) $row['validated']);
        $meta = ($model->metadata['quarantined'] ?? false) ? [] : $model->metadata;
    } catch (\Throwable) {
        echo '<p role="status">Model ' . $e($id) . ' failed integrity checks.</p>';
        continue;
    }
    ?>
<details><summary><?= $e($id) ?> · <?= $row['validated'] ? 'Validated' : 'Unvalidated' ?> · <?= $e($meta['settings']['type'] ?? 'Unverified') ?> · <?= $e($meta['source'] ?? 'Unknown source') ?> · AUC <?= $e($meta['test']['roc_auc'] ?? '—') ?></summary>
<?php if (!$row['validated']): ?><p>Activation requires local validation. For an imported model, restore the original dataset and run <code>php bin/outsynth model:validate <?= $e($id) ?> DATASET</code>.</p><?php endif ?>
<?= $form ?><input type="hidden" name="id" value="<?= $e($id) ?>"><?= $row['validated'] ? $button('activate', 'Activate') : '' ?></form><?= $download('model', $id) ?>
<?php if ($row['validated']): ?>
<h3>Training and validation loss</h3>
<div class="loss-legend"><span>Training</span><span>Validation</span></div>
<canvas width="680" height="200" data-loss="<?= $pretty($meta['history']) ?>" role="img" aria-label="Loss by epoch. Numerical values are available in the table below."></canvas>
<details><summary>Loss by epoch</summary>
<div class="table"><table><thead><tr><th>Epoch</th><th>Training loss</th><th>Validation loss</th></tr></thead><tbody>
<?php foreach ($meta['history'] as $epoch): ?>
<tr><td><?= (int) $epoch['epoch'] ?></td><td><?= number_format($epoch['train'], 6) ?></td><td><?= number_format($epoch['validation'], 6) ?></td></tr>
<?php endforeach ?></tbody></table></div></details>
<div class="split"><?php foreach (['ROC', 'Precision–recall'] as $index => $title): ?><div><h3><?= $title ?></h3><canvas width="300" height="180" data-curve="<?= $pretty($meta['test']['curve']) ?>" data-index="<?= $index ?>"></canvas></div><?php endforeach ?></div>
<?php endif ?>
<pre><?= $pretty($meta) ?></pre></details><?php endforeach ?>
<?php $pager('models', 'Model history pages') ?></section>
<?php elseif ($view === 'hardware'): ?>
<?php $lab = $measurements->summary(); ?>
<section><h2>Voluntary measurements</h2>
<p><a href="/lab.html">Open the local measurement lab</a></p>
<?php if (!$lab['total']): ?><p>No lab measurements have been imported.</p>
<?php else: ?><p><?= $lab['total'] ?> imported runs · <?= $lab['usable'] ?> usable · <?= $lab['variable'] ?> variable · <?= $lab['insufficient'] ?> insufficient · <?= $lab['webdriver'] ?> reporting WebDriver · <?= $lab['verified'] ?> verified</p><?= $download('measurements') ?><?php endif ?>
<p>Imported observations require independent verification before use as reference profiles.</p></section>
<section id="comparisons"><h2>Experimental comparisons</h2><?php foreach ($paginate('comparisons', 'SELECT id,telemetry FROM @sessions WHERE telemetry LIKE ? ORDER BY last_seen DESC,id', ['%"cpu":%']) as $row):
    $data = json_decode($row['telemetry'], true);
    if (!isset($data['cpu'])) {
        continue;
    } ?>
<details><summary><?= $e(substr($row['id'], 0, 12)) ?> · <?= $e($data['gpu']['renderer'] ?? 'Unknown renderer') ?></summary><pre><?= $pretty([$data['cpu'], $refs->compare($data['cpu'])]) ?></pre></details><?php endforeach ?>
<?php $pager('comparisons', 'Hardware comparison pages') ?></section>
<?php foreach (['hardware', 'network'] as $kind):
    $collection = $refs->read($kind);
    $collection['profiles'] = $paginate($kind, $collection['profiles']);
    ?>
<section id="<?= $kind ?>"><h2><?= ucfirst($kind) ?> references</h2><?= $download($kind) ?><pre><?= $pretty($collection) ?></pre>
<?php $pager($kind, ucfirst($kind) . ' reference pages') ?></section><?php endforeach ?>
<?php else: ?>
<section><h2>OutSynth AI <?= \OutSynth\Engine::VERSION ?></h2><p>Database connected · <?= $e($c['storage']['prefix']) ?> · PHP <?= PHP_VERSION ?></p>
<?php if ($this->engine->db instanceof \OutSynth\Storage\Database && $this->engine->db->sqlite): ?><p>Database pages <?= (int) $db->query('PRAGMA page_count')[0]['page_count'] ?> · Page size <?= (int) $db->query('PRAGMA page_size')[0]['page_size'] ?> bytes</p><?php endif ?></section>
<section id="audit"><h2>Audit log</h2><?php foreach ($paginate('audit', 'SELECT at_time,event,subject FROM @audit ORDER BY at_time DESC,event,subject') as $row): ?><p><?= $time($row['at_time']) ?> UTC · <?= $e($row['event']) ?> · <?= $e($row['subject']) ?></p><?php endforeach ?>
<?php $pager('audit', 'Audit log pages') ?></section>
<?php endif ?>
<?php if (in_array($view, ['ml', 'hardware'], true)): ?><section><h2>Import JSON</h2><?= $form ?><label>JSON<textarea name="body" required rows="6"></textarea></label>
<?php if ($view === 'ml'): ?><label>Dataset name for sample imports<input name="dataset"></label><?= $button('dataset', 'Import dataset') ?><?= $button('model', 'Import model') ?><?php else: ?><?= $button('measurement', 'Import lab measurement') ?><?= $button('hardware', 'Import hardware') ?><?= $button('network', 'Import network') ?><?php endif ?></form></section><?php endif ?>
<?php endif ?>
<footer class="developer-credit">OutSynth AI · Developed by <a href="https://github.com/norsowinski" target="_blank" rel="noopener noreferrer">Norbert Sowinski</a></footer>
</main></body></html>
