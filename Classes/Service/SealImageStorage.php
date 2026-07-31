<?php

declare(strict_types=1);

namespace Bm1\ProvenExpert\Service;

use Bm1\ProvenExpert\Configuration\Settings;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Stores the seal image on the own server and rewrites the markup accordingly,
 * so that showing the seal does not create a connection from the visitor's
 * browser to ProvenExpert.
 */
class SealImageStorage
{
    private const STORAGE_PATH = 'typo3temp/assets/bm1_provenexpert/';

    private const ALLOWED_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'svg', 'webp'];

    /**
     * @var Settings
     */
    private $settings;

    /**
     * @var ProvenExpertClient
     */
    private $client;

    public function __construct(?Settings $settings = null, ?ProvenExpertClient $client = null)
    {
        $this->settings = $settings ?? GeneralUtility::makeInstance(Settings::class);
        $this->client = $client ?? GeneralUtility::makeInstance(ProvenExpertClient::class);
    }

    /**
     * Replaces every remote image reference in the given markup with a local copy.
     */
    public function localize(string $html): string
    {
        $matches = [];
        if ($html === '' || preg_match_all('/src="(https?:\/\/[^"]+)"/i', $html, $matches) === 0) {
            return $html;
        }

        foreach (array_unique($matches[1]) as $remoteUrl) {
            $localUrl = $this->provideLocalCopy($remoteUrl);
            if ($localUrl !== null) {
                $html = str_replace($remoteUrl, $localUrl, $html);
            }
        }

        return $html;
    }

    /**
     * Returns the public URL of the local copy, or null when it is unavailable.
     */
    private function provideLocalCopy(string $remoteUrl): ?string
    {
        $fileName = $this->buildFileName($remoteUrl);
        $absolutePath = Environment::getPublicPath() . '/' . self::STORAGE_PATH . $fileName;
        $publicUrl = '/' . self::STORAGE_PATH . $fileName;

        if ($this->isFresh($absolutePath)) {
            return $publicUrl;
        }

        $binary = $this->client->fetchBinary($remoteUrl);

        if ($binary === null || !$this->write($absolutePath, $binary)) {
            // Keep serving an outdated copy rather than falling back to the
            // remote URL, which would contact ProvenExpert from the browser.
            return file_exists($absolutePath) ? $publicUrl : null;
        }

        return $publicUrl;
    }

    private function isFresh(string $absolutePath): bool
    {
        if (!file_exists($absolutePath)) {
            return false;
        }

        return (time() - (int)filemtime($absolutePath)) < $this->settings->getCacheLifetime();
    }

    private function buildFileName(string $remoteUrl): string
    {
        $path = (string)parse_url($remoteUrl, PHP_URL_PATH);
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            $extension = 'png';
        }

        return 'seal_' . md5($remoteUrl) . '.' . $extension;
    }

    private function write(string $absolutePath, string $content): bool
    {
        $directory = dirname($absolutePath);

        if (!is_dir($directory)) {
            try {
                GeneralUtility::mkdir_deep($directory);
            } catch (\Throwable $exception) {
                return false;
            }
        }

        return GeneralUtility::writeFile($absolutePath, $content) === true;
    }
}
