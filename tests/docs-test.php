<?php

declare(strict_types=1);

/**
 * Verifies documentation invariants:
 * 1. Every diagnostic code reported under src/ is documented in docs/analyzer/diagnostics.md
 *    and referenced on a topic page under docs/analyzer/, with no stale documented codes.
 * 2. Every Markdown file under docs/ is listed in zensical.toml nav and llmstxt.sections
 *    in the exact same order, with no missing or duplicate entries.
 * 3. Every internal Markdown link and heading anchor under docs/ resolves to an existing file and target.
 */

$root = dirname(__DIR__);
$docsRoot = $root . '/docs';
$zensicalPath = $root . '/zensical.toml';
$failures = [];

if (!is_file($zensicalPath)) {
    fwrite(STDERR, "FAIL missing zensical.toml\n");
    exit(1);
}

$normalizeLineEndings = static fn (string $text): string => str_replace(["\r\n", "\r"], "\n", $text);

/**
 * Strips CommonMark fenced code blocks (backticks of length >= 3 or tildes of length >= 3,
 * with optional leading indentation and CRLF/LF line endings).
 */
$stripFencedCode = static function (string $markdown) use ($normalizeLineEndings): string {
    $lines = explode("\n", $normalizeLineEndings($markdown));
    $kept = [];
    $fenceChar = null;
    $fenceLen = 0;

    foreach ($lines as $line) {
        if ($fenceChar === null) {
            if (preg_match('/^[ \t]*(`{3,}|~{3,})(.*)$/', $line, $openMatch) === 1) {
                $char = $openMatch[1][0];
                $info = $openMatch[2];
                // CommonMark: backtick fence info strings cannot contain backticks.
                if ($char === '`' && str_contains($info, '`')) {
                    $kept[] = $line;
                    continue;
                }
                $fenceChar = $char;
                $fenceLen = strlen($openMatch[1]);
                continue;
            }
            $kept[] = $line;
            continue;
        }

        $closePattern = '/^[ \t]*' . preg_quote($fenceChar, '/') . '{' . $fenceLen . ',}[ \t]*$/';
        if (preg_match($closePattern, $line) === 1) {
            $fenceChar = null;
            $fenceLen = 0;
        }
    }

    return implode("\n", $kept);
};

$stripCode = static function (string $markdown) use ($stripFencedCode): string {
    $withoutFences = $stripFencedCode($markdown);

    return (string) preg_replace('/(`+)(?!`)(?:(?!\1)[^\n])+\1/', 'CODE', $withoutFences);
};

/**
 * Strips TOML '#' comments outside single-quoted and double-quoted strings.
 */
$stripTomlComments = static function (string $toml) use ($normalizeLineEndings): string {
    $lines = explode("\n", $normalizeLineEndings($toml));
    $result = [];

    foreach ($lines as $line) {
        $inDouble = false;
        $inSingle = false;
        $escaped = false;
        $len = strlen($line);
        $cutAt = $len;

        for ($i = 0; $i < $len; $i++) {
            $ch = $line[$i];
            if ($inDouble) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($ch === '\\') {
                    $escaped = true;
                } elseif ($ch === '"') {
                    $inDouble = false;
                }
                continue;
            }
            if ($inSingle) {
                if ($ch === "'") {
                    $inSingle = false;
                }
                continue;
            }
            if ($ch === '"') {
                $inDouble = true;
            } elseif ($ch === "'") {
                $inSingle = true;
            } elseif ($ch === '#') {
                $cutAt = $i;
                break;
            }
        }

        $result[] = rtrim(substr($line, 0, $cutAt));
    }

    return implode("\n", $result);
};

/**
 * Unquotes a PHP single- or double-quoted literal string token without variable interpolation.
 */
$unquotePhpLiteral = static function (string $literal): ?string {
    if (strlen($literal) < 2) {
        return null;
    }
    $quote = $literal[0];
    $inner = substr($literal, 1, -1);
    if ($quote === "'") {
        return str_replace(["\\'", '\\\\'], ["'", '\\'], $inner);
    }
    if ($quote === '"' && !str_contains($inner, '$')) {
        return stripcslashes($inner);
    }

    return null;
};

/**
 * Extracts all ->report(...) diagnostic code arguments from a PHP source file using PHP's tokenizer.
 * Resilient to nested parentheses, arrays, closures, commas, and named arguments.
 *
 * @return array{calls: int, codes: list<string>, errors: list<string>}
 */
