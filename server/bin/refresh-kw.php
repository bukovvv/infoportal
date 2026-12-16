<?php

declare(strict_types=1);

// Rozkład przewoźnika KW (rodzaj pojazdu, wykaz pociągów w panelu) bez importu całego rozkładu.
// Uruchamia go release.ps1 na komputerze: hosting nie łączy się z ws.kolejewlkp.pl:83 (Connection refused),
// więc gotowe kw-vehicles.json i kw-trains.json jadą w paczce, a deploy.sh kopiuje je do server/storage.

require dirname(__DIR__) . '/bootstrap.php';

use KwInfo\Vehicles\KwVehicleTypes;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
ini_set('memory_limit', '512M');
KwVehicleTypes::refresh(static function (string $line): void {
    echo $line . PHP_EOL;
});
