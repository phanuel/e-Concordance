<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

final class SongCatalogues extends BaseConfig
{
    public array $sources = [
        'hymnes-et-cantiques' => [
            'name' => 'Hymnes et Cantiques',
            'collection_identifier' => 'hymnes-et-cantiques',
            'edition_label' => '271 cantiques — date non précisée par la source',
            'source_url' => 'https://www.cantiquest.org/HeC.htm',
            'expected_count' => 271,
            'catalogue_note' => 'Catalogue de titres et liens uniquement. Variante musicale du n° 200 incluse dans les ressources externes. Auteurs non renseignés par ce catalogue.',
        ],
        'hymnes-et-cantiques-2022' => [
            'name' => 'Hymnes et Cantiques — 2022',
            'collection_identifier' => 'hymnes-et-cantiques',
            'edition_label' => '2022 — 304 cantiques',
            'source_url' => 'https://www.cantiquest.org/HeC_Ed2022.htm',
            'expected_count' => 304,
            'catalogue_note' => 'Catalogue de titres et liens uniquement. Auteurs non renseignés par ce catalogue.',
        ],
        'venez-a-moi' => [
            'name' => 'Venez à moi',
            'collection_identifier' => 'venez-a-moi',
            'edition_label' => 'EBLC — date non précisée par la source',
            'source_url' => 'https://www.cantiquest.org/VAM.htm',
            'expected_count' => 263,
            'catalogue_note' => 'Catalogue partiel : 263 références entre 1 et 281. Numéros absents : 18, 44, 80, 157, 171, 191, 193, 197, 203, 211, 214, 236, 245, 252, 253, 254, 271, 272. Auteurs non renseignés par ce catalogue.',
        ],
    ];
}
