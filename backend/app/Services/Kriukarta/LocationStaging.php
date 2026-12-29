<?php

namespace App\Services\Kriukarta;

/**
 * Penempatan kaki aktor di bidang lantai tiap lokasi (kanvas logis 720×1280).
 * Halte memiliki bangku di kiri, sehingga pemain ditempatkan di trotoar kanan agar
 * tidak berdiri di atas bangku.
 */
class LocationStaging
{
    public static function for(string $location, int $actors): array
    {
        $halte = in_array($location, ['halte'], true);
        $floorY = 1002.0;
        if ($actors >= 2) {
            $x = $halte ? [346.0, 556.0] : [232.0, 488.0];
            $scale = $halte ? [1.08, 1.04] : [1.26, 1.24];
        } else {
            $x = $halte ? [462.0] : [360.0];
            $scale = $halte ? [1.28] : [1.44];
        }
        $scales = [];
        foreach ($x as $i => $_) {
            $scales[] = $scale[$i] ?? $scale[0];
        }

        return ['floor_y' => $floorY, 'x' => $x, 'scale' => $scales, 'halte' => $halte];
    }

    public static function groundY(string $location): float
    {
        return self::for($location, 1)['floor_y'];
    }
}
