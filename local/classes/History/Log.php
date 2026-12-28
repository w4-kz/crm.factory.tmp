<?php
namespace Hfs\History;

use Bitrix\Highloadblock\HighloadBlockTable;
use Bitrix\Main\ArgumentException;
use Bitrix\Main\Loader;
use Bitrix\Main\LoaderException;
use Bitrix\Main\ObjectPropertyException;
use Bitrix\Main\SystemException;

class Log
{
    const HL_CODE = 'HlbHistoryLog';
    const USER_BOT_ID = 1;
    private static int $hlId = 0;
    private static int $userBotId = 0;
    public function __construct()
    {
        Loader::includeModule('crm');
        Loader::includeModule('hfs.main');
    }

    /**
     * @throws LoaderException
     */
    public static function getUserBotId(): int
    {
        if(!empty(self::$userBotId))
            return self::$userBotId;

        $uBotId = 0;
        if(\Bitrix\Main\Loader::includeModule('hfs.main')) {
            $uBotId = \Hfs\Main\Config::getOption('USER_BOT_ID');

            self::$userBotId = $uBotId;
        }
        return $uBotId;
    }
    /**
     * @return bool|int
     * @throws LoaderException
     */
    public static function getHlId(): bool|int
    {
        if(!empty(self::$hlId))
            return self::$hlId;

        $hlId = self::getHlIdByCode(self::HL_CODE);
        if(empty($hlId))
            return false;

        self::$hlId = $hlId;
        return $hlId;
    }

    /**
     * @param $code
     * @return int
     * @throws LoaderException
     */
    private static function getHlIdByCode($code): int
    {
        if(Loader::includeModule("highloadblock")){
            $result = HighloadBlockTable::getList([ 'filter' => [ '=NAME' => $code ] ]);
            if ( $row = $result->fetch() ) {
                return (int)$row[ "ID" ];
            }
        }
        return 0;
    }

    /**
     * @throws LoaderException
     * @throws ArgumentException
     * @throws ObjectPropertyException
     * @throws SystemException
     */
    private static function addHl($arFields): bool|int
    {
        Loader::includeModule("highloadblock");
        if(!$hlId = self::getHlId())
            return false;

        $hlBlock = HighloadBlockTable::getById($hlId)->fetch();
        $entity = HighloadBlockTable::compileEntity($hlBlock);
        $entity_data_class = $entity->getDataClass();

        $res = $entity_data_class::add($arFields);
        if($res->isSuccess()) {
            return (int)$res->getId();
        }
        else
        {
            //return $res->getErrors();
            return false;
        }
    }

    /**
     * @throws LoaderException
     * @throws ArgumentException
     * @throws ObjectPropertyException
     * @throws SystemException
     */
    private static function updateHl($id, $arFields): bool
    {
        Loader::includeModule("highloadblock");
        if(!$hlId = self::getHlId())
            return false;

        $hlBlock = HighloadBlockTable::getById($hlId)->fetch();
        $entity = HighloadBlockTable::compileEntity($hlBlock);
        $entity_data_class = $entity->getDataClass();

        $res = $entity_data_class::update($id, $arFields);
        if($res->isSuccess()) {
            return true;
        }
        else
        {
            //return $res->getErrors();
            return false;
        }
    }
    public static function getCurrentDateTime(): string
    {
        global $DB;
        return date($DB->DateFormatToPHP(\CSite::GetDateFormat()), time());
    }
    public static function add($arFields): bool|int
    {
        if(empty($arFields['UF_DATE_FROM']))
            $arFields['UF_DATE_FROM'] = self::getCurrentDateTime();
        return self::addHl($arFields);
    }
    public static function update($id, $arFields): bool
    {
        return self::updateHl($id, $arFields);
    }

    /**
     * @throws ObjectPropertyException
     * @throws LoaderException
     * @throws ArgumentException
     * @throws SystemException
     */
    public static function getLastRow($arControlFields, $arFields = []): false|array
    {
        if(empty($arControlFields['UF_ENTITY_TYPE'])
            || empty($arControlFields['UF_ENTITY_ID'])
            || empty($arControlFields['UF_ENTITY_FIELD']))
            return false;
        Loader::includeModule("highloadblock");
        if(!$hlId = self::getHlId())
            return false;
        $hlBlock = HighloadBlockTable::getById($hlId)->fetch();
        $entity = HighloadBlockTable::compileEntity($hlBlock);
        $entity_data_class = $entity->getDataClass();

        $filter = [
            '=UF_ENTITY_TYPE' => $arControlFields['UF_ENTITY_TYPE'],
            '=UF_ENTITY_ID' => $arControlFields['UF_ENTITY_ID'],
            '=UF_ENTITY_FIELD' => $arControlFields['UF_ENTITY_FIELD'],
        ];
        $res = $entity_data_class::getList([
            'select' => ['*'],
            'filter' => $filter,
            'limit' => 1,
            'order'=> ['ID' => 'DESC'],
        ]);
        return $res->fetch();
    }

    /**
     * @throws LoaderException
     */
    public static function addHistoryLog($fieldName, $arFields, $ufEntityType = 'DEAL'): true
    {
        Loader::includeModule("highloadblock");
        $userBotId = self::getUserBotId();
        $arLogFields = [
            'UF_ENTITY_TYPE' => $ufEntityType,
            'UF_ENTITY_ID' => $arFields['ID'],
            'UF_ENTITY_FIELD' => "$fieldName",
            'UF_VALUE_FROM' => $arFields[$fieldName],
            'UF_DATE_FROM' => self::getCurrentDateTime(),
            'UF_MODIFY_BY_ID' => !empty($arFields['MODIFY_BY_ID'])?$arFields['MODIFY_BY_ID']:$userBotId, // Bot Bitrix24
            'UF_CHANGED_BY_ID' => !empty($arFields['MODIFY_BY_ID'])?$arFields['MODIFY_BY_ID']:$userBotId,
        ];
        $resAdd = self::add($arLogFields);
        return true;
    }

    /**
     * @throws LoaderException
     */
    public static function addHistoryLogAgent($fieldName, $arFields, $ufEntityType = 'DEAL'): true
    {
        Loader::includeModule("highloadblock");
        $userBotId = self::getUserBotId();
        $arLogFields = [
            'UF_ENTITY_TYPE' => $ufEntityType,
            'UF_ENTITY_ID' => $arFields['ID'],
            'UF_ENTITY_FIELD' => "$fieldName",
            'UF_VALUE_FROM' => $arFields[$fieldName],
            'UF_DATE_FROM' => self::getCurrentDateTime(),
            'UF_MODIFY_BY_ID' => !empty($arFields['MODIFY_BY_ID'])?$arFields['MODIFY_BY_ID']:$userBotId, // Bot Bitrix24
            'UF_CHANGED_BY_ID' => $userBotId,
        ];
        $resAdd = self::add($arLogFields);
        return true;
    }
}