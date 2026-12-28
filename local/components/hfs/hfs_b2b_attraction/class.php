<?php
use \Bitrix\Main\Loader;
use \Bitrix\Main\Application;
use Bitrix\Main\Config\Option;

\Bitrix\Main\Loader::includeModule('crm');

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

class CHfsB2bAttraction extends CBitrixComponent {
    private $_request;
    private static string $stageCallBaseId = '';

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

    public static function initializeStages(): void
    {
        $stageCallBaseId = self::getStageCallBaseId();

        self::$stages = [
            $stageCallBaseId => 'База обзвон',
            'C1:NEW' => 'ЛИД-Новый партнер',
            'C1:PREPARATION' => 'Коммуникация',
            'C1:PREPAYMENT_INVOICE' => 'Промежуточный',
            'C1:EXECUTING' => 'Подписан',
            'C1:FINAL_INVOICE' => 'В работе у аккаунтов',
            'C1:UC_QPQU6H' => 'На доработку',
            'C1:LOSE' => 'Мерчант отказался',
            'C1:APOLOGY' => 'Отказано',
            'C1:1' => 'Мерчант отказался(договор подписан)',
            'C1:WON' => 'Активирован',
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
        // тут пишем логику обработки параметров, дополнение параметрами по умолчанию
        // и прочие нужные вещи

        $currentDate = new \Bitrix\Main\Type\DateTime();

        // Устанавливаем дату начала: первое число текущего месяца
        $arParams['DATE_FROM'] = isset($arParams['DATE_FROM']) && !empty($arParams['DATE_FROM'])
            ? trim($arParams['DATE_FROM'])
            : $currentDate->format('01.m.Y'); // Формат: 01.09.2025

        // Устанавливаем дату окончания: текущий день
        $arParams['DATE_TO'] = isset($arParams['DATE_TO']) && !empty($arParams['DATE_TO'])
            ? trim($arParams['DATE_TO'])
            : $currentDate->format('d.m.Y'); // Формат: 24.09.2025

        // Валидация формата дат
        if ($arParams['DATE_FROM'] && !\Bitrix\Main\Type\DateTime::isCorrect($arParams['DATE_FROM'])) {
            $arParams['DATE_FROM'] = $currentDate->format('01.m.Y');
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
        $UsersStages = $this->getUsersStages();
        $Stages = $this->getStages($UsersStages);

        $this->arResult['ATTRACTION'] = $UsersStages;
        $this->arResult['STAGES'] = $Stages;

        $this->includeComponentTemplate();
    }

    /**
     * Получаем данные
     */
    public function getElements(): array {

        // Формируем фильтр
        $filter = [
            'CATEGORY_ID' => 1,
            'CHECK_PERMISSIONS' => 'N'
        ];

        // Добавляем фильтр по датам, только если они заданы
        if (!empty($this->arParams['DATE_FROM'])) {
            $filter['>DATE_CREATE'] = $this->arParams['DATE_FROM'] . ' 00:00:00';
        }
        if (!empty($this->arParams['DATE_TO'])) {
            $filter['<DATE_CREATE'] = $this->arParams['DATE_TO'] . ' 23:59:59';
        }

        $entityResult = \CCrmDeal::GetListEx(
            [
                'ID' => 'ASC'
            ],
            $filter,
            false,
            false,
            [
                'ID',
                'TITLE',
                'DATE_CREATE',
                'STAGE_ID',
                'ASSIGNED_BY_ID',
            ]
        );

        $arResult = [];
        while ($entity = $entityResult->fetch()) {
            $arResult[] = $entity;
        }

        return $arResult;
    }

    /**
     * Работаем с данными
     */
    public function getUsersStages(): array {

        $NewElements = $this->getElements();

        $arResult=[];

        foreach($NewElements as $arItem)
        {
            $item = [
                'ID' => $arItem['ID'],
                'TITLE' => $arItem['TITLE'],
                'STAGE_ID' => $arItem['STAGE_ID'],
                'ASSIGNED_BY_ID' => $arItem['ASSIGNED_BY_ID'],
            ];
            $arResult['DATA'][$arItem['STAGE_ID']]['USER_'.$arItem['ASSIGNED_BY_ID']]['USER_ID'] = $arItem['ASSIGNED_BY_ID'];
            $arResult['DATA'][$arItem['STAGE_ID']]['USER_'.$arItem['ASSIGNED_BY_ID']]['COUNT']++;
            $arResult['DATA'][$arItem['STAGE_ID']]['USER_'.$arItem['ASSIGNED_BY_ID']]['ITEMS'][] = $item;

            if(!isset($arResult['USERS']['USER_' . $arItem['ASSIGNED_BY_ID']])){
                $arResult['USERS']['USER_' .$arItem['ASSIGNED_BY_ID']] = $this->getUsers($arItem['ASSIGNED_BY_ID']);
            }

        }
        return $arResult;
    }

    /**
     * Получаем данные сотрудников
     */
    public function getUsers($user_id): array {

        $user = \Bitrix\Main\UserTable::getById($user_id)->fetch();
        $arUser = [
            'ID' => $user_id,
            'NAME' => $user['NAME'],
            'LAST_NAME' => $user['LAST_NAME'],
            'SECOND_NAME' => $user['SECOND_NAME'],
            'FULL_NAME' => $user['NAME'] . ' ' . $user['LAST_NAME'],
        ];

        return $arUser;
    }

    /**
     * Статусы B2B привлечение
     * @param $UsersStages
     * @return array
     */
    public function GetStages($UsersStages): array{

        $stages = self::$stages;

        $arResult = [];

        $i = 0;
        $DATA = [];
        foreach ($stages as $stageId => $stageTitle){
            $dataByUsers = $UsersStages['DATA'][$stageId];
            $arStages[$i] = $stageTitle;
            $DAT = [];
            foreach ($dataByUsers as $data){
                $userId = $data['USER_ID'];
                $value = $data['COUNT'];
                $DAT[] = [
                    'user' => $UsersStages['USERS']['USER_' . $userId]['FULL_NAME'],
                    'value' => $value
                ];
            }

            $DATA[$i] = $DAT;
            $i++;
        }
        $arResult['STAGES'] = $arStages;
        $arResult['DATA'] = $DATA;
        return $arResult;
    }
}