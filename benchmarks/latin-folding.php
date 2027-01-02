<?php

declare(strict_types=1);

/*
 * Compare Latin-character folding against a base revision.
 *
 *   php benchmarks/latin-folding.php <base-revision> [workload-regex|--comparisons-only|--differential-only]
 *
 * Runs a differential comparison and then seven interleaved timed runs per
 * revision plus one warmup. Use taskset to pin the process to a CPU.
 * Workers run with CLI OPcache enabled and preserve the parent process's JIT
 * settings; each timed worker reports the settings it actually uses.
 */

$head = dirname(__DIR__);

function benchWorkerCommand(string $root, ?string $mode = null): array
{
    $cmd = [
        PHP_BINARY,
        '-d', 'opcache.enable=1',
        '-d', 'opcache.enable_cli=1',
    ];
    foreach (['opcache.jit', 'opcache.jit_buffer_size'] as $setting) {
        $value = ini_get($setting);
        if ($value !== false) {
            $cmd[] = '-d';
            $cmd[] = $setting . '=' . $value;
        }
    }
    $cmd[] = __FILE__;
    $cmd[] = '--worker';
    $cmd[] = $root;
    if ($mode !== null) {
        $cmd[] = $mode;
    }

    return $cmd;
}

function benchLoad(string $root): void
{
    spl_autoload_register(static function (string $class) use ($root): void {
        $prefix = 'Iliaal\\NameParser\\';
        if (str_starts_with($class, $prefix)) {
            $file = $root . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }
        }
    });
}

/**
 * @return array<string, list<array{0: mixed, 1: mixed}>>
 */
function benchPairs(): array
{
    $make = static fn(string $given, string $surname, string $middle = '', string $suffix = '', string $nickname = ''): object
        => new Iliaal\NameParser\Comparison\NameParts($given, $surname, $middle, $suffix, $nickname);
    $pair = static fn(array $a, array $b): array => [$make(...$a), $make(...$b)];

    return [
        'accented names' => [
            $pair(['José', 'García', 'María'], ['Jose', 'Garcia', 'Maria']),
            $pair(['François', 'Müller'], ['Francois', 'Mueller']),
            $pair(['Łukasz', 'Wiśniewski'], ['Lukasz', 'Wisniewski']),
            $pair(['Søren', 'Kierkegaard'], ['Soren', 'Kierkegaard']),
            $pair(['Chloé', 'Lefèvre'], ['Chloé', 'Lefevre']),
            $pair(['Renée', 'Dubois', 'Hélène'], ['Renee', 'Dubois', 'Hélène']),
            $pair(['Dvořák', 'Červený'], ['Dvorak', 'Červený']),
            $pair(['Nguyễn', 'Thị'], ['Nguyen', 'Thị']),
        ],
        'non-latin names' => [
            $pair(['Иван', 'Петров'], ['Иван', 'Петров']),
            $pair(['Мария', 'Иванова'], ['Мария', 'Сидорова']),
            $pair(['Γιαννής', 'Παπαδόπουλος'], ['Γιαννής', 'Παπαδόπουλος']),
            $pair(['王', '小明'], ['王', '小明']),
        ],
        'ordinary' => [
            $pair(['John', 'Smith'], ['John', 'Smyth']),
            $pair(['Anne-Marie', "O'Connor", 'R.', 'Jr'], ['Anne Marie', 'OConnor', 'R']),
            $pair(['William', 'Clinton'], ['Bill', 'Clinton']),
            $pair(['J.R.', 'Tolkien'], ['J. R.', 'Tolkien']),
        ],
        'dense accents (worst case)' => [
            $pair([str_repeat('é', 10), str_repeat('ø', 10)], [str_repeat('ë', 10), str_repeat('ø', 9) . 'ö']),
            $pair([str_repeat('я', 10), str_repeat('ж', 10)], [str_repeat('я', 10), str_repeat('ж', 9) . 'з']),
        ],
    ];
}

function benchWorkload(string $name, int $iterations): mixed
{
    static $pairs = null;
    static $comparator = null;
    $pairs ??= benchPairs();
    $comparator ??= new Iliaal\NameParser\Comparison\NameComparator();
    $out = [];

    if (str_starts_with($name, 'fold ')) {
        $parts = explode(' ', $name);
        $kind = $parts[1];
        $size = (int) $parts[2];
        $unit = match ($kind) {
            'ascii' => 'AbCd',
            'dense' => 'é',
            'unmapped' => 'ж',
            'single' => 'a',
            'short-words' => 'josé-',
            default => throw new InvalidArgumentException($kind),
        };
        $text = substr(str_repeat($unit, $size), 0, $size);
        if ($kind === 'single') {
            $text = substr($text, 0, $size - 2) . 'é';
        } elseif ($kind === 'short-words' && str_ends_with($text, "\xC3")) {
            $text = substr($text, 0, -1) . '-';
        }
        $result = [];
        for ($i = 0; $i < $iterations; ++$i) {
            $result = Iliaal\NameParser\Comparison\NameFolder::foldWords($text);
        }

        return $result;
    }

    for ($i = 0; $i < $iterations; ++$i) {
        foreach ($pairs[$name] as [$a, $b]) {
            $out = $comparator->compare($a, $b);
        }
    }

    return $out;
}

