<?php

// No declare(strict_types=1) here: TYPO3 concatenates all ext_localconf.php
// files into one cache file, where the declaration would be a fatal error.

defined('TYPO3') || defined('TYPO3_MODE') || die();

(static function (): void {
    // Own cache for the API responses. The database backend is used so that the
    // cache also works on setups whose file system is not shared between nodes.
    if (!isset($GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['bm1_provenexpert'])) {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['bm1_provenexpert'] = [
            'frontend' => \TYPO3\CMS\Core\Cache\Frontend\VariableFrontend::class,
            'backend' => \TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend::class,
            'groups' => ['pages'],
            'options' => [
                'defaultLifetime' => 3600,
            ],
        ];
    }

    // Rendering definition of the content element. Registered as default content
    // rendering so the element also works when the static template was not added.
    \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTypoScript(
        'bm1_provenexpert',
        'setup',
        '@import "EXT:bm1_provenexpert/Configuration/TypoScript/ContentElement/setup.typoscript"',
        'defaultContentRendering'
    );

    // Optional lib.* objects for integrators, added as a static template.
    \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addStaticFile(
        'bm1_provenexpert',
        'Configuration/TypoScript',
        'ProvenExpert (server-side)'
    );

    // Icon of the content element. From v11 on this happens in
    // Configuration/Icons.php - doing it here is deprecated there.
    if ((new \TYPO3\CMS\Core\Information\Typo3Version())->getMajorVersion() < 11) {
        \TYPO3\CMS\Core\Utility\GeneralUtility::makeInstance(\TYPO3\CMS\Core\Imaging\IconRegistry::class)
            ->registerIcon(
                'content-bm1-provenexpert',
                \TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider::class,
                ['source' => 'EXT:bm1_provenexpert/Resources/Public/Icons/ContentElement.svg']
            );
    }
})();
