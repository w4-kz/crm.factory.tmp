<?php

namespace Hfs\Customization;
use Bitrix\Main\ArgumentException;
use Bitrix\Main\ObjectPropertyException;
use Bitrix\Main\Page\Asset;
use Bitrix\Main\SystemException;
use Bitrix\Main\Loader;
use Bitrix\Crm\Service\Container;

class Tickets
{
    const TICKET_ENTITY_TYPE_ID = 1050;
    private static null|bool $isDev = null;
    private static null|bool $isTicketUser = null;
    private static null|bool $isCrmStages = null;

    public static function Init(): void
    {
        global $USER;
        if (!$USER->IsAuthorized())
            return; // Иначе ошибка в форме авторизации

        #todo: uncomment return
        if(self::isDev()) { // не применяем для разаботчиков
            #todo: добавить возможность тестирования под админами
            return;
        }

        $isHfsCrmStages = self::isHfsCrmStages();
        # Общий Custom применяется на всех страницах портала
        $arJsConfig = [
            'HfsCustomizationTickets' => [
                'js' => '/local/classes/Customization/js/Tickets.js',
                'rel' => ['jquery', 'ajax']
            ]
        ];
        foreach ($arJsConfig as $ext => $arExt) {
            \CJSCore::RegisterExt($ext, $arExt);
        }
        \CJSCore::Init(["HfsCustomizationTickets"]);

        # Custom для crm раздела
        if((self::isTicketUser() || $USER->IsAdmin()) && self::checkCrmPage()){
            $arJsConfig['HfsCustomizationCrmPage'] = [
                'css' => '/local/classes/Customization/css/CrmPage.css',
            ];
            foreach ($arJsConfig as $ext => $arExt) {
                \CJSCore::RegisterExt($ext, $arExt);
            }
            \CJSCore::Init(["HfsCustomizationCrmPage"]);
        }

        # Custom для Тикет юзеров
        if(self::checkTicketUser()){
            $arJsConfig['HfsCustomizationTicketUser'] = [
                'css' => '/local/classes/Customization/css/TicketUser.css',
            ];
            foreach ($arJsConfig as $ext => $arExt) {
                \CJSCore::RegisterExt($ext, $arExt);
            }
            \CJSCore::Init(["HfsCustomizationTicketUser"]);
        }

        # Custom для стадии завершено тикеты
        if(self::isCrmItemStatusSuccessFromUrl()){
            $arJsConfig['HfsCustomizationTicketStages'] = [
                'css' => '/local/classes/Customization/css/TicketStages.css',
            ];
            foreach ($arJsConfig as $ext => $arExt) {
                \CJSCore::RegisterExt($ext, $arExt);
            }
            \CJSCore::Init(["HfsCustomizationTicketStages"]);
        }

        # Custom для стадии Передан в SD тикеты
        if(self::isCrmItemStatusSDFromUrl()){
            $arJsConfig['HfsCustomizationTicketStages'] = [
                'css' => '/local/classes/Customization/css/TicketStageSD.css',
            ];
            foreach ($arJsConfig as $ext => $arExt) {
                \CJSCore::RegisterExt($ext, $arExt);
            }
            \CJSCore::Init(["HfsCustomizationTicketStages"]);
        }

        $sessionId = bitrix_sessid();
        $id = 0;
        $editorCfg = array(
            'id' => $id,
            'sessId' => $sessionId,
            'serviceUrl' => '/local/classes/Customization/ajax/Tickets.php?' . bitrix_sessid_get(),
            'siteId' => SITE_ID,
            'ownerType' => 'Tickets',
            'viewMode' => 'GENERAL_VIEW',
            'viewType' => 'GENERAL_VIEW',
            'isDev' => self::isDev(),
            'isHfsCrmStages' => $isHfsCrmStages,
        );
        $config = \Bitrix\Main\Web\Json::encode($editorCfg, JSON_UNESCAPED_UNICODE);

        $js = "<script type='text/javascript'>" . "BX.HfsCustomizationTicketsOn = {}; BX.ready(function(){BX.HfsCustomizationTicketsOn = BX.HfsCustomizationTickets.create($id, $config)});" . "</script>";
        Asset::getInstance()->addString($js);
    }