$extractReportCodes = static function (string $source, string $relPath) use ($unquotePhpLiteral): array {
    $rawTokens = token_get_all($source);
    $tokens = [];
    foreach ($rawTokens as $token) {
        if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        $tokens[] = $token;
    }

    $tokenText = static fn (array|string $tok): string => is_array($tok) ? $tok[1] : $tok;
    $tokenKind = static fn (array|string $tok): int|string => is_array($tok) ? $tok[0] : $tok;

    // Collect class/file string constants: [visibility] const [type] NAME = 'value';
    $constants = [];
    $count = count($tokens);
    for ($i = 0; $i < $count; $i++) {
        if ($tokenKind($tokens[$i]) !== T_CONST) {
            continue;
        }
        $j = $i + 1;
        while ($j < $count && $tokens[$j] !== ';' && $tokens[$j] !== '=') {
            $j++;
        }
        if (
            $j >= $i + 2
            && $j + 2 < $count
            && $tokens[$j] === '='
            && $tokenKind($tokens[$j - 1]) === T_STRING
            && $tokenKind($tokens[$j + 1]) === T_CONSTANT_ENCAPSED_STRING
            && $tokens[$j + 2] === ';'
        ) {
            $decoded = $unquotePhpLiteral($tokenText($tokens[$j + 1]));
            if ($decoded !== null) {
                $constants[$tokenText($tokens[$j - 1])] = $decoded;
            }
        }
    }

    $calls = 0;
    $codes = [];
    $errors = [];

    for ($i = 0; $i + 2 < $count; $i++) {
        $kind = $tokenKind($tokens[$i]);
        if ($kind !== T_OBJECT_OPERATOR && $kind !== T_NULLSAFE_OBJECT_OPERATOR) {
            continue;
        }
        if ($tokenKind($tokens[$i + 1]) !== T_STRING || strtolower($tokenText($tokens[$i + 1])) !== 'report') {
            continue;
        }
        if ($tokens[$i + 2] !== '(') {
            continue;
        }

        $calls++;
        $args = [];
        $currentArg = [];
        $depth = 0;
        $closed = false;

        for ($j = $i + 3; $j < $count; $j++) {
            $tok = $tokens[$j];
            $tokKind = $tokenKind($tok);
            if (
                $tok === '('
                || $tok === '['
                || $tok === '{'
                || $tokKind === T_CURLY_OPEN
                || $tokKind === T_DOLLAR_OPEN_CURLY_BRACES
                || $tokKind === T_ATTRIBUTE
            ) {
                $depth++;
                $currentArg[] = $tok;
                continue;
            }
            if ($tok === ')' || $tok === ']' || $tok === '}') {
                if ($depth === 0 && $tok === ')') {
                    if ($currentArg !== []) {
                        $args[] = $currentArg;
                    }
                    $closed = true;
                    break;
                }
                $depth--;
                $currentArg[] = $tok;
                continue;
            }
            if ($tok === ',' && $depth === 0) {
                $args[] = $currentArg;
                $currentArg = [];
                continue;
            }
            $currentArg[] = $tok;
        }

        if (!$closed) {
            $errors[] = "{$relPath} contains an unclosed ->report() call";
            continue;
        }

        // Resolve named argument `code: ...` or positional argument #2 (index 1).
        $codeArgTokens = null;
        foreach ($args as $argTokens) {
            if (
                count($argTokens) >= 3
                && $tokenKind($argTokens[0]) === T_STRING
                && strtolower($tokenText($argTokens[0])) === 'code'
                && $argTokens[1] === ':'
            ) {
                $codeArgTokens = array_slice($argTokens, 2);
                break;
            }
        }
        if ($codeArgTokens === null) {
            $codeArgTokens = $args[1] ?? null;
        }

        if ($codeArgTokens === null || $codeArgTokens === []) {
            $errors[] = "{$relPath} contains a ->report() call without a diagnostic code argument";
            continue;
        }

        $localCode = null;
        if (count($codeArgTokens) === 1 && $tokenKind($codeArgTokens[0]) === T_CONSTANT_ENCAPSED_STRING) {
            $localCode = $unquotePhpLiteral($tokenText($codeArgTokens[0]));
        } elseif (
            count($codeArgTokens) === 3
            && $tokenKind($codeArgTokens[1]) === T_DOUBLE_COLON
            && $tokenKind($codeArgTokens[2]) === T_STRING
        ) {
            $constName = $tokenText($codeArgTokens[2]);
            $localCode = $constants[$constName] ?? null;
            if ($localCode === null) {
                $errors[] = "{$relPath} references unresolved constant {$tokenText($codeArgTokens[0])}::{$constName} in ->report()";
                continue;
            }
        }

        if ($localCode === null || preg_match('/^[a-z0-9-]+$/', $localCode) !== 1) {
            $errors[] = "{$relPath} contains a ->report() call with an unresolvable diagnostic code argument";
            continue;
        }

        $codes[] = $localCode;
    }

    return ['calls' => $calls, 'codes' => $codes, 'errors' => $errors];
};

