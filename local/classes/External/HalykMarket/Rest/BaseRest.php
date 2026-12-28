<?php

namespace Hfs\External\HalykMarket\Rest;

class BaseRest extends \IRestService
{
    public static function HalykMarketRest(): array
    {
        return [
            'halyk_market' => [
                'halyk_market.add.deal' => [
                    'callback' => [\Hfs\External\HalykMarket\Rest\Api\AddDeal::class, 'addDeal'],
                    'options' => [],
                ],
            ],
        ];
    }
}