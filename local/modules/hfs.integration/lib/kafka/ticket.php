<?php

namespace Hfs\Integration\Kafka;

use Bitrix\Main\ArgumentException;
use Bitrix\Main\ArgumentNullException;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\LoaderException;
use Bitrix\Main\ObjectPropertyException;
use Bitrix\Main\SystemException;
use Bitrix\Main\Web\HttpClient;
use Bitrix\Main\Web\Json;
use \Bitrix\Crm\Service;
use Exception;

class Ticket
{
    const TICKET_ENTITY_TYPE_ID = 1050;
    const UF_RESUMES = [
        'cancel' => 701, // ID поля "Резюме" - Заказы - Отмена заказа через приложение (прод)
        'return' => 703, // ID поля "Резюме" - Возврат - Возврат через приложение (прод)
    ];
    /** @var array */
    protected static array $api = [];
    protected static array $arTopics = [
        'cancel' => 'hm.bitrix.order.cancel.request',
        'return' => 'hm.bitrix.order.return.request',
    ];
    protected static array $arResumes = [];
    protected static bool|null $testMode = null;
    protected static int $userAssignedId = 0;
    /**
     * @throws LoaderException
     */
    public function __construct()
    {
        Loader::includeModule('crm');
        self::$api = self::getApi();
    }

    private static function getApi(): array
    {
        if (!empty(self::$api))
            return self::$api;

        $api = \Hfs\Integration\Kafka\Main::getApi();
        self::$api = $api;
        return $api;
    }
    private static function getTopic($type = 'cancel')
    {
        $topic = self::$arTopics[$type];
        if(self::getTestMode())
            $topic .= '.qa9';
        return $topic;
    }
    private static function getTestMode(): bool
    {
        if(self::$testMode !==null)
            return self::$testMode;

        self::$testMode = \Hfs\Integration\Kafka\Main::getTestMode();
        return self::$testMode;
    }

    /**
     * @throws Exception
     */
    private static function getKafkaData($type = 'cancel'): array
    {
        $topic = self::getTopic($type);
        $moduleId = \Hfs\Integration\General::MODULE_ID;
        $groupId = Option::get($moduleId, 'kafka_api_group_id', 'bitrix-integration');

        $isProd = \Hfs\Integration\General::isProd();
        if(!$isProd) {
            $kafkaData = [];
        }
        else{
            $kafka = new Kafka();
            $kafkaData = $kafka->getMessagesFromTopic(
                topic: $topic,
                timeout: 2000,
                messagesCount: 5,
                groupId: $groupId,
                commitOffsets: true
            );
        }

        $isProdStr = $isProd ? 'PROD' : 'DEV';

        \Bitrix\Main\Diag\Debug::writeToFile('' . date('d.m.Y H:i:s'), '====='.__FILE__.'======', "/local/test/logs/kafka/__w4a_kafka_data_" . date('Y-m-d') . ".log");
        \Bitrix\Main\Diag\Debug::writeToFile(print_r($isProdStr, true), '$isProdStr: ' . date('d.m.Y H:i:s'), "/local/test/logs/kafka/__w4a_kafka_data_" . date('Y-m-d') . ".log");
        \Bitrix\Main\Diag\Debug::writeToFile(print_r($kafkaData, true), '$kafkaData: ' . date('d.m.Y H:i:s'), "/local/test/logs/kafka/__w4a_kafka_data_" . date('Y-m-d') . ".log");
        return $kafkaData;
    }

