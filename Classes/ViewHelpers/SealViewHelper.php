<?php

declare(strict_types=1);

namespace Bm1\ProvenExpert\ViewHelpers;

use Bm1\ProvenExpert\Configuration\Settings;
use Bm1\ProvenExpert\Service\ProvenExpertClient;
use Bm1\ProvenExpert\Service\SealImageStorage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Outputs the ProvenExpert seal, with the image served from the own server.
 *
 * <code>
 * {namespace pe=Bm1\ProvenExpert\ViewHelpers}
 * <pe:seal />
 * <pe:seal type="square" width="200" />
 * </code>
 */
final class SealViewHelper extends AbstractViewHelper
{
    /**
     * @var bool
     */
    protected $escapeOutput = false;

    public function initializeArguments(): void
    {
        $this->registerArgument(
            'type',
            'string',
            'Seal type: ' . implode(', ', Settings::SEAL_TYPES) . '. Defaults to the configured one.'
        );
        $this->registerArgument(
            'width',
            'int',
            'Width of the seal image in pixels, at most ' . Settings::MAX_SEAL_WIDTH . '.'
        );
    }

    public function render(): string
    {
        $type = $this->arguments['type'] !== null ? (string)$this->arguments['type'] : null;
        $width = $this->arguments['width'] !== null ? (int)$this->arguments['width'] : null;

        $markup = GeneralUtility::makeInstance(ProvenExpertClient::class)->getSealHtml($type, $width);

        if ($markup === '') {
            return '';
        }

        return GeneralUtility::makeInstance(SealImageStorage::class)->localize($markup);
    }
}
