<?php

declare(strict_types=1);

use Anibalealvarezs\GoogleApi\Services\AnalyticsAdmin\AnalyticsAdminApi;
use PHPUnit\Framework\TestCase;

final class AnalyticsAdminPaginationTest extends TestCase
{
    public function test_properties_include_every_account_summary_page(): void
    {
        $api = $this->getMockBuilder(AnalyticsAdminApi::class)->disableOriginalConstructor()->onlyMethods(['listAccountSummaries'])->getMock();
        $tokens = [];
        $api->method('listAccountSummaries')->willReturnCallback(static function ($token) use (&$tokens): array {
            $tokens[] = $token;
            return $token === null
                ? ['accountSummaries' => [['account' => 'a', 'displayName' => 'A', 'propertySummaries' => [['property' => 'properties/1']]]], 'nextPageToken' => 'next']
                : ['accountSummaries' => [['account' => 'b', 'displayName' => 'B', 'propertySummaries' => [['property' => 'properties/2']]]]];
        });
        self::assertSame(['properties/1', 'properties/2'], array_column($api->getProperties(), 'property'));
        self::assertSame([null, 'next'], $tokens);
    }

    public function test_repeated_page_token_fails_instead_of_returning_partial_data(): void
    {
        $api = $this->getMockBuilder(AnalyticsAdminApi::class)->disableOriginalConstructor()->onlyMethods(['listAccountSummaries'])->getMock();
        $api->method('listAccountSummaries')->willReturn(['accountSummaries' => [], 'nextPageToken' => 'same']);
        $this->expectException(RuntimeException::class);
        $api->getProperties();
    }
}
