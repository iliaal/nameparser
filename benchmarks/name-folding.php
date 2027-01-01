<?php

declare(strict_types=1);

/*
 * Compare name folding against a base revision.
 *
 *   php benchmarks/name-folding.php <base-revision>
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

    $normal = [
        [$make('John', 'Smith'), $make('John', 'Smyth')],
        [$make('Mary', 'Watson', 'Jane'), $make('Mary', 'Watson', 'J.')],
        [$make('William', 'Clinton'), $make('Bill', 'Clinton')],
        [$make('Jane', 'Doe', '', 'MD'), $make('Jane', 'Doe', '', 'MD')],
        [$make('Robert', 'Brown', 'J', 'Jr'), $make('Bob', 'Brown')],
        [$make('Alice', 'Johnson', '', '', 'Ali'), $make('Ali', 'Johnson')],
        [$make('James T', 'Kirk'), $make('James', 'Kirk', 'Tiberius')],
        [$make('Susan', 'Anthony', '', '', ''), $make('Susan', 'Anthony')],
    ];
    $unicode = [
        [$make('José', 'García', 'María'), $make('Jose', 'Garcia', 'Maria')],
        [$make('François', 'Müller'), $make('Francois', 'Mueller')],
        [$make('Anne-Marie', "O'Connor", 'R.', 'Jr'), $make('Anne Marie', 'OConnor', 'R')],
        [$make('J.R.', 'Tolkien', 'Ronald'), $make('J. R.', 'Tolkien', 'R.')],
        [$make('Иван', 'Петров'), $make('Иван', 'Петров')],
    ];
    return ['ordinary' => $normal, 'unicode and punctuation' => $unicode];
}

function benchWorkload(string $name, int $iterations): mixed
{
    static $pairs = null;
    static $comparator = null;
    $pairs ??= benchPairs();
    $comparator ??= new Iliaal\NameParser\Comparison\NameComparator();
    $out = [];

    if (str_starts_with($name, 'fold ')) {
        [, $kind, $size] = explode(' ', $name);
        $size = (int) $size;
        if ($kind === 'ascii') {
            $text = substr(str_repeat('AbCd', (int) ceil($size / 4)), 0, $size);
        } elseif ($kind === 'words') {
            $text = substr(str_repeat('Ab ', (int) ceil($size / 3)), 0, $size);
            $text = rtrim($text, ' ');
            if (strlen($text) < $size) {
                $text .= 'Z';
            }
        } else {
            // Defeat the ASCII fast path with a non-ASCII character at the end.
            $text = substr(str_repeat('Ab ', (int) ceil($size / 3)), 0, max(0, $size - 2));
            $text = rtrim($text, ' ') . 'é';
        }
        for ($i = 0; $i < $iterations; ++$i) {
            $r = Iliaal\NameParser\Comparison\NameFolder::foldWords($text);
        }
        return $r ?? null;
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
function benchCorpus(): array
{
    $corpus = [
        '', ' ', '  ', '0', '00', 'A', 'z', '09', 'John Smith', 'JOHN SMITH',
        ' John', 'John ', 'John  Smith', "John\n", "\nJohn", "John\tSmith",
        "John\0Smith", "John\r", 'J.R.', 'J. R.', "O'Connor", 'O’Connor',
        'Anne-Marie', 'José', 'Müller', "e\u{0301}", "\xFF", "Ab\xFFcd",
        "A\xC3", 'JR', 'John JR', 'John J.R.', 'John J.R., ', 'Kelvin K',
        "\u{212A}elvin", 'İstanbul', 'Σ', '下', str_repeat('Ab', 512),
        str_repeat('Ab', 2048), str_repeat('A ', 2048) . 'B',
    ];
    for ($b = 0; $b < 256; ++$b) {
        $c = chr($b);
        $corpus[] = $c;
        $corpus[] = 'A' . $c;
        $corpus[] = $c . 'A';
        $corpus[] = 'A' . $c . 'B';
    }
    mt_srand(175);
    $alphabet = [
        'a', 'Z', 'i', 'I', '0', '9', ' ', ' ', '.', '.', ',', '-', "'", '_',
        "\t", "\n", 'é', 'ä', 'ø', "\u{0308}", 'J', 'R', 'JR', ' II', ' Sr',
        "\xFF", "\u{00A0}", 'Я', "\0",
    ];
    for ($i = 0; $i < 1500; ++$i) {
        $s = '';
        $n = mt_rand(0, 16);
        for ($j = 0; $j < $n; ++$j) {
            $s .= $alphabet[mt_rand(0, count($alphabet) - 1)];
        }
        $corpus[] = $s;
    }
    return $corpus;
}

function benchDifferential(): string
{
    $corpus = benchCorpus();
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
        echo base64_encode(benchDifferential());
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
    fwrite(STDERR, "Usage: php benchmarks/name-folding.php <base-revision>\n");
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

$tmp = sys_get_temp_dir() . '/name-folding-' . bin2hex(random_bytes(6));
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

$roots = ['base' => $tmp . '/base', 'head' => $head];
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
    'ordinary' => 300,
    'unicode and punctuation' => 400,
];
foreach ([32, 128, 512, 1024, 4096] as $size) {
    $iterations = (int) max(500, 120000 / $size);
    $workloads["fold ascii $size"] = $iterations;
    $workloads["fold words $size"] = $iterations;
    $workloads["fold fallback $size"] = $iterations;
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
    $warmBase = $measure('base', $name, 1);
    $warmHead = $measure('head', $name, 1);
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
