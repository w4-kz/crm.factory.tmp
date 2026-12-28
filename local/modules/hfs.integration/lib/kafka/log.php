<?php
namespace Hfs\Integration\Kafka;

use Bitrix\Highloadblock\HighloadBlockTable;
use Bitrix\Main\ArgumentException;
use Bitrix\Main\Loader;
use Bitrix\Main\LoaderException;
use Bitrix\Main\ObjectPropertyException;
use Bitrix\Main\SystemException;
use Bitrix\Main\Web\Json;

class Log
{
    const HL_CODE = 'HlbKafkaOrderLog';
    const USER_BOT_ID = 1;
    private static int $hlId = 0;
    private static int $userBotId = 0;
    public function __construct()
    {
        Loader::includeModule('crm');
        Loader::includeModule('hfs.main');
    }
    private static function getUserBotId(): int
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
    private static function getHlId(): bool|int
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
    private static function getCurrentDateTime(): string
    {
        global $DB;
        return date($DB->DateFormatToPHP(\CSite::GetDateFormat()), time());
    }
    private static function add($arFields): bool|int
    {
        if(empty($arFields['UF_DATE_TIME']))
            $arFields['UF_DATE_TIME'] = self::getCurrentDateTime();
        return self::addHl($arFields);
    }
    private static function update($id, $arFields): bool
    {
        return self::updateHl($id, $arFields);
    }

    public static function addKafkaOrderLog($arFields): true
    {
        $arLogFields = $arFields;
        $resAdd = self::add($arLogFields);
        return true;
    }

    /**
     * @throws ObjectPropertyException
     * @throws LoaderException
     * @throws ArgumentException
     * @throws SystemException
     */
    public static function checkDoubleByOrder($orderNum): false|int
    {
        Loader::includeModule("highloadblock");
        if(!$hlId = self::getHlId())
            return false;
        $hlBlock = HighloadBlockTable::getById($hlId)->fetch();
        $entity = HighloadBlockTable::compileEntity($hlBlock);
        $entity_data_class = $entity->getDataClass();

        $res = $entity_data_class::getList([
            'filter' => [
                '=UF_ORDER_NUM' => $orderNum
            ],
            'limit' => 1,
            'order' => ['ID' => 'DESC']
        ])->fetch();
        return empty($res['ID'])? false : (int)$res['ID'];
    }

    /**
     * @throws ObjectPropertyException
     * @throws LoaderException
     * @throws ArgumentException
     * @throws SystemException
     */
    public static function checkDouble($message): false|int
    {
        Loader::includeModule("highloadblock");
        if(!$hlId = self::getHlId())
            return false;
        $hlBlock = HighloadBlockTable::getById($hlId)->fetch();
        $entity = HighloadBlockTable::compileEntity($hlBlock);
        $entity_data_class = $entity->getDataClass();

        $payload = Json::decode($message['payload']);
        $orderNumber = $payload['orderNumber'];
        $topic = $message['topic'];

        $res = $entity_data_class::getList([
            'filter' => [
                '=UF_ORDER_NUM' => $orderNumber,
                '=UF_TOPIC' => $topic
            ],
            'limit' => 1,
            'order' => ['ID' => 'DESC']
        ])->fetch();
        return empty($res['ID'])? false : (int)$res['ID'];
    }
}