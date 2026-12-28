<?php
namespace Hfs\Ticket;

use Bitrix\Highloadblock\HighloadBlockTable;
use Bitrix\Main\ArgumentException;
use Bitrix\Main\Loader;
use Bitrix\Main\LoaderException;
use Bitrix\Main\ObjectPropertyException;
use Bitrix\Main\SystemException;
class Log
{
    const HL_CODE = 'HlbTicketLog';
    private static int $hlId = 0;

    private static function getHlId(): bool|int
    {
        if(!empty(self::$hlId))
            return self::$hlId;

        try {
            $hlId = self::getHlIdByCode(self::HL_CODE);
            self::$hlId = $hlId;
            return $hlId;
        } catch (ObjectPropertyException|ArgumentException|LoaderException|SystemException $e) {
            return false;
        }
    }

    /**
     * @throws ObjectPropertyException
     * @throws SystemException
     * @throws ArgumentException
     * @throws LoaderException
     */
    private static function getHlIdByCode($code): int
    {
        if(Loader::includeModule("highloadblock")){
            $result = \Bitrix\Highloadblock\HighloadBlockTable::getList([ 'filter' => [ '=NAME' => $code ] ]);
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
    public static function setChangeAssigned($data = [], bool $isFirstDownload = false): bool|int
    {
        global $USER;
        $ticketId = $data['UF_ENTITY_ID'];
        if(empty($ticketId))
            return false;

        $arData = [
            'UF_ENTITY_ID' => $ticketId,
            'UF_ENTITY_TYPE' => 'TICKET',
            'UF_ASSIGNED_BY_ID' => $data['UF_ASSIGNED_BY_ID'],
            'UF_STATUS_FROM' => $data['UF_STATUS_FROM'],
            'UF_TYPE' => $data['UF_TYPE'],
        ];

        $arData['UF_DATE_FROM'] = self::getCurrentDateTime();
        $lastAssignedById = $data['lastAssignedById'];
        $lastRowData = self::getLastChangeAssigned($ticketId, $lastAssignedById);
        $lastId = $lastRowData['ID'];
        if(!empty($lastId)){
            $arFields = [
                'UF_DATE_TO' => self::getCurrentDateTime(),
                'UF_STATUS_TO' => $data['UF_STATUS_FROM'],
                'UF_CHANGED_BY_ID' => $USER->getId(),
            ];
            self::updateHl($lastId, $arFields);
        }
        $id = self::addHl($arData);
        if(!$id)
            return false;
        return (int)$id;
    }
    public static function getCurrentDateTime(): string
    {
        global $DB;
        return date($DB->DateFormatToPHP(\CSite::GetDateFormat()), time());
    }
    /**
     * @throws LoaderException
     * @throws ArgumentException
     * @throws ObjectPropertyException
     * @throws SystemException
     * @throws \Exception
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

    /**
     * @param $ticketId
     * @param $assignedId
     * @return bool|array
     * @throws ArgumentException
     * @throws LoaderException
     * @throws ObjectPropertyException
     * @throws SystemException
     */
    public static function getLastChangeAssigned($ticketId, $assignedId): bool|array
    {
        global $DB;
        Loader::includeModule("highloadblock");
        $hlId = self::getHlIdByCode(self::HL_CODE);
        if(empty($hlId) || empty($assignedId) || empty($ticketId))
            return false;

        $hlBlock = HighloadBlockTable::getById($hlId)->fetch();
        $entity = HighloadBlockTable::compileEntity($hlBlock);
        $entity_data_class = $entity->getDataClass();
        $filter = [
            '=UF_ASSIGNED_BY_ID' => $assignedId, // ответственный
            '=UF_TYPE' => 'CHANGE_ASSIGNED',
            '=UF_ENTITY_ID' => $ticketId,
            '=UF_ENTITY_TYPE' => 'TICKET',
        ];
        $res = $entity_data_class::getList([
            'select' => ['*'],
            'filter' => $filter,
            'limit' => 1,
            'order'=> ['ID' => 'DESC'],
        ]);
        return $res->fetch();
    }
    public static function closeTicket($data = []): bool
    {
        global $USER;
        $ticketId = $data['UF_ENTITY_ID'];
        if(empty($ticketId))
            return false;

        $lastRowData = self::getLastRow($ticketId);
        $lastId = $lastRowData['ID'];
        if(!empty($lastId)){
            $arFields = [
                'UF_DATE_TO' => self::getCurrentDateTime(),
                'UF_STATUS_TO' => $data['UF_STATUS_FROM'],
                'UF_CHANGED_BY_ID' => $USER->getId(),
            ];
            self::updateHl($lastId, $arFields);
            return true;
        }
        return false;
    }
    private static function getLastRow($ticketId): bool|array
    {
        global $DB;
        Loader::includeModule("highloadblock");
        $hlId = self::getHlIdByCode(self::HL_CODE);
        if(empty($hlId) || empty($ticketId))
            return false;

        $hlBlock = HighloadBlockTable::getById($hlId)->fetch();
        $entity = HighloadBlockTable::compileEntity($hlBlock);
        $entity_data_class = $entity->getDataClass();
        $filter = [
            '=UF_TYPE' => 'CHANGE_ASSIGNED',
            '=UF_ENTITY_ID' => $ticketId,
            '=UF_ENTITY_TYPE' => 'TICKET',
        ];
        $res = $entity_data_class::getList([
            'select' => ['*'],
            'filter' => $filter,
            'limit' => 1,
            'order'=> ['ID' => 'DESC'],
        ]);
        return $res->fetch();
    }

    public static function formatDateToDB($siteFormatDate): bool|string
    {
        global $DB;
        $siteFormat = \CSite::GetDateFormat();
        return $DB->FormatDate($siteFormatDate, $siteFormat, "YYYY-MM-DD HH:MI:SS");
    }
}