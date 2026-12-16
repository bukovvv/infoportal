<?php

declare(strict_types=1);

// Numery tablic Sieciowego Rozkładu Jazdy dla pociągów KW → server/src/Gtfs/srj.json (panel 2.0 → „Pociągi”).
// PDF: portalpasazera.pl → Sieciowy rozkład jazdy → Pełny rozkład w formie tablic → „100 - P200”, Roczny (ZIP z PDF, ok. 40 MB).
// Uruchamiać lokalnie, bo serwer nie ma pdftotext (jest w Git Bash): php server/bin/srj-tables.php Rozklad_SRJP_….pdf
// Po korekcie rozkładu pobrać nowy plik, uruchomić, poprawić nazwy nowych tablic w srj.json (PDF gubi polskie litery), wdrożyć.

require dirname(__DIR__) . '/bootstrap.php';
ini_set('memory_limit', '1G'); // tekst całego SRJ to ok. 50 MB

use KwInfo\Gtfs\KwTrains;
use KwInfo\Live\Realtime;
use KwInfo\Vehicles\KwVehicleTypes;

$pdf = $argv[1] ?? '';
if (!is_file($pdf)) {
    fwrite(STDERR, "Użycie: php server/bin/srj-tables.php <plik SRJ .pdf>\n");
    exit(1);
}

// świeży wykaz pociągów KW (z jego stacji sprawdzamy, czy pociąg naprawdę jest w tablicy)
KwVehicleTypes::refresh(static function (string $line): void {
    echo $line, PHP_EOL;
}, true);
$variants = Realtime::readJson(KwTrains::file())['trains'] ?? [];
if ($variants === []) {
    fwrite(STDERR, "Brak wykazu pociągów KW (nie udało się pobrać rozkładu KW).\n");
    exit(1);
}

$text = shell_exec('pdftotext -layout ' . escapeshellarg($pdf) . ' - 2>' . (PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null'));
if (!is_string($text) || !str_contains($text, "\f")) {
    fwrite(STDERR, "pdftotext nie odczytał pliku (uruchom z Git Bash, tam jest pdftotext).\n");
    exit(1);
}
$trains = KwTrains::srjTables($text, $variants);

// bez /u: tekst z PDF bywa niepoprawnym UTF-8
// nazwy tablic: dotychczasowe (poprawione ręcznie) zostają, nowe z PDF — do poprawienia
$old = Realtime::readJson(KwTrains::srjFile());
$tables = [];
foreach (array_unique(array_merge(...array_values($trains))) as $nr) {
    $name = $old['tables'][$nr] ?? null;
    if ($name === null) {
        $name = preg_match('/^\s*' . preg_quote((string) $nr, '/') . '\s{2,}(\S.*)$/m', $text, $m) === 1
            ? mb_convert_case(mb_scrub((string) preg_replace('/\s+/', ' ', trim($m[1]))), MB_CASE_TITLE) : '';
        echo "Nowa tablica $nr: „{$name}” — popraw nazwę w srj.json", PHP_EOL;
    }
    $tables[$nr] = $name;
}
uksort($tables, 'strnatcmp');

$valid = preg_match('/Wa\S*ny od (\d+ [IVX]+ \d{4}) do (\d+ [IVX]+ \d{4})/', $text, $v) === 1 ? "{$v[1]} – {$v[2]}" : null;
$updated = preg_match('/Aktualizacja wg stanu na (\d+ [IVX]+ \d{4})/', $text, $u) === 1 ? $u[1] : null;

// jeden pociąg w wierszu — czytelne zmiany w git
$json = static fn (mixed $x): string => json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
$lines = [];
foreach ($trains as $n => $list) {
    $lines[] = '    ' . $json((string) $n) . ': ' . $json($list);
}
$tableLines = [];
foreach ($tables as $nr => $name) {
    $tableLines[] = '    ' . $json((string) $nr) . ': ' . $json($name);
}
file_put_contents(KwTrains::srjFile(), "{\n"
    . '  "source": ' . $json('Sieciowy rozkład jazdy pociągów, tablice roczne (Portal Pasażera PKP PLK)') . ",\n"
    . '  "valid": ' . $json($valid) . ",\n"
    . '  "updated": ' . $json($updated) . ",\n"
    . "  \"tables\": {\n" . implode(",\n", $tableLines) . "\n  },\n"
    . "  \"trains\": {\n" . implode(",\n", $lines) . "\n  }\n}\n");

$numbers = [];
foreach ($variants as $t) {
    foreach (KwInfo\Vehicles\VehicleRepository::expandNumber($t['n']) as $n) {
        $numbers[$n] = true;
    }
}
$missing = array_keys(array_diff_key($numbers, $trains));
printf("Tablice SRJ: %d numerów pociągów KW w %d tablicach (%s, stan na %s); bez tablicy: %d%s\n",
    count($trains), count($tables), $valid ?? '?', $updated ?? '?', count($missing), $missing ? ' (' . implode(', ', array_slice($missing, 0, 30)) . ')' : '');