$zensical = $stripTomlComments((string) file_get_contents($zensicalPath));

// 1. Discover plugin identifiers and their registered hook classes from src/Analyzer/*Plugin.php.
$pluginIds = [];
$hookToPlugin = [];
foreach ((array) glob($root . '/src/Analyzer/*Plugin.php') as $pluginFile) {
    $pluginSource = (string) file_get_contents((string) $pluginFile);
    if (preg_match('/new\s+PluginDefinition\s*\(.*?identifier:\s*[\'"]([a-z0-9-]+)[\'"]/s', $pluginSource, $idMatch) !== 1) {
        $failures[] = "Could not extract PluginDefinition identifier from {$pluginFile}";
        continue;
    }

    $pluginId = $idMatch[1];
    $pluginIds[] = $pluginId;
    $useMap = [];
    if (preg_match_all('/^use\s+([A-Za-z0-9_\\\\]+)(?:\s+as\s+([A-Za-z0-9_]+))?;/m', $pluginSource, $useMatches, PREG_SET_ORDER) > 0) {
        foreach ($useMatches as $useMatch) {
            $fqcn = $useMatch[1];
            $alias = isset($useMatch[2]) && $useMatch[2] !== ''
                ? $useMatch[2]
                : substr($fqcn, (int) strrpos($fqcn, '\\') + 1);
            $useMap[$alias] = $fqcn;
        }
    }

    if (preg_match_all('/new\s+([A-Za-z0-9_]+)\s*\(/', $pluginSource, $newMatches) > 0) {
        foreach ($newMatches[1] as $shortName) {
            if (!isset($useMap[$shortName])) {
                continue;
            }
            $fqcn = $useMap[$shortName];
            if (str_starts_with($fqcn, 'MagoSymfony\\')) {
                $relPath = 'src/' . str_replace('\\', '/', substr($fqcn, strlen('MagoSymfony\\'))) . '.php';
                $hookToPlugin[$relPath] = $pluginId;
            }
        }
    }
}

$pluginIds = array_values(array_unique($pluginIds));
sort($pluginIds);

// Discover every ->report(...) diagnostic code across src/.
$discoveredCodes = [];
$srcIterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root . '/src', FilesystemIterator::SKIP_DOTS),
);
/** @var SplFileInfo $fileInfo */
foreach ($srcIterator as $fileInfo) {
    if (!$fileInfo->isFile() || $fileInfo->getExtension() !== 'php') {
        continue;
    }

    $fullPath = $fileInfo->getPathname();
    $relPath = str_replace('\\', '/', substr($fullPath, strlen($root) + 1));
    $source = (string) file_get_contents($fullPath);

    $extracted = $extractReportCodes($source, $relPath);
    if ($extracted['calls'] === 0) {
        continue;
    }

    foreach ($extracted['errors'] as $error) {
        $failures[] = $error;
    }

    if (!isset($hookToPlugin[$relPath])) {
        $failures[] = "{$relPath} calls ->report() but is not mapped to any plugin in src/Analyzer/*Plugin.php";
        continue;
    }

    $pluginId = $hookToPlugin[$relPath];
    foreach ($extracted['codes'] as $localCode) {
        $discoveredCodes[] = $pluginId . '/' . $localCode;
    }
}

$discoveredCodes = array_values(array_unique($discoveredCodes));
sort($discoveredCodes);

if ($discoveredCodes === []) {
    $failures[] = 'No diagnostic codes were discovered under src/';
}

// Discover every docs/**/*.md file before verifying diagnostic references and links.
$diskPages = [];
$docsIterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($docsRoot, FilesystemIterator::SKIP_DOTS),
);
/** @var SplFileInfo $fileInfo */
foreach ($docsIterator as $fileInfo) {
    if (!$fileInfo->isFile() || $fileInfo->getExtension() !== 'md') {
        continue;
    }
    $diskPages[] = str_replace('\\', '/', substr($fileInfo->getPathname(), strlen($docsRoot) + 1));
}
sort($diskPages);

