<?php

declare(strict_types=1);

namespace Bm1\ProvenExpert\Configuration;

use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Typed access to the configuration.
 *
 * Values are looked up in this order:
 *   1. site settings   (settings.bm1_provenexpert.* of the current site)
 *   2. extension configuration
 *   3. built-in default
 *
 * String values may contain a placeholder in the form %env(NAME)%, which is
 * resolved from the environment. That keeps the API credentials out of the
 * configuration files. In site YAML files TYPO3 resolves such placeholders on
 * its own, from v10 upwards.
 */
class Settings
{
    public const EXTENSION_KEY = 'bm1_provenexpert';

    /**
     * Seal types the API accepts and that render without any JavaScript.
     * The type "bar" is left out on purpose: its response is a <script> tag.
     */
    public const SEAL_TYPES = ['portrait', 'landscape', 'square', 'circle'];

    /**
     * ProvenExpert serves the widget images up to this width.
     */
    public const MAX_SEAL_WIDTH = 250;

    /**
     * @var array<string, mixed>
     */
    private const DEFAULTS = [
        'apiId' => '',
        'apiKey' => '',
        'cacheLifetime' => 3600,
        'timeout' => 5,
        'ratingStyle' => 'starsInline',
        'autoInsert' => true,
        'strokeColor' => '',
        'fillColor' => '',
        'fontColor' => '',
        // Fallbacks for seals that do not specify type and width themselves;
        // both are chosen per content element.
        'sealType' => 'portrait',
        'sealWidth' => self::MAX_SEAL_WIDTH,
    ];

    /**
     * @var array<string, mixed>|null
     */
    private $extensionConfiguration;

    /**
     * @var array<string, mixed>|null
     */
    private $siteSettings;

    /**
     * @param array<string, mixed>|null $extensionConfiguration
     * @param array<string, mixed>|null $siteSettings
     */
    public function __construct(?array $extensionConfiguration = null, ?array $siteSettings = null)
    {
        $this->extensionConfiguration = $extensionConfiguration;
        $this->siteSettings = $siteSettings;
    }

    public function getApiId(): string
    {
        return $this->getString('apiId');
    }

    public function getApiKey(): string
    {
        return $this->getString('apiKey');
    }

    public function hasCredentials(): bool
    {
        return $this->getApiId() !== '' && $this->getApiKey() !== '';
    }

    public function getCacheLifetime(): int
    {
        return max(60, $this->getInt('cacheLifetime'));
    }

    public function getTimeout(): int
    {
        return max(1, $this->getInt('timeout'));
    }

    /**
     * Layout of the visible rating - see RatingMarkupBuilder::STYLES.
     */
    public function getRatingStyle(): string
    {
        $style = $this->getString('ratingStyle');

        return $style !== '' ? $style : (string)self::DEFAULTS['ratingStyle'];
    }

    /**
     * Whether the rating is placed before </body> automatically.
     */
    public function autoInsert(): bool
    {
        return (bool)$this->getRaw('autoInsert');
    }

    /**
     * Falls back to the default type for unknown values.
     */
    public function normalizeSealType(?string $type): string
    {
        $type = strtolower(trim((string)$type));

        if (in_array($type, self::SEAL_TYPES, true)) {
            return $type;
        }

        $configured = strtolower(trim((string)$this->getRaw('sealType')));

        return in_array($configured, self::SEAL_TYPES, true) ? $configured : 'portrait';
    }

    public function normalizeSealWidth(?int $width): int
    {
        if ($width === null || $width < 1) {
            $width = (int)$this->getRaw('sealWidth');
        }

        return min(self::MAX_SEAL_WIDTH, max(1, $width));
    }

    /**
     * Colour overrides for the rating widget, as expected by the API.
     *
     * @return array<string, string>
     */
    public function getColorParameters(): array
    {
        $parameters = [];
        foreach (['strokeColor', 'fillColor', 'fontColor'] as $key) {
            $value = ltrim($this->getString($key), '#');
            if ($value !== '') {
                $parameters[$key] = $value;
            }
        }

        return $parameters;
    }

    /**
     * @return mixed
     */
    private function getRaw(string $key)
    {
        $siteSettings = $this->getSiteSettings();

        if (array_key_exists($key, $siteSettings) && $siteSettings[$key] !== '' && $siteSettings[$key] !== null) {
            return $siteSettings[$key];
        }

        $extensionConfiguration = $this->getExtensionConfiguration();

        if (array_key_exists($key, $extensionConfiguration) && $extensionConfiguration[$key] !== '') {
            return $extensionConfiguration[$key];
        }

        return self::DEFAULTS[$key] ?? '';
    }

    private function getString(string $key): string
    {
        return $this->resolveEnvironmentPlaceholder(trim((string)$this->getRaw($key)));
    }

    private function getInt(string $key): int
    {
        return (int)$this->getRaw($key);
    }

    /**
     * Resolves "%env(NAME)%" to the value of the environment variable NAME.
     */
    private function resolveEnvironmentPlaceholder(string $value): string
    {
        $matches = [];
        if (preg_match('/^%env\(([A-Za-z_][A-Za-z0-9_]*)\)%$/', $value, $matches) !== 1) {
            return $value;
        }

        $resolved = getenv($matches[1]);
        if ($resolved === false) {
            $resolved = $_ENV[$matches[1]] ?? $_SERVER[$matches[1]] ?? '';
        }

        return trim((string)$resolved);
    }

    /**
     * @return array<string, mixed>
     */
    private function getExtensionConfiguration(): array
    {
        if ($this->extensionConfiguration !== null) {
            return $this->extensionConfiguration;
        }

        try {
            $configuration = GeneralUtility::makeInstance(ExtensionConfiguration::class)
                ->get(self::EXTENSION_KEY);
        } catch (\Throwable $exception) {
            $configuration = [];
        }

        $this->extensionConfiguration = is_array($configuration) ? $configuration : [];

        return $this->extensionConfiguration;
    }

    /**
     * Settings of the current site below the key "bm1_provenexpert".
     *
     * @return array<string, mixed>
     */
    private function getSiteSettings(): array
    {
        if ($this->siteSettings !== null) {
            return $this->siteSettings;
        }

        $this->siteSettings = [];
        $site = $this->getCurrentSite();

        if ($site === null) {
            return $this->siteSettings;
        }

        try {
            if (method_exists($site, 'getSettings')) {
                // TYPO3 v13+: dedicated settings object.
                $siteSettings = $site->getSettings();
                $settings = $siteSettings->get(self::EXTENSION_KEY);

                if (!is_array($settings) && method_exists($siteSettings, 'getAll')) {
                    $settings = $siteSettings->getAll()[self::EXTENSION_KEY] ?? [];
                }
            } else {
                // TYPO3 v10 - v12: plain array from the site configuration.
                $settings = $site->getConfiguration()['settings'][self::EXTENSION_KEY] ?? [];
            }
        } catch (\Throwable $exception) {
            $settings = [];
        }

        if (is_array($settings)) {
            $this->siteSettings = $settings;
        }

        return $this->siteSettings;
    }

    private function getCurrentSite(): ?Site
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;

        if ($request === null || !method_exists($request, 'getAttribute')) {
            return null;
        }

        $site = $request->getAttribute('site');

        return $site instanceof Site ? $site : null;
    }

    /**
     * Major version of the running TYPO3, e.g. for version dependent behaviour.
     */
    public static function typo3MajorVersion(): int
    {
        return (new Typo3Version())->getMajorVersion();
    }
}