/**
 * @return list<string>
 */
function benchCorpus(?string $root = null): array
{
    require_once ($root ?? dirname(__DIR__)) . '/src/Comparison/LatinFold.php';
    $corpus = [
        '', ' ', '0', 'John Smith', 'Anne-Marie', "O'Connor", 'José García',
        'Müller Søren Åsa', "e\u{0301}", "\u{0301}", "\xFF", "Ab\xFFcd", "é\xC3",
        "\xC3\xA9\xE2\x82", 'Иван', '下中文', "\u{10428}é", 'İstanbul', 'Σ',
        "\0é", 'é-é_é', str_repeat('é', 512), str_repeat('ж', 2048),
    ];
    $alphabet = [
        'a', 'Z', '0', ' ', '-', '.', "'", 'É', 'ü', 'ø', "\u{0308}", "\u{0301}",
        'ệ', '下', 'Ж', "\u{10428}", "\u{1F600}", "\xFF", "\x80",
    ];
    foreach (Iliaal\NameParser\Comparison\LatinFold::MAP as $char => $replacement) {
        $code = mb_ord($char, 'UTF-8');
        if ($code === false) {
            throw new RuntimeException('Invalid mapping key');
        }
        foreach ([$char, mb_chr($code + 1, 'UTF-8'), mb_chr($code - 1, 'UTF-8'), mb_strtoupper($char, 'UTF-8')] as $candidate) {
            if ($candidate === false) {
                continue;
            }
            $corpus[] = $candidate;
            $corpus[] = 'Ab' . $candidate . 'Cd';
            $corpus[] = $candidate . $candidate . 'x';
            $corpus[] = 'ü' . $candidate;
        }
        foreach ([19, 20, 21, 32] as $size) {
            $padding = str_repeat('a', $size - strlen($char));
            $corpus[] = $padding . $char;
            $corpus[] = $char . $padding;
        }
    }
    for ($byte = 0; $byte < 256; ++$byte) {
        $corpus[] = 'é' . chr($byte) . 'è';
    }
    mt_srand(181);
    $mapped = array_keys(Iliaal\NameParser\Comparison\LatinFold::MAP);
    for ($i = 0; $i < 2000; ++$i) {
        $text = '';
        $length = mt_rand(0, $i % 4 === 0 ? 32 : 14);
        for ($j = 0; $j < $length; ++$j) {
            $text .= mt_rand(0, 2) === 0
                ? $mapped[mt_rand(0, count($mapped) - 1)]
                : $alphabet[mt_rand(0, count($alphabet) - 1)];
        }
        $corpus[] = $text;
    }

    return $corpus;
}

function benchDifferential(string $root): string
{
    $corpus = benchCorpus($root);
    $warnings = [];
    set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
        $warnings[] = [$level, $message];
        return true;
    });
    $out = [];
    foreach ($corpus as $s) {
        $folded = Iliaal\NameParser\Comparison\NameFolder::foldWords($s);
        $a = new Iliaal\NameParser\Comparison\NameParts($s, 'Smith Jr', '', '');
        $b = new Iliaal\NameParser\Comparison\NameParts('John', $s, $s, $s, $s);
        $c = new Iliaal\NameParser\Comparison\NameParts('Mary Anne', 'Smith', $s);
        $out[] = [
            $folded,
            Iliaal\NameParser\Comparison\NameFolder::isReadable($a),
            Iliaal\NameParser\Comparison\NameFolder::foldName($a),
            Iliaal\NameParser\Comparison\NameFolder::isReadable($b),
            Iliaal\NameParser\Comparison\NameFolder::foldName($b),
            Iliaal\NameParser\Comparison\NameFolder::foldName($c),
        ];
    }
    restore_error_handler();
    return serialize([$out, $warnings]);
}