$diagnosticsPath = $docsRoot . '/analyzer/diagnostics.md';
if (!is_file($diagnosticsPath)) {
    $failures[] = 'Missing docs/analyzer/diagnostics.md';
} else {
    $diagnosticsRaw = (string) file_get_contents($diagnosticsPath);
    $diagnosticsNoFences = $stripFencedCode($diagnosticsRaw);

    $headingCodes = [];
    if (preg_match_all('/^##\s+`([a-z0-9-]+\/[a-z0-9-]+)`\s*$/m', $diagnosticsNoFences, $headingMatches) > 0) {
        $headingCodes = $headingMatches[1];
    }
    if (count($headingCodes) !== count(array_unique($headingCodes))) {
        $failures[] = 'docs/analyzer/diagnostics.md contains duplicate diagnostic section headings';
    }
    $headingCodes = array_values(array_unique($headingCodes));
    sort($headingCodes);

    foreach (array_diff($discoveredCodes, $headingCodes) as $missingCode) {
        $failures[] = "Diagnostic code `{$missingCode}` from src/ is missing a section heading in docs/analyzer/diagnostics.md";
    }
    foreach (array_diff($headingCodes, $discoveredCodes) as $extraCode) {
        $failures[] = "Diagnostic code `{$extraCode}` in docs/analyzer/diagnostics.md is not reported anywhere in src/";
    }

    $summaryCodes = [];
    if (preg_match_all('/\[`([a-z0-9-]+\/[a-z0-9-]+)`\]\(#[^)]+\)/', $diagnosticsNoFences, $summaryMatches) > 0) {
        $summaryCodes = array_values(array_unique($summaryMatches[1]));
    }
    foreach (array_diff($discoveredCodes, $summaryCodes) as $missingSummary) {
        $failures[] = "Diagnostic code `{$missingSummary}` is missing a summary table link in docs/analyzer/diagnostics.md";
    }
    foreach (array_diff($summaryCodes, $discoveredCodes) as $staleSummary) {
        $failures[] = "Summary table link `{$staleSummary}` in docs/analyzer/diagnostics.md is not reported anywhere in src/";
    }

    // Reverse invariant across all docs pages: no stale backticked plugin diagnostic codes anywhere in docs/.
    if ($pluginIds !== []) {
        $pluginPrefixPattern = implode('|', array_map(static fn (string $id): string => preg_quote($id, '/'), $pluginIds));
        $codeMentionPattern = '/`((' . $pluginPrefixPattern . ')\/[a-z0-9-]+)`/';
        foreach ($diskPages as $page) {
            $pageNoFences = $stripFencedCode((string) file_get_contents($docsRoot . '/' . $page));
            if (preg_match_all($codeMentionPattern, $pageNoFences, $mentionMatches) > 0) {
                foreach (array_unique($mentionMatches[1]) as $mentionedCode) {
                    if (!in_array($mentionedCode, $discoveredCodes, true)) {
                        $failures[] = "Stale diagnostic code `{$mentionedCode}` in docs/{$page} is not reported anywhere in src/";
                    }
                }
            }
        }
    }

    // Verify each diagnostic code is also referenced on a topic page under docs/analyzer/.
    $topicContent = '';
    foreach ((array) glob($docsRoot . '/analyzer/*.md') as $analyzerPage) {
        $analyzerPage = (string) $analyzerPage;
        if (basename($analyzerPage) === 'diagnostics.md') {
            continue;
        }
        $topicContent .= "\n" . $stripFencedCode((string) file_get_contents($analyzerPage));
    }

    foreach ($discoveredCodes as $code) {
        if (!str_contains($topicContent, $code)) {
            $failures[] = "Diagnostic code `{$code}` is not mentioned in any topic page under docs/analyzer/";
        }
    }
}

// 2. Verify every docs/**/*.md file is in zensical.toml nav and llmstxt.sections in exact same order.
$extractPages = static function (string $toml, string $pattern): array {
    if (preg_match($pattern, $toml, $sectionMatch) !== 1) {
        return [];
    }
    if (preg_match_all('/"([a-z0-9\/-]+\.md)"/', $sectionMatch[0], $pageMatches) === 0) {
        return [];
    }

    return array_values($pageMatches[1]);
};

