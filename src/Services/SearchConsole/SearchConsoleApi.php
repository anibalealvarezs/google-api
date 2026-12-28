<?php

namespace Anibalealvarezs\GoogleApi\Services\SearchConsole;

use Anibalealvarezs\GoogleApi\Google\GoogleApi;
use Anibalealvarezs\GoogleApi\Google\Helpers\Helpers;
use Anibalealvarezs\GoogleApi\Services\SearchConsole\Classes\DimensionFilterGroup;
use Anibalealvarezs\GoogleApi\Services\SearchConsole\Enums\AggregationType;
use Anibalealvarezs\GoogleApi\Services\SearchConsole\Enums\DataState;
use Anibalealvarezs\GoogleApi\Services\SearchConsole\Enums\GroupType;
use Anibalealvarezs\GoogleApi\Services\SearchConsole\Enums\SearchScope;
use Anibalealvarezs\GoogleApi\Services\SearchConsole\Enums\SearchType;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use InvalidArgumentException;

class SearchConsoleApi extends GoogleApi
{
    protected ?Client $defaultSitemapClient;

    /**
     * @param string $redirectUrl
     * @param string $clientId
     * @param string $clientSecret
     * @param string $refreshToken
     * @param string $userId
     * @param string|array $scopes
     * @param string $token
     * @param Client|null $guzzleClient
     * @param Client|null $defaultSitemapClient
     * @param string $tokenPath
     * @throws Exception
     */
    public function __construct(
        string $redirectUrl,
        string $clientId,
        string $clientSecret,
        string $refreshToken,
        string $userId,
        string|array $scopes = [],
        string $token = "",
        ?Client $guzzleClient = null,
        ?Client $defaultSitemapClient = null,
        string $tokenPath = "",
        ?\Psr\Log\LoggerInterface $logger = null,
        mixed $tokenRefresherCallback = null
    ) {
        parent::__construct(
            baseUrl: "https://www.googleapis.com/webmasters/v3/",
            redirectUrl: $redirectUrl,
            clientId: $clientId,
            clientSecret: $clientSecret,
            refreshToken: $refreshToken,
            userId: $userId,
            scopes: Helpers::parseScopes($scopes, ["https://www.googleapis.com/auth/webmasters"]),
            token: $token,
            guzzleClient: $guzzleClient,
            tokenPath: $tokenPath,
            logger: $logger,
            tokenRefresherCallback: $tokenRefresherCallback,
        );
        $this->setDefaultSitemapClient($defaultSitemapClient);
    }

    /**
     * Get the default Guzzle client for sitemap validation.
     *
     * @return Client|null
     */
    public function getDefaultSitemapClient(): ?Client
    {
        return $this->defaultSitemapClient;
    }

    /**
     * Set the default Guzzle client for sitemap validation.
     *
     * @param Client|null $client
     * @return void
     */
    public function setDefaultSitemapClient(?Client $client): void
    {
        $this->defaultSitemapClient = $client;
    }

