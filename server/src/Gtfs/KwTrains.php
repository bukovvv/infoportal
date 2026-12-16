<?php

declare(strict_types=1);

namespace KwInfo\Gtfs;

use DateTimeImmutable;
use KwInfo\Clock;
use KwInfo\Config;
use KwInfo\Live\Realtime;
use KwInfo\Vehicles\VehicleRepository;
use Throwable;

/**
 * Wykaz pociągów KW na cały rok rozkładu (panel 2.0 → „Pociągi”, pomoc przy wpisywaniu pociągów na vagonWEB).
 * Źródło: rozkład przewoźnika (GTFS KW, ten sam plik co rodzaje pojazdów; sięga do końca rozkładu rocznego) — numer,
 * rodzaj pojazdu, relacja, godziny i dni kursowania. Numery tablic Sieciowego Rozkładu Jazdy: srj.json obok
 * (generuje lokalnie bin/srj-tables.php z PDF-u z Portalu Pasażera, bo serwer nie ma pdftotext).
 */
final class KwTrains
{
    private const WEEKDAYS = ['pn', 'wt', 'śr', 'czw', 'pt', 'sob', 'nd'];
    private const EVERY = ['w poniedziałki', 'we wtorki', 'w środy', 'w czwartki', 'w piątki', 'w soboty', 'w niedziele'];
    private const ROMAN = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
    /** wersja układu kw-trains.json: inna niż w pliku = rozkład KW pobierany i przeliczany od nowa */
    public const VERSION = 2;
    /**
     * Dni dodatkowe w zapisie słownym vagonWEB. shortcut: słowo zgadnięte (pomoc edytora jest tylko dla zalogowanych,
     * przykład w polu pokazuje „kursuje w” i „nie kursuje”); gdy vagonWEB go nie przyjmie, poprawić tutaj.
     */
    private const VW_ALSO = 'kursuje także';

    /** @var array<int, list<string>> */
    private static array $holidays = [];

    public static function file(): string
    {
        return Config::path('region_storage') . '/kw-trains.json';
    }

    public static function srjFile(): string
    {
        return __DIR__ . '/srj.json';
    }

    /**
     * Warianty pociągów: ten sam numer, rodzaj, relacja i godziny = jeden wpis z sumą dni kursowania.
     * p: linie PKM z kolumny PKM rozkładu KW, cyframi w kolejności jazdy („42” = PKM4, potem PKM2; puste = poza PKM)
     * @return list<array{n: string, k: string, f: string, t: string, s: int, e: int, via: list<string>, p: string, d: list<int>}>
     */
    public static function build(GtfsSource $src): array
    {
        $names = [];
        foreach ($src->rows('stops.txt') as $r) {
            $names[(string) $r['stop_id']] = trim((string) $r['stop_name']);
        }
        $dates = [];
        foreach ($src->rows('calendar_dates.txt') as $r) {
            if ((string) $r['exception_type'] === '1') {
                $dates[(string) $r['service_id']][] = (int) $r['date'];
            }
        }
        $stops = [];
        foreach ($src->rows('stop_times.txt') as $r) {
            $stops[(string) $r['trip_id']][(int) $r['stop_sequence']] = [(string) $r['stop_id'], (string) $r['arrival_time'], (string) $r['departure_time']];
        }
        $out = [];
        foreach ($src->rows('trips.txt') as $t) {
            $trip = $stops[(string) $t['trip_id']] ?? [];
            $days = $dates[(string) $t['service_id']] ?? [];
            // „77601/0 SZYNOBUS/BUS” → numer i rodzaj w zapisie przewoźnika
            if (count($trip) < 2 || $days === [] || preg_match('#^(\d+(?:/\d+)?)\s*(.*)$#u', trim((string) $t['trip_short_name']), $m) !== 1) {
                continue;
            }
            ksort($trip);
            $first = reset($trip);
            $last = end($trip);
            $via = array_map(static fn (array $s): string => $names[$s[0]] ?? $s[0], array_values($trip));
            $v = ['n' => $m[1], 'k' => trim($m[2]), 'f' => $via[0], 't' => end($via),
                's' => Clock::parseGtfsTime($first[2]) ?? 0, 'e' => Clock::parseGtfsTime($last[1]) ?? 0, 'via' => $via,
                'p' => ltrim(trim((string) ($t['PKM'] ?? '')), '0')];
            $key = json_encode($v);
            if (isset($out[$key])) {
                array_push($out[$key]['d'], ...$days);
            } else {
                $out[$key] = $v + ['d' => $days];
            }
        }
        foreach ($out as &$v) {
            $v['d'] = array_values(array_unique($v['d']));
            sort($v['d']);
        }
        unset($v);
        $out = array_values($out);
        usort($out, static fn (array $a, array $b): int => [(int) $a['n'], $a['s']] <=> [(int) $b['n'], $b['s']]);

        return $out;
    }