if (($argv[1] ?? '') === '--worker') {
    $root = $argv[2];
    benchLoad($root);
    if (($argv[3] ?? '') === '--differential') {
        echo base64_encode(benchDifferential($argv[2]));
        exit;
    }
    $status = function_exists('opcache_get_status') ? opcache_get_status(false) : false;
    if (! is_array($status) || ! ($status['opcache_enabled'] ?? false) || ini_get('opcache.enable_cli') !== '1') {
        fwrite(STDERR, "The benchmark requires CLI OPcache to be available and enabled.\n");
        exit(1);
    }
    $jit = $status['jit'] ?? [];
    echo json_encode(sprintf(
        'PHP %s; opcache.enable=%s; opcache.enable_cli=%s; opcache active=%s; opcache.jit=%s; opcache.jit_buffer_size=%s; JIT enabled=%s; JIT on=%s',
        PHP_VERSION,
        ini_get('opcache.enable'),
        ini_get('opcache.enable_cli'),
        $status['opcache_enabled'] ? 'yes' : 'no',
        ini_get('opcache.jit'),
        ini_get('opcache.jit_buffer_size'),
        ($jit['enabled'] ?? false) ? 'yes' : 'no',
        ($jit['on'] ?? false) ? 'yes' : 'no',
    )), "\n";
    fflush(STDOUT);

    while (($line = fgets(STDIN)) !== false) {
        [$name, $iterations] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        $start = hrtime(true);
        $result = benchWorkload($name, (int) $iterations);
        $elapsed = hrtime(true) - $start;
        echo json_encode([$elapsed / 1e6, base64_encode(serialize($result))]), "\n";
        fflush(STDOUT);
    }
    exit;
}

if ($argc < 2) {
    fwrite(STDERR, "Usage: php benchmarks/latin-folding.php <base-revision>\n");
    exit(2);
}

function benchRun(array $cmd): string
{
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (! is_resource($p)) {
        throw new RuntimeException('Cannot start process');
    }
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($p);
    if ($code !== 0 || $stderr !== '') {
        throw new RuntimeException("Process failed ($code): $stderr");
    }
    return $stdout;
}

function benchRemove(string $path): void
{
    if (is_dir($path) && ! is_link($path)) {
        foreach (scandir($path) as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                benchRemove($path . '/' . $entry);
            }
        }
        rmdir($path);
    } elseif (file_exists($path) || is_link($path)) {
        unlink($path);
    }
}

$tmp = sys_get_temp_dir() . '/latin-folding-' . bin2hex(random_bytes(6));
mkdir($tmp, 0o700);
$workers = [];
register_shutdown_function(static function () use (&$workers, $tmp): void {
    foreach ($workers as $w) {
        foreach ($w[1] as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        proc_close($w[0]);
    }
    benchRemove($tmp);
});

if (! chdir($head)) {
    throw new RuntimeException('Cannot enter repository');
}
$base = $argv[1];
$commit = trim(benchRun(['git', 'rev-parse', '--verify', $base . '^{commit}']));
benchRun(['git', 'archive', '--format=tar', '--output=' . $tmp . '/base.tar', $commit, 'src']);
mkdir($tmp . '/base');
(new PharData($tmp . '/base.tar'))->extractTo($tmp . '/base', null, true);

// Use sibling copies so both workers load sources from equivalent locations.
mkdir($tmp . '/head');
$source = realpath($head . '/src');
if ($source === false) {
    throw new RuntimeException('Cannot locate the head source');
}
$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::SELF_FIRST,
);
foreach ($files as $file) {
    if (! $file instanceof SplFileInfo) {
        continue;
    }
    $destination = $tmp . '/head/src' . substr($file->getPathname(), strlen($source));
    if ($file->isDir()) {
        if (! is_dir($destination) && ! mkdir($destination, 0o755, true)) {
            throw new RuntimeException('Cannot create ' . $destination);
        }
    } else {
        if (! is_dir(dirname($destination)) && ! mkdir(dirname($destination), 0o755, true)) {
            throw new RuntimeException('Cannot create ' . dirname($destination));
        }
        if (! copy($file->getPathname(), $destination)) {
            throw new RuntimeException('Cannot copy ' . $file->getPathname());
        }
    }
}
// OPcache does not cache files modified within opcache.file_update_protection seconds.
foreach (['base', 'head'] as $side) {
    $copies = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp . '/' . $side . '/src', FilesystemIterator::SKIP_DOTS));
    foreach ($copies as $copy) {
        if ($copy instanceof SplFileInfo && $copy->isFile()) {
            touch($copy->getPathname(), time() - 60);
        }
    }
}

