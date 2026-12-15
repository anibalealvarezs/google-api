<?php

namespace Anibalealvarezs\GoogleApi\Services\GoogleAds;

use Anibalealvarezs\GoogleApi\Google\GoogleApi;
use Anibalealvarezs\GoogleApi\Google\Helpers\Helpers;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

class GoogleAdsApi extends GoogleApi
{
    protected string $developerToken;
    protected ?string $loginCustomerId;

    /**
     * @param string $redirectUrl
     * @param string $clientId
     * @param string $clientSecret
     * @param string $refreshToken
     * @param string $userId
     * @param string $developerToken
     * @param string|null $loginCustomerId
     * @param string|array $scopes
     * @param string $token
     * @param Client|null $guzzleClient
     * @param string $tokenPath
     * @throws Exception
     */
    public function __construct(
        string $redirectUrl,
        string $clientId,
        string $clientSecret,
        string $refreshToken,
        string $userId,
        string $developerToken,
        ?string $loginCustomerId = null,
        string|array $scopes = [],
        string $token = "",
        ?Client $guzzleClient = null,
        string $tokenPath = "",
        string $tokenIdentifier = "",
        ?\Psr\Log\LoggerInterface $logger = null,
        mixed $tokenRefresherCallback = null
    ) {
        if (trim($developerToken) === '') {
            throw new \InvalidArgumentException(
                "A Google Ads developer token is required. Obtain a developer token from the Google Ads Manager Account (MCC) API Center or provide it via configuration."
            );
        }

        $this->developerToken = $developerToken;
        $this->loginCustomerId = $loginCustomerId;

        parent::__construct(
            baseUrl: "https://googleads.googleapis.com/v26/",
            redirectUrl: $redirectUrl,
            clientId: $clientId,
            clientSecret: $clientSecret,
            refreshToken: $refreshToken,
            userId: $userId,
            scopes: Helpers::parseScopes($scopes, ["https://www.googleapis.com/auth/adwords"]),
            token: $token,
            guzzleClient: $guzzleClient,
            tokenPath: $tokenPath,
            tokenIdentifier: $tokenIdentifier,
            logger: $logger,
            tokenRefresherCallback: $tokenRefresherCallback,
        );

        $headers = $this->getHeaders();
        $headers["developer-token"] = $this->developerToken;
        if ($this->loginCustomerId) {
            $headers["login-customer-id"] = $this->loginCustomerId;
        }
        $this->setHeaders($headers);

        $this->setErrorMessageParser(function ($data) {
            if (isset($data['error']['details'][0]['errors'][0]['message'])) {
                return $data['error']['details'][0]['errors'][0]['message'];
            }
            if (isset($data['error']['message'])) {
                return $data['error']['message'];
            }
            return json_encode($data);
        });
    }

    public function setLoginCustomerId(?string $loginCustomerId): void
    {
        $this->loginCustomerId = $loginCustomerId;
        $headers = $this->getHeaders();
        if ($loginCustomerId) {
            $headers["login-customer-id"] = $loginCustomerId;
        } else {
            unset($headers["login-customer-id"]);
        }
        $this->setHeaders($headers);
    }

    public function getLoginCustomerId(): ?string
    {
        return $this->loginCustomerId;
    }

    /**
     * @param string $customerId
     * @param string $query
     * @param bool $validateOnly
     * @return array
     * @throws GuzzleException
     * @link https://developers.google.com/google-ads/api/reference/rest/v17/customers/googleAds:search
     */
    public function search(string $customerId, string $query, bool $validateOnly = false): array
    {
        $payload = [
            "query" => $query,
            "validateOnly" => $validateOnly,
        ];

        $response = $this->performRequest(
            method: "POST",
            endpoint: "customers/" . $customerId . "/googleAds:search",
            body: json_encode($payload),
        );

        return json_decode($response->getBody()->getContents(), true);
    }

    /**
     * @param string $customerId
     * @param string $query
     * @return array
     * @throws GuzzleException
     * @link https://developers.google.com/google-ads/api/reference/rest/v17/customers/googleAds:searchStream
     */
    public function searchStream(string $customerId, string $query): array
    {
        $payload = [
            "query" => $query,
        ];

        $response = $this->performRequest(
            method: "POST",
            endpoint: "customers/" . $customerId . "/googleAds:searchStream",
            body: json_encode($payload),
        );

        return json_decode($response->getBody()->getContents(), true);
    }

