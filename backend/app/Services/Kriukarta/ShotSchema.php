<?php

namespace App\Services\Kriukarta;

class ShotSchema
{
    public function __construct(private readonly AssetCatalog $catalog) {}

    /** @param array<int,string> $allowedProps */
    public function build(int $count, int $offset, array $allowedProps): array
    {
        $rig = $this->catalog->rigInfo();
        $locations = array_map(fn ($l) => $l['id'], $this->catalog->locations());
        $props = array_values(array_unique(array_merge([''], $allowedProps)));
        $fx = array_values(array_unique(array_merge([''], $this->catalog->effects())));
        $motions = $rig['motions'];
        $emotions = $rig['emotions'];
        $cameras = $this->catalog->cameras();
        $en = fn (array $a) => ['type' => 'string', 'enum' => array_values($a)];
        $required = ['nomor', 'pemeran', 'suara', 'lokasi', 'cahaya', 'gerak', 'emosi', 'benda', 'efek', 'kamera'];

        return [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => [
                'shots' => [
                    'type' => 'array',
                    'minItems' => $count,
                    'maxItems' => $count,
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'properties' => [
                            'nomor' => ['type' => 'integer', 'minimum' => $offset, 'maximum' => $offset + $count - 1],
                            'pemeran' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 2, 'uniqueItems' => true, 'items' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 29]],
                            'suara' => ['type' => 'integer', 'minimum' => -1, 'maximum' => 24],
                            'lokasi' => $en($locations),
                            'cahaya' => $en($this->catalog->weathers()),
                            'gerak' => $en($motions),
                            'emosi' => $en($emotions),
                            'benda' => $en($props),
                            'efek' => $en($fx),
                            'kamera' => $en($cameras),
                        ],
                        'required' => $required,
                    ],
                ],
            ],
            'required' => ['shots'],
        ];
    }
}