    /** @return array<string, mixed> odpowiedź GET /api/admin/kw-trains */
    public static function report(): array
    {
        $data = Realtime::readJson(self::file());
        $srj = Realtime::readJson(self::srjFile());
        $tables = $srj['trains'] ?? [];
        $variants = $data['trains'] ?? [];
        $out = ['builtAt' => $data['builtAt'] ?? null, 'period' => null,
            'srj' => ['valid' => $srj['valid'] ?? null, 'updated' => $srj['updated'] ?? null, 'tables' => (object) ($srj['tables'] ?? [])], 'trains' => []];
        if ($variants === []) {
            return $out;
        }
        $known = self::mkuranNames();
        // początek rozkładu rocznego z tablic SRJ („13 XII 2026 – …”): plik KW pomija dni, które już minęły
        $start = preg_match('/^(\d+) ([IVX]+) (\d{4})/', (string) ($srj['valid'] ?? ''), $m) === 1
            ? (int) $m[3] * 10000 + ((int) array_search($m[2], self::ROMAN, true) + 1) * 100 + (int) $m[1] : null;
        $all = array_merge(...array_column($variants, 'd'));
        $calendar = self::calendar(min($all), max($all));
        $out['period'] = ['from' => self::iso($calendar[0][0]), 'to' => self::iso(end($calendar)[0])];
        foreach ($variants as $v) {
            $days = self::describe($v['d'], $calendar, $start);
            $nr = [];
            $numbers = VehicleRepository::expandNumber($v['n']);
            $lines = array_map(static fn (string $d): string => 'PKM' . $d, str_split($v['p'] ?? '', 1));
            $info = $known[$numbers[0] ?? ''] ?? null;
            foreach ($numbers as $single) {
                array_push($nr, ...($tables[$single] ?? []));
            }
            $nr = array_values(array_unique($nr));
            natsort($nr);
            $out['trains'][] = [
                'number' => $v['n'], 'kind' => $v['k'], 'from' => $v['f'], 'to' => $v['t'],
                'dep' => self::hm($v['s']), 'arr' => self::hm($v['e']), 'stops' => count($v['via']),
                'days' => $days['label'], 'dayTypes' => $days['days'], 'runs' => count($v['d']),
                'first' => self::iso($v['d'][0]), 'last' => self::iso(end($v['d'])), 'tables' => array_values($nr),
                'category' => $info['category'] ?? null,
                'name' => $info['name'] ?? ($lines !== [] ? implode('/', $lines) : null), 'lines' => $lines,
            ];
        }

        $out['vagonweb'] = (object) self::vagonwebEntries($variants, $calendar, $start);

        return $out;
    }

    /**
     * Wpisy jak w edytorze vagonWEB, dla każdego numeru: trasy (ta sama relacja, postoje i godziny co do minuty — warianty
     * różniące się sekundami albo pojazdem to jedna trasa) i zestawienia (rodzaj pojazdu), każde z ważnością z sumy dni.
     * @param list<array<string, mixed>> $variants
     * @param list<array{0: int, 1: int, 2: int}> $calendar
     * @return array<string, array{routes: list<array<string, mixed>>, sets: list<array<string, mixed>>}>
     */
    private static function vagonwebEntries(array $variants, array $calendar, ?int $start): array
    {
        $groups = [];
        foreach ($variants as $v) {
            $route = ['from' => $v['f'], 'to' => $v['t'], 'dep' => self::hm($v['s']), 'arr' => self::hm($v['e']), 'stops' => count($v['via'])];
            foreach (['routes' => json_encode([$route, $v['via']]), 'sets' => $v['k']] as $type => $key) {
                $groups[$v['n']][$type][$key] ??= ($type === 'routes' ? $route : ['kind' => $v['k']]) + ['d' => []];
                array_push($groups[$v['n']][$type][$key]['d'], ...$v['d']);
            }
        }
        $out = [];
        foreach ($groups as $number => $types) {
            foreach ($types as $type => $entries) {
                $list = [];
                foreach ($entries as $e) {
                    $d = array_values(array_unique($e['d']));
                    sort($d);
                    $days = self::describe($d, $calendar, $start);
                    unset($e['d']);
                    $list[] = $e + ['vw' => $days['vw'], 'days' => $days['label'], 'first' => $d[0]];
                }
                usort($list, static fn (array $a, array $b): int => [$a['first'], $a['dep'] ?? ''] <=> [$b['first'], $b['dep'] ?? '']);
                $out[(string) $number][$type] = array_map(static function (array $e): array {
                    unset($e['first']);

                    return $e;
                }, $list);
            }
        }

        return $out;
    }

