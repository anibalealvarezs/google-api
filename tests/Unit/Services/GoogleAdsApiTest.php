<?php

namespace Tests\Unit\Services;

use Anibalealvarezs\GoogleApi\Services\GoogleAds\GoogleAdsApi;
use Exception;
use Faker\Factory as Faker;
use Faker\Generator;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Anibalealvarezs\ApiSkeleton\Classes\Exceptions\ApiRequestException;

class GoogleAdsApiTest extends TestCase
{
    protected Generator $faker;
    protected string $redirectUrl;
    protected string $clientId;
    protected string $clientSecret;
    protected string $refreshToken;
    protected string $userId;
    protected array $scopes;
    protected string $token;
    protected string $developerToken;
    protected string $customerId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->faker = Faker::create();
        $this->redirectUrl = 'https://example.com/callback';
        $this->clientId = $this->faker->uuid;
        $this->clientSecret = $this->faker->uuid;
        $this->refreshToken = $this->faker->uuid;
        $this->userId = $this->faker->userName;
        $this->scopes = ['https://www.googleapis.com/auth/adwords'];
        $this->token = $this->faker->uuid;
        $this->developerToken = 'dev-token-123';
        $this->customerId = '1234567890';
    }

    protected function createMockedGuzzleClient(?array $responses = null, ?MockHandler $mock = null): GuzzleClient
    {
        if ($mock === null) {
            $mock = new MockHandler($responses);
        }
        $handler = HandlerStack::create($mock);
        return new GuzzleClient(['handler' => $handler]);
    }

    /**
     * @throws Exception
     */
    public function testConstructorWithValidParameters(): void
    {
        $client = new GoogleAdsApi(
            redirectUrl: $this->redirectUrl,
            clientId: $this->clientId,
            clientSecret: $this->clientSecret,
            refreshToken: $this->refreshToken,
            userId: $this->userId,
            developerToken: $this->developerToken,
            scopes: $this->scopes,
            token: $this->token
        );

        $this->assertEquals('https://googleads.googleapis.com/v26/', $client->getBaseUrl());
        $this->assertEquals($this->scopes, $client->getScopes());
        $headers = $client->getHeaders();
        $this->assertArrayHasKey('developer-token', $headers);
        $this->assertEquals($this->developerToken, $headers['developer-token']);
    }

    /**
     * @throws Exception
     */
    public function testConstructorWithLoginCustomerId(): void
    {
        $loginCustomerId = '9999999999';
        $client = new GoogleAdsApi(
            redirectUrl: $this->redirectUrl,
            clientId: $this->clientId,
            clientSecret: $this->clientSecret,
            refreshToken: $this->refreshToken,
            userId: $this->userId,
            developerToken: $this->developerToken,
            loginCustomerId: $loginCustomerId,
            scopes: $this->scopes,
            token: $this->token
        );

        $headers = $client->getHeaders();
        $this->assertArrayHasKey('login-customer-id', $headers);
        $this->assertEquals($loginCustomerId, $headers['login-customer-id']);
    }

    public function testConstructorThrowsExceptionWhenDeveloperTokenIsEmpty(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('A Google Ads developer token is required.');

        new GoogleAdsApi(
            redirectUrl: $this->redirectUrl,
            clientId: $this->clientId,
            clientSecret: $this->clientSecret,
            refreshToken: $this->refreshToken,
            userId: $this->userId,
            developerToken: '',
            scopes: $this->scopes,
            token: $this->token
        );
    }


    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testSearchSuccess(): void
    {
        $responseData = [
            'results' => [
                [
                    'campaign' => [
                        'resourceName' => 'customers/123/campaigns/456',
                        'id' => '456',
                    ],
                    'metrics' => [
                        'impressions' => '1000',
                    ]
                ]
            ]
        ];
        $newToken = $this->faker->uuid;
        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => $newToken])), // Token refresh response
            new Response(200, [], json_encode($responseData))
        ]);
        $guzzle = $this->createMockedGuzzleClient(mock: $mock);

        $client = new GoogleAdsApi(
            redirectUrl: $this->redirectUrl,
            clientId: $this->clientId,
            clientSecret: $this->clientSecret,
            refreshToken: $this->refreshToken,
            userId: $this->userId,
            developerToken: $this->developerToken,
            guzzleClient: $guzzle
        );

        $query = "SELECT campaign.id, metrics.impressions FROM campaign WHERE segments.date DURING LAST_7_DAYS";
        $result = $client->search($this->customerId, $query);

        $this->assertEquals($responseData, $result);
        $lastRequest = $mock->getLastRequest();
        $this->assertEquals('POST', $lastRequest->getMethod());
        $this->assertEquals("https://googleads.googleapis.com/v26/customers/{$this->customerId}/googleAds:search", (string)$lastRequest->getUri());
        
        $requestBody = json_decode($lastRequest->getBody()->getContents(), true);
        $this->assertEquals($query, $requestBody['query']);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testSearchAllSuccess(): void
    {
        $response1 = [
            'results' => [['campaign' => ['id' => '1']]],
            'nextPageToken' => 'token1'
        ];
        $response2 = [
            'results' => [['campaign' => ['id' => '2']]]
        ];

        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'abc'])),
            new Response(200, [], json_encode($response1)),
            new Response(200, [], json_encode($response2))
        ]);
        $guzzle = $this->createMockedGuzzleClient(mock: $mock);

        $client = new GoogleAdsApi($this->redirectUrl, $this->clientId, $this->clientSecret, $this->refreshToken, $this->userId, $this->developerToken, guzzleClient: $guzzle);
        $result = $client->searchAll($this->customerId, "SELECT ...");

        $this->assertCount(2, $result['results']);
        $this->assertEquals('1', $result['results'][0]['campaign']['id']);
        $this->assertEquals('2', $result['results'][1]['campaign']['id']);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testSearchAllAndProcessSuccess(): void
    {
        $response1 = ['results' => [['id' => 1]], 'nextPageToken' => 't1'];
        $response2 = ['results' => [['id' => 2]]];

        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'abc'])),
            new Response(200, [], json_encode($response1)),
            new Response(200, [], json_encode($response2))
        ]);
        $guzzle = $this->createMockedGuzzleClient(mock: $mock);

        $client = new GoogleAdsApi($this->redirectUrl, $this->clientId, $this->clientSecret, $this->refreshToken, $this->userId, $this->developerToken, guzzleClient: $guzzle);
        
        $called = 0;
        $client->searchAllAndProcess($this->customerId, "SELECT ...", function($results) use (&$called) {
            $called++;
            $this->assertCount(1, $results);
        });

        $this->assertEquals(2, $called);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testSearchAllAndProcessErrorMidLoop(): void
    {
        $response1 = ['results' => [['id' => 1]], 'nextPageToken' => 't1'];

        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'abc'])),
            new Response(200, [], json_encode($response1)),
            new Response(500, [], 'Internal Server Error'),
        ]);
        $guzzle = $this->createMockedGuzzleClient(mock: $mock);

        $client = new GoogleAdsApi($this->redirectUrl, $this->clientId, $this->clientSecret, $this->refreshToken, $this->userId, $this->developerToken, guzzleClient: $guzzle);

        $this->expectException(ApiRequestException::class);

        $client->searchAllAndProcess($this->customerId, "SELECT ...", function($results) {});
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testGetAccessibleCustomersSuccess(): void
    {
        $responseData = ['resourceNames' => ['customers/1234567890']];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'abc'])),
            new Response(200, [], json_encode($responseData))
        ]);
        $guzzle = $this->createMockedGuzzleClient(mock: $mock);

        $client = new GoogleAdsApi($this->redirectUrl, $this->clientId, $this->clientSecret, $this->refreshToken, $this->userId, $this->developerToken, guzzleClient: $guzzle);
        $result = $client->getAccessibleCustomers();

        $this->assertEquals($responseData, $result);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testGetCustomerClientsSuccess(): void
    {
        $responseData = ['results' => [['customerClient' => ['id' => '0987654321']]]];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'abc'])),
            new Response(200, [], json_encode($responseData))
        ]);
        $guzzle = $this->createMockedGuzzleClient(mock: $mock);

        $client = new GoogleAdsApi($this->redirectUrl, $this->clientId, $this->clientSecret, $this->refreshToken, $this->userId, $this->developerToken, guzzleClient: $guzzle);
        $result = $client->getCustomerClients($this->customerId);

        $this->assertEquals($responseData, $result);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testGetCampaignsSuccess(): void
    {
        $responseData = ['results' => [['campaign' => ['id' => '111']]]];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'abc'])),
            new Response(200, [], json_encode($responseData))
        ]);
        $guzzle = $this->createMockedGuzzleClient(mock: $mock);

        $client = new GoogleAdsApi($this->redirectUrl, $this->clientId, $this->clientSecret, $this->refreshToken, $this->userId, $this->developerToken, guzzleClient: $guzzle);
        $result = $client->getCampaigns($this->customerId);

        $this->assertEquals($responseData, $result);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testGetAdGroupsSuccess(): void
    {
        $responseData = ['results' => [['ad_group' => ['id' => '222']]]];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'abc'])),
            new Response(200, [], json_encode($responseData))
        ]);
        $guzzle = $this->createMockedGuzzleClient(mock: $mock);

        $client = new GoogleAdsApi($this->redirectUrl, $this->clientId, $this->clientSecret, $this->refreshToken, $this->userId, $this->developerToken, guzzleClient: $guzzle);
        $result = $client->getAdGroups($this->customerId);

        $this->assertEquals($responseData, $result);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testGetAdsSuccess(): void
    {
        $responseData = ['results' => [['ad_group_ad' => ['ad' => ['id' => '333']]]]];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'abc'])),
            new Response(200, [], json_encode($responseData))
        ]);
        $guzzle = $this->createMockedGuzzleClient(mock: $mock);

        $client = new GoogleAdsApi($this->redirectUrl, $this->clientId, $this->clientSecret, $this->refreshToken, $this->userId, $this->developerToken, guzzleClient: $guzzle);
        $result = $client->getAds($this->customerId);

        $this->assertEquals($responseData, $result);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testGetMetricsSuccess(): void
    {
        $responseData = ['results' => [['metrics' => ['impressions' => '100']]]];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'abc'])),
            new Response(200, [], json_encode($responseData))
        ]);
        $guzzle = $this->createMockedGuzzleClient(mock: $mock);

        $client = new GoogleAdsApi($this->redirectUrl, $this->clientId, $this->clientSecret, $this->refreshToken, $this->userId, $this->developerToken, guzzleClient: $guzzle);
        $result = $client->getMetrics($this->customerId, 'campaign', '2025-01-01', '2025-01-31', 'campaign.id, metrics.impressions');

        $this->assertEquals($responseData, $result);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testGetPerformanceMaxPlacementsBuildsExpectedGaql(): void
    {
        $responseData = [
            'results' => [
                [
                    'campaign' => ['id' => '999', 'name' => 'PMax Main'],
                    'performanceMaxPlacementView' => [
                        'displayName' => 'YouTube',
                        'placement' => 'youtube.com',
                        'placementType' => 'YOUTUBE_VIDEO',
                        'targetUrl' => 'https://youtube.com',
                    ],
                    'segments' => ['date' => '2026-11-01'],
                    'metrics' => ['impressions' => '420'],
                ],
            ],
        ];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'abc'])),
            new Response(200, [], json_encode($responseData)),
        ]);
        $guzzle = $this->createMockedGuzzleClient(mock: $mock);

        $client = new GoogleAdsApi($this->redirectUrl, $this->clientId, $this->clientSecret, $this->refreshToken, $this->userId, $this->developerToken, guzzleClient: $guzzle);
        $result = $client->getPerformanceMaxPlacements($this->customerId, '2026-11-01', '2026-11-07');

        $this->assertEquals($responseData, $result);
        $payload = json_decode((string)$mock->getLastRequest()->getBody(), true);
        $query = $payload['query'] ?? '';
        $this->assertStringContainsString('FROM performance_max_placement_view', $query);
        $this->assertStringContainsString('performance_max_placement_view.placement', $query);
        $this->assertStringContainsString('performance_max_placement_view.placement_type', $query);
        $this->assertStringContainsString('performance_max_placement_view.display_name', $query);
        $this->assertStringContainsString('performance_max_placement_view.target_url', $query);
        $this->assertStringContainsString('metrics.impressions', $query);
        $this->assertStringContainsString("segments.date >= '2026-11-01' AND segments.date <= '2026-11-07'", $query);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testGetMetricsForLevelSupportsAdNetworkTypeAndHourSegments(): void
    {
        $responseData = ['results' => []];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'abc'])),
            new Response(200, [], json_encode($responseData)),
            new Response(200, [], json_encode($responseData)),
        ]);
        $guzzle = $this->createMockedGuzzleClient(mock: $mock);

        $client = new GoogleAdsApi($this->redirectUrl, $this->clientId, $this->clientSecret, $this->refreshToken, $this->userId, $this->developerToken, guzzleClient: $guzzle);

        $client->getMetricsForLevel(
            customerId: $this->customerId,
            level: 'campaign',
            startDate: '2026-11-01',
            endDate: '2026-11-02',
            metrics: ['metrics.cost_micros', 'metrics.clicks'],
            segments: ['segments.date', 'segments.device', 'segments.ad_network_type'],
            where: "campaign.advertising_channel_type = 'PERFORMANCE_MAX'"
        );
        $pmaxQuery = json_decode((string)$mock->getLastRequest()->getBody(), true)['query'] ?? '';
        $this->assertStringContainsString('segments.ad_network_type', $pmaxQuery);
        $this->assertStringContainsString("campaign.advertising_channel_type = 'PERFORMANCE_MAX'", $pmaxQuery);

        $client->getMetricsForLevel(
            customerId: $this->customerId,
            level: 'campaign',
            startDate: '2026-11-01',
            endDate: '2026-11-02',
            metrics: ['metrics.cost_micros'],
            segments: ['segments.date', 'segments.hour']
        );
        $hourQuery = json_decode((string)$mock->getLastRequest()->getBody(), true)['query'] ?? '';
        $this->assertStringContainsString('segments.hour', $hourQuery);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testGetConversionActionMetricsBuildsExpectedGaql(): void
    {
        $responseData = [
            'results' => [
                [
                    'campaign' => ['id' => '999', 'advertisingChannelType' => 'PERFORMANCE_MAX'],
                    'segments' => [
                        'date' => '2026-11-01',
                        'conversionActionName' => 'Phone Call Lead',
                        'conversionActionCategory' => 'PHONE_CALL_LEAD',
                    ],
                    'metrics' => ['conversions' => '4', 'conversionsValue' => '200'],
                ],
            ],
        ];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'abc'])),
            new Response(200, [], json_encode($responseData)),
        ]);
        $guzzle = $this->createMockedGuzzleClient(mock: $mock);

        $client = new GoogleAdsApi($this->redirectUrl, $this->clientId, $this->clientSecret, $this->refreshToken, $this->userId, $this->developerToken, guzzleClient: $guzzle);
        $result = $client->getConversionActionMetrics($this->customerId, '2026-11-01', '2026-11-07');

        $this->assertEquals($responseData, $result);
        $query = json_decode((string)$mock->getLastRequest()->getBody(), true)['query'] ?? '';
        $this->assertStringContainsString('FROM campaign', $query);
        $this->assertStringContainsString('segments.conversion_action_name', $query);
        $this->assertStringContainsString('segments.conversion_action_category', $query);
        $this->assertStringContainsString('metrics.conversions', $query);
        $this->assertStringContainsString('metrics.conversions_value', $query);
        $this->assertStringNotContainsString('metrics.cost_micros', $query);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testGetGeographicMetricsAndResolveGeoTargetConstants(): void
    {
        $geoMetricsResponse = [
            'results' => [
                [
                    'campaign' => ['id' => '999', 'name' => 'PMax'],
                    'geographicView' => ['countryCriterionId' => '2840', 'locationType' => 'LOCATION_OF_PRESENCE'],
                    'segments' => ['date' => '2026-11-01'],
                    'metrics' => ['costMicros' => '2000000', 'clicks' => '10'],
                ],
            ],
        ];
        $gtcResponse = [
            'results' => [
                [
                    'geoTargetConstant' => [
                        'id' => '2840',
                        'resourceName' => 'geoTargetConstants/2840',
                        'name' => 'United States',
                        'canonicalName' => 'United States',
                        'countryCode' => 'US',
                        'targetType' => 'Country',
                    ],
                ],
            ],
        ];
        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'abc'])),
            new Response(200, [], json_encode($geoMetricsResponse)),
            new Response(200, [], json_encode($gtcResponse)),
        ]);
        $guzzle = $this->createMockedGuzzleClient(mock: $mock);

        $client = new GoogleAdsApi($this->redirectUrl, $this->clientId, $this->clientSecret, $this->refreshToken, $this->userId, $this->developerToken, guzzleClient: $guzzle);

        $geoResult = $client->getGeographicMetrics($this->customerId, '2026-11-01', '2026-11-07', includeRegion: true);
        $this->assertEquals($geoMetricsResponse, $geoResult);

        $resolved = $client->resolveGeoTargetConstants($this->customerId, ['2840', 'geoTargetConstants/2840']);
        $this->assertSame('US', $resolved['2840']['country_code'] ?? null);
        $this->assertSame('United States', $resolved['geoTargetConstants/2840']['name'] ?? null);

        $gtcQuery = json_decode((string)$mock->getLastRequest()->getBody(), true)['query'] ?? '';
        $this->assertStringContainsString('FROM geo_target_constant', $gtcQuery);
        $this->assertStringContainsString("geoTargetConstants/2840", $gtcQuery);
    }

    /**
     * @throws GuzzleException
     * @throws Exception
     */
    public function testGetCampaignSearchTermInsightsAssetGroupsAndAssets(): void
    {
        $insightRes = ['results' => [['campaign' => ['id' => '999'], 'campaignSearchTermInsight' => ['id' => '1', 'categoryLabel' => 'running shoes']]]];
        $agRes = ['results' => [['campaign' => ['id' => '999'], 'assetGroup' => ['id' => '501', 'name' => 'Shoes AG', 'status' => 'ENABLED']]]];
        $agaRes = ['results' => [['campaign' => ['id' => '999'], 'assetGroup' => ['id' => '501'], 'assetGroupAsset' => ['fieldType' => 'HEADLINE', 'performanceLabel' => 'BEST'], 'asset' => ['id' => '801', 'name' => 'Best Shoes']]]];
        $agaMetricsRes = ['results' => [['campaign' => ['id' => '999'], 'assetGroup' => ['id' => '501'], 'assetGroupAsset' => ['fieldType' => 'HEADLINE', 'performanceLabel' => 'BEST'], 'asset' => ['id' => '801'], 'segments' => ['date' => '2026-11-01'], 'metrics' => ['impressions' => '500', 'clicks' => '20']]]];

        $mock = new MockHandler([
            new Response(200, [], json_encode(['access_token' => 'abc'])),
            new Response(200, [], json_encode($insightRes)),
            new Response(200, [], json_encode($agRes)),
            new Response(200, [], json_encode($agaRes)),
            new Response(200, [], json_encode($agaMetricsRes)),
        ]);
        $guzzle = $this->createMockedGuzzleClient(mock: $mock);
        $client = new GoogleAdsApi($this->redirectUrl, $this->clientId, $this->clientSecret, $this->refreshToken, $this->userId, $this->developerToken, guzzleClient: $guzzle);

        $this->assertEquals($insightRes, $client->getCampaignSearchTermInsights($this->customerId, '2026-11-01', '2026-11-07'));
        $q1 = json_decode((string)$mock->getLastRequest()->getBody(), true)['query'] ?? '';
        $this->assertStringContainsString('FROM campaign_search_term_insight', $q1);
        $this->assertStringNotContainsString('metrics.cost_micros', $q1);

        $this->assertEquals($agRes, $client->getAssetGroups($this->customerId));
        $q2 = json_decode((string)$mock->getLastRequest()->getBody(), true)['query'] ?? '';
        $this->assertStringContainsString('FROM asset_group', $q2);

        $this->assertEquals($agaRes, $client->getAssetGroupAssets($this->customerId));
        $q3 = json_decode((string)$mock->getLastRequest()->getBody(), true)['query'] ?? '';
        $this->assertStringContainsString('FROM asset_group_asset', $q3);

        $this->assertEquals($agaMetricsRes, $client->getAssetGroupAssetMetrics($this->customerId, '2026-11-01', '2026-11-07'));
        $q4 = json_decode((string)$mock->getLastRequest()->getBody(), true)['query'] ?? '';
        $this->assertStringContainsString('FROM asset_group_asset', $q4);
        $this->assertStringContainsString('segments.date', $q4);
        $this->assertStringContainsString('metrics.impressions', $q4);
        $this->assertStringContainsString("segments.date >= '2026-11-01' AND segments.date <= '2026-11-07'", $q4);
    }
}