    /**
     * Updates the query payload with the current pagination pageToken and guards against infinite loops.
     *
     * @param array $payload The request payload array to update.
     * @param string|null $nextPageToken The incoming nextPageToken.
     * @param string|null $prevPageToken The previous pageToken.
     * @return bool False if an infinite loop is detected (current token same as previous), true otherwise.
     */
    protected function updatePaginationQuery(array &$payload, ?string $nextPageToken, ?string &$prevPageToken): bool
    {
        if (!$nextPageToken) {
            unset($payload['pageToken']);
            return true;
        }

        if ($nextPageToken === $prevPageToken) {
            return false;
        }

        $prevPageToken = $nextPageToken;
        $payload['pageToken'] = $nextPageToken;

        return true;
    }

    /**
     * Fetches all results from a Google Ads search by automatically handling pagination.
     *
     * @param string $customerId
     * @param string $query
     * @param int|null $pageSize
     * @param callable|null $shouldContinue
     * @return array
     * @throws GuzzleException
     */
    public function searchAll(string $customerId, string $query, ?int $pageSize = null, ?callable $shouldContinue = null, bool $strictPagination = false): array
    {
        $results = [];
        $nextPageToken = null;
        $prevPageToken = null;

        do {
            if ($shouldContinue && !$shouldContinue()) {
                break;
            }

            $payload = [
                "query" => $query,
            ];

            if ($pageSize !== null && $pageSize > 0) {
                $payload["pageSize"] = $pageSize;
            }

            if (!$this->updatePaginationQuery($payload, $nextPageToken, $prevPageToken)) {
                if ($strictPagination) throw new \RuntimeException('Google Ads pagination did not advance.');
                break;
            }

            $response = $this->performRequest(
                method: "POST",
                endpoint: "customers/" . $customerId . "/googleAds:search",
                body: json_encode($payload),
            );

            $data = json_decode($response->getBody()->getContents(), true);
            if ($strictPagination && (!is_array($data) || (isset($data['results']) && !is_array($data['results'])))) {
                throw new \RuntimeException('Google Ads returned an incomplete result page.');
            }
            if (!empty($data['results'])) {
                $results = array_merge($results, $data['results']);
            }
            $nextPageToken = $data['nextPageToken'] ?? null;
        } while ($nextPageToken);

        $data['results'] = $results;
        unset($data['nextPageToken']);
        return $data;
    }

    /**
     * Fetches all results from a Google Ads search and processes them batch-by-batch with a callback.
     *
     * @param string $customerId
     * @param string $query
     * @param callable $callback
     * @param int|null $pageSize
     * @param callable|null $shouldContinue
     * @return void
     * @throws GuzzleException
     */
    public function searchAllAndProcess(
        string $customerId,
        string $query,
        callable $callback,
        ?int $pageSize = null,
        ?callable $shouldContinue = null
    ): void {
        $nextPageToken = null;
        $prevPageToken = null;

        do {
            if ($shouldContinue && !$shouldContinue()) {
                break;
            }

            $payload = [
                "query" => $query,
            ];

            if ($pageSize !== null && $pageSize > 0) {
                $payload["pageSize"] = $pageSize;
            }

            if (!$this->updatePaginationQuery($payload, $nextPageToken, $prevPageToken)) {
                break;
            }

            $response = $this->performRequest(
                method: "POST",
                endpoint: "customers/" . $customerId . "/googleAds:search",
                body: json_encode($payload),
            );

            $data = json_decode($response->getBody()->getContents(), true);
            if (!empty($data['results'])) {
                $callback($data['results']);
            }
            $nextPageToken = $data['nextPageToken'] ?? null;
        } while ($nextPageToken);
    }

    /**
     * Executes a searchStream request against Google Ads and passes each stream batch array to the callback.
     *
     * @param string $customerId
     * @param string $query
     * @param callable $callback
     * @param callable|null $shouldContinue
     * @return void
     * @throws GuzzleException
     */
    public function searchStreamAndProcess(
        string $customerId,
        string $query,
        callable $callback,
        ?callable $shouldContinue = null
    ): void {
        if ($shouldContinue && !$shouldContinue()) {
            return;
        }

        $payload = [
            "query" => $query,
        ];

        $response = $this->performRequest(
            method: "POST",
            endpoint: "customers/" . $customerId . "/googleAds:searchStream",
            body: json_encode($payload),
        );

        $data = json_decode($response->getBody()->getContents(), true);
        if (is_array($data)) {
            // searchStream returns a JSON array of batch objects: [{"results": [...]}, ...]
            foreach ($data as $batch) {
                if ($shouldContinue && !$shouldContinue()) {
                    break;
                }
                if (!empty($batch['results']) && is_array($batch['results'])) {
                    $callback($batch['results']);
                }
            }
        }
    }

