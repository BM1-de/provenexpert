<?php

// No declare(strict_types=1) here: TCA files are loaded into a shared context.

defined('TYPO3') || defined('TYPO3_MODE') || die();

(static function (): void {
    $cType = 'bm1_provenexpert';
    $languageFile = 'LLL:EXT:bm1_provenexpert/Resources/Private/Language/locallang_db.xlf:';
    $label = $languageFile . 'content_element.title';
    $icon = 'content-bm1-provenexpert';

    $majorVersion = (new \TYPO3\CMS\Core\Information\Typo3Version())->getMajorVersion();

    // v12 introduced associative select items; before that only the numeric form works.
    $selectItem = $majorVersion >= 12
        ? ['label' => $label, 'value' => $cType, 'icon' => $icon, 'group' => 'special']
        : [$label, $cType, $icon];

    \TYPO3\CMS\Core\Utility\ExtensionManagementUtility::addTcaSelectItem(
        'tt_content',
        'CType',
        $selectItem,
        'textmedia',
        'after'
    );

    $GLOBALS['TCA']['tt_content']['ctrl']['typeicon_classes'][$cType] = $icon;

    // Reuse the field layout of the "header" element, so the element looks like
    // a native one on every supported version. Fall back to a minimal layout
    // when fluid_styled_content is not installed.
    if (!empty($GLOBALS['TCA']['tt_content']['types']['header']['showitem'])) {
        $GLOBALS['TCA']['tt_content']['types'][$cType] = $GLOBALS['TCA']['tt_content']['types']['header'];
    } else {
        $tabs = 'LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:';
        $GLOBALS['TCA']['tt_content']['types'][$cType] = [
            'showitem' => '
                --div--;' . $tabs . 'general,
                    --palette--;;general,
                    --palette--;;headers,
                --div--;' . $tabs . 'access,
                    --palette--;;hidden,
                    --palette--;;access,
            ',
        ];
    }
})();
