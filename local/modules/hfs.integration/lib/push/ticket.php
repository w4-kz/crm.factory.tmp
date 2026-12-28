<?php
namespace Hfs\Integration\Push;

use Bitrix\Main\ArgumentException;
use Bitrix\Main\ObjectPropertyException;
use Bitrix\Main\SystemException;
use Bitrix\Main\Type\DateTime;
use \Bitrix\Crm\Service;

class Ticket extends \Hfs\Integration\Push\Main
{
    const TICKET_ENTITY_TYPE_ID = 1050;
    const CATEGORY_IDS = [13,14,15,16,17,18]; // Воронки, в которых работаю Push-ы
    protected static bool $logPush = false; // TRUE - логирование Push-а
    protected static string $logDate = '06.02.2026';

    /**
     * @throws ObjectPropertyException
     * @throws SystemException
     * @throws ArgumentException
     */
    private static function getTickets($pushNum = 1): false|array
    {
        $entityTypeId = self::TICKET_ENTITY_TYPE_ID;

        $arFilter = [
            '=CATEGORY_ID' => self::CATEGORY_IDS,
            '!=CREATED_TIME' => NULL,
            '>CONTACT_ID' => 0
        ];
        $arStageExceptions = self::getStageExceptions();
        if(!empty($arStageExceptions))
            $arFilter['!STAGE_ID'] = $arStageExceptions;

        $objDateTime = new DateTime();
        switch ($pushNum){
            case 1:
                $objDateTime->add("-2 days");
                break;
            case 2:
                $objDateTime->add("-4 days");
                break;
            case 3:
                $objDateTime->add("-6 days");
                break;
            default:
                return false;
        }
        $arFilter['>=CREATED_TIME'] = $objDateTime->format('d.m.Y') . ' 00:00:00';
        $arFilter['<=CREATED_TIME'] = $objDateTime->format('d.m.Y') . ' 23:59:59';
        if(self::$logPush){
            \Bitrix\Main\Diag\Debug::writeToFile('' . date('d.m.Y H:i:s'), '====='.__FILE__.'======', "__w4a_push_agent_$pushNum.log");
            \Bitrix\Main\Diag\Debug::writeToFile(print_r($pushNum, true), '$pushNum: ' . date('d.m.Y H:i:s'), "__w4a_push_agent_$pushNum.log");
            \Bitrix\Main\Diag\Debug::writeToFile(print_r($arFilter, true), '$arFilter: ' . date('d.m.Y H:i:s'), "__w4a_push_agent_$pushNum.log");
        }
        #DATA
        $container = Service\Container::getInstance();
        $factory = $container->getFactory( $entityTypeId );
        $elements = $factory->getItems([
            'filter' => $arFilter,
            'order' => [
                'ID' => 'DESC'
            ],
        ]);
        $arResult = [];
        foreach ($elements as $element) {
            $contactId = $element->getContactId();
            if(empty($contactId)) continue;

            $iin = self::getContactIin($contactId);
            if(empty($iin)) continue;

            $data = $element->getData();
            $orderNum = $data['UF_CRM_6_1740585196']; // Номер заказа
            if(empty($orderNum)) continue;

            $arRes['CONTACT_ID'] = $contactId;
            $arRes['IIN'] = $iin;
            $arRes['ORDER_NUM'] = $orderNum;
            $arResult[] = $arRes;
        }
        return $arResult;
    }
    private static function getStageExceptions(): false|array
    {
        $categoryIDs = self::CATEGORY_IDS;
        $entityTypeId = self::TICKET_ENTITY_TYPE_ID;
        foreach ($categoryIDs as $catId) {
            $arStageExceptions[] = 'DT' . $entityTypeId . '_' . $catId . ':FAIL';
            $arStageExceptions[] = 'DT' . $entityTypeId . '_' . $catId . ':SUCCESS';
        }
        if(empty($arStageExceptions))
            return false;
        return array_unique( $arStageExceptions );
    }

    /**
     * @throws ObjectPropertyException
     * @throws SystemException
     * @throws ArgumentException
     */
    private static function getContactIin($id): string
    {
        $contact = \Bitrix\Crm\ContactTable::getList([
            'filter' => ['=ID' => $id],
            'select' => ['ID', 'UF_CRM_1741017927220'],
            'limit' => 1,
            'order' => ['ID' => 'DESC']
        ])->fetch();

        return $contact['UF_CRM_1741017927220'] ?? ""; // ИИН
    }
    public static function agent($pushNum = 1): string
    {
        global $DB;
        if($pushNum > 3) return '';

        if($DB->CompareDates(self::$logDate, date("d.m.Y")) > 0)
            self::$logPush = true; // логгируем до $logDate (d.m.Y)
        
        $arTickets =  self::getTickets($pushNum);
        if(self::$logPush){
            \Bitrix\Main\Diag\Debug::writeToFile('' . date('d.m.Y H:i:s'), '====='.__FILE__.'======', "__w4a_push_agent_$pushNum.log");
            \Bitrix\Main\Diag\Debug::writeToFile(print_r($arTickets, true), '$arTickets: ' . date('d.m.Y H:i:s'), "__w4a_push_agent_$pushNum.log");
        }
        $isProd = \Hfs\Integration\General::isProd();
        $i=0;
        foreach ($arTickets as $ticket) {
            $contactIin = $ticket['IIN'];
            $orderNum = $ticket['ORDER_NUM'];
            if(empty($contactIin) || empty($orderNum)) continue;

            if($isProd) {
                $res = \Hfs\Integration\Push\Main::sendPush($contactIin, $orderNum, $pushNum);
                /*if($i == 0 && self::$logPush)
                    \Hfs\Integration\Push\Main::sendPush('720930300016', $orderNum, $pushNum);*/
            }
            else
                $res = 'Agent work under Test Mode';

            if(self::$logPush){
                \Bitrix\Main\Diag\Debug::writeToFile(var_export($isProd, true), '$isProd: ' . date('d.m.Y H:i:s'), "__w4a_push_agent_$pushNum.log");
                \Bitrix\Main\Diag\Debug::writeToFile(print_r($contactIin, true), '$contactIin: ' . date('d.m.Y H:i:s'), "__w4a_push_agent_$pushNum.log");
                \Bitrix\Main\Diag\Debug::writeToFile(print_r($orderNum, true), '$orderNum: ' . date('d.m.Y H:i:s'), "__w4a_push_agent_$pushNum.log");
                \Bitrix\Main\Diag\Debug::writeToFile(print_r($pushNum, true), '$pushNum: ' . date('d.m.Y H:i:s'), "__w4a_push_agent_$pushNum.log");
                \Bitrix\Main\Diag\Debug::writeToFile(print_r($res, true), '$res: ' . date('d.m.Y H:i:s'), "__w4a_push_agent_$pushNum.log");
            }

            $i++;
        }
        return '\Hfs\Integration\Push\Ticket::agent(' . $pushNum . ');';
    }
}