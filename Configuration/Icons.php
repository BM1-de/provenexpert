<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

/**
 * Icon registration for TYPO3 v11 and above. On v10 this file is ignored and
 * ext_localconf.php registers the icon instead.
 */
return [
    'content-bm1-provenexpert' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:bm1_provenexpert/Resources/Public/Icons/ContentElement.svg',
    ],
];
