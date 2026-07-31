<?php

declare(strict_types=1);

namespace Bm1\ProvenExpert\Service;

use Bm1\ProvenExpert\Configuration\Settings;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Builds the visible rating markup.
 *
 * ProvenExpert delivers one fixed layout - the one selected in the account
 * under "Google stars > Display of the rich snippet". The API offers no
 * parameter for it, but it does return the raw values, and ProvenExpert
 * explicitly allows building the snippet from them:
 *
 *   "Alternativ können Sie das Rich Snippet auch selbst schreiben. Übernehmen
 *    Sie dazu die Anzahl und den Wert Ihrer ProvenExpert-Bewertung aus den
 *    Feldern ratingValue und reviewCount."
 *
 * The JSON-LD block is always taken over from the API response unchanged, so
 * the structured data stays exactly as ProvenExpert intends it.
 */
class RatingMarkupBuilder
{
    public const STYLE_ACCOUNT = 'account';
    public const STYLE_STARS = 'stars';
    public const STYLE_STARS_INLINE = 'starsInline';
    public const STYLE_TEXT = 'text';
    public const STYLE_TEXT_INLINE = 'textInline';

    public const STYLES = [
        self::STYLE_ACCOUNT,
        self::STYLE_STARS,
        self::STYLE_STARS_INLINE,
        self::STYLE_TEXT,
        self::STYLE_TEXT_INLINE,
    ];

    private const DEFAULT_FILL_COLOR = 'AB9044';
    private const DEFAULT_FONT_COLOR = '726542';

    /**
     * @var array<string, array<string, string>>
     */
    private const LABELS = [
        'de' => [
            'ratedWith' => '%s hat %s von 5 Sternen',
            'reviews' => '%s Bewertungen auf ProvenExpert.com',
            'reviewsSingular' => '%s Bewertung auf ProvenExpert.com',
            'linkTitle' => 'Kundenbewertungen & Erfahrungen zu %s. Mehr Infos anzeigen.',
        ],
        'en' => [
            'ratedWith' => '%s has %s out of 5 stars',
            'reviews' => '%s reviews on ProvenExpert.com',
            'reviewsSingular' => '%s review on ProvenExpert.com',
            'linkTitle' => 'Customer reviews & experiences for %s. Show more information.',
        ],
    ];

    /**
     * @var Settings
     */
    private $settings;

    public function __construct(?Settings $settings = null)
    {
        $this->settings = $settings ?? GeneralUtility::makeInstance(Settings::class);
    }

    /**
     * @param array<string, mixed> $data API response of api_rating_v2.json
     */
    public function build(array $data, string $style): string
    {
        $original = isset($data['aggregateRating']) ? (string)$data['aggregateRating'] : '';

        if ($original === '' || $style === self::STYLE_ACCOUNT || !in_array($style, self::STYLES, true)) {
            return $original;
        }

        $ratingValue = (float)($data['ratingValue'] ?? 0);
        $reviewCount = (int)($data['reviewCount'] ?? 0);

        if ($ratingValue <= 0 || $reviewCount <= 0) {
            return $original;
        }

        $profileUrl = $this->extractProfileUrl($original);
        $name = $this->extractName($original);

        if ($profileUrl === '') {
            return $original;
        }

        $labels = self::LABELS[$this->getLanguageKey()] ?? self::LABELS['de'];
        $fontColor = '#' . ($this->settings->getColorParameters()['fontColor'] ?? self::DEFAULT_FONT_COLOR);

        $stars = $this->extractStars($original);
        if ($stars === '') {
            $stars = $this->renderStars($ratingValue);
        }

        $reviewText = sprintf(
            $reviewCount === 1 ? $labels['reviewsSingular'] : $labels['reviews'],
            (string)$reviewCount
        );
        $ratedText = sprintf($labels['ratedWith'], $name, $this->formatRating($ratingValue));

        switch ($style) {
            case self::STYLE_STARS:
                $body = '<span class="pe-rating__stars">' . $stars . '</span>'
                    . '<span class="pe-rating__text">' . htmlspecialchars($reviewText) . '</span>';
                break;
            case self::STYLE_STARS_INLINE:
                $body = '<span class="pe-rating__stars">' . $stars . '</span> '
                    . '<span class="pe-rating__text">' . htmlspecialchars($reviewText) . '</span>';
                break;
            case self::STYLE_TEXT:
                $body = '<span class="pe-rating__text">' . htmlspecialchars($ratedText) . '</span>'
                    . '<span class="pe-rating__text">' . htmlspecialchars($reviewText) . '</span>';
                break;
            default: // STYLE_TEXT_INLINE
                $body = '<span class="pe-rating__text">'
                    . htmlspecialchars($ratedText . ' | ' . $reviewText)
                    . '</span>';
        }

        $isInline = $style === self::STYLE_STARS_INLINE || $style === self::STYLE_TEXT_INLINE;

        // Sizes and colours mirror the ProvenExpert stylesheet, so switching the
        // layout does not change the look of the snippet.
        $markup = '<style>'
            . '.pe-rating{display:inline-block;text-align:center;text-decoration:none;font-size:16px;'
            . 'color:' . $fontColor . ';border:none;outline:none}'
            . '.pe-rating .pe-rating__text{font-size:.8em;line-height:1.2em;color:' . $fontColor . '}'
            . '.pe-rating__stars{display:inline-block;line-height:1}'
            . '.pe-rating__stars svg{vertical-align:middle}'
            . ($isInline
                ? '.pe-rating>*{display:inline-block;vertical-align:middle}.pe-rating__stars{margin-right:.4em}'
                : '.pe-rating>*{display:block}.pe-rating .pe-rating__text{margin:.3em 0 0}')
            . '</style>'
            . '<a class="pe-rating" href="' . htmlspecialchars($profileUrl) . '"'
            . ' title="' . htmlspecialchars(sprintf($labels['linkTitle'], $name)) . '"'
            . ' target="_blank">' . $body . '</a>';

        // Structured data is taken over unchanged.
        return $markup . $this->extractJsonLd($original);
    }

