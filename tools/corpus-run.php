<?php

declare(strict_types=1);

/**
 * Runs Mago with and without the Symfony extension against pinned OSS corpora
 * (including symfony/demo with a real compiled container XML) and enforces
 * per-code snapshot baselines, overhead reporting, and crash checks.
 *
 * Usage:
 *   php tools/corpus-run.php [--cache=/path/to/cache] [--target=name[,name]] [--json=/path/out.json] [--baseline=/path/baseline.json] [--check] [--update-baseline] [--no-clone]
 */

$repoRoot = dirname(__DIR__);
$options = getopt('', ['cache::', 'target::', 'json::', 'baseline::', 'check', 'update-baseline', 'no-clone']);
$cacheDir = is_string($options['cache'] ?? null) && $options['cache'] !== ''
    ? rtrim($options['cache'], '/')
    : $repoRoot . '/.corpus-cache';
$filterTargets = is_string($options['target'] ?? null) && $options['target'] !== '' && $options['target'] !== 'all'
    ? array_values(array_filter(array_map('trim', explode(',', $options['target'])), static fn (string $v): bool => $v !== ''))
    : null;
$jsonOut = is_string($options['json'] ?? null) ? $options['json'] : null;
$baselinePath = is_string($options['baseline'] ?? null) && $options['baseline'] !== ''
    ? $options['baseline']
    : $repoRoot . '/tools/corpus-baseline.json';
$checkGate = isset($options['check']);
$updateBaseline = isset($options['update-baseline']);
$noClone = isset($options['no-clone']);

$magoBin = getenv('MAGO_BIN');
$magoCommand = ($magoBin !== false && $magoBin !== '')
    ? [$magoBin]
    : [PHP_BINARY, $repoRoot . '/vendor/bin/mago'];

$targets = [
    'symfony-demo' => [
        'repo' => 'https://github.com/symfony/demo.git',
        'ref' => 'v2.9.0',
        'php_version' => '8.3',
        'paths' => ['src'],
        'includes' => ['vendor'],
        'repo_includes' => [],
        'install_composer' => true,
        'warmup_xml' => true,
        'xml_glob' => 'var/cache/dev/*Container.xml',
    ],
    'symfony' => [
        'repo' => 'https://github.com/symfony/symfony.git',
        'ref' => 'v7.2.9',
        'php_version' => '8.3',
        'paths' => [
            'src/Symfony/Bundle/FrameworkBundle/DependencyInjection',
            'src/Symfony/Bundle/SecurityBundle/DependencyInjection',
            'src/Symfony/Component/Config/Definition',
        ],
        'includes' => ['src', 'vendor'],
        'repo_includes' => [],
        'install_composer' => true,
        'warmup_xml' => false,
        'xml_glob' => null,
    ],
    'shopware' => [
        'repo' => 'https://github.com/shopware/shopware.git',
        'ref' => 'v6.7.9.1',
        'php_version' => '8.3',
        'paths' => [
            'src/Core/Framework/DependencyInjection',
            'src/Storefront/DependencyInjection',
            'src/Elasticsearch/DependencyInjection',
            'src/Storefront/Theme/Command',
        ],
        'includes' => ['src'],
        'repo_includes' => ['vendor/symfony', 'vendor/psr'],
        'install_composer' => false,
        'warmup_xml' => false,
        'xml_glob' => null,
    ],
    'drupal' => [
        'repo' => 'https://github.com/drupal/core.git',
        'ref' => '11.4.13',
        'php_version' => '8.3',
        'paths' => [
            'lib/Drupal/Core/DependencyInjection',
            'lib/Drupal/Core/Routing',
            'lib/Drupal/Core/EventSubscriber',
        ],
        'includes' => ['lib'],
        'repo_includes' => ['vendor/symfony', 'vendor/psr'],
        'install_composer' => false,
        'warmup_xml' => false,
        'xml_glob' => null,
    ],
];

if ($filterTargets !== null) {
    foreach ($filterTargets as $wanted) {
        if (!isset($targets[$wanted])) {
            fwrite(STDERR, "Unknown target: {$wanted}\n");
            exit(1);
        }
    }
}

$baselineData = ['schema_version' => 1, 'targets' => []];
if (is_file($baselinePath)) {
    $decodedBaseline = json_decode((string) file_get_contents($baselinePath), true);
    if (is_array($decodedBaseline) && isset($decodedBaseline['targets']) && is_array($decodedBaseline['targets'])) {
        $baselineData = $decodedBaseline;
    }
}

if (!is_dir($cacheDir)) {
    mkdir($cacheDir, 0777, true);
}