    /**
     * @param string $siteUrl
     * @param string $startDate
     * @param string $endDate
     * @param int $rowLimit
     * @param int $startRow
     * @param DataState $dataState
     * @param array|null $dimensions
     * @param SearchType|string|null $type
     * @param array<int, DimensionFilterGroup|array>|null $dimensionFilterGroups
     * @param AggregationType $aggregationType
     * @param SearchScope|string|null $scope
     * @return array
     * @throws GuzzleException
     * @throws Exception
     * @link https://developers.google.com/search-console/api/reference/rest/v1/searchanalytics/query
     */
    public function getSearchQueryResults(
        string $siteUrl,
        string $startDate,
        string $endDate,
        int $rowLimit = 25000,
        int $startRow = 0,
        DataState $dataState = DataState::ALL,
        ?array $dimensions = null,
        SearchType|string|null $type = null,
        ?array $dimensionFilterGroups = null,
        AggregationType $aggregationType = AggregationType::AUTO,
        SearchScope|string|null $scope = null,
    ): array {
        if (!Helpers::isValidSearchConsoleUrl($siteUrl)) {
            throw new InvalidArgumentException("Invalid site URL: " . $siteUrl . ". It must comply with either of the following formats: https://example.com or sc-domain:example.com");
        }

        $request = [
            "startDate" => $startDate,
            "endDate" => $endDate,
            "rowLimit" => $rowLimit,
            "startRow" => $startRow,
            "dataState" => $dataState->value,
        ];
        if ($dimensions) {
            $request["dimensions"] = $dimensions;
        }
        if ($type !== null && $type !== '') {
            $request["type"] = $type instanceof SearchType ? $type->value : $type;
        }
        if ($scope !== null && $scope !== '') {
            $request["scope"] = $scope instanceof SearchScope ? $scope->value : $scope;
        }
        if ($dimensionFilterGroups) {
            $groups = [];
            foreach ($dimensionFilterGroups as $dimensionFilterGroup) {
                if ($dimensionFilterGroup instanceof DimensionFilterGroup) {
                    if (!empty($dimensionFilterGroup->filters)) {
                        $groups[] = Helpers::getJsonableArray($dimensionFilterGroup);
                    }
                } elseif (is_array($dimensionFilterGroup)) {
                    if (!empty($dimensionFilterGroup["filters"])) {
                        $groups[] = Helpers::getJsonableArray(new DimensionFilterGroup(
                            filters: $dimensionFilterGroup["filters"],
                            groupType: $dimensionFilterGroup["groupType"] ?? GroupType::AND,
                        ));
                    }
                }
            }
            $request["dimensionFilterGroups"] = $groups;
        }
        $request["aggregationType"] = $aggregationType->value;
        // Request the spreadsheet data
        $response = $this->performRequest(
            method: "POST",
            endpoint: "sites/" . urlencode($siteUrl) . "/searchAnalytics/query",
            body: json_encode($request),
        );
        // Return response
        return json_decode($response->getBody()->getContents(), true);
    }

    /**
     * @param string $siteUrl
     * @param string $startDate
     * @param string $endDate
     * @param int $rowLimit
     * @param int $startRow
     * @param DataState $dataState
     * @param array|null $dimensions
     * @param SearchType|string|null $type
     * @param array<int, DimensionFilterGroup|array>|null $dimensionFilterGroups
     * @param AggregationType $aggregationType
     * @param SearchScope|string|null $scope
     * @return array
     * @throws GuzzleException
     * @link https://developers.google.com/search-console/api/reference/rest/v1/searchanalytics/query
     */
    public function getAllSearchQueryResults(
        string $siteUrl,
        string $startDate,
        string $endDate,
        int $rowLimit = 25000,
        int $startRow = 0,
        DataState $dataState = DataState::ALL,
        ?array $dimensions = null,
        SearchType|string|null $type = null,
        ?array $dimensionFilterGroups = null,
        AggregationType $aggregationType = AggregationType::AUTO,
        SearchScope|string|null $scope = null,
    ): array {
        $rows = [];
        $params = [
            "siteUrl" => $siteUrl,
            "startDate" => $startDate,
            "endDate" => $endDate,
            "rowLimit" => $rowLimit,
            "startRow" => $startRow,
            "dataState" => $dataState,
            "dimensions" => $dimensions,
            "type" => $type,
            "dimensionFilterGroups" => $dimensionFilterGroups,
            "aggregationType" => $aggregationType,
            "scope" => $scope,
        ];
        do {
            // Request the spreadsheet data
            $response = $this->getSearchQueryResults(...$params);
            if (!isset($response["rows"])) {
                return ['rows' => $rows];
            }
            $rows = array_merge($rows, $response["rows"]);
            $params["startRow"] += $rowLimit;
        } while (count($response["rows"]) == $rowLimit);
        // Return response
        return ['rows' => $rows];
    }

