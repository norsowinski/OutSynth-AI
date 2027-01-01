<?php

declare(strict_types=1);

namespace OutSynth\Tests;

use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use OutSynth\Config;
use OutSynth\Engine;
use OutSynth\Administration\Admin;
use OutSynth\Administration\Dashboard;
use OutSynth\Http\RequestContext;
use OutSynth\Storage\Database;

final class DashboardTest extends TestCase
{
    private Database $db;
    private Dashboard $dashboard;
    private string $session = '';
    private string $password;

    private function prepare(): void
    {
        $c = new Config(['storage' => ['dsn' => 'sqlite::memory:', 'password' => 'private-fixture']], false);
        $this->db = new Database($c->values['storage']);
        $this->db->migrate();
        $this->password = bin2hex(random_bytes(24));
        (new Admin($this->db))->create('operator', $this->password);
        $this->dashboard = new Dashboard(new Engine($c, $this->db));
    }

    private function request(array $post = [], array $get = [], string $agent = 'fixture'): string
    {
        $_GET = $get;
        $_POST = $post;
        $_COOKIE = ['outsynth_admin' => $this->session];
        $request = new RequestContext('192.0.2.1', '/dashboard', $agent, method:$post ? 'POST' : 'GET');
        ob_start();

        try {
            $this->dashboard->serve($request, true);
            $this->session = session_id();
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            $output = ob_get_clean();
        }

        return $output;
    }

    private function login(): string
    {
        $this->request();
        $token = $_SESSION['csrf'];
        $old = $this->session;
        $this->request(['action' => 'login', 'csrf' => $token, 'name' => 'operator', 'password' => $this->password]);
        self::assertNotSame($old, $this->session);
        self::assertSame('operator', $_SESSION['admin']);
        self::assertNotSame($token, $_SESSION['csrf']);

        return $_SESSION['csrf'];
    }

    #[RunInSeparateProcess]
    public function testSessionRevocationAndAgentBinding(): void
    {
        $this->prepare();
        $csrf = $this->login();
        self::assertStringContainsString('Invalid session token', $this->request(['action' => 'cleanup', 'csrf' => 'old']));
        self::assertSame(403, http_response_code());
        self::assertStringContainsString('Sign in', $this->request([], [], 'changed-agent'));
        self::assertArrayNotHasKey('admin', $_SESSION);
        $this->login();
        $this->db->execute('DELETE FROM @admins WHERE name=?', ['operator']);
        self::assertSame('', $this->request([], ['export' => 'sessions']));
        self::assertSame(403, http_response_code());
        self::assertArrayNotHasKey('admin', $_SESSION);
    }

    #[RunInSeparateProcess]
    public function testSettingsCannotExposeSecretsOrReplaceConnection(): void
    {
        $this->prepare();
        $csrf = $this->login();
        $invalid = ['action' => 'settings', 'csrf' => $csrf, 'body' => '{"storage":{"dsn":"sqlite:public/secret.sqlite"}}'];
        self::assertStringContainsString('Unable to apply', $this->request($invalid, ['view' => 'privacy']));
        self::assertSame('{}', $this->db->query('SELECT body FROM @settings')[0]['body']);
        $valid = ['action' => 'settings', 'csrf' => $csrf, 'body' => '{"storage":{"days":7}}'];
        $this->request($valid, ['view' => 'privacy']);
        $body = $this->db->query('SELECT body FROM @settings')[0]['body'];
        self::assertStringNotContainsString('private-fixture', $body);
        self::assertStringNotContainsString('dsn', $body);
        self::assertSame(7, json_decode($body, true)['storage']['days']);
        self::assertStringNotContainsString('private-fixture', $this->request([], ['view' => 'privacy']));
        $this->request(['action' => 'logout', 'csrf' => $csrf]);
        self::assertSame('', $this->request([], ['export' => 'sessions']));
        self::assertSame(403, http_response_code());
    }