$results = [];
$failures = 0;

foreach ($targets as $name => $spec) {
    if ($filterTargets !== null && !in_array($name, $filterTargets, true)) {
        continue;
    }

    $dir = $cacheDir . '/' . $name;
    if (!is_dir($dir . '/.git')) {
        if ($noClone) {
            fwrite(STDERR, "SKIP {$name}: {$dir} not cached\n");
            continue;
        }
        fwrite(STDOUT, "Cloning {$name} @ {$spec['ref']}...\n");
        $clone = runCmd(['git', 'clone', '--depth', '1', '--branch', $spec['ref'], $spec['repo'], $dir], $cacheDir);
        if ($clone['exit'] !== 0) {
            fwrite(STDERR, "FAIL {$name}: git clone failed: {$clone['stderr']}\n");
            $failures++;
            continue;
        }
    }

    if ($spec['install_composer'] && is_file($dir . '/composer.json') && !is_dir($dir . '/vendor')) {
        $composer = is_file('/opt/mago-bin/composer.phar')
            ? [PHP_BINARY, '/opt/mago-bin/composer.phar']
            : ['composer'];
        fwrite(STDOUT, "Installing vendor deps for {$name}...\n");
        runCmd(
            array_merge($composer, ['install', '--no-interaction', '--prefer-dist', '--no-progress', '--ignore-platform-reqs', '--no-scripts']),
            $dir,
        );
    }

    $xmlPath = null;
    if ($spec['warmup_xml'] && is_file($dir . '/bin/console')) {
        $matches = glob($dir . '/' . $spec['xml_glob']) ?: [];
        if ($matches === []) {
            $warm = runCmd([PHP_BINARY, 'bin/console', 'cache:warmup', '--env=dev'], $dir, ['APP_ENV' => 'dev', 'APP_DEBUG' => '1']);
            if ($warm['exit'] !== 0) {
                fwrite(STDERR, "FAIL {$name}: cache:warmup exited {$warm['exit']}: {$warm['stderr']}\n");
                $failures++;
                continue;
            }
            $matches = glob($dir . '/' . $spec['xml_glob']) ?: [];
        }
        if ($matches !== []) {
            sort($matches);
            $xmlPath = $matches[0];
        } else {
            fwrite(STDERR, "FAIL {$name}: expected compiled container XML matching {$spec['xml_glob']}\n");
            $failures++;
            continue;
        }
    }

    $tomlPath = $dir . '/.mago-symfony-corpus.toml';
    $existingPaths = array_values(array_filter($spec['paths'], static fn (string $p): bool => is_dir($dir . '/' . $p) || is_file($dir . '/' . $p)));
    $pathsToml = implode(', ', array_map(static fn (string $p): string => json_encode($p, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $existingPaths));

    $includeList = [];
    foreach ($spec['includes'] as $p) {
        if (is_dir($dir . '/' . $p)) {
            $includeList[] = $p;
        }
    }
    foreach ($spec['repo_includes'] as $p) {
        $abs = $repoRoot . '/' . $p;
        if (is_dir($abs)) {
            $includeList[] = $abs;
        }
    }
    $includesToml = implode(', ', array_map(static fn (string $p): string => json_encode($p, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), $includeList));
    $workerPath = json_encode($repoRoot . '/bin/mago-symfony-worker', JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    $phpBin = json_encode(PHP_BINARY, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

    $toml = <<<TOML
version = "1"
php-version = "{$spec['php_version']}"

[source]
paths = [{$pathsToml}]
includes = [{$includesToml}]

[analyzer]
find-unused-definitions = false
find-unused-expressions = false
check-property-initialization = false

[extension-hosts.symfony]
command = [{$phpBin}, "-d", "xdebug.mode=off", "-d", "pcov.enabled=0", {$workerPath}]
workers = 1
TOML;
    file_put_contents($tomlPath, $toml);

    $env = $xmlPath !== null ? ['MAGO_SYMFONY_CONTAINER_XML' => $xmlPath] : [];
    try {
        $with = runAnalyze($magoCommand, $tomlPath, $dir, false, $env);
        $without = runAnalyze($magoCommand, $tomlPath, $dir, true, $env);
    } finally {
        @unlink($tomlPath);
    }

    $diff = diffIssues($without['issues'], $with['issues']);
    $overheadMs = $with['ms'] - $without['ms'];
    $overheadPct = $with['ms'] > 0 ? ($overheadMs / $with['ms']) * 100.0 : 0.0;

    $extIssues = array_values(array_filter(
        $diff['added'],
        static fn (array $i): bool => str_starts_with($i['code'], 'symfony/')
            || str_starts_with($i['code'], 'symfony-tree-builder-root/'),
    ));

    $entry = [
        'target' => $name,
        'ref' => $spec['ref'],
        'container_xml' => $xmlPath !== null ? basename($xmlPath) : null,
        'with_ms' => round($with['ms'], 1),
        'no_ext_ms' => round($without['ms'], 1),
        'overhead_ms' => round($overheadMs, 1),
        'overhead_pct' => round($overheadPct, 1),
        'with_issues' => count($with['issues']),
        'no_ext_issues' => count($without['issues']),
        'eliminated_count' => count($diff['removed']),
        'added_count' => count($diff['added']),
        'extension_issue_count' => count($extIssues),
        'crashed' => $with['crashed'] || $without['crashed'],
        'stderr' => trim($with['stderr'] . ($without['crashed'] ? "\n[no-ext] " . $without['stderr'] : '')),
        'eliminated_by_code' => countByCode($diff['removed']),
        'added_by_code' => countByCode($diff['added']),
        'added_samples' => array_slice($diff['added'], 0, 50),
    ];
    $results[$name] = $entry;

    fwrite(STDOUT, sprintf(
        "%-14s ref=%-8s with=%7.1fms no-ext=%7.1fms overhead=%+6.1fms (%4.1f%%) | no-ext=%d with=%d eliminated=%d added=%d ext-issues=%d crashed=%s\n",
        $name,
        $spec['ref'],
        $entry['with_ms'],
        $entry['no_ext_ms'],
        $entry['overhead_ms'],
        $entry['overhead_pct'],
        $entry['no_ext_issues'],
        $entry['with_issues'],
        $entry['eliminated_count'],
        $entry['added_count'],
        $entry['extension_issue_count'],
        $entry['crashed'] ? 'YES' : 'no',
    ));

    if ($entry['eliminated_by_code'] !== []) {
        fwrite(STDOUT, '  eliminated: ' . json_encode($entry['eliminated_by_code']) . "\n");
    }
    if ($entry['added_by_code'] !== []) {
        fwrite(STDOUT, '  added:      ' . json_encode($entry['added_by_code']) . "\n");
    }

    if ($entry['crashed']) {
        fwrite(STDERR, "FAIL {$name}: extension worker crashed: {$entry['stderr']}\n");
        $failures++;
        continue;
    }

    if ($updateBaseline) {
        $addedSorted = $entry['added_by_code'];
        ksort($addedSorted);
        $eliminatedSorted = $entry['eliminated_by_code'];
        ksort($eliminatedSorted);
        $baselineData['targets'][$name] = [
            'ref' => $spec['ref'],
            'eliminated_count' => $entry['eliminated_count'],
            'eliminated_by_code' => $eliminatedSorted,
            'added_by_code' => $addedSorted,
        ];
    }

    if ($checkGate) {
        $base = $baselineData['targets'][$name] ?? null;
        if (!is_array($base)) {
            fwrite(STDERR, "FAIL {$name}: no snapshot baseline in {$baselinePath} (run with --update-baseline)\n");
            $failures++;
            continue;
        }
        if (($base['ref'] ?? null) !== $spec['ref']) {
            fwrite(STDERR, sprintf("FAIL %s: baseline ref %s does not match target ref %s\n", $name, (string) ($base['ref'] ?? 'missing'), $spec['ref']));
            $failures++;
        }
        $baseAdded = is_array($base['added_by_code'] ?? null) ? $base['added_by_code'] : [];
        foreach ($entry['added_by_code'] as $code => $count) {
            $allowed = (int) ($baseAdded[$code] ?? 0);
            if ($count > $allowed) {
                fwrite(STDERR, "FAIL {$name}: added code {$code} increased from {$allowed} to {$count}\n");
                $failures++;
            }
        }
        $baseEliminated = (int) ($base['eliminated_count'] ?? 0);
        if ($entry['eliminated_count'] < $baseEliminated) {
            fwrite(STDERR, "FAIL {$name}: eliminated_count dropped from {$baseEliminated} to {$entry['eliminated_count']}\n");
            $failures++;
        }
    }
}

if ($updateBaseline && $failures === 0) {
    ksort($baselineData['targets']);
    file_put_contents($baselinePath, json_encode($baselineData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    fwrite(STDOUT, "Updated baseline: {$baselinePath}\n");
}

if ($jsonOut !== null) {
    file_put_contents($jsonOut, json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
}

exit($failures === 0 ? 0 : 1);

/**
 * @param list<string> $command
 * @param array<string, string> $extraEnv
 * @return array{exit: int, stdout: string, stderr: string}
 */
function runCmd(array $command, string $cwd, array $extraEnv = []): array
{
    $env = $extraEnv !== [] ? array_merge(getenv(), $extraEnv) : null;
    $p = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd, $env);
    if ($p === false) {
        return ['exit' => 1, 'stdout' => '', 'stderr' => 'proc_open failed'];
    }
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return ['exit' => proc_close($p), 'stdout' => $stdout, 'stderr' => $stderr];
}

/**
 * @param list<string> $magoCommand
 * @param array<string, string> $extraEnv
 * @return array{ms: float, crashed: bool, stderr: string, issues: list<array{code: string, file: string, line: int, message: string}>}
 */
function runAnalyze(array $magoCommand, string $tomlPath, string $cwd, bool $noExt, array $extraEnv = []): array
{
    $cmd = array_merge($magoCommand, ['--config', $tomlPath, '--workspace', $cwd, 'analyze', '--reporting-format=json']);
    if ($noExt) {
        $cmd[] = '--no-extensions';
    }

    $t0 = hrtime(true);
    $res = runCmd($cmd, $cwd, $extraEnv);
    $ms = (hrtime(true) - $t0) / 1e6;

    $crashed = str_contains($res['stderr'], 'External plugin error')
        || str_contains($res['stderr'], 'worker failed')
        || str_contains($res['stderr'], 'disconnected');

    $decoded = json_decode($res['stdout'], true);
    if (!is_array($decoded) || !isset($decoded['issues']) || !is_array($decoded['issues'])) {
        return ['ms' => $ms, 'crashed' => true, 'stderr' => $res['stderr'] . "\n" . substr($res['stdout'], 0, 500), 'issues' => []];
    }

    $issues = [];
    foreach ($decoded['issues'] as $issue) {
        $primary = $issue['annotations'][0] ?? null;
        foreach ($issue['annotations'] ?? [] as $ann) {
            if (($ann['kind'] ?? '') === 'Primary') {
                $primary = $ann;
                break;
            }
        }
        $start = is_array($primary['span']['start'] ?? null) ? $primary['span']['start'] : [];
        $line = isset($start['line'])
            ? (array_key_exists('column', $start) ? (int) $start['line'] : (int) $start['line'] + 1)
            : 0;
        $issues[] = [
            'code' => (string) ($issue['code'] ?? ''),
            'file' => (string) ($primary['span']['file_id']['name'] ?? ''),
            'line' => $line,
            'message' => (string) ($issue['message'] ?? ''),
        ];
    }

    return ['ms' => $ms, 'crashed' => $crashed, 'stderr' => $res['stderr'], 'issues' => $issues];
}

/**
 * @param list<array{code: string, file: string, line: int, message: string}> $base
 * @param list<array{code: string, file: string, line: int, message: string}> $head
 * @return array{removed: list<array{code: string, file: string, line: int, message: string}>, added: list<array{code: string, file: string, line: int, message: string}>}
 */
function diffIssues(array $base, array $head): array
{
    $keyOf = static fn (array $i): string => $i['file'] . ':' . $i['line'] . ':' . $i['code'] . ':' . $i['message'];
    $baseMap = [];
    foreach ($base as $i) {
        $k = $keyOf($i);
        $baseMap[$k] = ($baseMap[$k] ?? 0) + 1;
    }
    $headMap = [];
    foreach ($head as $i) {
        $k = $keyOf($i);
        $headMap[$k] = ($headMap[$k] ?? 0) + 1;
    }

    $removed = [];
    $seenBase = [];
    foreach ($base as $i) {
        $k = $keyOf($i);
        $seenBase[$k] = ($seenBase[$k] ?? 0) + 1;
        if ($seenBase[$k] > ($headMap[$k] ?? 0)) {
            $removed[] = $i;
        }
    }

    $added = [];
    $seenHead = [];
    foreach ($head as $i) {
        $k = $keyOf($i);
        $seenHead[$k] = ($seenHead[$k] ?? 0) + 1;
        if ($seenHead[$k] > ($baseMap[$k] ?? 0)) {
            $added[] = $i;
        }
    }

    return ['removed' => $removed, 'added' => $added];
}

/**
 * @param list<array{code: string, file: string, line: int, message: string}> $issues
 * @return array<string, int>
 */
function countByCode(array $issues): array
{
    $counts = [];
    foreach ($issues as $i) {
        $counts[$i['code']] = ($counts[$i['code']] ?? 0) + 1;
    }
    arsort($counts);

    return $counts;
}
