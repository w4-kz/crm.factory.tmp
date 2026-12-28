<?php
use \Bitrix\Main\Loader;
use \Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Highloadblock\HighloadBlockTable;

\Bitrix\Main\Loader::includeModule('crm');

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

class CHfsB2bAttraction extends CBitrixComponent {
    private $_request;

    private static array $stages = [];

    public static function initializeStages(): void
    {
        #todo: достать из БД
        self::$stages = [
            'C1:WON' => 'Активирован (Конверсия)',
            'C1:LOSE' => 'Мерчант отказался (Конверсия)',
            'C1:APOLOGY' => 'Отказано (Конверсия)',
            'C1:1' => 'Мерчант отказался <br>(договор подписан)(Конверсия)',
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

        self::initializeStages();

        $this->arResult['REPORT'] = $this->getElements();
        $this->arResult['STAGES'] = self::$stages;

        $this->includeComponentTemplate();
    }

    /**
     * Получаем данные
     */
    public function getElements(): array {

        $stages = self::$stages;

        $stagesQty = [];
        foreach ($stages as $key => $value) {
            $stagesQty[$key] = [
                'TITLE' => $value,
                'QTY' => 0
            ];
        }

        $dateFrom = !empty($this->arParams['DATE_FROM']) ? $this->arParams['DATE_FROM'] . ' 00:00:00' : false;
        $dateTo = !empty($this->arParams['DATE_TO']) ? $this->arParams['DATE_TO'] . ' 23:59:59' : false;

        $filter = [
            'CATEGORY_ID' => 1,
            'CHECK_PERMISSIONS' => 'N'
        ];
        if ($dateFrom) {
            $filter['>DATE_CREATE'] = $dateFrom;  // Исправлено: без дублирования времени
        }
        if ($dateTo) {
            $filter['<DATE_CREATE'] = $dateTo;  // Исправлено: без дублирования времени
        }

        $entityResult = \CCrmDeal::GetListEx(
            ['ID' => 'ASC'],
            $filter,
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
            ]
        );

        $arDeals = [];
        while ($entity = $entityResult->fetch()) {
            $arDeals[] = $entity;
        }

        // HL-block: History Log
        if (!$hlId = Hfs\History\Log::getHlId()) {
            die('$hlId is empty');
        }
        $hlBlock = HighloadBlockTable::getById($hlId)->fetch();
        $entity = HighloadBlockTable::compileEntity($hlBlock);
        $entity_data_class = $entity->getDataClass();

        $arRes = [];
        $objCurrentDateTime = new \Bitrix\Main\Type\DateTime();

        if (!empty($arDeals)) {
            // Собираем все ID сделок
            $dealIds = array_column($arDeals, 'ID');

            // Один запрос на все логи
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
                ],  // Только нужные поля для оптимизации
                'filter' => $filter,
                'order' => ['UF_ENTITY_ID' => 'ASC', 'UF_DATE_FROM' => 'ASC'],
            ]);

            // Группируем логи по deal ID
            $arLogByDeal = [];
            while ($log = $res->fetch()) {
                $arLogByDeal[$log['UF_ENTITY_ID']][] = $log;
            }

            // Обработка логов для всех сделок
            foreach ($arLogByDeal as $dealId => &$arLog) {
                foreach ($arLog as &$log) {
                    if ($log['UF_VALUE_FROM'] == 'C1:WON') {
                        $log['UF_DATE_TO'] = $log['UF_DATE_FROM'];
                    }
                    if (empty($log['UF_DATE_TO'])) {
                        $log['UF_DATE_TO'] = $objCurrentDateTime;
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

        $arResult = [];
        foreach ($arDeals as $deal) {
            $userId = $deal['ASSIGNED_BY_ID'];
            if (!isset($arResult['USER_' . $userId])) {
                $arResult['USER_' . $userId] = [
                    'USER_ID' => $userId,
                    'USER_NAME' => $deal['ASSIGNED_BY_NAME'] . ' ' . $deal['ASSIGNED_BY_LAST_NAME'],
                    'DEAL_QTY' => 0,
                    'BY_STAGES' => $stagesQty,
                    'DEALS' => [],
                ];
            }
            $arResult['USER_' . $userId]['DEAL_QTY']++;
            $deal['HISTORY_BY_STAGE'] = $arRes['HISTORY_BY_STAGE'][$deal['ID']] ?? [];
            $arResult['USER_' . $userId]['DEALS'][] = $deal;
        }

        return $arResult;
    }
}