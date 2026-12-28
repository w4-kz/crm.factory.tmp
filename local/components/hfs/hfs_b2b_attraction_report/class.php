<?php
use \Bitrix\Main\Loader;
use \Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Highloadblock\HighloadBlockTable;

\Bitrix\Main\Loader::includeModule('crm');

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

class CHfsB2bAttraction extends CBitrixComponent {
    private $_request;
    private static string $stageCallBaseId = '';
    private static string $stageOpenBillId = '';
    private static string $createdById = ''; //Поле в b2b привлечение Зарегистрировал
    private static array $stages = [];
    public static function getStageCallBaseId(): string
    {
        if(!empty(self::$stageCallBaseId))
            return self::$stageCallBaseId;

        $uCallBaseId = '';
        if(\Bitrix\Main\Loader::includeModule('hfs.main')) {
            $uCallBaseId = \Hfs\Main\Config::getOption('STAGE_CALL_BASE_ID');

            self::$stageCallBaseId = $uCallBaseId;
        }
        return $uCallBaseId;
    }
    public static function getStageOpenBillId(): string
    {
        if(!empty(self::$stageOpenBillId))
            return self::$stageOpenBillId;

        $uOpenBillId = '';
        if(\Bitrix\Main\Loader::includeModule('hfs.main')) {
            $uOpenBillId = \Hfs\Main\Config::getOption('STAGE_OPEN_BILL_ID');

            self::$stageOpenBillId = $uOpenBillId;
        }
        return $uOpenBillId;
    }
    public static function createdBy(): string
    {
        if(!empty(self::$createdById))
            return self::$createdById;

        $uCreatedById = '';
        if(\Bitrix\Main\Loader::includeModule('hfs.main')) {
            $uCreatedById = \Hfs\Main\Config::getOption('UF_CRM_CREATED_BY');

            self::$createdById = $uCreatedById;
        }
        return $uCreatedById;
    }
    public static function initializeStages(): void
    {
        #todo: достать из БД
        self::$stages = [
            'C1:NEW' => 'ЛИД-Новый партнер',
            'C1:PREPARATION' => 'Коммуникация',
            self::$stageOpenBillId => 'Открытие счета',
            'C1:PREPAYMENT_INVOICE' => 'Промежуточный',
            'C1:EXECUTING' => 'Подписан',
            //'C1:FINAL_INVOICE' => 'В работе у аккаунтов',
            //'C1:UC_QPQU6H' => 'На доработку',
            'C1:WON' => 'Активирован',
            'C1:LOSE' => 'Мерчант отказался',
            'C1:APOLOGY' => 'Отказано',
            'C1:1' => 'Мерчант отказался <br>(договор подписан)',
            //'C1:2' => 'Отказано дубль',
        ];
    }

    /**
     * Проверка наличия модулей требуемых для работы компонента
     * @return bool
     * @throws Exception
     */
    private function _checkModules() {
        if (   !Loader::includeModule('iblock')
            || !Loader::includeModule('sale')
        ) {
            throw new \Exception(GetMessage("EXCEPTION"));
        }

        return true;
    }

    /**
     * Обертка над глобальной переменной
     * @return CAllMain|CMain
     */
    private function _app() {
        global $APPLICATION;
        return $APPLICATION;
    }

    /**
     * Обертка над глобальной переменной
     * @return CAllUser|CUser
     */
    private function _user() {
        global $USER;
        return $USER;
    }

    /**
     * Подготовка параметров компонента
     * @param $arParams
     * @return mixed
     */
    public function onPrepareComponentParams($arParams) {
        $currentDate = new \Bitrix\Main\Type\DateTime();

        $arParams['DATE_FROM'] = isset($arParams['DATE_FROM']) && !empty($arParams['DATE_FROM'])
            ? trim($arParams['DATE_FROM'])
            : $currentDate->format('d.m.Y');

        $arParams['DATE_TO'] = isset($arParams['DATE_TO']) && !empty($arParams['DATE_TO'])
            ? trim($arParams['DATE_TO'])
            : $currentDate->format('d.m.Y');

        if ($arParams['DATE_FROM'] && !\Bitrix\Main\Type\DateTime::isCorrect($arParams['DATE_FROM'])) {
            $arParams['DATE_FROM'] = $currentDate->format('d.m.Y');
        }
        if ($arParams['DATE_TO'] && !\Bitrix\Main\Type\DateTime::isCorrect($arParams['DATE_TO'])) {
            $arParams['DATE_TO'] = $currentDate->format('d.m.Y');
        }

        return $arParams;
    }

