<?php

namespace Hfs\External\HalykMarket\Event;

use Hfs\External\HalykMarket\Rest\BaseRest;

class Rest
{
    /**
     * Register event
     *
     */
    public static function init()
    {
        AddEventHandler('rest', 'OnRestServiceBuildDescription', [BaseRest::class, 'HalykMarketRest']);
    }
}