    /**
     * Dni kursowania jak w rozkładzie: „w dni robocze, oprócz 21.12–2.01”, „codziennie”, „tylko 24.12, 31.12”.
     * Zwykłe dni = rodzaje dni (pn … nd, święta), w które pociąg jeździ w ponad połowie przypadków; reszta to wyjątki
     * („oprócz”, „także”). Liczone w całym rozkładzie, a gdy pociąg jeździ tylko część roku i tak wychodzi mniej
     * wyjątków — w jego własnym okresie („od 26.06 do 29.08: w soboty i niedziele”, „od 14.03: codziennie”).
     * @param list<int> $dates RRRRMMDD rosnąco
     * @param list<array{0: int, 1: int, 2: int}> $calendar dni rozkładu: [RRRRMMDD, rodzaj dnia, dzień tygodnia]
     * @param int|null $start początek rozkładu rocznego (RRRRMMDD) dla zapisu vagonWEB, gdy kalendarz zaczyna się później
     * @return array{label: string, days: list<int>, vw: string} days: zwykłe rodzaje dni — 1–7 = pn–nd, 0 = święta; vw: zapis vagonWEB
     */
    public static function describe(array $dates, array $calendar, ?int $start = null): array
    {
        if ($dates === []) {
            return ['label' => 'nie kursuje', 'days' => [], 'vw' => ''];
        }
        [$p, $from, $to] = self::best($dates, $calendar);
        $span = trim(($from !== null ? 'od ' . self::dm($from) : '') . ($to !== null ? ' do ' . self::dm($to) : ''));
        // vagonWEB: święta to zwykłe dni tygodnia, a wyjątki wypisane datami (bez znaków świąt, których zapisu nie znamy)
        $plain = array_map(static fn (array $c): array => [$c[0], $c[2], $c[2]], $calendar);
        [$v, $vFrom, $vTo] = self::best($dates, $plain);
        $range = $vFrom === null && $vTo === null ? null : [$vFrom ?? min($start ?? PHP_INT_MAX, $calendar[0][0]), $vTo ?? end($calendar)[0]];

        return ['label' => ($span !== '' ? $span . ': ' : '') . $p['label'], 'days' => $p['days'], 'vw' => self::vagonweb($v, $range)];
    }

    /**
     * Wzór dni na cały rozkład albo na własny okres kursowania, jeśli tak prościej.
     * @param list<int> $dates
     * @param list<array{0: int, 1: int, 2: int}> $calendar
     * @return array{0: array<string, mixed>, 1: int|null, 2: int|null} wzór, początek i koniec okresu (null = od początku / do końca rozkładu)
     */
    private static function best(array $dates, array $calendar): array
    {
        $runs = array_flip($dates);
        $whole = self::pattern($runs, $calendar);
        $days = array_column($calendar, 0);
        $a = (int) array_search($dates[0], $days, true);
        $b = (int) array_search(end($dates), $days, true);
        $own = self::pattern($runs, array_slice($calendar, $a, $b - $a + 1));
        // okres krótszy niż tydzień to nie wzór dni tygodnia („tylko 19.12–20.12”, nie „w soboty i niedziele”)
        if ($b - $a >= 6 && $own['cost'] < $whole['cost']) {
            return [$own, $dates[0] !== $days[0] ? $dates[0] : null, end($dates) !== end($days) ? end($dates) : null];
        }

        return [$whole, null, null];
    }

