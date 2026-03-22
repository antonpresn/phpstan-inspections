#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * PHPStan Rules Test Suite
 *
 * Runs ALL rules against ALL trigger files in ONE phpstan call,
 * then checks which triggers produced findings and which didn't.
 *
 * Usage:
 *   php test_rules.php                     # Test all rules
 *   php test_rules.php --rule SomeRule      # Filter by name
 *   php test_rules.php --verbose            # Show findings per rule
 *   php test_rules.php --audit              # Check @trigger annotations
 *   php test_rules.php --list               # List all rules + triggers
 *   php test_rules.php --fcc               # Also test with FCC syntax
 */

// ---------------------------------------------------------------------------
// Config
// ---------------------------------------------------------------------------

const PROJECT_DIR   = __DIR__;
const RULES_NEON    = PROJECT_DIR . '/rules/rules.neon';
const TRIGGERS_DIR  = PROJECT_DIR . '/dev-assets/triggers';
const SRC_DIR       = PROJECT_DIR . '/src';
const PHPSTAN_BIN   = PROJECT_DIR . '/vendor/bin/phpstan';
const TEMP_NEON     = '/tmp/phpstan_test_suite.neon';
const TEMP_DIR      = '/tmp/phpstan_test_suite_cache';
const TEMP_FCC_FILE = '/tmp/phpstan_test_suite_fcc.php';

const KNOWN_BUGS = [
    'ReferencingObjectsInspectorRuleAssignRef' => '=& new syntax is a parse error in PHP 7+',
];

// ---------------------------------------------------------------------------
// Colors
// ---------------------------------------------------------------------------

final class C
{
    public static bool $enabled = true;

    public static function pass(string $t): string { return self::$enabled ? "\033[92m{$t}\033[0m" : $t; }
    public static function fail(string $t): string { return self::$enabled ? "\033[91m{$t}\033[0m" : $t; }
    public static function warn(string $t): string { return self::$enabled ? "\033[93m{$t}\033[0m" : $t; }
    public static function info(string $t): string { return self::$enabled ? "\033[94m{$t}\033[0m" : $t; }
    public static function dim(string $t): string  { return self::$enabled ? "\033[90m{$t}\033[0m" : $t; }
    public static function bold(string $t): string { return self::$enabled ? "\033[1m{$t}\033[0m" : $t; }
}

C::$enabled = stream_isatty(STDOUT);

// ---------------------------------------------------------------------------
// Parse CLI args
// ---------------------------------------------------------------------------

$opts = getopt('r:v', [
    'rule:',
    'verbose',
    'audit',
    'list',
    'fcc',
    'help',
], $restIndex);

if (isset($opts['help'])) {
    echo <<<HELP
    PHPStan Rules Test Suite

    Usage:
      php test_rules.php                  Test all rules (single PHPStan run)
      php test_rules.php --rule Name      Filter rules by name substring
      php test_rules.php --verbose        Show findings per rule
      php test_rules.php --audit          Check @trigger annotations
      php test_rules.php --list           List all rules + trigger files
      php test_rules.php --fcc            Also test with FCC test file

    HELP;
    exit(0);
}

$filterRule = $opts['rule'] ?? $opts['r'] ?? null;
$verbose    = isset($opts['verbose']) || isset($opts['v']);
$auditMode  = isset($opts['audit']);
$listMode   = isset($opts['list']);
$fccMode    = isset($opts['fcc']);

// ---------------------------------------------------------------------------
// Scan rules: find source files + @trigger annotations
// ---------------------------------------------------------------------------

/**
 * @return list<array{
 *     name: string,
 *     source: string,
 *     triggers: list<string>,
 *     hasAnnotation: bool
 * }>
 */
