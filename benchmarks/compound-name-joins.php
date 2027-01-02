<?php

declare(strict_types=1);

use Iliaal\NameParser\Comparison\NameComparator;
use Iliaal\NameParser\Comparison\NameParts;

/*
 * Measure the public NameComparator with synthetic compound-name pairs.
 * Usage:
 *   mkdir /tmp/nameparser-base
 *   git archive <base-commit> src | tar -x -C /tmp/nameparser-base
 *   php benchmarks/compound-name-joins.php /tmp/nameparser-base compound 3500
 *   php benchmarks/compound-name-joins.php . compound 3500
 *
 * Alternate base/head process order across nine pairs (pin to the same
 * core if available). Other workloads: mixed, short, split, and
 * unrelated:N, late:N, reachable:N, equal:N for N = 4, 8, 16, 32.
 * JSON reports process CPU microseconds, elapsed microseconds,
 * incremental peak PHP memory bytes, and agreement/reasons for each pair.
 */
if ($argc !== 4) {
    fwrite(STDERR, "Usage: php benchmarks/compound-name-joins.php <source-root> <workload> <iterations>\n");
    exit(2);
}

[$_, $root, $workload, $n] = $argv;
spl_autoload_register(function ($c) use ($root) {
    $p = 'Iliaal\\NameParser\\';
    if (str_starts_with($c, $p)) {
        require $root . '/src/' . str_replace('\\', '/', substr($c, strlen($p))) . '.php';
    }
});
$pair = static fn (string $g, string $s, string $g2, string $s2, string $m = '', string $m2 = ''): array
    => [new NameParts($g, $s, $m), new NameParts($g2, $s2, $m2)];
$compound = [
    $pair('Maria', 'de la Cruz', 'Maria', 'da Silva'),
    $pair('Juan', 'Garcia Lopez', 'Juan', 'Martinez Rivera'),
    $pair('Ana', 'de los Santos', 'Ana', 'del Rio'),
    $pair('João', 'dos Santos Silva', 'João', 'da Costa Pereira'),
    $pair('María José', 'García de León', 'María José', 'Méndez del Valle'),
    $pair('Jean', 'van der Meer', 'Jean', 'von der Berg'),
    $pair('Ana', 'Lopez Garcia', 'Ana', 'Garcia Lopez'),
    $pair('John', 'de Marco', 'John', 'Demarco'),
];
$short = [
    $pair('John', 'Smith', 'John', 'Smyth'),
    $pair('Mary', 'Watson', 'Mary', 'Watson', 'Jane', 'J.'),
    $pair('Jane', 'Doe', 'Jane', 'Doe'),
    $pair('William', 'Clinton', 'Bill', 'Clinton'),
    $pair('Sarah', 'Jones', 'Sara', 'Brown'),
];
$split = [
    $pair('A B C D', 'de la Cruz', 'AB CD', 'delacruz'),
    $pair('Anna Maria', 'de Marco', 'Annamaria', 'Demarco'),
    $pair('John', 'de la Cruz', 'John', 'dela Cruz'),
    $pair('Anna', 'Müller Schmidt', 'Anna', 'MuellerSchmidt'),
    $pair('Maria', 'de la Cruz', 'Maria', 'de la Cruz'),
];
[$kind, $size] = array_pad(explode(':', $workload), 2, 0);
$size = (int) $size;
$words = ['garcia', 'lopez', 'rivera', 'martinez', 'santos', 'silva', 'pereira', 'costa'];
$base = [];
for ($i = 0; $i < $size; $i++) {
    $base[] = $words[$i % 8];
}
$tail = $base;
if ($size > 0) {
    $tail[$size - 1] = 'mendez';
}
$joined = [];
for ($i = 0; $i < $size; $i += 2) {
    $joined[] = implode('', array_slice($base, $i, 2));
}
$other = array_fill(0, $size, 'mendez');
$pairs = match ($kind) {
    'compound' => $compound,
    'short' => $short,
    'mixed' => array_merge($short, $compound, $split),
    'split' => $split,
    'late' => [$pair('John', implode(' ', $base), 'John', implode(' ', $tail))],
    'reachable' => [$pair('John', implode(' ', $base), 'John', implode(' ', $joined))],
    'unrelated' => [$pair('John', implode(' ', $base), 'John', implode(' ', $other))],
    'equal' => [$pair('John', implode(' ', $base), 'John', implode(' ', $base))],
};
$c = new NameComparator([['Bill', 'William']]);
for ($i = 0; $i < 10; $i++) {
    foreach ($pairs as [$a, $b]) {
        $c->compare($a, $b);
    }
}
$out = [];
foreach ($pairs as [$a, $b]) {
    $r = $c->compare($a, $b);
    $out[] = [$r->agreement->name, array_map(fn ($v) => $v->name, $r->reasons)];
}
gc_collect_cycles();
$baseMem = memory_get_usage();
memory_reset_peak_usage();
$start = getrusage();
$t = hrtime(true);
for ($i = 0; $i < (int) $n; $i++) {
    foreach ($pairs as [$a, $b]) {
        $c->compare($a, $b);
    }
}
$elapsed = hrtime(true) - $t;
$end = getrusage();
$cpu = ($end['ru_utime.tv_sec'] - $start['ru_utime.tv_sec']) * 1e6 + $end['ru_utime.tv_usec'] - $start['ru_utime.tv_usec'] + ($end['ru_stime.tv_sec'] - $start['ru_stime.tv_sec']) * 1e6 + $end['ru_stime.tv_usec'] - $start['ru_stime.tv_usec'];
echo json_encode([$cpu, $elapsed / 1e3, memory_get_peak_usage() - $baseMem, $out]), "\n";
