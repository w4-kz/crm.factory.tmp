<?php

namespace OneBIt\HalykMarket\Events;

use Bitrix\Main\Loader;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\EventManager;
use Bitrix\Main\Web\Json;
use Bitrix\Main\Page\Asset;
use OneBit\HalykMarket\Config;

class Main
{
	public static function initialize(): void
	{
		$eventManager = EventManager::getInstance();

		$eventManager->addEventHandler(
			'main',
			'onProlog',
			[__CLASS__, 'registerInterface']
		);
	}

	public static function registerInterface()
    {
    	global $APPLICATION;

    	$messages = Loc::loadLanguageFile(__FILE__);

    	\CJSCore::Init(array("jquery"));

    	// if ($_COOKIE['debug'] == 'y')
    	// {
    	// 	EventManager::getInstance()->addEventHandler(
		// 	    'imconnector',
		// 	    'OnImConnectorBuildList',
		// 	    function () {
		// 	        return [
		// 		        //ID коннектора
		// 		        'ID' => 'custom_connector',
		// 		        //Имя коннектора
		// 		        'NAME' => 'Кастомный коннектор',
		// 		        //Описание иконки
		// 		        'ICON' => array(
		// 		           'DATA_IMAGE' => 'data:image/svg+xml;charset=US-ASCII,%3Csvg%20version%3D%221.1%22%20id%3D%22Layer_1%22%20xmlns%3D%22http%3A//www.w3.org/2000/svg%22%20x%3D%220px%22%20y%3D%220px%22%0A%09%20viewBox%3D%220%200%2070%2071%22%20style%3D%22enable-background%3Anew%200%200%2070%2071%3B%22%20xml%3Aspace%3D%22preserve%22%3E%0A%3Cpath%20fill%3D%22%230C99BA%22%20class%3D%22st0%22%20d%3D%22M34.7%2C64c-11.6%2C0-22-7.1-26.3-17.8C4%2C35.4%2C6.4%2C23%2C14.5%2C14.7c8.1-8.2%2C20.4-10.7%2C31-6.2%0A%09c12.5%2C5.4%2C19.6%2C18.8%2C17%2C32.2C60%2C54%2C48.3%2C63.8%2C34.7%2C64L34.7%2C64z%20M27.8%2C29c0.8-0.9%2C0.8-2.3%2C0-3.2l-1-1.2h19.3c1-0.1%2C1.7-0.9%2C1.7-1.8%0A%09v-0.9c0-1-0.7-1.8-1.7-1.8H26.8l1.1-1.2c0.8-0.9%2C0.8-2.3%2C0-3.2c-0.4-0.4-0.9-0.7-1.5-0.7s-1.1%2C0.2-1.5%2C0.7l-4.6%2C5.1%0A%09c-0.8%2C0.9-0.8%2C2.3%2C0%2C3.2l4.6%2C5.1c0.4%2C0.4%2C0.9%2C0.7%2C1.5%2C0.7C26.9%2C29.6%2C27.4%2C29.4%2C27.8%2C29L27.8%2C29z%20M44%2C41c-0.5-0.6-1.3-0.8-2-0.6%0A%09c-0.7%2C0.2-1.3%2C0.9-1.5%2C1.6c-0.2%2C0.8%2C0%2C1.6%2C0.5%2C2.2l1%2C1.2H22.8c-1%2C0.1-1.7%2C0.9-1.7%2C1.8v0.9c0%2C1%2C0.7%2C1.8%2C1.7%2C1.8h19.3l-1%2C1.2%0A%09c-0.5%2C0.6-0.7%2C1.4-0.5%2C2.2c0.2%2C0.8%2C0.7%2C1.4%2C1.5%2C1.6c0.7%2C0.2%2C1.5%2C0%2C2-0.6l4.6-5.1c0.8-0.9%2C0.8-2.3%2C0-3.2L44%2C41z%20M23.5%2C32.8%0A%09c-1%2C0.1-1.7%2C0.9-1.7%2C1.8v0.9c0%2C1%2C0.7%2C1.8%2C1.7%2C1.8h23.4c1-0.1%2C1.7-0.9%2C1.7-1.8v-0.9c0-1-0.7-1.8-1.7-1.9L23.5%2C32.8L23.5%2C32.8z%22/%3E%0A%3C/svg%3E%0A',
		// 		           'COLOR' => '#1900ff',
		// 		           //Возможно
		// 		           'SIZE' => '90%',
		// 		           'POSITION' => 'center'
		// 		        ),
		// 		        'ICON_DISABLED' => array(
		// 		           'DATA_IMAGE' => 'data:image/svg+xml;charset=US-ASCII,%3Csvg%20version%3D%221.1%22%20id%3D%22Layer_1%22%20xmlns%3D%22http%3A//www.w3.org/2000/svg%22%20x%3D%220px%22%20y%3D%220px%22%0A%09%20viewBox%3D%220%200%2070%2071%22%20style%3D%22enable-background%3Anew%200%200%2070%2071%3B%22%20xml%3Aspace%3D%22preserve%22%3E%0A%3Cpath%20fill%3D%22%235c6470%22%20class%3D%22st0%22%20d%3D%22M34.7%2C64c-11.6%2C0-22-7.1-26.3-17.8C4%2C35.4%2C6.4%2C23%2C14.5%2C14.7c8.1-8.2%2C20.4-10.7%2C31-6.2%0A%09c12.5%2C5.4%2C19.6%2C18.8%2C17%2C32.2C60%2C54%2C48.3%2C63.8%2C34.7%2C64L34.7%2C64z%20M27.8%2C29c0.8-0.9%2C0.8-2.3%2C0-3.2l-1-1.2h19.3c1-0.1%2C1.7-0.9%2C1.7-1.8%0A%09v-0.9c0-1-0.7-1.8-1.7-1.8H26.8l1.1-1.2c0.8-0.9%2C0.8-2.3%2C0-3.2c-0.4-0.4-0.9-0.7-1.5-0.7s-1.1%2C0.2-1.5%2C0.7l-4.6%2C5.1%0A%09c-0.8%2C0.9-0.8%2C2.3%2C0%2C3.2l4.6%2C5.1c0.4%2C0.4%2C0.9%2C0.7%2C1.5%2C0.7C26.9%2C29.6%2C27.4%2C29.4%2C27.8%2C29L27.8%2C29z%20M44%2C41c-0.5-0.6-1.3-0.8-2-0.6%0A%09c-0.7%2C0.2-1.3%2C0.9-1.5%2C1.6c-0.2%2C0.8%2C0%2C1.6%2C0.5%2C2.2l1%2C1.2H22.8c-1%2C0.1-1.7%2C0.9-1.7%2C1.8v0.9c0%2C1%2C0.7%2C1.8%2C1.7%2C1.8h19.3l-1%2C1.2%0A%09c-0.5%2C0.6-0.7%2C1.4-0.5%2C2.2c0.2%2C0.8%2C0.7%2C1.4%2C1.5%2C1.6c0.7%2C0.2%2C1.5%2C0%2C2-0.6l4.6-5.1c0.8-0.9%2C0.8-2.3%2C0-3.2L44%2C41z%20M23.5%2C32.8%0A%09c-1%2C0.1-1.7%2C0.9-1.7%2C1.8v0.9c0%2C1%2C0.7%2C1.8%2C1.7%2C1.8h23.4c1-0.1%2C1.7-0.9%2C1.7-1.8v-0.9c0-1-0.7-1.8-1.7-1.9L23.5%2C32.8L23.5%2C32.8z%22/%3E%0A%3C/svg%3E%0A',
		// 		           //'COLOR' => '#1900ff',
		// 		           //Возможно
		// 		           'SIZE' => '90%',
		// 		           'POSITION' => 'center'
		// 		        ),
		// 		        //ID компонент
		// 		        'COMPONENT' => 'bitrix:imconnector.baseconnector',
		// 		        //Можно ли удалять пришедшие сообщения
		// 		        'DEL_EXTERNAL_MESSAGES' => true,
		// 		        //Может ли оператор редактировать свои сообщения
		// 		        'EDIT_INTERNAL_MESSAGES' => true,
		// 		        //Может ли оператор удалять свои сообщения
		// 		        'DEL_INTERNAL_MESSAGES' => true,
		// 		        //Можно ли использовать канал для рассылки?
		// 		        'NEWSLETTER' => true,
		// 		        //Можно ли отправлять системные сообщения в канал?
		// 		        'NEED_SYSTEM_MESSAGES' => true,
		// 		        //Стоит ли отправлять в канал подпись в самом тексте сообщения?
		// 		        'NEED_SIGNATURE' => true,
		// 		        //Является ли чат групповым?
		// 		        'CHAT_GROUP' => false,
		// 		    ];
		// 	    }
		// 	);
    	// }

        $assetManager = Asset::getInstance();

        $engine = new \CComponentEngine();
        $page = $engine->guessComponentPath(
            '/',
            [
                'crm_contact_detail' => 'crm/contact/details/#entityId#/',
                'crm_company_detail' => 'crm/company/details/#entityId#/',
                'crm_deal_detail' => 'crm/#entity_type#/details/#entity_id#/',
                'crm_deal_kanban' => 'crm/deal/kanban/category/#categoryId#/',
                'crm_deal_kanban_common' => 'crm/deal/kanban/',
                'crm_deal_list_common' => 'crm/deal/',
                'crm_deal_list' => 'crm/deal/list/',
                'crm_deal_list_category' => 'crm/deal/category/#categoryId#/',
                'crm_deal_activity' => 'crm/deal/activity/category/#categoryId#/',
                'crm_deal_calendar' => 'crm/deal/calendar/category/#categoryId#/',
                'crm_type_kanban' => 'crm/type/#typeId#/kanban/category/#categoryId#/',
                'crm_type_list' => 'crm/type/#typeId#/list/category/#categoryId#/',
                'crm_contact_list' => 'crm/contact/list/',
            ],
            $variables
        );

        $assetManager->addCss('/local/modules/'.Config::MODULE_ID.'/assets/css/common.css?' . time());

        if (in_array($page, ['crm_contact_detail', 'crm_company_detail', 'crm_deal_detail']) && Loader::includeModule('crm'))
        {
        	$entityTypeId = null;

        	$userFields = [];

        	$nestedSelectFields = [];
        	$nestedSelectEnums = [];
	        $nestedSelectEnumIds = [];

	        // if ($_GET['debug'] == 'y')
	        // {
	        	$res = \CUserTypeEntity::GetList(['SORT' => 'ASC'], ['ENTITY_ID' => 'CRM_DEAL', 'LANG' => LANGUAGE_ID, 'USER_TYPE_ID' => 'enumeration', 'MYLTIPLE' => 'N']);
	            while ($field = $res->fetch())
	            {
	            	if ($field['XML_ID'] && substr($field['XML_ID'], -4) === '_NST')
	            	{
			            $nestedSelectFields[$field['FIELD_NAME']] = $field['ID'];
	            	}
	            }

	            $userFieldEnum = new \CUserFieldEnum;

	            foreach ($nestedSelectFields as $fieldName => $fieldId)
	            {
	            	$res = $userFieldEnum->getList(['sort' => 'asc', 'id' => 'asc'], ['USER_FIELD_ID' => $fieldId]);
		            while ($item = $res->fetch())
		            {
		                $nestedSelectEnums[$fieldName][$item['XML_ID'] ?? $item['ID']] = $item['VALUE'];
		                $nestedSelectEnumIds[$fieldName][$item['XML_ID']] = $item['ID'];
		            }
	            }
	        // }

        	if ($page == 'crm_contact_detail')
        	{
        		$entityTypeId = \CCrmOwnerType::Contact;

        		$res = \CUserTypeEntity::GetList(['SORT' => 'ASC'], ['ENTITY_ID' => 'CRM_CONTACT', '!=XML_ID' => false, 'LANG' => LANGUAGE_ID]);
	        	while ($field = $res->fetch())
	        	{
	        		$userFields[$field['XML_ID']] = $field;
	        	}
        	}
        	else if ($page == 'crm_company_detail')
        	{
        		$entityTypeId = \CCrmOwnerType::Company;

        		$res = \CUserTypeEntity::GetList(['SORT' => 'ASC'], ['ENTITY_ID' => 'CRM_COMPANY', '!=XML_ID' => false, 'LANG' => LANGUAGE_ID]);
	        	while ($field = $res->fetch())
	        	{
	        		$userFields[$field['XML_ID']] = $field;
	        	}
        	}

        	$parameters = [
        		'assetsPath' => '/local/modules/'.Config::MODULE_ID.'/assets',
	           	'entityId' => (int) $variables['entityId'],
	           	'entityTypeId' => (int) $entityTypeId,
	           	'fields' => $userFields,
	           	'nestedSelectFields' => array_keys($nestedSelectFields),
                'nestedSelectEnums' => $nestedSelectEnums,
                'nestedSelectEnumIds' => $nestedSelectEnumIds,
	        ];

	        $parameters = Json::encode(
	            $parameters,
	            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
	        );

	        $assetManager->addString('
                <script type="text/javascript" src="/local/modules/'.Config::MODULE_ID.'/js/crm/entity_details.js?'.time().'"></script>
                <script>
                    BX.ready(function () {
                        new BX.OneBIt.HalykMarket.EntityDetails(' . $parameters . ');
                    });
                </script>
            ');
        }



        if (in_array($page, ['crm_deal_kanban', 'crm_deal_kanban_common', 'crm_deal_list_common', 'crm_deal_list', 'crm_deal_list_category', 'crm_deal_activity', 'crm_deal_calendar', 'crm_type_kanban', 'crm_type_list', 'crm_contact_list']) && Loader::includeModule('crm'))
        {
        	if ($variables['typeId'])
        	{
        		$type = \Bitrix\Crm\Service\Container::getInstance()->getTypeByEntityTypeId($variables['typeId']);

	            if ($type && $type instanceof \Bitrix\Crm\Model\Dynamic\Type)
	            {
	                $factory = \Bitrix\Crm\Service\Container::getInstance()->getFactory($type->getEntityTypeId());

	                if (mb_strtolower($factory->getEntityDescription()) !== 'тикеты') return;
	            }
        	}
        	
    		$messages = array_merge($messages, Loc::loadLanguageFile($_SERVER['DOCUMENT_ROOT'] . '/local/modules/'.Config::MODULE_ID.'/tools/ajax_find_contact.php'));

    		$APPLICATION->AddViewContent('below_pagetitle', '<div class="ui-btn ui-btn-light-border ui-btn-no-caps ui-btn-themes ui-btn-round crm-client-find-btn" id="crm_client_find_popup">'.Loc::getMessage('ONEBIT_HALYKMARKET_EVENTS_MAIN_FIND_CLIENT_BTN').'</div>', 100000);

    		$parameters = [
        		'assetsPath' => '/local/modules/'.Config::MODULE_ID.'/assets',
        		'ajaxPath' => '/local/modules/'.Config::MODULE_ID.'/tools/ajax_find_contact.php',
	        ];

	        $parameters = Json::encode(
	            $parameters,
	            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
	        );

	        $assetManager->addString('
                <script type="text/javascript" src="/local/modules/'.Config::MODULE_ID.'/js/crm/find_contact.js?'.time().'"></script>
                <script>
                    BX.ready(function () {
                    	BX.message(' . \CUtil::PhpToJSObject($messages). ');
                        new BX.OneBIt.HalykMarket.FindContact(' . $parameters . ');
                    });
                </script>
            ');
        }
    }
}