$navPages = $extractPages($zensical, '/^nav = \[\n.*?^\]$/ms');
$llmsPages = $extractPages($zensical, '/^\[project\.plugins\.llmstxt\.sections\]\n.*?(?=^\[|\z)/ms');

if ($navPages === []) {
    $failures[] = 'Could not extract pages from zensical.toml nav';
}
if ($llmsPages === []) {
    $failures[] = 'Could not extract pages from zensical.toml [project.plugins.llmstxt.sections]';
}

if (count($navPages) !== count(array_unique($navPages))) {
    $failures[] = 'zensical.toml nav contains duplicate page entries';
}

foreach (array_diff($diskPages, $navPages) as $missingNav) {
    $failures[] = "docs/{$missingNav} is not listed in zensical.toml nav";
}
foreach (array_diff($navPages, $diskPages) as $missingDisk) {
    $failures[] = "zensical.toml nav lists docs/{$missingDisk}, which does not exist";
}

if ($navPages !== $llmsPages) {
    $failures[] = 'zensical.toml [project.plugins.llmstxt.sections] does not match nav in the exact same order';
}

// 3. Verify zero broken internal Markdown links and anchors across docs/.
$headingAnchors = static function (string $markdown) use ($stripFencedCode): array {
    $withoutFences = $stripFencedCode($markdown);
    $anchors = [];
    $counts = [];
    if (preg_match_all('/^#{1,6}\s+(.+?)\s*#*\s*$/m', $withoutFences, $matches) === 0) {
        return [];
    }
    foreach ($matches[1] as $rawHeading) {
        // Mirror Python-Markdown toc.slugify behavior (preserving underscores).
        $text = (string) preg_replace('/\[([^\]]+)\]\([^)]+\)/', '$1', $rawHeading);
        $text = str_replace(['`', '*'], '', $text);
        $text = strtolower($text);
        $text = (string) preg_replace('/[^\w\s-]/u', '', $text);
        $text = trim((string) preg_replace('/[-\s]+/', '-', $text), '-');
        if ($text === '') {
            continue;
        }
        $count = $counts[$text] ?? 0;
        $counts[$text] = $count + 1;
        $slug = $count === 0 ? $text : "{$text}_{$count}";
        $anchors[$slug] = true;
    }

    return $anchors;
};

$anchorsByPage = [];
foreach ($diskPages as $page) {
    $anchorsByPage[$page] = $headingAnchors((string) file_get_contents($docsRoot . '/' . $page));
}

$docsReal = realpath($docsRoot);
foreach ($diskPages as $page) {
    $content = $stripCode((string) file_get_contents($docsRoot . '/' . $page));
    if (preg_match_all('/(?<!!)\[[^\]]+\]\(([^)\s]+)(?:\s+"[^"]*")?\)/', $content, $linkMatches) === 0) {
        continue;
    }

    foreach ($linkMatches[1] as $rawTarget) {
        if (
            str_starts_with($rawTarget, 'http://')
            || str_starts_with($rawTarget, 'https://')
            || str_starts_with($rawTarget, 'mailto:')
        ) {
            continue;
        }

        $parts = explode('#', $rawTarget, 2);
        $filePart = $parts[0];
        $anchorPart = $parts[1] ?? '';

        if ($filePart === '') {
            $targetPage = $page;
        } else {
            $baseDir = dirname($docsRoot . '/' . $page);
            $resolved = realpath($baseDir . '/' . $filePart);
            if (
                $resolved === false
                || !is_file($resolved)
                || $docsReal === false
                || !str_starts_with($resolved, $docsReal . DIRECTORY_SEPARATOR)
            ) {
                $failures[] = "Broken link in docs/{$page}: target `{$rawTarget}` does not exist";
                continue;
            }
            $targetPage = str_replace('\\', '/', substr($resolved, strlen($docsReal) + 1));
        }

        if ($anchorPart !== '' && !isset($anchorsByPage[$targetPage][$anchorPart])) {
            $failures[] = "Broken anchor in docs/{$page}: `#{$anchorPart}` not found in docs/{$targetPage}";
        }
    }
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL docs-test  {$failure}\n");
    }
    exit(1);
}

fwrite(
    STDOUT,
    sprintf(
        "ok  docs-test (%d diagnostic codes, %d pages, nav == llmstxt, 0 broken links)\n",
        count($discoveredCodes),
        count($diskPages),
    ),
);
