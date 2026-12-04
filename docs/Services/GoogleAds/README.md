# Google Ads API (v26)

`Anibalealvarezs\GoogleApi\Services\GoogleAds\GoogleAdsApi` provides GAQL query helpers against Google Ads API **v26** (`https://googleads.googleapis.com/v26/`).

## Supported Resources (`Enums\Resource`)

- `CUSTOMER`, `CAMPAIGN`, `AD_GROUP`, `AD_GROUP_AD`, `SEARCH_TERM_VIEW`
- `PERFORMANCE_MAX_PLACEMENT_VIEW` (`performance_max_placement_view`)
- `GEOGRAPHIC_VIEW` (`geographic_view`), `GEO_TARGET_CONSTANT` (`geo_target_constant`)
- `CAMPAIGN_SEARCH_TERM_INSIGHT` (`campaign_search_term_insight`)
- `ASSET_GROUP` (`asset_group`), `ASSET_GROUP_ASSET` (`asset_group_asset`)
- `CALL_VIEW` (`call_view`)

## Core & Breakdown Query Methods

| Method | GAQL `FROM` | Purpose / Notes |
|---|---|---|
| `getMetrics($customerId, $resource, $startDate, $endDate, $fields, $where = '')` | `$resource` | Low-level GAQL query helper for any supported resource and explicit `$fields` / `$where` clauses. |
| `getMetricsForLevel($customerId, $level, $startDate, $endDate, $metrics = [], $segments = [], ...)` | Per `$level` | Level-based helper (`account`, `campaign`, `ad_group`, `ad`, `search_term`, `pmax_placement`, `geographic`, `pmax_search_insight`, `pmax_asset`) plus optional segments (`segments.ad_network_type`, `segments.hour`). Metric availability is level-dependent: `metrics.phone_calls` and `metrics.phone_impressions` on `account`/`campaign`/`ad_group`; `metrics.search_impression_share` and `metrics.search_rank_lost_impression_share` on `campaign`/`ad_group`; `metrics.search_budget_lost_impression_share` on `campaign` only. |
| `getPerformanceMaxPlacements($customerId, $startDate, $endDate, ...)` | `performance_max_placement_view` | Performance Max placement impressions (`metrics.impressions` only; no spend, clicks, or conversions). |
| `getConversionActionMetrics($customerId, $startDate, $endDate, ...)` | `campaign` | Segmented by `segments.conversion_action_name` and `segments.conversion_action_category`; requests conversion metrics (`metrics.conversions`, `metrics.conversions_value`) only. |
| `getGeographicMetrics($customerId, $startDate, $endDate, ..., $includeRegion = false, $includeCity = false)` | `geographic_view` | Country-level geographic performance (`geographic_view.country_criterion_id`, `geographic_view.location_type`), with opt-in `segments.geo_target_region` and `segments.geo_target_city`. |
| `resolveGeoTargetConstants($customerId, array $resourceNames)` | `geo_target_constant` | Batch resolves `geoTargetConstants/{id}` resource names (in chunks of 100) to canonical name, country code, and target type. |
| `getCampaignSearchTermInsights($customerId, $startDate, $endDate, $metrics = [...], $where = '', $campaignId = null)` | `campaign_search_term_insight` | PMax search term insight categories (`category_label`) with `clicks`, `impressions`, `conversions`, and `conversions_value` (no `cost_micros`). In v26, requires filtering by a single `campaign_search_term_insight.campaign_id` in `WHERE` and omits `segments.date` from `SELECT` (date range is applied in `WHERE`). |
| `getAssetGroups($customerId, ...)` | `asset_group` | Lists Performance Max asset groups (entity metadata, once per account sync). |
| `getAssetGroupAssets($customerId, ...)` | `asset_group_asset` | Lists Performance Max creative assets (`field_type`, `status`, asset metadata) without `segments.date` (`asset_group_asset.performance_label` was removed in v26). |
| `getAssetGroupAssetMetrics($customerId, $startDate, $endDate, ...)` | `asset_group_asset` | Daily performance metrics (`segments.date`, `impressions`, `clicks`, `conversions`, `conversions_value`) per asset group asset (`field_type`, `status`). |

## Testing

```bash
vendor/bin/phpunit tests/Unit/Services/GoogleAdsApiTest.php
```
