<?php

declare(strict_types=1);

namespace Bm1\ProvenExpert\ViewHelpers;

use Bm1\ProvenExpert\Service\ProvenExpertClient;
use Bm1\ProvenExpert\Service\RatingMarkupBuilder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\ViewHelper\AbstractViewHelper;

/**
 * Outputs the ProvenExpert rating markup.
 *
 * <code>
 * {namespace pe=Bm1\ProvenExpert\ViewHelpers}
 * <pe:rating />
 * </code>
 */
final class RatingViewHelper extends AbstractViewHelper
{
    /**
     * @var bool
     */
    protected $escapeOutput = false;

    public function initializeArguments(): void
    {
        $this->registerArgument(
            'style',
            'string',
            'Layout: ' . implode(', ', RatingMarkupBuilder::STYLES) . '. Defaults to the configured one.'
        );
    }

    public function render(): string
    {
        $style = $this->arguments['style'] !== null ? (string)$this->arguments['style'] : null;

        return GeneralUtility::makeInstance(ProvenExpertClient::class)->getRatingHtml($style);
    }
}
