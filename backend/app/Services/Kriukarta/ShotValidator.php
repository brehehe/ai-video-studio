<?php

namespace App\Services\Kriukarta;

class ShotValidator
{
    private const PET_MOTION_INDEXES = [0, 1, 4, 8, 22, 34];

    public function __construct(private readonly AssetCatalog $catalog) {}

    /**
     * @param array<int,array<string,mixed>> $segments
     * @param array<int,mixed> $shots
     * @param array<int,string> $allowedProps
     * @param array<int,string> $allowedLocations
     * @return array<int,array<string,mixed>>
     */
    public function validate(array $segments, array $shots, int $offset, array $allowedProps, array $allowedLocations): array
    {
        $rig = $this->catalog->rigInfo();
        $weather = $this->catalog->weathers();
        $motions = $rig['motions'];
        $emotions = $rig['emotions'];
        $cameras = $this->catalog->cameras();
        $fx = array_merge([''], $this->catalog->effects());
        $props = array_merge([''], $allowedProps);
        $required = ['nomor', 'pemeran', 'suara', 'lokasi', 'cahaya', 'gerak', 'emosi', 'benda', 'efek', 'kamera'];
        sort($required);
        if (! is_array($shots) || count($shots) !== count($segments)) {
            throw new ShotValidationException('SHOT_COUNT');
        }
        $out = [];
        foreach ($segments as $i => $segment) {
            $q = $shots[$i] ?? null;
            if (! is_array($q)) {
                throw new ShotValidationException('SHOT_OBJECT');
            }
            $keys = array_keys($q);
            sort($keys);
            if ($keys !== $required) {
                throw new ShotValidationException('SHOT_KEYS');
            }
            if (! is_int($q['nomor']) || $q['nomor'] !== $offset + $i) {
                throw new ShotValidationException('SHOT_ORDER');
            }
            if (! is_array($q['pemeran']) || count($q['pemeran']) < 1 || count($q['pemeran']) > 2 || count(array_unique($q['pemeran'], SORT_REGULAR)) !== count($q['pemeran'])) {
                throw new ShotValidationException('ACTOR_ID');
            }
            foreach ($q['pemeran'] as $a) {
                if (! is_int($a) || $a < 0 || $a > 29) {
                    throw new ShotValidationException('ACTOR_ID');
                }
            }
            if (! is_int($q['suara']) || $q['suara'] < -1 || $q['suara'] > 24) {
                throw new ShotValidationException('SPEAKER');
            }
            if ($q['suara'] >= 0 && ! in_array($q['suara'], $q['pemeran'], true)) {
                throw new ShotValidationException('SPEAKER');
            }
            foreach (['lokasi' => $allowedLocations, 'cahaya' => $weather, 'gerak' => $motions, 'emosi' => $emotions, 'benda' => $props, 'efek' => $fx, 'kamera' => $cameras] as $field => $allowed) {
                if (! is_string($q[$field]) || ! in_array($q[$field], $allowed, true)) {
                    throw new ShotValidationException('SHOT_'.$field);
                }
            }
            if ($q['pemeran'][0] >= 25 && ! in_array(array_search($q['gerak'], $motions, true), self::PET_MOTION_INDEXES, true)) {
                throw new ShotValidationException('PET_MOTION');
            }
            if (($segment['type'] ?? 'narration') !== 'dialogue') {
                $q['suara'] = -1;
            }
            $q['teks'] = (string) $segment['display_text'];
            $q['spoken'] = (string) $segment['spoken_text'];
            $q['segment_seq'] = (int) ($segment['seq'] ?? ($offset + $i));
            $out[] = $q;
        }

        return $out;
    }
}