    /**
     * Overrides exception handling to catch Google Ads rate limit & quota failures.
     *
     * @param Exception $exception
     * @param mixed $onFailure
     * @return mixed
     * @throws Exception
     */
    protected function handleException(Exception $exception, mixed $onFailure = null): mixed
    {
        $normalized = \Anibalealvarezs\GoogleApi\Google\Support\GoogleErrorClassifier::normalize($exception);
        if (\Anibalealvarezs\GoogleApi\Google\Support\GoogleErrorClassifier::isQuotaExceeded($exception)) {
            $retryAfter = 60;
            $prev = $exception->getPrevious();
            if ($prev instanceof \GuzzleHttp\Exception\RequestException && $prev->hasResponse()) {
                $resp = $prev->getResponse();
                if ($resp->hasHeader('retry-after')) {
                    $retryAfter = (int)$resp->getHeaderLine('retry-after');
                }
            }

            throw new \Anibalealvarezs\GoogleApi\Services\GoogleAds\Exceptions\GoogleAdsRateLimitException(
                message: $exception->getMessage(),
                code: $exception->getCode() ?: 429,
                previous: $exception,
                developerToken: $this->developerToken,
                retryAfterSeconds: $retryAfter,
                adsErrors: $normalized['ads_errors'] ?? []
            );
        }

        return parent::handleException($exception, $onFailure);
    }

    /**
     * @return array
     * @throws GuzzleException
     */
    public function getAccessibleCustomers(): array
    {
        $headers = $this->getHeaders();
        unset($headers['login-customer-id']);

        $response = $this->performRequest(
            method: "GET",
            endpoint: "customers:listAccessibleCustomers",
            headers: $headers
        );

        return json_decode($response->getBody()->getContents(), true);
    }

    /**
     * @param string $customerId
     * @return array
     * @throws GuzzleException
     */
    public function getCustomerClients(string $customerId, bool $includeDescendants = false): array
    {
        $query = "SELECT customer_client.client_customer, customer_client.hidden, customer_client.level, customer_client.time_zone, customer_client.test_account, customer_client.descriptive_name, customer_client.currency_code, customer_client.id, customer_client.manager FROM customer_client";
        if (!$includeDescendants) $query .= " WHERE customer_client.level <= 1";
        return $this->searchAll($customerId, $query, strictPagination: $includeDescendants);
    }

    /**
     * @param string $customerId
     * @param string $fields
     * @param string $where
     * @return array
     * @throws GuzzleException
     */
    public function getCampaigns(string $customerId, string $fields = "campaign.id, campaign.name, campaign.status", string $where = ""): array
    {
        $query = "SELECT {$fields} FROM campaign";
        if ($where) {
            $query .= " WHERE {$where}";
        }
        return $this->searchAll($customerId, $query);
    }

    /**
     * @param string $customerId
     * @param string $fields
     * @param string $where
     * @return array
     * @throws GuzzleException
     */
    public function getAdGroups(string $customerId, string $fields = "ad_group.id, ad_group.name, ad_group.status, campaign.id", string $where = ""): array
    {
        $query = "SELECT {$fields} FROM ad_group";
        if ($where) {
            $query .= " WHERE {$where}";
        }
        return $this->searchAll($customerId, $query);
    }

    /**
     * @param string $customerId
     * @param string $fields
     * @param string $where
     * @return array
     * @throws GuzzleException
     */
    public function getAds(string $customerId, string $fields = "ad_group_ad.ad.id, ad_group_ad.ad.name, ad_group_ad.status, ad_group.id, campaign.id", string $where = ""): array
    {
        $query = "SELECT {$fields} FROM ad_group_ad";
        if ($where) {
            $query .= " WHERE {$where}";
        }
        return $this->searchAll($customerId, $query);
    }