    /**
     * Fetches all search query results from Google Search Console and processes them with a callback.
     *
     * @param string $siteUrl
     * @param string $startDate
     * @param string $endDate
     * @param int $rowLimit
     * @param int $startRow
     * @param DataState $dataState
     * @param array|null $dimensions
     * @param SearchType|string|null $type
     * @param array<int, DimensionFilterGroup|array>|null $dimensionFilterGroups
     * @param AggregationType $aggregationType
     * @param callable|null $callback
     * @param SearchScope|string|null $scope
     * @return void
     * @throws GuzzleException
     */
    public function getAllSearchQueryResultsAndProcess(
        string $siteUrl,
        string $startDate,
        string $endDate,
        int $rowLimit = 25000,
        int $startRow = 0,
        DataState $dataState = DataState::ALL,
        ?array $dimensions = null,
        SearchType|string|null $type = null,
        ?array $dimensionFilterGroups = null,
        AggregationType $aggregationType = AggregationType::AUTO,
        ?callable $callback = null,
        SearchScope|string|null $scope = null,
    ): void {
        $params = [
            'siteUrl' => $siteUrl,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'rowLimit' => $rowLimit,
            'startRow' => $startRow,
            'dataState' => $dataState,
            'dimensions' => $dimensions,
            'type' => $type,
            'dimensionFilterGroups' => $dimensionFilterGroups,
            'aggregationType' => $aggregationType,
            'scope' => $scope,
        ];

        do {
            $response = $this->getSearchQueryResults(...$params);
            if (!empty($response['rows']) && $callback) {
                $callback($response['rows']);
            }
            $params['startRow'] += $params['rowLimit'];
        } while (!empty($response['rows']) && count($response['rows']) == $params['rowLimit']);
    }

    /**
     * @throws GuzzleException
     * @link https://developers.google.com/search-console/api/reference/rest/v1/sites/list
     */
    public function getSites(): array
    {
        $response = $this->performRequest(
            method: "GET",
            endpoint: "sites",
        );
        return json_decode($response->getBody()->getContents(), true);
    }

    /**
     * @throws GuzzleException
     * @link https://developers.google.com/search-console/api/reference/rest/v1/sites/get
     */
    public function getSite(string $siteUrl): array
    {
        if (!Helpers::isValidSearchConsoleUrl($siteUrl)) {
            throw new InvalidArgumentException("Invalid site URL: " . $siteUrl . ". It must comply with either of the following formats: https://example.com or sc-domain:example.com");
        }

        $response = $this->performRequest(
            method: "GET",
            endpoint: "sites/" . urlencode($siteUrl),
        );
        return json_decode($response->getBody()->getContents(), true);
    }

    /**
     * @throws GuzzleException
     * @link https://developers.google.com/search-console/api/reference/rest/v1/sites/add
     */
    public function addSite(string $siteUrl): array
    {
        if (!Helpers::isValidSearchConsoleUrl($siteUrl)) {
            throw new InvalidArgumentException("Invalid site URL: " . $siteUrl . ". It must comply with either of the following formats: https://example.com or sc-domain:example.com");
        }

        $response = $this->performRequest(
            method: "PUT",
            endpoint: "sites/" . urlencode($siteUrl),
        );
        return json_decode($response->getBody()->getContents() ?: '[]', true);
    }

    /**
     * @throws GuzzleException
     * @link https://developers.google.com/search-console/api/reference/rest/v1/sites/delete
     */
    public function removeSite(string $siteUrl): array
    {
        if (!Helpers::isValidSearchConsoleUrl($siteUrl)) {
            throw new InvalidArgumentException("Invalid site URL: " . $siteUrl . ". It must comply with either of the following formats: https://example.com or sc-domain:example.com");
        }

        $response = $this->performRequest(
            method: "DELETE",
            endpoint: "sites/" . urlencode($siteUrl),
        );
        return json_decode($response->getBody()->getContents() ?: '[]', true);
    }

