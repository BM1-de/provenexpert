<?php

declare(strict_types=1);

namespace Bm1\ProvenExpert\Service;

use Bm1\ProvenExpert\Configuration\Settings;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Reads the rating data from the ProvenExpert API and caches it.
 *
 * This is the server-side counterpart of the official "Google stars" PHP
 * script: the visitor's browser never contacts ProvenExpert, so no consent is
 * required for the rendered markup.
 */
class ProvenExpertClient implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    private const RATING_URL = 'https://www.provenexpert.com/api_rating_v2.json';

    /**
     * Version marker the official script sends along.
     */
    private const SCRIPT_VERSION = '1.8';

    /**
     * How long to wait before the API is contacted again after a failed call.
     */
    private const RETRY_AFTER_FAILURE = 60;

    /**
     * @var Settings
     */
    private $settings;

    /**
     * @var RequestFactory
     */
    private $requestFactory;

    /**
     * @var FrontendInterface|null
     */
    private $cache;

    /**
     * @var RatingMarkupBuilder
     */
    private $markupBuilder;

    public function __construct(
        ?Settings $settings = null,
        ?RequestFactory $requestFactory = null,
        ?FrontendInterface $cache = null,
        ?RatingMarkupBuilder $markupBuilder = null
    ) {
        $this->settings = $settings ?? GeneralUtility::makeInstance(Settings::class);
        $this->requestFactory = $requestFactory ?? GeneralUtility::makeInstance(RequestFactory::class);
        $this->cache = $cache ?? $this->initializeCache();
        $this->markupBuilder = $markupBuilder ?? GeneralUtility::makeInstance(RatingMarkupBuilder::class);
    }

    /**
     * Rating markup: stars, link and JSON-LD.
     *
     * @param string|null $style overrides the configured layout, see RatingMarkupBuilder::STYLES
     */
    public function getRatingHtml(?string $style = null): string
    {
        $data = $this->getRating();

        if ($data === []) {
            return '';
        }

        return $this->markupBuilder->build($data, $style ?? $this->settings->getRatingStyle());
    }

    /**
     * Full API response - status, ratingValue, reviewCount, aggregateRating.
     *
     * @return array<string, mixed>
     */
    public function getRating(): array
    {
        if (!$this->settings->hasCredentials()) {
            $this->log('ProvenExpert API credentials are not configured.');

            return [];
        }

        $parameters = array_merge(
            ['v' => self::SCRIPT_VERSION],
            $this->settings->getColorParameters()
        );
        $url = self::RATING_URL . '?' . http_build_query($parameters);

        $data = $this->withCache(
            'rating_' . md5($url . '|' . $this->settings->getApiId()),
            function () use ($url) {
                return $this->requestJson($url);
            }
        );

        return $data ?? [];
    }

    /**
     * Returns cached data, refreshes it when stale and keeps serving the last
     * known good response while the API is unavailable.
     *
     * @return array<string, mixed>|null
     */
    private function withCache(string $identifier, callable $fetch): ?array
    {
        $now = time();
        $entry = $this->cache !== null ? $this->cache->get($identifier) : false;
        $isValidEntry = is_array($entry) && isset($entry['fetchedAt'], $entry['data']);

        if ($isValidEntry && ($now - (int)$entry['fetchedAt']) < $this->settings->getCacheLifetime()) {
            return $entry['data'];
        }

        $data = $fetch();

        if (is_array($data) && ($data['status'] ?? '') === 'success') {
            $this->store($identifier, ['fetchedAt' => $now, 'data' => $data]);

            return $data;
        }

        if ($isValidEntry) {
            // Serve the previous response and try again shortly.
            $entry['fetchedAt'] = $now - $this->settings->getCacheLifetime() + self::RETRY_AFTER_FAILURE;
            $this->store($identifier, $entry);

            return $entry['data'];
        }

        return null;
    }

    /**
     * @param array<string, mixed> $entry
     */
    private function store(string $identifier, array $entry): void
    {
        if ($this->cache === null) {
            return;
        }

        try {
            // Lifetime 0 keeps the entry until it is replaced; staleness is
            // decided by the stored timestamp, not by the cache backend.
            $this->cache->set($identifier, $entry, [], 0);
        } catch (\Throwable $exception) {
            $this->log('Writing the ProvenExpert cache failed: ' . $exception->getMessage());
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function requestJson(string $url): ?array
    {
        try {
            $response = $this->requestFactory->request($url, 'GET', [
                'auth' => [$this->settings->getApiId(), $this->settings->getApiKey()],
                'timeout' => $this->settings->getTimeout(),
                'headers' => ['Accept' => 'application/json'],
            ]);
        } catch (\Throwable $exception) {
            $this->log('Request to "' . $url . '" failed: ' . $exception->getMessage());

            return null;
        }

        if ($response->getStatusCode() !== 200) {
            $this->log('Request to "' . $url . '" returned HTTP ' . $response->getStatusCode() . '.');

            return null;
        }

        $data = json_decode((string)$response->getBody(), true);

        if (!is_array($data)) {
            $this->log('Request to "' . $url . '" returned no valid JSON.');

            return null;
        }

        if (($data['status'] ?? '') !== 'success') {
            $errors = isset($data['errors']) && is_array($data['errors']) ? implode(', ', $data['errors']) : 'unknown';
            $this->log('ProvenExpert reported an error: ' . $errors);
        }

        return $data;
    }

    private function initializeCache(): ?FrontendInterface
    {
        try {
            return GeneralUtility::makeInstance(CacheManager::class)->getCache(Settings::EXTENSION_KEY);
        } catch (\Throwable $exception) {
            return null;
        }
    }

    private function log(string $message): void
    {
        if ($this->logger !== null) {
            $this->logger->warning($message);
        }
    }
}