function scanRules(): array
{
    $rules = [];

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(SRC_DIR, FilesystemIterator::SKIP_DOTS)
    );

    foreach ($iterator as $file) {
        /** @var SplFileInfo $file */
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $content = file_get_contents($file->getPathname());
        if ($content === false) {
            continue;
        }

        // Must implement Rule interface
        if (!preg_match('/class\s+(\w+)\s+implements\s+Rule/', $content, $classMatch)) {
            continue;
        }

        $ruleName = $classMatch[1];

        // Extract @trigger annotations
        preg_match_all('/@trigger\s+(\S+)/', $content, $triggerMatches);
        $triggers = [];
        $hasAnnotation = count($triggerMatches[1]) > 0;

        foreach ($triggerMatches[1] as $triggerPath) {
            $fullPath = PROJECT_DIR . '/' . $triggerPath;
            if (file_exists($fullPath)) {
                $triggers[] = $fullPath;
            }
        }

        // Fallback: naming convention
        if (empty($triggers)) {
            $pattern = TRIGGERS_DIR . '/' . $ruleName . '_trigger*.php';
            $triggers = glob($pattern) ?: [];
            sort($triggers);
        }

        $rules[] = [
            'name'          => $ruleName,
            'source'        => $file->getPathname(),
            'triggers'      => $triggers,
            'hasAnnotation' => $hasAnnotation,
        ];
    }

    // Sort by name for consistent output
    usort($rules, fn($a, $b) => strcmp($a['name'], $b['name']));

    return $rules;
}

// ---------------------------------------------------------------------------
// FCC test file content
// ---------------------------------------------------------------------------

function getFccPhp(): string
{
    return <<<'PHP'
    <?php
    declare(strict_types=1);
    $fn_trim = trim(...);
    $fn_strtolower = strtolower(...);
    $fn_strtoupper = strtoupper(...);
    $fn_strlen = strlen(...);
    $fn_substr = substr(...);
    $fn_strpos = strpos(...);
    $fn_str_replace = str_replace(...);
    $fn_dirname = dirname(...);
    $fn_count = count(...);
    $fn_is_null = is_null(...);
    $fn_is_array = is_array(...);
    $fn_get_class = get_class(...);
    $fn_gettype = gettype(...);
    $fn_json_encode = json_encode(...);
    $fn_sprintf = sprintf(...);
    $fn_date = date(...);
    $fn_strtotime = strtotime(...);
    $fn_array_keys = array_keys(...);
    $fn_array_values = array_values(...);
    $fn_array_unique = array_unique(...);
    $fn_array_search = array_search(...);
    $fn_array_merge = array_merge(...);
    $fn_in_array = in_array(...);
    $fn_implode = implode(...);
    $fn_array_filter = array_filter(...);
    $fn_array_map = array_map(...);
    $fn_uniqid = uniqid(...);
    $fn_base64_decode = base64_decode(...);
    $fn_unserialize = unserialize(...);
    $fn_var_dump = var_dump(...);
    $fn_preg_quote = preg_quote(...);
    $fn_pow = pow(...);
    $fn_mkdir = mkdir(...);
    $fn_is_a = is_a(...);
    $fn_strtr = strtr(...);
    $fn_mb_strtolower = mb_strtolower(...);
    $mapped = array_map(strtolower(...), ['A', 'B']);
    $filtered = array_filter(['', 'a'], strlen(...));
    $nest1 = trim(strtolower(...));
    $nest2 = strtolower(strtolower(...));
    $nest3 = dirname(dirname(...));
    $nest4 = str_replace('a', 'b', str_replace(...));
    $nest5 = array_keys(array_count_values(...));
    $nest6 = in_array('a', array_keys(...));
    $str = 'hello';
    $nest7 = substr($str, 0, strlen(...));
    $nest8 = substr($str, -strlen(...)) === 'lo';
    $nest9 = gettype(...) === 'string';
    $nest10 = array_search(...) !== false;
    $x = new stdClass();
    $nest11 = is_object($x) ? get_class(...) : gettype(...);
    $nest12 = array_filter(...) ? array_filter(...) : [];
    // NOTE: for ($i = 0; $i < count(...); $i++) crashes PHPStan CORE — excluded
    foreach ([1] as $v) { $m = array_merge(...); }
    $b1 = is_array(...) || $x instanceof \Countable;
    eval(base64_decode(...));
    $c1 = is_a($x, get_class(...));
    PHP;
}