    /**
     * @throws LoaderException
     * @throws ArgumentException
     * @throws Exception
     */
    public static function agent($i = 0): string
    {
        $check = \Hfs\Integration\Kafka\Main::checkAccess();

        if (empty($check['success']) || $check['success'] !== true) {
            $arLogFields = [
                'UF_TOPIC'      => '0',
                'UF_JSON'       => json_encode($check, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'UF_CONTACT'    => '0',
                'UF_CONTACT_ID' => '0',
                'UF_ORDER_NUM'  => '0',
                'UF_TICKET'     => '0',
                'UF_RESULT'     => 'ERROR: 404',
            ];

            \Hfs\Integration\Kafka\Log::addKafkaOrderLog($arLogFields);

            return '\Hfs\Integration\Kafka\Ticket::agent(9999);';
        }

        loader::includeModule('crm');
        $isMessages = false;
        foreach (self::$arTopics as $type => $topic){
            $kafkaData = self::getKafkaData($type);

            $messages = $kafkaData['messages'];

            if(empty($messages))
                continue;

            $isMessages = true;
            $arData = [];
            foreach ($messages as $message) {
                $contactId = 0;
                $payload = Json::decode($message['payload']);
                $iin = $payload['customer']['iin'] ?? '';
                if(!empty($iin)){
                    $contactId = self::getContactId($iin);
                    if(empty($contactId)) {
                        $db = new \CCrmContact(false);
                        $contactFields = [
                            'NAME' => $payload['customer']['firstName'],
                            'LAST_NAME' => $payload['customer']['lastName'],
                            'SECOND_NAME' => $payload['customer']['middleName'],
                            'UF_CRM_1741017927220' => $iin,
                        ];
                        $contactId = $db->Add($contactFields);
                    }
                }
                $payload['type'] = $type;
                $checkDuble = self::checkDuble($message);
                if(!empty($checkDuble)){
                    \Bitrix\Main\Diag\Debug::writeToFile('' . date('d.m.Y H:i:s'), '====='.__FILE__.'======', "/local/test/logs/kafka/__w4a_kafka_duble_" . date('Y-m-d') . ".log");
                    \Bitrix\Main\Diag\Debug::writeToFile(print_r($checkDuble, true), '$checkDuble: ' . date('d.m.Y H:i:s'), "/local/test/logs/kafka/__w4a_kafka_duble_" . date('Y-m-d') . ".log");
                    \Bitrix\Main\Diag\Debug::writeToFile(print_r($message, true), '$message: ' . date('d.m.Y H:i:s'), "/local/test/logs/kafka/__w4a_kafka_duble_" . date('Y-m-d') . ".log");
                }

                $ticketId = 0;
                if(empty($checkDuble))
                    $ticketId = self::createTicketNew($payload, $contactId);

                $arData[] = $payload;

                $arLogFields = [
                    'UF_TOPIC' => $message['topic'],
                    'UF_JSON' => $message['payload'],
                    'UF_CONTACT' => $contactId,
                    'UF_CONTACT_ID' => $contactId,
                    'UF_ORDER_NUM' => $payload['orderNumber'],
                    'UF_TICKET' => $ticketId,
                    'UF_RESULT' => empty($checkDuble)?'OK':'DUBLE_' . $checkDuble,
                ];

                \Hfs\Integration\Kafka\Log::addKafkaOrderLog($arLogFields);
            }
        }
        if(!$isMessages)
            return '\Hfs\Integration\Kafka\Ticket::agent(0);';

        $i++;
        return '\Hfs\Integration\Kafka\Ticket::agent(' . $i . ');';
    }

    private static function getContactId($iin): int
    {
        $contact = \Bitrix\Crm\ContactTable::getList([
            'filter' => ['=UF_CRM_1741017927220' => $iin],
            'select' => ['ID'],
            'limit' => 1,
            'order' => ['ID' => 'DESC']
        ])->fetch();
        return (int)$contact['ID'] ?? 0;
    }

    /**
     * @throws LoaderException
     * @throws Exception
     */

    private static function createTicket($payload = [], $contactId = 0): int
    {
        Loader::includeModule('crm');
        $container = Service\Container::getInstance();
        $factory = $container->getFactory( self::TICKET_ENTITY_TYPE_ID );
        $dataClass = $factory->getDataClass();

        $type = $payload['type'] ?? '';
        $resumeId = self::UF_RESUMES[$type] ?? 0;
        $arResumes = self::getResumes();

        $title = $arResumes[$resumeId]['VALUE'] ?? 'Тикет';
        $CATEGORY_ID = 13;
        $STAGE_ID = 'DT1050_13:NEW';
        $initialFields = [
            'TITLE' => $title,
            'CATEGORY_ID' => $CATEGORY_ID,
            'UF_CRM_6_1740582961' => $resumeId, // Резюме: Возврат
            'UF_CRM_6_1740585196' => $payload['orderNumber'], // Order #
            'UF_CRM_6_1740585316' => $payload['reason'], // Описание тикета
            'CREATED_BY' => \Hfs\Integration\General::getBotId(),
            'MOVED_BY' => \Hfs\Integration\General::getBotId(),
            'ASSIGNED_BY_ID' => self::getAssignedById(), // ответсвенный
            'STAGE_ID' => $STAGE_ID
        ];
        $res = $dataClass::add($initialFields);
        if($res->isSuccess()){
            $id = (int)$res->getId();
            $arFields = [
                'TITLE' => $title . ": #" . $id,
                'CONTACT_ID' => $contactId
            ];
            $res = $dataClass::update($id, $arFields);

            # Пишем в "Журнал событий для отчетов"
            $arFields['ID'] = $id;
            # Стадия сделки
            $fieldName = 'STAGE_ID';
            $arFields['STAGE_ID'] = $STAGE_ID;
            \Hfs\History\Log::addHistoryLogAgent($fieldName, $arFields, 'TICKET');

            # Ответственный
            $fieldName = 'ASSIGNED_BY_ID';
            $arFields['ASSIGNED_BY_ID'] = self::getAssignedById();
            \Hfs\History\Log::addHistoryLogAgent($fieldName, $arFields, 'TICKET');


            return $id;
        }else{
            return 0;
        }
    }

    /**
     * @throws LoaderException
     * @throws Exception
     */
    private static function createTicketNew($payload = [], $contactId = 0): int
    {
        Loader::includeModule('crm');

        $type = $payload['type'] ?? '';
        $resumeId = self::UF_RESUMES[$type] ?? 0;
        $arResumes = self::getResumes();

        $title = $arResumes[$resumeId]['VALUE'] ?? 'Тикет';
        $CATEGORY_ID = 13;
        $STAGE_ID = 'DT1050_13:NEW';

        $container = Service\Container::getInstance();
        $factory   = $container->getFactory(self::TICKET_ENTITY_TYPE_ID);

        if (!$factory) {
            \CEventLog::Add([
                "SEVERITY" => "ERROR",
                "AUDIT_TYPE_ID" => "KAFKA_AGENT_ERROR",
                "MODULE_ID" => "crm",
                "DESCRIPTION" => "Factory for type " . self::TICKET_ENTITY_TYPE_ID . " not found"
            ]);
            return 0;
        }

        try {
            $item = $factory->createItem();

            $item->setTitle($title);
            $item->setCategoryId($CATEGORY_ID);
            $item->setStageId($STAGE_ID);
            $item->setAssignedById(self::getAssignedById()); // ответсвенный

            // UF-поля
            $item->set('UF_CRM_6_1740582961', $resumeId);
            $item->set('UF_CRM_6_1740585196', $payload['orderNumber']); // Order #
            $item->set('UF_CRM_6_1740585316', $payload['reason']); // Описание тикета
            $item->set('UF_CRM_6_DESCRIPTION_USER', $payload['reason']); // Описание от пользователя
            $item->set('UF_CRM_6_RESULT_CANCEL_RETURN', null); //Результат для резюме отмена/возврат
            $item->set('UF_CRM_6_FROM_KAFKA', 1); //из kafka

            $item->set('CREATED_BY', \Hfs\Integration\General::getBotId());
            $item->set('MOVED_BY', \Hfs\Integration\General::getBotId());

            // Привязка контакта
            if ($contactId > 0) {
                $item->setContactId($contactId);
            }

            // Создаем контекст, чтобы обойти ограничения прав, если агент запускается под System
            $context = new \Bitrix\Crm\Service\Context();
            $context->setUserId(\Hfs\Integration\General::getBotId());

            // Можно временно отключить проверку прав доступа, если агент падает на "Access Denied"
            //$context->setScope(\Bitrix\Crm\Service\Context::SCOPE_TASK);

            // Операция добавления
            $operation = $factory->getAddOperation($item, $context);

            // Отключаем проверки полей, если вдруг что-то обязательное не заполнено
            //$operation->disableCheckFields();

            $result = $operation->launch();
            $id = $item->getId();

            if ($result->isSuccess()) {

                // Обновляем заголовок
                $item->setTitle($title . ": #" . $id);

                // Для обновления используем новую операцию
                $updateOperation = $factory->getUpdateOperation($item, $context);
                $updateOperation->launch();

                return $id;
            } else {
                // Логируем ошибки создания
                $errors = implode(', ', $result->getErrorMessages());
                \CEventLog::Add([
                    "SEVERITY" => "ERROR",
                    "AUDIT_TYPE_ID" => "KAFKA_TICKET_CREATE_FAIL",
                    "MODULE_ID" => "crm",
                    "DESCRIPTION" => "Errors: " . $errors
                ]);
                return 0;
            }
        } catch (\Throwable $e) {
            // ГЛАВНОЕ: Ловим исключение, чтобы агент не упал
            \CEventLog::Add([
                "SEVERITY" => "ERROR",
                "AUDIT_TYPE_ID" => "KAFKA_AGENT_EXCEPTION",
                "MODULE_ID" => "crm",
                "DESCRIPTION" => $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine()
            ]);
            return 0;
        }
    }

    private static function getAssignedById(): int
    {
        if (!empty(self::$userAssignedId))
            return self::$userAssignedId;
        $module_id = \Hfs\Integration\Kafka\Main::MODULE_ID;
        self::$userAssignedId = (int)Option::get($module_id, 'kafka_assigned_by_id', '');
        return self::$userAssignedId;
    }
    public static function getResumes(): array
    {
        if(!empty(self::$arResumes))
            return self::$arResumes;

        # RESUME в Тикетах
        $rs = \CUserFieldEnum::GetList(
            $aSort = array( 'SORT' => 'ASC', 'ID' => 'ASC'),
            $aFilter = array(
                'USER_FIELD_ID' => 194,
                'ID' => array_values(self::UF_RESUMES)
            )
        );
        $arResult = [];
        while ($ar = $rs->Fetch()){
            $arResult[$ar['ID']] = $ar;
        }
        self::$arResumes = $arResult;
        return self::$arResumes;
    }

    /**
     * @throws LoaderException
     * @throws ArgumentException
     * @throws ObjectPropertyException
     * @throws SystemException
     */
    private static function checkDuble($message): false|int
    {
        //$orderNum = (string)$payload['orderNumber'];
        //return \Hfs\Integration\Kafka\Log::checkDoubleByOrder($orderNum);
        return \Hfs\Integration\Kafka\Log::checkDouble($message);
    }
}