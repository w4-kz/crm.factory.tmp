<?php

namespace OneBIt\HalykMarket\Events;

use Bitrix\Main\Loader;
use Bitrix\Main\EventManager;
use OneBit\HalykMarket\Config;
use OneBit\HalykMarket\Services\ClientFetcher;
use OneBit\HalykMarket\Utils\Contact as ContactUtil;

class Crm
{
	private static $skipEvent = false;

	public static function initialize(): void
	{
		$eventManager = EventManager::getInstance();

		$eventManager->addEventHandler(
			'crm',
			'OnBeforeCrmContactAdd',
			[__CLASS__, 'OnBeforeCrmContactAdd']
		);

		$eventManager->addEventHandler(
			'crm',
			'OnAfterCrmContactAdd',
			[__CLASS__, 'OnAfterCrmContactAdd']
		);

        $eventManager->addEventHandler(
			'crm',
			'OnBeforeCrmContactUpdate',
			[__CLASS__, 'OnBeforeCrmContactUpdate']
		);

        $eventManager->addEventHandler(
			'crm',
			'OnAfterCrmContactUpdate',
			[__CLASS__, 'OnAfterCrmContactUpdate']
		);

		$eventManager->addEventHandler(
			'crm',
			'onEntityDetailsTabsInitialized',
			[__CLASS__, 'onEntityDetailsTabsInitialized']
		);
	}

	public static function OnBeforeCrmContactAdd($arFields)
    {
    	if (self::$skipEvent) return;
    }

    public static function OnAfterCrmContactAdd($arFields)
    {
    	if (self::$skipEvent) return;

        static::autoFillFromRequest($arFields);
    }

    public static function OnBeforeCrmContactUpdate(&$arFields)
    {
    	if (self::$skipEvent) return;
    }

    public static function OnAfterCrmContactUpdate($arFields)
    {
        if (self::$skipEvent) return;

        static::autoFillFromRequest($arFields);
    }

    private static function autoFillFromRequest($arFields)
	{
		if ($arFields['ID'])
        {
        	$iinField = ContactUtil::getInnField();
        	$syncField = ContactUtil::getSyncField();

        	if ($iinField && $syncField)
        	{
        		$arContact = ContactUtil::getById($arFields['ID']);

        		$iin = $arContact[$iinField['FIELD_NAME']];
        		$sync = (bool) intval($arContact[$syncField['FIELD_NAME']]);

    			if (!$sync) return;

    			$arClient = [];

    			$phones = ContactUtil::getPhoneList($arContact['ID']);
    			$hasMatchingPhone = false;

    			if ($_COOKIE['debug'] == 'y')
    			{
	    			// var_dump($phones);
	    			// exit();
    			}

    			if ($iin)
    			{
    				$clientFetcher = new ClientFetcher(['filter' => ['iin' => $iin], 'size' => 1, 'limit' => 1, 'page' => 1]);
					if ($client = $clientFetcher->fetch())
					{
						$arClient = $client;

						foreach ($phones as $item)
						{
							if ($item['VALUE'] == $client['phoneNumber'])
								$hasMatchingPhone = true;
						}
					}
    			}

        		if (!$iin || $iin && !$arClient)
        		{
        			foreach ($phones as $key => $item)
        			{
        				if ($key > 4) break;

        				$clientFetcher = new ClientFetcher(['filter' => ['phoneNumber' => str_replace('+', '', $item['VALUE'])], 'size' => 1, 'limit' => 1, 'page' => 1]);
						if ($client = $clientFetcher->fetch())
						{
							$arClient = $client;
							$hasMatchingPhone = true;
						}
        			}
        		}

        		if ($arClient)
        		{
        			self::$skipEvent = true;

					$fields = [
						($iinField['FIELD_NAME']) => $arClient['iin'],
						'NAME' => $arClient['firstName'],
						'SECOND_NAME' => $arClient['middleName'],
						'LAST_NAME' => $arClient['lastName'],
						($syncField['FIELD_NAME']) => false
					];

					if (!$hasMatchingPhone && $arClient['phoneNumber'])
					{
						$ds = new \CCrmFieldMulti;
		                $ds->Add(
		                	[
		                        'ENTITY_ID' => 'CONTACT',
		                        'ELEMENT_ID' => $arContact['ID'],
		                        'VALUE' =>  $arClient['phoneNumber'], 
		                        'TYPE_ID' => 'PHONE', 
		                        'VALUE_TYPE' => 'MOBILE', 
		                        'COMPLEX_ID' => 'PHONE_MOBILE'
		                    ]
		                );
					}

					$contact = new \CCrmContact(false);
					$contactId = $contact->Update($arContact['ID'], $fields);

					self::$skipEvent = false;
        		}
        	}
        }
	}

	public static function onEntityDetailsTabsInitialized(\Bitrix\Main\Event $event)
    {
        $params = $event->getParameters();

		$entityId = $params['entityID'];
		$entityTypeId = $params['entityTypeID'];
		$guid = $params['guid'];
		$tabs = $params['tabs'];

		if (($entityTypeId === \CCrmOwnerType::Contact || $entityTypeId === \CCrmOwnerType::Company) && intval($entityId) > 0)
		{
			$tabs[] = [
                'id' => 'halyk_order_tab',
                'name' => 'Заказы (Halyk Market)',
                'loader' => [
                    'serviceUrl' => '/local/modules/'.Config::MODULE_ID.'/tools/orders_tab.php?' . bitrix_sessid_get() . '&' . http_build_query(['params' => ['ENTITY_ID' => $entityId, 'ENTITY_TYPE_ID' => $entityTypeId]]),
                    'componentData' => [
                        'template' => '',
                        'params' => [
                            'ENTITY_ID' => $entityId,
                            'ENTITY_TYPE_ID' => $entityTypeId,
                        ],
                    ],
                ],
            ];
		}

		return new \Bitrix\Main\EventResult(\Bitrix\Main\EventResult::SUCCESS, [
            'tabs' => $tabs,
        ]);
    }
}