    /**
     * Zapis słowny ważności jak w edytorze vagonWEB („kursuje w (5), (6) 18.XII.-26.III., nie kursuje 25.XII.”).
     * @param array<string, mixed> $p wynik pattern() na kalendarzu bez świąt
     * @param array{0: int, 1: int}|null $range własny okres kursowania
     */
    private static function vagonweb(array $p, ?array $range): string
    {
        if ($p['only'] !== null) {
            return 'kursuje ' . self::vwSpans($p['only']);
        }
        $r = $range === null ? '' : self::vwSpans([$range]);
        $text = 'kursuje ' . ($p['days'] === [1, 2, 3, 4, 5, 6, 7] ? ($r !== '' ? $r : 'codziennie') : trim('w ' . self::vwDays($p['days']) . ' ' . $r));
        if ($p['missing'] !== []) {
            $text .= ', nie kursuje ' . self::vwSpans($p['missing']);
        }
        if ($p['extra'] !== []) {
            $text .= ', ' . self::VW_ALSO . ' ' . self::vwSpans($p['extra']);
        }

        return $text;
    }

    /** [1,2,3,4,5,7] → „(1)-(5), (7)”, [5,6] → „(5), (6)” @param list<int> $week */
    private static function vwDays(array $week): string
    {
        $parts = [];
        $run = [];
        foreach ([...$week, 99] as $d) {
            if ($run !== [] && $d !== end($run) + 1) {
                $parts[] = count($run) >= 3 ? '(' . $run[0] . ')-(' . end($run) . ')' : implode(', ', array_map(static fn (int $x): string => '(' . $x . ')', $run));
                $run = [];
            }
            $run[] = $d;
        }

        return implode(', ', $parts);
    }

    /** @param list<array{0: int, 1: int}> $spans → „24.XII.-26.XII., 1.I.” */
    private static function vwSpans(array $spans): string
    {
        $date = static fn (int $ymd): string => $ymd % 100 . '.' . self::ROMAN[intdiv($ymd, 100) % 100 - 1] . '.';

        return implode(', ', array_map(static fn (array $s): string => $s[0] === $s[1] ? $date($s[0]) : $date($s[0]) . '-' . $date($s[1]), $spans));
    }

    /**
     * Kategoria i nazwa z rozkładu mkuran (ok. 30 dni naprzód; w rozkładzie KW ich nie ma): numer => {category, name}.
     * Nazwa z numeru handlowego („77149 Calisia”), inaczej z pola nazwy („PKM1/PKM2”).
     * @return array<string, array{category: string|null, name: string|null}>
     */
    private static function mkuranNames(): array
    {
        $out = [];
        try {
            $rows = (new Timetable())->pdo()->query("SELECT n.number, t.short_name, t.name, t.category FROM trip_numbers n JOIN trips t ON t.trip_id = n.trip_id WHERE t.agency = 'KW'");
            foreach ($rows ?: [] as $r) {
                $own = trim((string) preg_replace('#^[\d/\s]+#', '', (string) $r['short_name']));
                $out[(string) $r['number']] ??= ['category' => $r['category'] ?: null, 'name' => $own !== '' ? $own : ($r['name'] ?: null)];
            }
        } catch (Throwable) {
            // bez bazy rozkładu: kategorię i nazwę wpisuje się ręcznie
        }

        return $out;
    }

    /** @return list<array{0: int, 1: int, 2: int}> dni od–do: [RRRRMMDD, rodzaj dnia (0 = święto, 1–7 = pn–nd), dzień tygodnia 1–7] */
    public static function calendar(int $from, int $to): array
    {
        $out = [];
        for ($d = self::day($from), $end = self::day($to); $d <= $end; $d = $d->modify('+1 day')) {
            $weekday = (int) $d->format('N');
            $out[] = [(int) $d->format('Ymd'), in_array($d->format('md'), self::holidays((int) $d->format('Y')), true) ? 0 : $weekday, $weekday];
        }

        return $out;
    }

    /** Święta (dni wolne od pracy, MMDD): stałe, w tym Wigilia od 2025, i ruchome od Wielkanocy. @return list<string> */
    public static function holidays(int $year): array
    {
        if (isset(self::$holidays[$year])) {
            return self::$holidays[$year];
        }
        // Wielkanoc: algorytm Meeusa/Jonesa/Butchera
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $easter = new DateTimeImmutable(sprintf('%d-%02d-%02d', $year, intdiv($h + $l - 7 * $m + 114, 31), ($h + $l - 7 * $m + 114) % 31 + 1));
        $out = ['0101', '0106', '0501', '0503', '0815', '1101', '1111', '1224', '1225', '1226'];
        foreach ([0, 1, 49, 60] as $plus) { // Wielkanoc, Poniedziałek Wielkanocny, Zielone Świątki, Boże Ciało
            $out[] = $easter->modify("+$plus days")->format('md');
        }

        return self::$holidays[$year] = $out;
    }