// ---------------------------------------------------------------------------
// Generate neon config
// ---------------------------------------------------------------------------

function generateNeon(array $triggerPaths, bool $includeFcc): string
{
    $paths = '';
    foreach ($triggerPaths as $p) {
        $paths .= "        - {$p}\n";
    }
    if ($includeFcc) {
        file_put_contents(TEMP_FCC_FILE, getFccPhp());
        $paths .= '        - ' . TEMP_FCC_FILE . "\n";
    }

    $rulesNeon = RULES_NEON;
    $tmpDir = TEMP_DIR;

    return "includes:\n"
        . "    - {$rulesNeon}\n"
        . "\n"
        . "parameters:\n"
        . "    paths:\n"
        . $paths
        . "    tmpDir: {$tmpDir}\n"
        . "    level: 0\n";
}

// ---------------------------------------------------------------------------
// Run PHPStan
// ---------------------------------------------------------------------------

/**
 * @return array{totals: array, files: array<string, array>, errors: list<string>}
 */
function runPhpstan(string $neonPath): array
{
    $descriptorspec = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $cmd = sprintf(
        '%s analyse --memory-limit=1G --no-progress --error-format=json -c %s',
        escapeshellarg(PHPSTAN_BIN),
        escapeshellarg($neonPath)
    );

    $process = proc_open($cmd, $descriptorspec, $pipes);
    if (!is_resource($process)) {
        return [
            'totals' => ['errors' => 0, 'file_errors' => 0],
            'files'  => [],
            'errors' => ['Failed to start PHPStan process'],
        ];
    }

    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    proc_close($process);

    // PHPStan JSON goes to stdout, but some PHP warnings may leak in
    // Extract the JSON object from stdout
    $json = $stdout;

    // Strip any non-JSON prefix (deprecation warnings etc)
    $jsonStart = strpos($json, '{"totals":');
    if ($jsonStart !== false && $jsonStart > 0) {
        $json = substr($json, $jsonStart);
    }

    $result = json_decode($json, true);

    if (!is_array($result)) {
        return [
            'totals' => ['errors' => 0, 'file_errors' => 0],
            'files'  => [],
            'errors' => ['Failed to parse PHPStan JSON output'],
            'raw'    => "STDOUT:\n{$stdout}\nSTDERR:\n{$stderr}",
        ];
    }

    // Capture internal errors from stderr
    if (preg_match_all('/Internal error:.*/', $stderr, $errMatches)) {
        $result['internal_errors'] = $errMatches[0];
    }

    return $result;
}

// ---------------------------------------------------------------------------
// Audit mode
// ---------------------------------------------------------------------------

