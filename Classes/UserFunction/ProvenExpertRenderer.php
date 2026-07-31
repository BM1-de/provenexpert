<?php

declare(strict_types=1);

namespace Bm1\ProvenExpert\UserFunction;

use Bm1\ProvenExpert\Service\ProvenExpertClient;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Entry points for TypoScript (USER / USER_INT).
 */
class ProvenExpertRenderer
{
    private const DEFAULT_WRAP_CLASS = 'bm1-provenexpert';

    /**
     * Set by TYPO3 when the object is used as a content object.
     *
     * @var ContentObjectRenderer|null
     */
    public $cObj;

    /**
     * @var ProvenExpertClient
     */
    private $client;

    public function __construct(?ProvenExpertClient $client = null)
    {
        $this->client = $client ?? GeneralUtility::makeInstance(ProvenExpertClient::class);
    }

    public function setContentObjectRenderer(ContentObjectRenderer $cObj): void
    {
        $this->cObj = $cObj;
    }

    /**
     * Bare rating markup - for use as lib.* in own templates.
     *
     * @param array<string, mixed> $conf
     */
    public function rating(string $content, array $conf): string
    {
        return $this->client->getRatingHtml(
            isset($conf['style']) ? (string)$conf['style'] : null
        );
    }

    /**
     * Renders the content element.
     *
     * @param array<string, mixed> $conf
     */
    public function render(string $content, array $conf): string
    {
        $markup = $this->client->getRatingHtml(
            isset($conf['style']) ? (string)$conf['style'] : null
        );

        if (trim($markup) === '') {
            return '';
        }

        if (empty($conf['disableWrap'])) {
            $class = trim((string)($conf['wrapClass'] ?? self::DEFAULT_WRAP_CLASS));
            if ($class === '') {
                $class = self::DEFAULT_WRAP_CLASS;
            }
            $markup = '<div class="' . htmlspecialchars($class) . '">' . $markup . '</div>';
        }

        if ($this->cObj !== null && !empty($conf['stdWrap.']) && is_array($conf['stdWrap.'])) {
            $markup = (string)$this->cObj->stdWrap($markup, $conf['stdWrap.']);
        }

        return $markup;
    }
}