    /**
     * Numery tablic SRJ pociągów KW z tekstu PDF „Pełny rozkład w formie tablic” (pdftotext -layout, strony oddziela \f,
     * w nagłówku strony „Tablica 330 > (1/12)”). Numer pociągu musi być na stronie tablicy, a tablica musi mieć co najmniej
     * 2 stacje tego pociągu: numery bywają takie same u różnych przewoźników (pociąg w Lubuskiem o numerze pociągu KW).
     * @param list<array{n: string, via: list<string>}> $variants warianty z build()
     * @return array<string, list<string>> numer pociągu (pojedynczy) => tablice
     */
    public static function srjTables(string $text, array $variants): array
    {
        $stations = [];
        foreach ($variants as $v) {
            foreach (VehicleRepository::expandNumber($v['n']) as $n) {
                foreach ($v['via'] as $name) {
                    $stations[$n][self::stationKey($name)] = true;
                }
            }
        }
        $found = [];
        $tableStations = [];
        foreach (explode("\f", $text) as $page) {
            if (preg_match('/Tablica ([0-9A-Z]+[a-z]?) [<>]/', $page, $t) !== 1) {
                continue;
            }
            // stacje tablicy: wiersze z kilometrem („95,798 Leszno”, „0,000 < KUTNO”, „<  3,929 Częstochowa…”); bez kilometra
            // bywają tylko stacje początkowe pociągów przelotowych. Bez /u — tekst z PDF bywa niepoprawnym UTF-8.
            foreach (explode("\n", $page) as $line) {
                if (preg_match('/^\s*<?\s*\d+,\d{3}\s+<?\s*([A-Za-z?][^\d|]*?)(?:\s{2,}|$)/', $line, $m) === 1 && strlen($key = self::stationKey($m[1])) >= 3) {
                    $tableStations[$t[1]][$key] = true;
                }
            }
            preg_match_all('/(?<![\d,.:\/])\d{5}(?![\d,.:])/', $page, $numbers);
            foreach ($numbers[0] as $n) {
                if (isset($stations[$n])) {
                    $found[$n][$t[1]] = true;
                }
            }
        }
        $out = [];
        foreach ($found as $n => $tables) {
            foreach (array_keys($tables) as $table) {
                if (count(array_intersect_key($stations[$n], $tableStations[$table] ?? [])) >= 2) {
                    $out[(string) $n][] = (string) $table;
                }
            }
        }
        ksort($out, SORT_STRING);

        return $out;
    }

    /**
     * Nazwa stacji do porównania z tekstem PDF SRJ: tam Ś, Ń, Ź, Ę, Ą znikają, a Ó bywa „?”, więc zostają same litery a–z
     * (Ł jako l): „Poznań Główny” i „POZNA GL?WNY” → „poznaglwny”.
     */
    public static function stationKey(string $name): string
    {
        return (string) preg_replace('/[^a-z]/', '', strtr(mb_strtolower($name), ['ł' => 'l']));
    }

    /**
     * @param array<int, int> $runs RRRRMMDD => cokolwiek
     * @param list<array{0: int, 1: int, 2: int}> $calendar
     * @return array{label: string, days: list<int>, cost: int, missing: list<array{0: int, 1: int}>, extra: list<array{0: int, 1: int}>, only: list<array{0: int, 1: int}>|null}
     *   cost: liczba wyjątków (odcinków dat) — im mniej, tym prostszy opis; only: same daty zamiast wzoru
     */
    private static function pattern(array $runs, array $calendar): array
    {
        $count = [];
        foreach ($calendar as [$ymd, $kind]) {
            $count[$kind][0] = ($count[$kind][0] ?? 0) + 1;
            $count[$kind][1] = ($count[$kind][1] ?? 0) + (isset($runs[$ymd]) ? 1 : 0);
        }
        $usual = array_keys(array_filter($count, static fn (array $c): bool => $c[1] * 2 > $c[0]));
        sort($usual);
        // wyjątki jako odcinki ciągłe w obrębie swoich dni: przerwa w zwykłe dni („oprócz”) i dni dodatkowe („także”)
        $missing = $extra = [];
        $openMissing = $openExtra = $holidayOnUsual = false;
        foreach ($calendar as [$ymd, $kind, $weekday]) {
            if (in_array($kind, $usual, true)) {
                self::extend($missing, $openMissing, $ymd, !isset($runs[$ymd]));
            } else {
                self::extend($extra, $openExtra, $ymd, isset($runs[$ymd]));
                $holidayOnUsual = $holidayOnUsual || ($kind === 0 && in_array($weekday, $usual, true));
            }
        }
        $cost = count($missing) + count($extra);
        if ($usual === [] || $cost > count($runs)) {
            // rzadki albo nieregularny: same daty, kolejne dni jako odcinki
            $spans = [];
            $open = false;
            foreach ($calendar as [$ymd]) {
                self::extend($spans, $open, $ymd, isset($runs[$ymd]));
            }

            return ['label' => 'tylko ' . self::spans($spans), 'days' => [], 'cost' => count($spans), 'missing' => [], 'extra' => [], 'only' => $spans];
        }
        $label = self::daysName($usual, $holidayOnUsual)
            . ($missing !== [] ? ', oprócz ' . self::spans($missing) : '')
            . ($extra !== [] ? ', także ' . self::spans($extra) : '');

        return ['label' => $label, 'days' => $usual, 'cost' => $cost, 'missing' => $missing, 'extra' => $extra, 'only' => null];
    }

