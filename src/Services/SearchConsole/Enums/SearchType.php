<?php

namespace Anibalealvarezs\GoogleApi\Services\SearchConsole\Enums;

enum SearchType: string
{
    case WEB = 'web';
    case WEB_MULTIMODAL = 'webMultimodal';
    case IMAGE = 'image';
    case VIDEO = 'video';
    case NEWS = 'news';
    case DISCOVER = 'discover';
    case GOOGLE_NEWS = 'googleNews';
}
