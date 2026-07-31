<?php

declare(strict_types=1);

namespace Bm1\ProvenExpert\UserFunction;

use Bm1\ProvenExpert\Configuration\Settings;
use Bm1\ProvenExpert\Service\ProvenExpertClient;
use Bm1\ProvenExpert\Service\SealImageStorage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Entry points for TypoScript (USER / USER_INT).
 */
class ProvenExpertRenderer
{
    public const VARIANT_RATING = 'rating';
    public const VARIANT_SEAL = 'seal';

    private const DEFAULT_WRAP_CLASS = 'bm1-provenexpert';

    /**
     * Google expects one review snippet per page, so the rating is rendered
     * only once - whichever comes first, content element or automatic
     * placement before </body>.
     *
     * @var bool
     */
    private static $alreadyRendered = false;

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

    /**
     * @var Settings
     */
    private $settings;

    /**
     * @var SealImageStorage
     */
    private $sealImageStorage;

    public function __construct(
        ?ProvenExpertClient $client = null,
        ?Settings $settings = null,
        ?SealImageStorage $sealImageStorage = null
    ) {
        $this->client = $client ?? GeneralUtility::makeInstance(ProvenExpertClient::class);
        $this->settings = $settings ?? GeneralUtility::makeInstance(Settings::class);
        $this->sealImageStorage = $sealImageStorage ?? GeneralUtility::makeInstance(SealImageStorage::class);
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
     * Seal markup only - for use as lib.* in own templates.
     *
     * @param array<string, mixed> $conf
     */
    public function seal(string $content, array $conf): string
    {
        return $this->renderSeal(
            isset($conf['type']) ? (string)$conf['type'] : null,
            isset($conf['width']) ? (int)$conf['width'] : null
        );
    }

    /**
     * Automatic placement before </body>. Does nothing when switched off in the
     * configuration or when the snippet is already on the page.
     *
     * @param array<string, mixed> $conf
     */
    public function footer(string $content, array $conf): string
    {
        if (!$this->settings->autoInsert() || self::$alreadyRendered) {
            return '';
        }

        return $this->render($content, $conf);
    }

    /**
     * Renders the content element.
     *
     * @param array<string, mixed> $conf
     */
    public function render(string $content, array $conf): string
    {
        $variant = $this->getVariant();

        if ($variant === self::VARIANT_SEAL) {
            $width = $this->getFlexFormValue('settings.sealWidth');

            // The seal carries no structured data, so it does not compete with
            // the rating for Google's one-snippet-per-page rule.
            $markup = $this->renderSeal(
                $this->getFlexFormValue('settings.sealType'),
                $width !== null && $width !== '' ? (int)$width : null
            );

            if (trim($markup) === '') {
                return '';
            }
        } else {
            if (self::$alreadyRendered) {
                return '';
            }

            $markup = $this->client->getRatingHtml(
                isset($conf['style']) ? (string)$conf['style'] : null
            );

            if (trim($markup) === '') {
                return '';
            }

            self::$alreadyRendered = true;
        }

        if (empty($conf['disableWrap'])) {
            $class = trim((string)($conf['wrapClass'] ?? self::DEFAULT_WRAP_CLASS));
            if ($class === '') {
                $class = self::DEFAULT_WRAP_CLASS;
            }

            // The snippet itself is an inline-block, so the wrapper has to
            // centre it - otherwise every site would need its own CSS for that.
            $markup = '<style>.' . $class . '{text-align:center;margin:.5rem 0}</style>'
                . '<div class="' . htmlspecialchars($class) . '">' . $markup . '</div>';
        }

        if ($this->cObj !== null && !empty($conf['stdWrap.']) && is_array($conf['stdWrap.'])) {
            $markup = (string)$this->cObj->stdWrap($markup, $conf['stdWrap.']);
        }

        return $markup;
    }

    private function renderSeal(?string $type = null, ?int $width = null): string
    {
        $markup = $this->client->getSealHtml($type, $width);

        if ($markup === '') {
            return '';
        }

        // Always served from our own server - that is the point of this extension.
        return $this->sealImageStorage->localize($markup);
    }

    private function getVariant(): string
    {
        return $this->getFlexFormValue('settings.variant') === self::VARIANT_SEAL
            ? self::VARIANT_SEAL
            : self::VARIANT_RATING;
    }

    /**
     * Reads a single value from the FlexForm of the current content element.
     *
     * Parsed by hand on purpose: FlexFormService was dropped in TYPO3 v14,
     * while GeneralUtility::xml2array() behaves the same from v10 to v14.
     */
    private function getFlexFormValue(string $field, string $sheet = 'sDEF'): ?string
    {
        if ($this->cObj === null || empty($this->cObj->data['pi_flexform'])) {
            return null;
        }

        $flexForm = GeneralUtility::xml2array((string)$this->cObj->data['pi_flexform']);

        if (!is_array($flexForm)) {
            return null;
        }

        $value = $flexForm['data'][$sheet]['lDEF'][$field]['vDEF'] ?? null;

        return is_scalar($value) ? trim((string)$value) : null;
    }
}