$roots = ['base' => $tmp . '/base', 'head' => $tmp . '/head'];
$diff = [];
foreach ($roots as $side => $root) {
    $diff[$side] = base64_decode(benchRun(benchWorkerCommand($root, '--differential')), true);
    if ($diff[$side] === false) {
        throw new RuntimeException('Invalid differential output');
    }
}
if ($diff['base'] !== $diff['head']) {
    $a = unserialize($diff['base']);
    $b = unserialize($diff['head']);
    foreach ($a[0] as $i => $v) {
        if (serialize($v) !== serialize($b[0][$i] ?? null)) {
            fwrite(STDERR, 'Difference at corpus index ' . $i . ': ' . json_encode([bin2hex(benchCorpus()[$i]), $v, $b[0][$i] ?? null]) . "\n");
            exit(1);
        }
    }
    fwrite(STDERR, "Differential warnings differ\n");
    exit(1);
}
echo 'Differential: ', count(benchCorpus()), " inputs identical across foldWords(), isReadable() and foldName()\n";
if (($argv[2] ?? '') === '--differential-only') {
    exit;
}

foreach ($roots as $side => $root) {
    $p = proc_open(
        benchWorkerCommand($root),
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    if (! is_resource($p)) {
        throw new RuntimeException('Cannot start worker');
    }
    $workers[$side] = [$p, $pipes];
}

$workloads = [
    'accented names' => 400,
    'non-latin names' => 600,
    'ordinary' => 600,
    'dense accents (worst case)' => 400,
];
foreach ([32, 128, 512, 1024, 4096] as $size) {
    $iterations = (int) max(500, 120000 / $size);
    foreach (['ascii', 'dense', 'unmapped', 'single', 'short-words'] as $kind) {
        $workloads["fold $kind $size"] = $iterations;
    }
}
if (($argv[2] ?? '') === '--comparisons-only') {
    $workloads = array_filter(
        $workloads,
        static fn(string $name): bool => ! str_starts_with($name, 'fold '),
        ARRAY_FILTER_USE_KEY,
    );
} elseif (isset($argv[2])) {
    $filter = '/' . str_replace('/', '\\/', $argv[2]) . '/';
    $workloads = array_filter(
        $workloads,
        static fn(string $name): bool => preg_match($filter, $name) === 1,
        ARRAY_FILTER_USE_KEY,
    );
    if ($workloads === []) {
        throw new InvalidArgumentException('No benchmark workload matches ' . $argv[2]);
    }
}

$measure = static function (string $side, string $name, int $iterations) use (&$workers): array {
    $pipes = $workers[$side][1];
    fwrite($pipes[0], json_encode([$name, $iterations]) . "\n");
    fflush($pipes[0]);
    $line = fgets($pipes[1]);
    if ($line === false) {
        throw new RuntimeException('Worker failed: ' . stream_get_contents($pipes[2]));
    }
    return json_decode($line, true, 512, JSON_THROW_ON_ERROR);
};
$median = static function (array $values): float {
    sort($values);
    $n = count($values);
    return $n % 2 === 1 ? $values[intdiv($n, 2)] : ($values[$n / 2 - 1] + $values[$n / 2]) / 2;
};

echo 'Base ', $commit, '; PHP ', PHP_VERSION, '; ', PHP_OS_FAMILY, "\n";
foreach ($workers as $side => $worker) {
    $environment = fgets($worker[1][1]);
    if ($environment === false) {
        throw new RuntimeException('Worker failed: ' . stream_get_contents($worker[1][2]));
    }
    echo ucfirst((string) $side), ' worker: ', json_decode($environment, true, 512, JSON_THROW_ON_ERROR), "\n";
}
echo PHP_EOL;
echo "| Workload | Base ms, median [min-max] | Head ms, median [min-max] | Change |\n";
echo "|---|---|---|---|\n";
foreach ($workloads as $name => $iterations) {
    $values = ['base' => [], 'head' => []];
    $warmBase = $measure('base', $name, max(1, intdiv($iterations, 5)));
    $warmHead = $measure('head', $name, max(1, intdiv($iterations, 5)));
    if ($warmBase[1] !== $warmHead[1]) {
        throw new RuntimeException("Output differs for $name");
    }
    for ($run = 0; $run < 7; ++$run) {
        $order = $run % 2 === 0 ? ['base', 'head'] : ['head', 'base'];
        $results = [];
        foreach ($order as $side) {
            $results[$side] = $measure($side, $name, $iterations);
            $values[$side][] = $results[$side][0];
        }
        if ($results['base'][1] !== $results['head'][1]) {
            throw new RuntimeException("Output differs for $name");
        }
    }
    $b = $median($values['base']);
    $h = $median($values['head']);
    printf(
        "| %s | %.2f [%.2f-%.2f] | %.2f [%.2f-%.2f] | %+.1f%% time |\n",
        $name,
        $b,
        min($values['base']),
        max($values['base']),
        $h,
        min($values['head']),
        max($values['head']),
        ($h / $b - 1) * 100,
    );
}