    /**
     * @param $url
     * @return bool
     */
    private static function checkUrl($url): bool
    {
        $currentUrl = \Hfs\Utils\Helper\General::getUrl();
        if (mb_strpos($currentUrl, $url) !== false)
            return true;
        return false;
    }

    private static function isDev(): bool
    {
        if(self::$isDev !== null)
            return self::$isDev;

        self::$isDev = \Hfs\Utils\Helper\User::isDev();
        return self::$isDev;
    }

    /**
     * @return bool
     * @description Возвращает TRUE, если открыт раздел crm
     */
    private static function checkCrmPage(): bool
    {
        if(self::checkUrl('/crm/'))
            return true;
        return false;
    }
    private static function isHfsCrmStages(): bool
    {
        if(self::$isCrmStages !== null)
            return self::$isCrmStages;

        $res = false;
        if(self::checkUrl('/crm/type/1050/kanban/category/13/') || self::checkUrl('/crm/type/1050/kanban/category/14/') || self::checkUrl('/crm/type/1050/kanban/category/15/') || self::checkUrl('/crm/type/1050/kanban/category/16/') || self::checkUrl('/crm/type/1050/kanban/category/17/') || self::checkUrl('/crm/type/1050/kanban/category/18/')){
            $res = true;
        }
        self::$isCrmStages = $res;

        return $res;
    }

    private static function checkTicketUser(): bool
    {
        if (self::isTicketUser() && self::checkUrl('/crm/type/1050/details/'))
            return true;
        return false;
    }
    private static function isTicketUser(): bool
    {
        global $USER;
        if (self::$isTicketUser !== null) {
            return self::$isTicketUser;
        }

        $res = false;
        // ID групп
        $groupIds = [];
        $groupIds[] = \Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_CC');
        $groupIds[] = \Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_B2B');
        $groupIds[] = \Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_LOGISTIC');
        $groupIds[] = \Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_ACCOUNTING');
        $groupIds[] = \Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_LAWYERS');
        $groupIds[] = \Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_MARKETING');

        // Фильтруем null или falsy
        $groupIds = array_filter($groupIds);

        if (!empty($groupIds)) {
            // Получаем группы пользователя
            $arGroups = \CUser::GetUserGroup($USER->GetID());

            // Проверяем пересечение массивов: если есть хотя бы одна общая группа
            if (array_intersect($groupIds, $arGroups)) {
                $res = true;
            }
        }

        self::$isTicketUser = $res;
        return $res;
    }
    private static function isCrmItemStatusSuccessFromUrl(): bool
    {
        global $USER;
        $res = false;
        $url = $_SERVER['REQUEST_URI'] ?? '';

        if ($USER->isAdmin())
            return false;

        if (preg_match('~/crm/type/(\d+)/details/(\d+)/~', $url, $m)) {
            $entityTypeId = (int)$m[1];
            $itemId = (int)$m[2];

            if ($entityTypeId > 0 && $itemId > 0) {
                if ($entityTypeId == 1050){
                    try {
                        $container = \Bitrix\Crm\Service\Container::getInstance();
                        $factory = $container->getFactory($entityTypeId);
                        if (!$factory) {
                            return false;
                        }

                        $item = $factory->getItem($itemId);
                        if (!$item) {
                            return false;
                        }

                        $statusid = $item->getStageId();
                        if ($statusid == 'DT1050_13:SUCCESS' || $statusid == 'DT1050_14:SUCCESS' || $statusid == 'DT1050_15:SUCCESS') {
                            $res = true;
                        }
                    } catch (\Throwable $e) {
                       return false;
                    }
                }
            }
        }

        return $res;
    }