    /**
     * @param string $customerId
     * @param string $resource
     * @param string $startDate
     * @param string $endDate
     * @param string $fields
     * @param string $where
     * @return array
     * @throws GuzzleException
     */
    public function getMetrics(string $customerId, string $resource, string $startDate, string $endDate, string $fields, string $where = ""): array
    {
        $query = "SELECT {$fields} FROM {$resource} WHERE segments.date >= '{$startDate}' AND segments.date <= '{$endDate}'";
        if ($where) {
            $query .= " AND {$where}";
        }
        return $this->searchAll($customerId, $query);
    }

    /**
     * Helper to fetch metrics for a specific hierarchy level with segments.
     *
     * @param string $customerId
     * @param string $level 'customer' | 'campaign' | 'ad_group' | 'ad'
     * @param string $startDate
     * @param string $endDate
     * @param array $metrics
     * @param array $segments
     * @param string $where
     * @return array
     * @throws GuzzleException
     */
    public function getMetricsForLevel(
        string $customerId,
        string $level,
        string $startDate,
        string $endDate,
        array $metrics,
        array $segments = ['segments.date', 'segments.device'],
        string $where = ""
    ): array {
        $resource = match ($level) {
            'campaign' => 'campaign',
            'ad_group', 'adset' => 'ad_group',
            'ad', 'creative' => 'ad_group_ad',
            'search_term', 'query' => 'search_term_view',
            'keyword' => 'keyword_view',
            'audience', 'ad_group_audience' => 'ad_group_audience_view',
            'campaign_audience' => 'campaign_audience_view',
            'demographics_age', 'age_range' => 'age_range_view',
            'demographics_gender', 'gender' => 'gender_view',
            'demographics_income', 'income_range' => 'income_range_view',
            'demographics_parental', 'parental_status' => 'parental_status_view',
            'shopping_product', 'shopping' => 'shopping_performance_view',
            'landing_page' => 'landing_page_view',
            'placement', 'group_placement' => 'group_placement_view',
            'campaign_asset', 'asset' => 'campaign_asset',
            'pmax_placement', 'performance_max_placement' => 'performance_max_placement_view',
            'geographic', 'geo' => 'geographic_view',
            'pmax_search_insight' => 'campaign_search_term_insight',
            'pmax_asset' => 'asset_group_asset',
            default => 'customer',
        };

        $baseFields = match ($level) {
            'campaign' => ['campaign.id', 'campaign.name', 'campaign.advertising_channel_type'],
            'ad_group', 'adset' => ['campaign.id', 'ad_group.id', 'ad_group.name', 'campaign.advertising_channel_type'],
            'ad', 'creative' => ['campaign.id', 'ad_group.id', 'ad_group_ad.ad.id', 'ad_group_ad.ad.name', 'campaign.advertising_channel_type'],
            'search_term', 'query' => ['campaign.id', 'campaign.name', 'ad_group.id', 'ad_group.name', 'search_term_view.search_term', 'search_term_view.status'],
            'keyword' => [
                'campaign.id',
                'campaign.name',
                'campaign.advertising_channel_type',
                'ad_group.id',
                'ad_group.name',
                'ad_group_criterion.criterion_id',
                'ad_group_criterion.keyword.text',
                'ad_group_criterion.keyword.match_type',
                'ad_group_criterion.status',
                'ad_group_criterion.quality_info.quality_score',
            ],
            'audience', 'ad_group_audience' => [
                'campaign.id',
                'campaign.name',
                'campaign.advertising_channel_type',
                'ad_group.id',
                'ad_group.name',
                'ad_group_criterion.criterion_id',
                'ad_group_criterion.display_name',
                'ad_group_criterion.type',
                'ad_group_criterion.user_list.user_list',
                'ad_group_criterion.user_interest.user_interest_category',
            ],
            'campaign_audience' => [
                'campaign.id',
                'campaign.name',
                'campaign.advertising_channel_type',
                'campaign_criterion.criterion_id',
                'campaign_criterion.display_name',
                'campaign_criterion.type',
                'campaign_criterion.user_list.user_list',
                'campaign_criterion.user_interest.user_interest_category',
            ],
            'demographics_age', 'age_range' => [
                'campaign.id',
                'campaign.name',
                'campaign.advertising_channel_type',
                'ad_group.id',
                'ad_group.name',
                'ad_group_criterion.age_range.type',
            ],
            'demographics_gender', 'gender' => [
                'campaign.id',
                'campaign.name',
                'campaign.advertising_channel_type',
                'ad_group.id',
                'ad_group.name',
                'ad_group_criterion.gender.type',
            ],
            'demographics_income', 'income_range' => [
                'campaign.id',
                'campaign.name',
                'campaign.advertising_channel_type',
                'ad_group.id',
                'ad_group.name',
                'ad_group_criterion.income_range.type',
            ],
            'demographics_parental', 'parental_status' => [
                'campaign.id',
                'campaign.name',
                'campaign.advertising_channel_type',
                'ad_group.id',
                'ad_group.name',
                'ad_group_criterion.parental_status.type',
            ],
            'shopping_product', 'shopping' => [
                'campaign.id',
                'campaign.name',
                'campaign.advertising_channel_type',
                'ad_group.id',
                'ad_group.name',
                'segments.product_item_id',
                'segments.product_title',
                'segments.product_brand',
                'segments.product_type_l1',
                'segments.product_channel',
            ],
            'landing_page' => [
                'campaign.id',
                'campaign.name',
                'campaign.advertising_channel_type',
                'landing_page_view.unexpanded_final_url',
            ],
            'placement', 'group_placement' => [
                'campaign.id',
                'campaign.name',
                'campaign.advertising_channel_type',
                'ad_group.id',
                'ad_group.name',
                'group_placement_view.display_name',
                'group_placement_view.placement',
                'group_placement_view.placement_type',
                'group_placement_view.target_url',
            ],
            'campaign_asset', 'asset' => [
                'campaign.id',
                'campaign.name',
                'campaign.advertising_channel_type',
                'campaign_asset.field_type',
                'campaign_asset.status',
                'asset.id',
                'asset.name',
                'asset.type',
            ],
            'pmax_placement', 'performance_max_placement' => [
                'campaign.id',
                'campaign.name',
                'performance_max_placement_view.display_name',
                'performance_max_placement_view.placement',
                'performance_max_placement_view.placement_type',
                'performance_max_placement_view.target_url',
            ],
            'geographic', 'geo' => [
                'campaign.id',
                'campaign.name',
                'geographic_view.country_criterion_id',
                'geographic_view.location_type',
            ],
            'pmax_search_insight' => [
                'campaign.id',
                'campaign_search_term_insight.id',
                'campaign_search_term_insight.category_label',
            ],
            'pmax_asset' => [
                'campaign.id',
                'asset_group.id',
                'asset_group.name',
                'asset_group_asset.field_type',
                'asset_group_asset.status',
                'asset.id',
                'asset.name',
                'asset.type',
            ],
            default => ['customer.id', 'customer.descriptive_name'],
        };

        $allFields = array_unique(array_merge($baseFields, $segments, $metrics));
        $fieldsStr = implode(', ', $allFields);

        return $this->getMetrics(
            customerId: $customerId,
            resource: $resource,
            startDate: $startDate,
            endDate: $endDate,
            fields: $fieldsStr,
            where: $where
        );
    }

