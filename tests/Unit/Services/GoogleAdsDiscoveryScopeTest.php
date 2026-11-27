<?php

declare(strict_types=1);

use Anibalealvarezs\GoogleApi\Services\GoogleAds\GoogleAdsApi;
use PHPUnit\Framework\TestCase;

final class GoogleAdsDiscoveryScopeTest extends TestCase
{
    public function test_discovery_can_include_all_descendants_without_changing_default_scope(): void
    {
        $api = $this->getMockBuilder(GoogleAdsApi::class)->disableOriginalConstructor()->onlyMethods(['searchAll'])->getMock();
        $queries = [];
        $api->method('searchAll')->willReturnCallback(static function ($customer, $query) use (&$queries): array {
            $queries[] = $query;
            return ['results' => []];
        });
        $api->getCustomerClients('123');
        $api->getCustomerClients('123', includeDescendants: true);
        self::assertStringContainsString('customer_client.level <= 1', $queries[0]);
        self::assertStringNotContainsString('customer_client.level <= 1', $queries[1]);
    }
}
