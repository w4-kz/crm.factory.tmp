<?php
use \Bitrix\Main\Loader;
use \Bitrix\Main\Application;
use Bitrix\Main\Config\Option;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

class CHfsSliderNewUsers extends CBitrixComponent {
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

        $NewUsers = $this->getUsers();

        $this->arResult['NEW_USERS'] = $NewUsers;

        $this->includeComponentTemplate();
    }

    /**
     * Получаем данные последних пользователей
     */
    public function getUsers(): array {
        $db = CUser::GetList(
            "date_register",
            "desc",
            $filter = [
                'ACTIVE' => 'Y',
                '!EXTERNAL_AUTH_ID' => 'imconnector',
                '!UF_USR_PERSONAL_NUM' => false, // Таб. номер не пустой
            ],
            $arParams = ['NAV_PARAMS' => array("nPageSize"=>"6")]
        );
        $arUser = [];
        $arResult = [];
        while ($arUser = $db->GetNext())
        {
            $departments = $this->getDepartment($arUser['ID']);
            $photoID = $arUser['PERSONAL_PHOTO'];
            $photoPath = CFile::GetPath($photoID);
            $arResult[] = [
                'ID' => $arUser['ID'],
                'NAME' => $arUser['NAME'],
                'LAST_NAME' => $arUser['LAST_NAME'],
                'FULL_NAME' => $arUser['NAME'].' '.$arUser['LAST_NAME'],
                'EMAIL' => $arUser['EMAIL'],
                'PHOTO' => $photoPath,
                'WORK_DEPARTMENT' => $departments['level3']['NAME'],
                'WORK_POSITION' => $arUser['WORK_POSITION'],
                'DEPARTMENT' => $departments['level4']['NAME'],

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

        $depIblockId = Option::get('intranet', 'iblock_structure');

        $arUser = \CUser::GetById($user_id)->fetch();

        $depId = $arUser['UF_DEPARTMENT'][0];

        $arDep = \CIBlockSection::GetList([], ['ID' => $depId, 'IBLOCK_ID' => $depIblockId], false, ['UF_*'])->fetch();


            $parentId = $arDep['IBLOCK_SECTION_ID'];
            $arParent = \CIBlockSection::GetList([], ['ID' => $parentId, 'IBLOCK_ID' => $depIblockId], false, ['UF_*'])->fetch();
        if ($arDep['NAME'] == 'Председатель Правления') {
            return [];
        }elseif($arParent['NAME'] != 'Заместитель Председателя Правления' && $arParent['NAME'] != 'Председатель Правления'){
            return ['level4' => $arDep, 'level3' => $arParent];
        }else{
            return ['level4' => $arDep];
        }

    }
}