    /**
     * Retrieve search term view metrics for user queries.
     *
     * @param string $customerId
     * @param string $startDate
     * @param string $endDate
     * @param array $metrics
     * @param array $segments
     * @param string $where
     * @return array
     * @throws GuzzleException
     */
    public function getSearchTerms(
        string $customerId,
        string $startDate,
        string $endDate,
        array $metrics = ['metrics.cost_micros', 'metrics.impressions', 'metrics.clicks', 'metrics.conversions', 'metrics.conversions_value'],
        array $segments = ['segments.date', 'segments.device'],
        string $where = ""
    ): array {
        return $this->getMetricsForLevel(
            customerId: $customerId,
            level: 'search_term',
            startDate: $startDate,
            endDate: $endDate,
            metrics: $metrics,
            segments: $segments,
            where: $where
        );
    }

    /**
     * Retrieve Performance Max placement view impressions.
     *
     * Note: performance_max_placement_view exposes metrics.impressions only in Google Ads API.
     * In Google Ads API v26, segments.ad_network_type is also selectable on this resource if passed in $segments.
     *
     * @param string $customerId
     * @param string $startDate
     * @param string $endDate
     * @param array $metrics
     * @param array $segments
     * @param string $where
     * @return array
     * @throws GuzzleException
     */
    public function getPerformanceMaxPlacements(
        string $customerId,
        string $startDate,
        string $endDate,
        array $metrics = ['metrics.impressions'],
        array $segments = ['segments.date'],
        string $where = ""
    ): array {
        return $this->getMetricsForLevel(
            customerId: $customerId,
            level: 'pmax_placement',
            startDate: $startDate,
            endDate: $endDate,
            metrics: $metrics,
            segments: $segments,
            where: $where
        );
    }