    /**
     * Dopisuje dzień do odcinków dat: trafiony przedłuża otwarty odcinek albo zaczyna nowy, pudło go zamyka.
     * @param list<array{0: int, 1: int}> $spans
     */
    private static function extend(array &$spans, bool &$open, int $ymd, bool $hit): void
    {
        if ($hit && $open) {
            $spans[count($spans) - 1][1] = $ymd;
        } elseif ($hit) {
            $spans[] = [$ymd, $ymd];
        }
        $open = $hit;
    }

    /** @param list<int> $usual rodzaje dni (0 = święta) */
    private static function daysName(array $usual, bool $holidayOnUsual): string
    {
        $holidays = in_array(0, $usual, true);
        $week = array_values(array_diff($usual, [0]));
        if ($week === []) {
            return 'w święta';
        }
        if ($week === [1, 2, 3, 4, 5] && !$holidays) {
            return 'w dni robocze';
        }
        if ($holidays && ($week === [6, 7] || $week === [7])) {
            return $week === [7] ? 'w niedziele i święta' : 'w soboty, niedziele i święta';
        }
        $all = $week === [1, 2, 3, 4, 5, 6, 7];
        $name = match (true) {
            $all => 'codziennie',
            count($week) === 1 => self::EVERY[$week[0] - 1],
            $week === [6, 7] => 'w soboty i niedziele',
            default => self::weekdayRanges($week),
        };
        if ($holidays) {
            return $all ? $name : $name . ' i w święta';
        }

        return $holidayOnUsual ? $name . ' oprócz świąt' : $name;
    }

    /** [1,2,3,4,5,7] → „pn–pt, nd” @param list<int> $week */
    private static function weekdayRanges(array $week): string
    {
        $parts = [];
        $run = [];
        foreach ([...$week, 99] as $d) {
            if ($run !== [] && $d !== end($run) + 1) {
                $parts[] = count($run) >= 3 ? self::WEEKDAYS[$run[0] - 1] . '–' . self::WEEKDAYS[end($run) - 1]
                    : implode(', ', array_map(static fn (int $x): string => self::WEEKDAYS[$x - 1], $run));
                $run = [];
            }
            $run[] = $d;
        }

        return implode(', ', $parts);
    }

    /** @param list<array{0: int, 1: int}> $spans */
    private static function spans(array $spans): string
    {
        return implode(', ', array_map(static fn (array $s): string => $s[0] === $s[1] ? self::dm($s[0]) : self::dm($s[0]) . '–' . self::dm($s[1]), $spans));
    }

    private static function dm(int $ymd): string
    {
        return $ymd % 100 . '.' . sprintf('%02d', intdiv($ymd, 100) % 100);
    }

    private static function day(int $ymd): DateTimeImmutable
    {
        return new DateTimeImmutable(sprintf('%04d-%02d-%02d', intdiv($ymd, 10000), intdiv($ymd, 100) % 100, $ymd % 100), Clock::zone());
    }

    private static function iso(int $ymd): string
    {
        return self::day($ymd)->format('Y-m-d');
    }

    private static function hm(int $seconds): string
    {
        return sprintf('%02d:%02d', intdiv($seconds, 3600) % 24, intdiv($seconds % 3600, 60));
    }
}