    /**
     * @throws GuzzleException
     * @link https://developers.google.com/search-console/api/reference/rest/v1/sitemaps/list
     */
    public function getSitemaps(string $siteUrl): array
    {
        if (!Helpers::isValidSearchConsoleUrl($siteUrl)) {
            throw new InvalidArgumentException("Invalid site URL: " . $siteUrl . ". It must comply with either of the following formats: https://example.com or sc-domain:example.com");
        }

        $response = $this->performRequest(
            method: "GET",
            endpoint: "sites/" . urlencode($siteUrl) . "/sitemaps",
        );
        return json_decode($response->getBody()->getContents(), true);
    }

    /**
     * @throws GuzzleException
     * @link https://developers.google.com/search-console/api/reference/rest/v1/sitemaps/get
     */
    public function getSitemap(string $siteUrl, string $sitemap): array
    {
        if (!Helpers::isValidSearchConsoleUrl($siteUrl)) {
            throw new InvalidArgumentException("Invalid site URL: " . $siteUrl . ". It must comply with either of the following formats: https://example.com or sc-domain:example.com");
        }

        $response = $this->performRequest(
            method: "GET",
            endpoint: "sites/" . urlencode($siteUrl) . "/sitemaps/" . urlencode($sitemap),
        );
        return json_decode($response->getBody()->getContents(), true);
    }

    /**
     * @throws GuzzleException
     * @link https://developers.google.com/search-console/api/reference/rest/v1/sitemaps/submit
     */
    public function addSitemap(string $siteUrl, string $sitemap, ?Client $client = null): array
    {
        if (!Helpers::isValidSearchConsoleUrl($siteUrl)) {
            throw new InvalidArgumentException("Invalid site URL: " . $siteUrl . ". It must comply with either of the following formats: https://example.com or sc-domain:example.com");
        }

        if (!Helpers::isSitemapUrl($sitemap, $client)) {
            throw new InvalidArgumentException("Invalid sitemap URL: " . $sitemap . ". Either the URL is not valid, or the URL is not a sitemap or the sitemap is not available.");
        }

        $response = $this->performRequest(
            method: "PUT",
            endpoint: "sites/" . urlencode($siteUrl) . "/sitemaps/" . urlencode($sitemap),
        );
        return json_decode($response->getBody()->getContents() ?: '[]', true);
    }

    /**
     * @throws GuzzleException
     * @link https://developers.google.com/search-console/api/reference/rest/v1/sitemaps/delete
     */
    public function removeSitemap(string $siteUrl, string $sitemap): array
    {
        if (!Helpers::isValidSearchConsoleUrl($siteUrl)) {
            throw new InvalidArgumentException("Invalid site URL: " . $siteUrl . ". It must comply with either of the following formats: https://example.com or sc-domain:example.com");
        }

        $response = $this->performRequest(
            method: "DELETE",
            endpoint: "sites/" . urlencode($siteUrl) . "/sitemaps/" . urlencode($sitemap),
        );
        return json_decode($response->getBody()->getContents() ?: '[]', true);
    }

    /**
     * @throws GuzzleException
     * @link https://developers.google.com/search-console/api/reference/rest/v1/urlInspection.index/inspect
     */
    public function inspectUrl(string $siteUrl, string $url, string $languageCode = "en-US"): array
    {
        if (!Helpers::isValidSearchConsoleUrl($siteUrl)) {
            throw new InvalidArgumentException("Invalid site URL: " . $siteUrl . ". It must comply with either of the following formats: https://example.com or sc-domain:example.com");
        }

        $baseUrl = $this->getBaseUrl();
        $this->setBaseUrl('https://searchconsole.googleapis.com/v1/');

        $response = $this->performRequest(
            method: "POST",
            endpoint: "urlInspection/index:inspect",
            body: json_encode([
                "inspectionUrl" => $url,
                "siteUrl" => $siteUrl,
                "languageCode" => $languageCode,
            ]),
        );

        $this->setBaseUrl($baseUrl);

        return json_decode($response->getBody()->getContents(), true);
    }
}