    #[RunInSeparateProcess]
    public function testInvalidCredentialsAndEscapedData(): void
    {
        $this->prepare();
        $this->request();
        $result = $this->request(['action' => 'login', 'csrf' => $_SESSION['csrf'], 'name' => 'operator', 'password' => 'wrong']);
        self::assertStringContainsString('Sign-in failed', $result);
        self::assertArrayNotHasKey('admin', $_SESSION);
        $csrf = $this->login();
        $this->db->audit('test', '<script>alert(1)</script>');
        $page = $this->request([], ['view' => 'system']);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $page);
        self::assertStringNotContainsString('<script>alert(1)</script>', $page);
        $this->request(['action' => 'logout', 'csrf' => $csrf]);
    }

    #[RunInSeparateProcess]
    public function testQueuedWorkAndCancellation(): void
    {
        $this->prepare();
        $csrf = $this->login();
        $this->request(['action' => 'queue', 'csrf' => $csrf, 'dataset' => 'reviewed', 'body' => '{"epochs":1}'], ['view' => 'ml']);
        $job = $this->db->query('SELECT id,status FROM @jobs')[0];
        self::assertSame('queued', $job['status']);
        $this->request(['action' => 'cancel', 'csrf' => $csrf, 'id' => $job['id']], ['view' => 'ml']);
        self::assertSame('cancelled', $this->db->query('SELECT status FROM @jobs')[0]['status']);
        self::assertSame([], $this->db->query('SELECT * FROM @models'));
        $this->request(['action' => 'logout', 'csrf' => $csrf]);
    }

    #[RunInSeparateProcess]
    public function testOperatorMeasurementReviewAndSyntheticComparison(): void
    {
        $this->prepare();
        $csrf = $this->login();
        $view = ['view' => 'hardware'];
        self::assertStringContainsString('No lab measurements', $this->request([], $view));
        $record = [
            'version' => 1, 'source' => 'voluntary-lab', 'verified' => false,
            'id' => '01234567-abcd-4123-8123-0123456789ab', 'quality' => 'insufficient',
            'manual' => ['cpu' => '', 'gpu' => '', 'environment' => 'unknown'],
            'observed' => ['browser' => ['cores' => 4]],
        ];
        $post = ['action' => 'measurement', 'csrf' => $csrf, 'body' => json_encode($record)];
        $this->request($post, $view);
        $page = $this->request([], $view);
        self::assertStringContainsString('1 imported runs', $page);
        self::assertStringContainsString('0 verified', $page);
        self::assertStringContainsString('Unable to apply', $this->request($post, $view));
        $export = json_decode($this->request([], ['export' => 'measurements']), true);
        self::assertSame([$record], $export['records']);
        $compare = $this->request(['action' => 'compare', 'csrf' => $csrf], ['view' => 'ml']);
        self::assertStringContainsString('Conclusive recall', $compare);
        self::assertStringContainsString('159 inconclusive', $compare);
        self::assertStringContainsString('No active model', $compare);
        self::assertSame([], $this->db->query('SELECT * FROM @requests'));
        $this->request(['action' => 'logout', 'csrf' => $csrf]);
    }

    #[RunInSeparateProcess]
    public function testSessionAndTimelinePaginationPreserveFilters(): void
    {
        $this->prepare();
        $csrf = $this->login();
        $engine = new Engine(new Config(['storage' => ['dsn' => 'sqlite::memory:']], false), $this->db);
        $first = $engine->analyze(new RequestContext('192.0.2.1'), false, 100);
        for ($i = 1; $i <= 20; $i++) {
            $engine->analyze(new RequestContext('192.0.2.1', session: $first->session), false, 100 + $i);
            $engine->analyze(new RequestContext('192.0.2.2'), false, 200 + $i);
        }
        $id = hash('sha256', $first->session);
        $filters = ['view' => 'sessions', 'risk' => 'inconclusive', 'sort' => 'oldest', 'id' => $id];
        $page = $this->request([], $filters);
        self::assertSame(20, substr_count($page, 'aria-label="Select session"'));
        self::assertSame(20, substr_count($page, '<details>'));
        self::assertStringContainsString('risk=inconclusive&amp;sort=oldest&amp;id=' . $id . '&amp;page=2#page', $page);
        self::assertStringContainsString('id=' . $id . '&amp;timeline=2#timeline', $page);
        $second = $this->request([], $filters + ['page' => '2', 'timeline' => '2']);
        self::assertSame(1, substr_count($second, 'aria-label="Select session"'));
        self::assertSame(1, substr_count($second, '<details>'));
        self::assertSame(2, substr_count($second, '>Previous</a>'));
        self::assertStringNotContainsString('>Next</a>', $second);
        $invalid = $this->request([], $filters + ['page' => '1; DROP TABLE', 'timeline' => '-1']);
        self::assertSame(20, substr_count($invalid, 'aria-label="Select session"'));
        self::assertSame(20, substr_count($invalid, '<details>'));
        $this->request(['action' => 'logout', 'csrf' => $csrf]);
    }

    #[RunInSeparateProcess]
    public function testIndependentDashboardListsAndLabMenu(): void
    {
        $this->prepare();
        $csrf = $this->login();
        $menu = json_decode($this->request([], ['view' => 'lab-menu']), true, 4, JSON_THROW_ON_ERROR);
        self::assertSame($csrf, $menu['csrf']);
        self::assertSame(Dashboard::NAVIGATION, $menu['navigation']);
        for ($i = 0; $i <= 20; $i++) {
            $this->db->execute('INSERT INTO @jobs VALUES (?,?,?,?,?)', [str_pad((string) $i, 32, '0', STR_PAD_LEFT), $i, 'queued', '{}', '{}']);
            $this->db->execute('INSERT INTO @samples VALUES (?,?,?,?)', [hash('sha256', (string) $i), 'sample_' . $i, $i, '{}']);
            $this->db->execute('INSERT INTO @audit VALUES (?,?,?)', [$i, 'test.event', 'entry_' . $i]);
        }
        $page = $this->request([], ['view' => 'ml', 'jobs' => '2']);
        self::assertSame(1, substr_count($page, 'value="cancel"'));
        self::assertSame(20, substr_count($page, 'export=dataset'));
        self::assertStringContainsString('jobs=2&amp;datasets=2#datasets', $page);
        $audit = $this->request([], ['view' => 'system', 'audit' => '2']);
        self::assertStringContainsString('audit=1#audit', $audit);
        self::assertStringContainsString('entry_0', $audit);
        $this->request(['action' => 'logout', 'csrf' => $csrf]);
        self::assertSame('', $this->request([], ['view' => 'lab-menu']));
        self::assertSame(204, http_response_code());
    }

    #[RunInSeparateProcess]
    public function testSessionLabelFeedbackAndAtomicBatch(): void
    {
        $this->prepare();
        $csrf = $this->login();
        $engine = new Engine(new Config(['storage' => ['dsn' => 'sqlite::memory:']], false), $this->db);
        $pending = $engine->analyze(new RequestContext('192.0.2.1'));
        $initial = $engine->analyze(new RequestContext('192.0.2.2'), true);
        $request = new RequestContext('192.0.2.2', session: $initial->session);
        $engine->submit($request, json_encode($initial->challenge + ['data' => ['browser' => ['webdriver' => false]]]), true);
        $view = ['view' => 'sessions'];
        $post = ['action' => 'label', 'csrf' => $csrf, 'label' => 'human'];
        $page = $this->request($post, $view);
        self::assertStringContainsString('Select 1 to 100 sessions to label.', $page);
        self::assertStringContainsString('role="alert"', $page);
        self::assertSame(1, substr_count($page, ' · Pending'));
        $post['ids'] = [hash('sha256', $initial->session), hash('sha256', $pending->session)];
        $page = $this->request($post, $view);
        self::assertStringContainsString('Select only completed sessions', $page);
        self::assertSame([], $this->db->query('SELECT * FROM @samples'));
        self::assertSame([], $this->db->query("SELECT id FROM @sessions WHERE label='human'"));
        $post['ids'] = [hash('sha256', $initial->session)];
        $this->request($post, $view);
        self::assertCount(1, $this->db->query('SELECT * FROM @samples'));
        $this->request(['action' => 'logout', 'csrf' => $csrf]);
    }

    #[RunInSeparateProcess]
    public function testOperatorSessionReviewAndDeletion(): void
    {
        $this->prepare();
        $csrf = $this->login();
        $engine = new Engine(new Config(['storage' => ['dsn' => 'sqlite::memory:']], false), $this->db);
        $initial = $engine->analyze(new RequestContext('192.0.2.1'), true);
        $request = new RequestContext('192.0.2.1', session: $initial->session);
        $engine->submit($request, json_encode($initial->challenge + ['data' => ['browser' => ['webdriver' => false]]]), true);
        $sid = hash('sha256', $initial->session);
        $this->request(['action' => 'label', 'csrf' => $csrf, 'ids' => [$sid], 'label' => 'human'], ['view' => 'sessions']);
        $review = json_decode($this->request([], ['export' => 'dataset', 'id' => 'reviewed']), true);
        self::assertSame('human', $review['samples'][0]['label']);
        self::assertSame(2, $review['version']);
        $timeline = json_decode($this->request([], ['export' => 'session', 'id' => $sid]), true);
        self::assertCount(2, $timeline);
        self::assertArrayHasKey('session', json_decode($timeline[0]['assessment'], true));
        $this->request(['action' => 'delete', 'csrf' => $csrf, 'id' => $sid], ['view' => 'sessions']);
        foreach (['requests', 'samples', 'sessions'] as $table) {
            self::assertSame([], $this->db->query("SELECT * FROM @$table"));
        }
        $this->request(['action' => 'logout', 'csrf' => $csrf]);
    }

    #[RunInSeparateProcess]
    public function testCorruptedModelDoesNotHideValidHistory(): void
    {
        $this->prepare();
        $csrf = $this->login();
        $id = str_repeat('f', 32);
        $this->db->execute('INSERT INTO @models VALUES (?,?,?,?,?)', [$id, time(), '{}', str_repeat('a', 64), 1]);
        $page = $this->request([], ['view' => 'ml']);
        self::assertStringContainsString('failed integrity checks', $page);
        self::assertStringContainsString('Training datasets', $page);
        self::assertStringNotContainsString('value="activate"', $page);
        $this->request(['action' => 'logout', 'csrf' => $csrf]);
    }
}