    /**
     * Retrieve conversion metrics segmented by conversion action name and category.
     *
     * Note: Compatibility with non-conversion metrics depends on the FROM resource and
     * field combination in Google Ads API v26 (ADS-05). Defaults request verified conversion metrics.
     *
     * @param string $customerId
     * @param string $startDate
     * @param string $endDate
     * @param string $level 'campaign' | 'ad_group'
     * @param array $metrics
     * @param array $segments
     * @param string $where
     * @return array
     * @throws GuzzleException
     */
    public function getConversionActionMetrics(
        string $customerId,
        string $startDate,
        string $endDate,
        string $level = 'campaign',
        array $metrics = ['metrics.conversions', 'metrics.conversions_value'],
        array $segments = ['segments.date', 'segments.conversion_action_name', 'segments.conversion_action_category'],
        string $where = ""
    ): array {
        return $this->getMetricsForLevel(
            customerId: $customerId,
            level: $level,
            startDate: $startDate,
            endDate: $endDate,
            metrics: $metrics,
            segments: $segments,
            where: $where
        );
    }

    /**
     * Retrieve geographic performance metrics from geographic_view.
     *
     * geographic_view always includes country_criterion_id and location_type
     * (LOCATION_OF_PRESENCE / AREA_OF_INTEREST). Finer segments (region/city)
     * are opt-in and only requested when explicitly enabled.
     *
     * @param string $customerId
     * @param string $startDate
     * @param string $endDate
     * @param array $metrics
     * @param array $segments
     * @param bool $includeRegion
     * @param bool $includeCity
     * @param string $where
     * @return array
     * @throws GuzzleException
     */
    public function getGeographicMetrics(
        string $customerId,
        string $startDate,
        string $endDate,
        array $metrics = ['metrics.cost_micros', 'metrics.impressions', 'metrics.clicks', 'metrics.conversions', 'metrics.conversions_value'],
        array $segments = ['segments.date'],
        bool $includeRegion = false,
        bool $includeCity = false,
        string $where = ""
    ): array {
        if ($includeRegion && !in_array('segments.geo_target_region', $segments, true)) {
            $segments[] = 'segments.geo_target_region';
        }
        if ($includeCity && !in_array('segments.geo_target_city', $segments, true)) {
            $segments[] = 'segments.geo_target_city';
        }

        return $this->getMetricsForLevel(
            customerId: $customerId,
            level: 'geographic',
            startDate: $startDate,
            endDate: $endDate,
            metrics: $metrics,
            segments: $segments,
            where: $where
        );
    }

    /**
     * Resolve geoTargetConstants/{id} or numeric criterion IDs via geo_target_constant.
     *
     * @param string $customerId
     * @param array<int, string|int> $resourceNamesOrIds
     * @return array<string, array{id: string, resource_name: string, name: string, canonical_name: string, country_code: string, target_type: string}>
     * @throws GuzzleException
     */
    public function resolveGeoTargetConstants(string $customerId, array $resourceNamesOrIds): array
    {
        $normalizedNames = [];
        foreach ($resourceNamesOrIds as $raw) {
            $val = trim((string)$raw);
            if ($val === '') {
                continue;
            }
            if (ctype_digit($val)) {
                $val = "geoTargetConstants/{$val}";
            } elseif (!str_starts_with($val, 'geoTargetConstants/')) {
                continue;
            }
            $normalizedNames[$val] = true;
        }

        $uniqueNames = array_keys($normalizedNames);
        if ($uniqueNames === []) {
            return [];
        }

        $resolved = [];
        foreach (array_chunk($uniqueNames, 100) as $chunk) {
            $quoted = implode(', ', array_map(static fn (string $rn): string => "'" . str_replace("'", "\\'", $rn) . "'", $chunk));
            $query = "SELECT geo_target_constant.id, geo_target_constant.resource_name, geo_target_constant.name, geo_target_constant.canonical_name, geo_target_constant.country_code, geo_target_constant.target_type FROM geo_target_constant WHERE geo_target_constant.resource_name IN ({$quoted})";
            $response = $this->searchAll($customerId, $query);
            foreach ($response['results'] ?? [] as $row) {
                $gtc = $row['geoTargetConstant'] ?? $row['geo_target_constant'] ?? [];
                $id = (string)($gtc['id'] ?? '');
                $resourceName = (string)($gtc['resourceName'] ?? $gtc['resource_name'] ?? ($id !== '' ? "geoTargetConstants/{$id}" : ''));
                if ($resourceName === '') {
                    continue;
                }
                $entry = [
                    'id'             => $id,
                    'resource_name'  => $resourceName,
                    'name'           => (string)($gtc['name'] ?? ''),
                    'canonical_name' => (string)($gtc['canonicalName'] ?? $gtc['canonical_name'] ?? ''),
                    'country_code'   => strtoupper((string)($gtc['countryCode'] ?? $gtc['country_code'] ?? '')),
                    'target_type'    => (string)($gtc['targetType'] ?? $gtc['target_type'] ?? ''),
                ];
                $resolved[$resourceName] = $entry;
                if ($id !== '') {
                    $resolved[$id] = $entry;
                }
            }
        }

        return $resolved;
    }