    private function formatRating(float $value): string
    {
        $decimalSeparator = $this->getLanguageKey() === 'de' ? ',' : '.';

        return number_format($value, 2, $decimalSeparator, '');
    }

    /**
     * Takes the star graphics straight from the API response, so they look
     * exactly like the ones ProvenExpert renders - including half stars and
     * any colour overrides.
     */
    private function extractStars(string $html): string
    {
        $matches = [];
        if (preg_match('#<span id="pe_stars".*?>(.*?)</span>\s*</span>#is', $html, $matches) === 1) {
            $stars = $matches[0];
            // Keep the SVGs, drop the ProvenExpert id so their CSS cannot interfere.
            return str_replace('id="pe_stars"', 'class="pe-rating__stars-inner"', $stars);
        }

        return '';
    }

    /**
     * Fallback for account layouts that ship no star graphics at all.
     */
    private function renderStars(float $ratingValue): string
    {
        $colors = $this->settings->getColorParameters();
        $fill = '#' . ($colors['fillColor'] ?? self::DEFAULT_FILL_COLOR);
        $stroke = '#' . ($colors['strokeColor'] ?? self::DEFAULT_FILL_COLOR);
        $path = 'M12 4.2l2.5 5.05 5.6.8-4.05 3.9.95 5.55L12 16.9l-5 2.6.95-5.55L3.9 10.05l5.6-.8z';

        $stars = '';
        for ($i = 1; $i <= 5; $i++) {
            $share = max(0.0, min(1.0, $ratingValue - ($i - 1)));
            $gradientId = 'pe-star-' . $i . '-' . str_replace('.', '', (string)round($share, 2));

            if ($share >= 1.0) {
                $paint = $fill;
            } elseif ($share <= 0.0) {
                $paint = 'none';
            } else {
                $paint = 'url(#' . $gradientId . ')';
            }

            $stars .= '<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true" focusable="false">';

            if ($paint !== $fill && $paint !== 'none') {
                $stars .= '<defs><linearGradient id="' . $gradientId . '">'
                    . '<stop offset="' . round($share * 100) . '%" stop-color="' . $fill . '"/>'
                    . '<stop offset="' . round($share * 100) . '%" stop-color="transparent"/>'
                    . '</linearGradient></defs>';
            }

            $stars .= '<path d="' . $path . '" fill="' . $paint . '" stroke="' . $stroke . '"/></svg>';
        }

        return $stars;
    }

    private function extractProfileUrl(string $html): string
    {
        $matches = [];
        if (preg_match('#href="(https://www\.provenexpert\.com/[^"]+)"#i', $html, $matches) === 1) {
            return html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');
        }

        return '';
    }

    private function extractName(string $html): string
    {
        $matches = [];

        // The JSON-LD block carries the profile name in every layout, while the
        // visible markup nests it differently depending on the chosen layout.
        if (preg_match('#"name"\s*:\s*"([^"]+)"#', $html, $matches) === 1) {
            $name = trim(html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'));
            if ($name !== '') {
                return $name;
            }
        }

        if (preg_match('#id="pe_name".*?>\s*([^<\s][^<]*)#is', $html, $matches) === 1) {
            return trim(html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'));
        }

        return '';
    }

    private function extractJsonLd(string $html): string
    {
        $matches = [];
        if (preg_match('#<script[^>]*application/ld\+json[^>]*>.*?</script>#is', $html, $matches) === 1) {
            return $matches[0];
        }

        return '';
    }

    private function getLanguageKey(): string
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;

        if ($request === null || !method_exists($request, 'getAttribute')) {
            return 'de';
        }

        $language = $request->getAttribute('language');

        if ($language === null) {
            return 'de';
        }

        // getTwoLetterIsoCode() is deprecated in v12+, getLocale() exists from v12.
        if (method_exists($language, 'getLocale')) {
            $locale = (string)$language->getLocale();
            if ($locale !== '') {
                return strtolower(substr($locale, 0, 2));
            }
        }

        if (method_exists($language, 'getTwoLetterIsoCode')) {
            return strtolower((string)$language->getTwoLetterIsoCode());
        }

        return 'de';
    }
}