function runAudit(array $rules): int
{
    echo "\n" . C::dim(str_repeat('=', 80)) . "\n";
    echo C::bold("  AUDIT: @trigger annotations") . "\n";
    echo C::dim(str_repeat('=', 80)) . "\n\n";

    $withAnnotation = array_filter($rules, fn($r) => $r['hasAnnotation']);
    $noAnnotation   = array_filter($rules, fn($r) => !$r['hasAnnotation']);
    $noTriggers     = array_filter($rules, fn($r) => empty($r['triggers']));

    // Find orphaned triggers
    $allRuleNames = array_map(fn($r) => $r['name'], $rules);
    $allTriggerFiles = glob(TRIGGERS_DIR . '/*_trigger*.php') ?: [];
    $orphaned = [];
    foreach ($allTriggerFiles as $tf) {
        if (preg_match('/^(.+?)_trigger/', basename($tf), $m)) {
            if (!in_array($m[1], $allRuleNames, true)) {
                $orphaned[] = basename($tf);
            }
        }
    }

    echo C::pass("  Rules with @trigger:    " . count($withAnnotation) . "/" . count($rules)) . "\n";
    echo (count($noAnnotation) > 0 ? C::warn("  Rules without @trigger: " . count($noAnnotation) . "/" . count($rules)) : C::pass("  Rules without @trigger: 0/" . count($rules))) . "\n";
    echo (count($noTriggers) > 0 ? C::fail("  Rules without triggers: " . count($noTriggers)) : C::pass("  Rules without triggers: 0")) . "\n";
    echo (count($orphaned) > 0 ? C::warn("  Orphaned trigger files: " . count($orphaned)) : C::pass("  Orphaned trigger files: 0")) . "\n";

    if (count($noTriggers) > 0) {
        echo "\n" . C::fail("  RULES WITHOUT TRIGGER FILES:") . "\n";
        foreach ($noTriggers as $r) {
            echo C::fail("    - {$r['name']}") . "\n";
        }
    }

    if (count($orphaned) > 0) {
        echo "\n" . C::warn("  ORPHANED TRIGGER FILES:") . "\n";
        foreach ($orphaned as $tf) {
            echo C::warn("    - {$tf}") . "\n";
        }
    }

    echo "\n";
    return count($noTriggers) > 0 ? 1 : 0;
}

// ---------------------------------------------------------------------------
// List mode
// ---------------------------------------------------------------------------

function runList(array $rules): void
{
    echo "\n";
    foreach ($rules as $i => $r) {
        $num = $i + 1;
        $ann = $r['hasAnnotation'] ? C::pass(' [@trigger]') : '';
        $known = isset(KNOWN_BUGS[$r['name']]) ? C::warn(' [KNOWN BUG]') : '';
        echo sprintf("  %3d. %s%s%s\n", $num, $r['name'], $ann, $known);

        if (!empty($r['triggers'])) {
            $names = array_map('basename', $r['triggers']);
            $src = $r['hasAnnotation'] ? 'annotation' : 'convention';
            echo C::dim("       -> " . implode(', ', $names) . "  ({$src})") . "\n";
        } else {
            echo C::warn("       -> NO TRIGGER FILE") . "\n";
        }
    }
    echo "\n  Total: " . count($rules) . " rules\n\n";
}

// ---------------------------------------------------------------------------
// Main test
// ---------------------------------------------------------------------------

