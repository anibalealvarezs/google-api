<?php

namespace Anibalealvarezs\GoogleApi\Services\AnalyticsAdmin;

use Anibalealvarezs\GoogleApi\Google\GoogleApi;
use Anibalealvarezs\GoogleApi\Google\Helpers\Helpers;
use Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

class AnalyticsAdminApi extends GoogleApi
{
    /**
     * @param string $redirectUrl
     * @param string $clientId
     * @param string $clientSecret
     * @param string $refreshToken
     * @param string $userId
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
        string|array $scopes = [],
        string $token = "",
        ?Client $guzzleClient = null,
        string $tokenPath = "",
        string $tokenIdentifier = "",
        ?\Psr\Log\LoggerInterface $logger = null,
        mixed $tokenRefresherCallback = null
    ) {
        parent::__construct(
            baseUrl: "https://analyticsadmin.googleapis.com/v1beta/",
            redirectUrl: $redirectUrl,
            clientId: $clientId,
            clientSecret: $clientSecret,
            refreshToken: $refreshToken,
            userId: $userId,
            scopes: Helpers::parseScopes($scopes, ["https://www.googleapis.com/auth/analytics.readonly"]),
            token: $token,
            guzzleClient: $guzzleClient,
            tokenPath: $tokenPath,
            tokenIdentifier: $tokenIdentifier,
            logger: $logger,
            tokenRefresherCallback: $tokenRefresherCallback,
        );
    }

    /**
     * Lists all AccountSummaries which includes the accounts and their properties.
     *
     * @return array
     * @throws GuzzleException
     * @link https://developers.google.com/analytics/devguides/config/admin/v1/rest/v1beta/accountSummaries/list
     */
    public function listAccountSummaries(?string $pageToken = null): array
    {
        $response = $this->performRequest(
            method: "GET",
            endpoint: "accountSummaries",
            query: $pageToken !== null ? ['pageToken' => $pageToken] : []
        );
        return json_decode($response->getBody()->getContents(), true);
    }

    /**
     * Helper to get a flat list of properties accessible to the user.
     *
     * @return array
     * @throws GuzzleException
     */
    public function getProperties(): array
    {
        $properties = [];
        $token = null;
        $seenTokens = [];
        do {
            $summaries = $this->listAccountSummaries($token);
            if (isset($summaries['accountSummaries']) && !is_array($summaries['accountSummaries'])) {
                throw new \RuntimeException('Property discovery returned an incomplete account list.');
            }
            foreach ($summaries['accountSummaries'] ?? [] as $accountSummary) {
                if (!is_array($accountSummary) || (isset($accountSummary['propertySummaries']) && !is_array($accountSummary['propertySummaries']))) {
                    throw new \RuntimeException('Property discovery returned an incomplete account.');
                }
                foreach ($accountSummary['propertySummaries'] ?? [] as $propertySummary) {
                    if (!is_array($propertySummary) || empty($propertySummary['property'])) {
                        throw new \RuntimeException('Property discovery returned an incomplete property.');
                    }
                    $propertySummary['account'] = $accountSummary['account'] ?? null;
                    $propertySummary['accountDisplayName'] = $accountSummary['displayName'] ?? null;
                    $properties[] = $propertySummary;
                }
            }
            $token = $summaries['nextPageToken'] ?? null;
            if ($token !== null && $token !== '') {
                if (!is_string($token) || isset($seenTokens[$token])) {
                    throw new \RuntimeException('Property discovery pagination did not advance.');
                }
                $seenTokens[$token] = true;
            }
        } while ($token !== null && $token !== '');
        
        return $properties;
    }

    /**
     * Lists data streams for a specific property.
     *
     * @param string $propertyId The property ID (e.g., '123456789' or 'properties/123456789')
     * @return array
     * @throws GuzzleException
     * @link https://developers.google.com/analytics/devguides/config/admin/v1/rest/v1beta/properties.dataStreams/list
     */
    public function getDataStreams(string $propertyId): array
    {
        $propertyName = str_starts_with($propertyId, 'properties/') ? $propertyId : "properties/$propertyId";
        
        $response = $this->performRequest(
            method: "GET",
            endpoint: "$propertyName/dataStreams"
        );
        
        $data = json_decode($response->getBody()->getContents(), true);
        return $data['dataStreams'] ?? [];
    }
}