    private static function isCrmItemStatusSDFromUrl(): bool
    {
        global $USER;
        $res = false;
        $url = $_SERVER['REQUEST_URI'] ?? '';

        if ($USER->isAdmin())
            return false;

        if (preg_match('~/crm/type/(\d+)/details/(\d+)/~', $url, $m)) {
            $entityTypeId = (int)$m[1];
            $itemId = (int)$m[2];

            if ($entityTypeId > 0 && $itemId > 0) {
                if ($entityTypeId == 1050){
                    try {
                        $container = \Bitrix\Crm\Service\Container::getInstance();
                        $factory = $container->getFactory($entityTypeId);
                        if (!$factory) {
                            return false;
                        }

                        $item = $factory->getItem($itemId);
                        if (!$item) {
                            return false;
                        }

                        $statusid = $item->getStageId();
                        if ($statusid == 'DT1050_13:UC_BY4TU6' || $statusid == 'DT1050_14:UC_GMR1Z8' || $statusid == 'DT1050_15:UC_WSNV50') {
                            $res = true;
                        }
                    } catch (\Throwable $e) {
                        return false;
                    }
                }
            }
        }

        return $res;
    }

    /**
     * @throws ObjectPropertyException
     * @throws SystemException
     * @throws ArgumentException
     */
    public static function isChangeResumeBlocked($itemId): bool
    {
        $moveStageEvents = \Bitrix\Crm\EventRelationsTable::getList(
            [
                'select' => [
                    'ENTITY_ID'
                ],
                'filter' => [
                    '=ENTITY_ID' => $itemId,
                    '=ENTITY_TYPE' => 'DYNAMIC_1050',
                    '=ENTITY_FIELD' => 'STAGE_ID',
                ],
                'order' => ['ID' => 'ASC'],
            ]
        )->fetchAll();
        if(!empty($moveStageEvents[0]['ENTITY_ID']))
            return true; // Если есть хоть одно движение между статусами
        else
            return false; // Статус "Новый" и не имеет движений между статусами
    }

    public static function isChangeTicketBlocked(int $itemId): bool
    {
        global $USER;

        if (!($USER instanceof \CUser)) {
            return false;
        }

        if ($USER->IsAdmin()) {
            return false;
        }

        $groupCodeToId = [
            'EMPLOYEES_TICKET_CC'         => (int)\Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_CC'),
            'EMPLOYEES_TICKET_B2B'        => (int)\Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_B2B'),
            'EMPLOYEES_TICKET_LOGISTIC'   => (int)\Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_LOGISTIC'),
            'EMPLOYEES_TICKET_ACCOUNTING' => (int)\Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_ACCOUNTING'),
            'EMPLOYEES_TICKET_LAWYERS'    => (int)\Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_LAWYERS'),
            'EMPLOYEES_TICKET_MARKETING'  => (int)\Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_MARKETING'),
        ];

        $allowedGroupIds = array_values(array_filter($groupCodeToId, static fn($v) => (int)$v > 0));

        $userGroupIds = array_map('intval', (array)$USER->GetUserGroupArray());

        $categoryId = self::getTicketCategoryId($itemId);

        $categoryToGroupCode = [
            13 => 'EMPLOYEES_TICKET_CC',
            14 => 'EMPLOYEES_TICKET_B2B',
            15 => 'EMPLOYEES_TICKET_LOGISTIC',
            16 => 'EMPLOYEES_TICKET_ACCOUNTING',
            17 => 'EMPLOYEES_TICKET_LAWYERS',
            18 => 'EMPLOYEES_TICKET_MARKETING',
        ];

        $needGroupCode = $categoryToGroupCode[$categoryId] ?? null;

        $needGroupId = (int)($groupCodeToId[$needGroupCode] ?? 0);
        if ($needGroupId <= 0) {
            return true;
        }

        return !in_array($needGroupId, $userGroupIds, true);
    }

    private static function getTicketCategoryId(int $itemId): ?int
    {
        $entityTypeId = self::TICKET_ENTITY_TYPE_ID;

        if (!Loader::includeModule('crm')) {
            return null;
        }

        $factory = Container::getInstance()->getFactory($entityTypeId);
        if (!$factory) {
            return null;
        }

        $item = $factory->getItem($itemId);
        if (!$item) {
            return null;
        }

        $categoryId = (int)$item->getCategoryId();

        return $categoryId;
    }
}