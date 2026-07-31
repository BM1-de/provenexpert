<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'ProvenExpert (server-side)',
    'description' => 'Renders the ProvenExpert rating (Google stars) server-side - no third-party JavaScript, no cookies, no consent needed.',
    'category' => 'fe',
    'author' => 'Phillip Baumgärtner',
    'author_email' => 'baumgaertner@bm1.de',
    'author_company' => 'Baumgärtner Marketing GmbH',
    'state' => 'stable',
    'version' => '1.0.0',
    'constraints' => [
        'depends' => [
            'typo3' => '10.4.0-14.99.99',
            'php' => '7.4.0-8.4.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];