function runTests(array $rules, bool $verbose, bool $fccMode): int
{
    // Collect all trigger paths (exclude known-crashing triggers)
    $allTriggerPaths = [];
    $triggerToRules = []; // maps trigger basename → rule name
    $excludedRules = [];

    foreach ($rules as $r) {
        // Skip rules with known Internal error crashes
        if (isset(KNOWN_BUGS[$r['name']])) {
            $excludedRules[] = $r;
            continue;
        }

        foreach ($r['triggers'] as $triggerPath) {
            $allTriggerPaths[] = $triggerPath;
            $basename = basename($triggerPath);
            $triggerToRules[$basename] = $r['name'];
        }
    }

    if (empty($allTriggerPaths)) {
        echo C::fail("\n  No trigger files found!\n");
        return 1;
    }

    echo "\n" . C::dim(str_repeat('=', 80)) . "\n";
    $fccTag = $fccMode ? C::info(' + FCC') : '';
    echo C::bold("  Testing " . count($rules) . " rules (" . count($allTriggerPaths) . " trigger files){$fccTag}") . "\n";
    echo C::dim(str_repeat('=', 80)) . "\n\n";

    // Generate neon + run
    $neon = generateNeon($allTriggerPaths, $fccMode);
    file_put_contents(TEMP_NEON, $neon);

    $start = microtime(true);
    $result = runPhpstan(TEMP_NEON);
    $duration = microtime(true) - $start;

    // Cleanup
    @unlink(TEMP_NEON);
    @unlink(TEMP_FCC_FILE);

    // Check for parse failure
    if (!empty($result['errors']) && isset($result['raw'])) {
        echo C::fail("  PHPStan output parse error:") . "\n";
        echo C::dim("  " . ($result['raw'] ?? 'empty output')) . "\n";
        return 1;
    }

    // Map results: which trigger files got errors?
    $filesWithErrors = $result['files'] ?? [];

    // Show internal errors from stderr (known bugs)
    foreach ($result['internal_errors'] ?? [] as $err) {
        echo C::warn("  INTERNAL ERROR (stderr): {$err}") . "\n";
    }

    // Check for internal errors in file-level results
    $crashedFiles = [];
    foreach ($filesWithErrors as $filePath => $fileData) {
        foreach ($fileData['messages'] ?? [] as $msg) {
            if (str_contains($msg['message'] ?? '', 'Internal error')) {
                $crashedFiles[basename($filePath)] = $msg['message'];
            }
        }
    }

    // Build per-rule results
    $passed = [];
    $warned = [];
    $failed = [];
    $knownBugs = [];
    $skipped = [];

    // Show excluded rules (known bugs)
    foreach ($excludedRules as $r) {
        $knownBugs[] = $r;
        echo C::warn("  KNOWN  {$r['name']}") . C::dim("  (" . KNOWN_BUGS[$r['name']] . ")") . "\n";
    }

    foreach ($rules as $r) {
        $ruleName = $r['name'];

        // Skip known bugs (already handled above)
        if (isset(KNOWN_BUGS[$ruleName])) {
            continue;
        }

        if (empty($r['triggers'])) {
            $skipped[] = $r;
            echo C::dim("  SKIP   {$ruleName}  (no trigger file)") . "\n";
            continue;
        }

        // Count errors across all trigger files for this rule
        $errorCount = 0;
        $ruleMessages = [];
        $hasCrash = false;
        $crashMsg = '';

        foreach ($r['triggers'] as $triggerPath) {
            $bn = basename($triggerPath);

            // Check for crashes
            if (isset($crashedFiles[$bn])) {
                $hasCrash = true;
                $crashMsg = $crashedFiles[$bn];
            }

            // Count real errors (exclude composer-related findings)
            if (isset($filesWithErrors[$triggerPath])) {
                foreach ($filesWithErrors[$triggerPath]['messages'] ?? [] as $msg) {
                    $id = $msg['identifier'] ?? '';
                    // Skip generic composer warnings that aren't from our rules
                    if (in_array($id, ['composer.devPackageInRequire', 'composer.missingSecurityAdvisories'], true)) {
                        continue;
                    }
                    if (str_contains($msg['message'] ?? '', 'Internal error')) {
                        continue;
                    }
                    $errorCount++;
                    $ruleMessages[] = $msg;
                }
            }
        }

        // Check for known bugs
        if ($hasCrash) {
            $isKnown = false;
            foreach (KNOWN_BUGS as $bugName => $bugSig) {
                if ($bugName === $ruleName && str_contains($crashMsg, $bugSig)) {
                    $isKnown = true;
                    break;
                }
            }

            if ($isKnown) {
                $knownBugs[] = $r;
                echo C::warn("  KNOWN  {$ruleName}") . "\n";
                echo C::warn("         {$crashMsg}") . "\n";
            } else {
                $failed[] = $r;
                echo C::fail("  FAIL   {$ruleName}") . "\n";
                echo C::fail("         {$crashMsg}") . "\n";
            }
            continue;
        }

        if ($errorCount > 0) {
            $passed[] = $r;
            $triggerCount = count($r['triggers']);
            echo C::pass("  PASS") . "   {$ruleName}" . C::dim("  ({$errorCount} findings, {$triggerCount} trigger(s))") . "\n";

            if ($verbose) {
                foreach ($ruleMessages as $msg) {
                    $id = isset($msg['identifier']) ? C::dim(" [{$msg['identifier']}]") : '';
                    echo C::dim("         L{$msg['line']}: {$msg['message']}{$id}") . "\n";
                }
            }
        } else {
            $warned[] = $r;
            $triggers = implode(', ', array_map('basename', $r['triggers']));
            echo C::warn("  WARN") . "   {$ruleName}" . C::warn("  (0 findings)") . "\n";
            if ($verbose) {
                echo C::dim("         triggers: {$triggers}") . "\n";
            }
        }
    }

    // FCC check
    if ($fccMode) {
        $fccBasename = basename(TEMP_FCC_FILE);
        $fccCrashed = false;
        foreach ($filesWithErrors as $filePath => $fileData) {
            if (basename($filePath) === $fccBasename) {
                foreach ($fileData['messages'] ?? [] as $msg) {
                    if (str_contains($msg['message'] ?? '', 'Internal error')) {
                        $fccCrashed = true;
                        echo C::fail("\n  FCC CRASH: {$msg['message']}") . "\n";
                    }
                }
            }
        }
        if (!$fccCrashed) {
            echo C::pass("\n  FCC:   No crashes on First-Class Callable test file") . "\n";
        }
    }

    // Summary
    echo "\n" . str_repeat('=', 80) . "\n";
    $parts = [C::pass(count($passed) . ' passed')];
    if (count($failed) > 0) {
        $parts[] = C::fail(count($failed) . ' failed');
    } else {
        $parts[] = '0 failed';
    }
    if (count($warned) > 0) {
        $parts[] = C::warn(count($warned) . ' no findings');
    }
    if (count($knownBugs) > 0) {
        $parts[] = C::warn(count($knownBugs) . ' known bugs');
    }
    if (count($skipped) > 0) {
        $parts[] = C::dim(count($skipped) . ' skipped');
    }

    echo C::bold('  RESULTS: ') . implode(', ', $parts) . "\n";
    echo sprintf("           %d rules tested in %.1fs (single PHPStan run)\n", count($rules), $duration);
    echo str_repeat('=', 80) . "\n";

    if (count($failed) > 0) {
        echo "\n" . C::fail("  FAILED RULES (crashes):") . "\n";
        foreach ($failed as $r) {
            echo C::fail("    - {$r['name']}") . "\n";
        }
    }

    if (count($warned) > 0) {
        echo "\n" . C::warn("  RULES WITH NO FINDINGS (trigger broken or rule broken):") . "\n";
        foreach ($warned as $r) {
            $triggers = implode(', ', array_map('basename', $r['triggers']));
            echo C::warn("    - {$r['name']}") . "\n";
            echo C::dim("      triggers: {$triggers}") . "\n";
        }
    }

    echo "\n";

    return count($failed) > 0 ? 1 : 0;
}

// ---------------------------------------------------------------------------
// Main
// ---------------------------------------------------------------------------

$rules = scanRules();
echo "Loaded " . count($rules) . " rules from " . SRC_DIR . "\n";

$withTriggers = count(array_filter($rules, fn($r) => !empty($r['triggers'])));
$withAnnotations = count(array_filter($rules, fn($r) => $r['hasAnnotation']));
$totalTriggers = array_sum(array_map(fn($r) => count($r['triggers']), $rules));

echo "  {$withTriggers} have trigger files ({$totalTriggers} total)\n";
echo "  {$withAnnotations} have @trigger annotations\n";

// Filter
if ($filterRule !== null) {
    $pattern = strtolower($filterRule);
    $rules = array_values(array_filter($rules, fn($r) => str_contains(strtolower($r['name']), $pattern)));
    if (empty($rules)) {
        echo "No rules matching '{$filterRule}'\n";
        exit(1);
    }
    echo "Filtered to " . count($rules) . " rules matching '{$filterRule}'\n";
}

if ($auditMode) {
    exit(runAudit($rules));
}

if ($listMode) {
    runList($rules);
    exit(0);
}

exit(runTests($rules, $verbose, $fccMode));
