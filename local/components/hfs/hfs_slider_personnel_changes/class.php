<?php
use \Bitrix\Main\Loader;
use \Bitrix\Main\Application;
use Bitrix\Main\Config\Option;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

class CHfsSliderPersonnelChanges extends CBitrixComponent {
    private $_request;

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

        $UsersTransfer = $this->getUsersTransfer();

        $this->arResult['USERS_TRANSFER'] = $UsersTransfer;

        $this->includeComponentTemplate();
    }

    /**
     * Получаем данные перевода сотрудников
     */
    public function getUsersTransfer(): array {
        $startDate = date('d.m.Y', strtotime('-7 days'));
        $db = CUser::GetList(
            "date_register",
            "desc",
            $filter = [
                'ACTIVE' => 'Y',
                '!EXTERNAL_AUTH_ID' => 'imconnector',
                '>=UF_WORK_POSITION_FROM' => $startDate
            ],
            $arParams = [
                'NAV_PARAMS' => ['nPageSize' => '6'],
                'SELECT' => ['UF_WORK_POSITION_FROM','UF_WORK_POSITION_OLD','UF_WORK_DEPARTMENT_OLD']
            ]
        );
        $arUserTransfer = [];
        $arResult = [];
        while ($arUserTransfer = $db->GetNext())
        {
            $departmentsTransfer = $this->getDepartment($arUserTransfer['ID']);
            $photoID = $arUserTransfer['PERSONAL_PHOTO'];
            $photoPath = CFile::GetPath($photoID);
            $arResult[] = [
                'ID' => $arUserTransfer['ID'],
                'NAME' => $arUserTransfer['NAME'],
                'LAST_NAME' => $arUserTransfer['LAST_NAME'],
                'FULL_NAME' => $arUserTransfer['NAME'].' '.$arUserTransfer['LAST_NAME'],
                'EMAIL' => $arUserTransfer['EMAIL'],
                'PHOTO' => $photoPath,
                'WORK_DEPARTMENT' => $arUserTransfer['WORK_DEPARTMENT'],
                'WORK_POSITION' => $arUserTransfer['WORK_POSITION'],
                'WORK_POSITION_OLD' => $arUserTransfer['UF_WORK_POSITION_OLD'],
                'WORK_DEPARTMENT_OLD' => $arUserTransfer['UF_WORK_DEPARTMENT_OLD'],
                'DEPARTMENT' => $departmentsTransfer['NAME'],
            ];
        }

        return $arResult;
    }

    /**
     * Возвращает департамент работника
     * @param $userId
     * @return array
     */
    public function getDepartment($userId): array
    {
        $user_id = $userId;

        $dep_4lvl = [];

        $depIblockId = Option::get('intranet', 'iblock_structure');

        $arUser = \CUser::GetById($user_id)->fetch();

        $depId = $arUser['UF_DEPARTMENT'][0];

        $arDep = \CIBlockSection::GetList([], ['ID' => $depId, 'IBLOCK_ID' => $depIblockId], false, ['UF_*'])->fetch();

        if ((int)$arDep['DEPTH_LEVEL'] == 4)
            $dep_4lvl = $arDep;

        if (str_contains(mb_strtolower($arDep['NAME']), 'департамент') || ((int)$arDep['DEPTH_LEVEL'] == 3)) {
            //return($arDep);
        }

        return($dep_4lvl);
    }
}