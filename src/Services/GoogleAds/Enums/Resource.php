<?php

namespace Anibalealvarezs\GoogleApi\Services\GoogleAds\Enums;

enum Resource: string
{
    case CUSTOMER = 'customer';
    case CAMPAIGN = 'campaign';
    case AD_GROUP = 'ad_group';
    case AD_GROUP_AD = 'ad_group_ad';
    case KEYWORD_VIEW = 'keyword_view';
    case SEARCH_TERM_VIEW = 'search_term_view';
    case SHOPPING_PRODUCT = 'shopping_product';
    case PERFORMANCE_MAX_PLACEMENT_VIEW = 'performance_max_placement_view';
    case GEOGRAPHIC_VIEW = 'geographic_view';
    case GEO_TARGET_CONSTANT = 'geo_target_constant';
    case CAMPAIGN_SEARCH_TERM_INSIGHT = 'campaign_search_term_insight';
    case ASSET_GROUP = 'asset_group';
    case ASSET_GROUP_ASSET = 'asset_group_asset';
    case CALL_VIEW = 'call_view';
}