    /**
     * Точка входа в компонент
     * Должна содержать только последовательность вызовов вспомогательых ф-ий и минимум логики
     * всю логику стараемся разносить по классам и методам
     */
    public function executeComponent() {
        $this->_checkModules();
        $this->_request = Application::getInstance()->getContext()->getRequest();


        $stageCallBaseId = self::getStageCallBaseId();
        $stageOpenBillId = self::getStageOpenBillId();

        self::initializeStages();

        $this->arResult['REPORT'] = $this->getElements();
        $this->arResult['STAGES'] = self::$stages;
        $this->arResult['STAGE_CALL_BASE_ID'] = $stageCallBaseId;
        $this->arResult['STAGE_OPEN_BILL_ID'] = $stageOpenBillId;

        $this->includeComponentTemplate();
    }

    /**
     * Получаем данные
     */
    public function getElements(): array
    {
        $stages = self::$stages;
        $createdById = self::createdBy();

        $stagesQty = [];
        foreach ($stages as $key => $value) {
            $stagesQty[$key] = [
                'TITLE' => $value,
                'QTY' => 0
            ];
        }

        $dateFromStr = !empty($this->arParams['DATE_FROM']) ? $this->arParams['DATE_FROM'] . ' 00:00:00' : false;
        $dateToStr = !empty($this->arParams['DATE_TO']) ? $this->arParams['DATE_TO'] . ' 23:59:59' : false;

        // Получаем все возможные сделки без фильтра по датам
        $filterDeals = [
            'CATEGORY_ID' => 1,
            'CHECK_PERMISSIONS' => 'N',
            '@STAGE_ID' => array_keys(self::$stages)
        ];

        $entityResult = \CCrmDeal::GetListEx(
            ['ID' => 'ASC'],
            $filterDeals,
            false,
            false,
            ['ID']
        );

        $allDealIds = [];
        while ($entity = $entityResult->fetch()) {
            $allDealIds[] = $entity['ID'];
        }

        // HL-block: History Log
        if (!$hlId = Hfs\History\Log::getHlId()) {
            die('$hlId is empty');
        }

        $hlBlock = HighloadBlockTable::getById($hlId)->fetch();
        $entity = HighloadBlockTable::compileEntity($hlBlock);
        $entity_data_class = $entity->getDataClass();

        // Если указан период, фильтруем сделки по входу в стадии за период
        $activeDealIds = $allDealIds;
        if ($dateFromStr || $dateToStr) {
            $filterHist = [
                '=UF_ENTITY_TYPE' => 'DEAL',
                '=UF_ENTITY_FIELD' => 'STAGE_ID',
                '=UF_ENTITY_ID' => $allDealIds,
            ];

            if ($dateFromStr) {
                $fromDateObj = new \Bitrix\Main\Type\DateTime($dateFromStr, 'd.m.Y H:i:s');
                $filterHist['>=UF_DATE_FROM'] = $fromDateObj;
            }
            if ($dateToStr) {
                $toDateObj = new \Bitrix\Main\Type\DateTime($dateToStr, 'd.m.Y H:i:s');
                $filterHist['<=UF_DATE_FROM'] = $toDateObj;
            }

            $res = $entity_data_class::getList([
                'select' => ['UF_ENTITY_ID'],
                'filter' => $filterHist,
                'group' => ['UF_ENTITY_ID'],
            ]);

            $activeDealIds = [];
            while ($log = $res->fetch()) {
                $activeDealIds[] = $log['UF_ENTITY_ID'];
            }
        }

        if (empty($activeDealIds)) {
            return [];
        }

        // Теперь получаем полные данные по активным сделкам
        $filterDeals['ID'] = $activeDealIds;

        $entityResult = \CCrmDeal::GetListEx(
            ['ID' => 'ASC'],
            $filterDeals,
            false,
            false,
            [
                'ID',
                'TITLE',
                'DATE_CREATE',
                'STAGE_ID',
                'ASSIGNED_BY_ID',
                'ASSIGNED_BY_NAME',
                'ASSIGNED_BY_LAST_NAME',
                $createdById,
            ]
        );

        $arDeals = [];
        while ($entity = $entityResult->fetch()) {
            $arDeals[] = $entity;
        }

        $arRes = [];
        $objCurrentDateTime = new \Bitrix\Main\Type\DateTime();

        if (!empty($arDeals)) {
            $dealIds = array_column($arDeals, 'ID');

            $filter = [
                '=UF_ENTITY_TYPE' => 'DEAL',
                '=UF_ENTITY_ID' => $dealIds,
                '=UF_ENTITY_FIELD' => 'STAGE_ID',
            ];

            $res = $entity_data_class::getList([
                'select' => [
                    'ID',
                    'UF_ENTITY_ID',
                    'UF_DATE_FROM',
                    'UF_DATE_TO',
                    'UF_VALUE_FROM',
                ],
                'filter' => $filter,
                'order' => ['UF_ENTITY_ID' => 'ASC', 'UF_DATE_FROM' => 'ASC'],
            ]);

            $arLogByDeal = [];
            while ($log = $res->fetch()) {
                $arLogByDeal[$log['UF_ENTITY_ID']][] = $log;
            }

            foreach ($arLogByDeal as $dealId => &$arLog) {
                foreach ($arLog as &$log) {
                    if (empty($log['UF_DATE_TO'])) {
                        if ($log['UF_VALUE_FROM'] == 'C1:WON') {
                            // сделка выиграна — берем текущую дату как конец периода
                            $log['UF_DATE_TO'] = $objCurrentDateTime;
                        } else {
                            // если нет даты завершения, тоже используем текущую, чтобы диапазон не обрывался
                            $log['UF_DATE_TO'] = $objCurrentDateTime;
                        }
                    }
                    $tsFrom = $log['UF_DATE_FROM']->getTimestamp();
                    $tsTo = $log['UF_DATE_TO']->getTimestamp();
                    $log['tsFrom'] = $tsFrom;
                    $log['tsTo'] = $tsTo;
                    $log['tsDiff'] = $tsTo - $tsFrom;
                }
                $arRes['HISTORY_BY_STAGE'][$dealId] = $arLog;
            }
        }

        // Формируем пользователей и их сделки
        // Подготовим данные пользователей из Зарегистрировал
        $userIds = array_unique(array_filter(array_column($arDeals, $createdById)));

        // Получаем имена пользователей одной пачкой
        $users = [];
        if (!empty($userIds)) {
            $rsUsers = CUser::GetList($by = 'id', $order = 'asc', ['ID' => implode('|', $userIds)]);
            while ($u = $rsUsers->Fetch()) {
                $users[$u['ID']] = trim($u['LAST_NAME'] . ' ' . $u['NAME']);
            }
        }

        // Формируем отчёт уже по полю Зарегистрировал
        $arResult = [];
        foreach ($arDeals as $deal) {
            $dealId = $deal['ID'];
            $userId = (int)$deal[$createdById]; // <-- заменили на UF поле

            // Пропускаем, если нет истории стадий
            if (empty($arRes['HISTORY_BY_STAGE'][$dealId])) {
                continue;
            }

            if (!isset($arResult['USER_' . $userId])) {
                $userName = $users[$userId] ?? 'Не указан';

                $arResult['USER_' . $userId] = [
                    'USER_ID' => $userId,
                    'USER_NAME' => $userName,
                    'DEAL_QTY' => 0,
                    'BY_STAGES' => $stagesQty,
                    'DEALS' => [],
                ];
            }

            $deal['HISTORY_BY_STAGE'] = $arRes['HISTORY_BY_STAGE'][$dealId];
            $arResult['USER_' . $userId]['DEAL_QTY']++;
            $arResult['USER_' . $userId]['DEALS'][] = $deal;
        }

        // Подсчёт количества сделок по стадиям (только с историей)
        foreach ($arResult as &$userData) {
            foreach ($userData['DEALS'] as $deal) {
                $stageId = $deal['STAGE_ID'];
                if (isset($userData['BY_STAGES'][$stageId])) {
                    $userData['BY_STAGES'][$stageId]['QTY']++;
                }
            }
        }
        unset($userData);

        return $arResult;
    }
}