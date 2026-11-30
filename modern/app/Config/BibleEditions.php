<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

final class BibleEditions extends BaseConfig
{
    public string $defaultEdition = 'darby';

    public array $sources = [
        'darby' => [
            'name' => 'Darby',
            'revision' => 'Édition 2024 — OSIS 2.0',
            'source_url' => 'https://cdn.editeurbpc.com/bible/osis/JND/bible_jnd_2_0.xml',
            'licence' => 'Domaine public',
            'licence_url' => 'https://editeurbpc.com/telechargements/licences',
            'work' => 'FreJND',
            'books' => 66, 'chapters' => 1189, 'verses' => 31166,
        ],
        'darby-revisee' => [
            'name' => 'Darby révisée',
            'revision' => 'Édition 2026 — OSIS 2.3',
            'source_url' => 'https://cdn.editeurbpc.com/bible/osis/DBR/bible_dbr_2_3.xml',
            'licence' => 'CC BY-NC-ND — texte inchangé, usage non commercial',
            'licence_url' => 'https://editeurbpc.com/telechargements/licences',
            'work' => 'FreBPC',
            'books' => 66, 'chapters' => 1189, 'verses' => 31166,
        ],
    ];
}