    /**
     * Retrieve Performance Max search term insight categories (campaign_search_term_insight).
     *
     * Note: campaign_search_term_insight does not expose metrics.cost_micros (ADS-07).
     *
     * @param string $customerId
     * @param string $startDate
     * @param string $endDate
     * @param array $metrics
     * @param string $where
     * @return array
     * @throws GuzzleException
     */
    public function getCampaignSearchTermInsights(
        string $customerId,
        string $startDate,
        string $endDate,
        array $metrics = ['metrics.clicks', 'metrics.impressions', 'metrics.conversions', 'metrics.conversions_value'],
        string $where = "",
        ?string $campaignId = null
    ): array {
        $effectiveWhere = trim($where);
        if ($campaignId !== null && trim($campaignId) !== '') {
            $cleanId = preg_replace('/[^0-9]/', '', $campaignId);
            if ($cleanId !== '') {
                $clause = "campaign_search_term_insight.campaign_id = {$cleanId}";
                $effectiveWhere = $effectiveWhere !== '' ? "{$clause} AND ({$effectiveWhere})" : $clause;
            }
        }

        return $this->getMetricsForLevel(
            customerId: $customerId,
            level: 'pmax_search_insight',
            startDate: $startDate,
            endDate: $endDate,
            metrics: $metrics,
            segments: [],
            where: $effectiveWhere
        );
    }

    /**
     * Retrieve Performance Max asset groups (distinct from ad_group).
     *
     * @param string $customerId
     * @param string $fields
     * @param string $where
     * @return array
     * @throws GuzzleException
     */
    public function getAssetGroups(
        string $customerId,
        string $fields = "asset_group.id, asset_group.name, asset_group.status, asset_group.ad_strength, campaign.id",
        string $where = ""
    ): array {
        $query = "SELECT {$fields} FROM asset_group";
        if ($where !== '') {
            $query .= " WHERE {$where}";
        }
        return $this->searchAll($customerId, $query);
    }

    /**
     * Retrieve Performance Max asset group assets (field_type, status, asset metadata).
     * Note: asset_group_asset.performance_label was removed in Google Ads API v26.
     *
     * @param string $customerId
     * @param string $fields
     * @param string $where
     * @return array
     * @throws GuzzleException
     */
    public function getAssetGroupAssets(
        string $customerId,
        string $fields = "asset_group.id, asset_group.name, campaign.id, asset_group_asset.field_type, asset_group_asset.status, asset.id, asset.name, asset.type",
        string $where = ""
    ): array {
        $query = "SELECT {$fields} FROM asset_group_asset";
        if ($where !== '') {
            $query .= " WHERE {$where}";
        }
        return $this->searchAll($customerId, $query);
    }

    /**
     * Retrieve Performance Max asset_group_asset performance metrics segmented by segments.date.
     *
     * @param string $customerId
     * @param string $startDate
     * @param string $endDate
     * @param array $metrics
     * @param string $where
     * @return array
     * @throws GuzzleException
     */
    public function getAssetGroupAssetMetrics(
        string $customerId,
        string $startDate,
        string $endDate,
        array $metrics = ['metrics.impressions', 'metrics.clicks', 'metrics.conversions', 'metrics.conversions_value'],
        string $where = ""
    ): array {
        return $this->getMetricsForLevel(
            customerId: $customerId,
            level: 'pmax_asset',
            startDate: $startDate,
            endDate: $endDate,
            metrics: $metrics,
            segments: ['segments.date'],
            where: $where
        );
    }
}
