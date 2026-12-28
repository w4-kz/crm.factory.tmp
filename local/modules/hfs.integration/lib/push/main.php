<?php

namespace Hfs\Integration\Push;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\LoaderException;
class Main{
    /** @var integer */
    const TPL_QTY = 3;

    /** @var bool */
    protected static bool $isMesCleanStr = true; // TRUE - сообщение в 1 строку
    /** @var array */
    protected static array $api = [];
    protected static bool|null $testMode = null;

    /**
     * @throws LoaderException
     */
    public function __construct()
    {
        Loader::includeModule('crm');
        self::$api = self::getApi();
    }
    public static function getApi(): array
    {
        if(!empty(self::$api))
            return self::$api;

        $moduleId = \Hfs\Integration\General::MODULE_ID;
        self::$testMode = self::getTestMode();

        if(self::$testMode) {
            $endpoint = Option::get($moduleId, 'push_api_endpoint_test', '');
        }
        else {
            $endpoint = Option::get($moduleId, 'push_api_endpoint', '');
        }
        $api = [
            'endpoint' => $endpoint,
        ];
        for($i=1; $i <= self::TPL_QTY; $i++) {
            $tpl = Option::get($moduleId, 'push_template_' . $i, '');
            if (self::$isMesCleanStr)
                $tpl = self::cleanStr($tpl);

            $api['tpl_' . $i] = $tpl;
        }
        self::$api = $api;
        return self::$api;
    }
    public static function getTestMode(): bool
    {
        if(self::$testMode !==null)
            return self::$testMode;

        $moduleId = \Hfs\Integration\General::MODULE_ID;

        self::$testMode = !(Option::get($moduleId, 'push_test_mode', 'N') == 'N');
        return self::$testMode;
    }

    private static function cleanStr(string $str): string
    {
        return str_replace(["\r", "\n"], '', $str);
    }
    /**
     * Отправляет push-уведомление через cURL на указанный сервис.
     *
     * @param string $iin IIN получателя
     * @param string $message Сообщение в формате строки с параметрами
     * @param string $phoneNumber Номер телефона получателя
     * @param int $eventId ID события
     * @return string|bool Ответ от сервера или false в случае ошибки
     */
    private function send(string $iin, string $message, string $phoneNumber, int $eventId): string|bool
    {
        if (empty($iin) || empty($message) || empty($phoneNumber) || empty($eventId))
            return false;

        $api = self::getApi();
        $endpoint = $api['endpoint'];
        $body = [
            'iin' => $iin,
            'message' => $message,
            'phoneNumber' => $phoneNumber,
            'eventId' => $eventId,
        ];

        $ch = curl_init($endpoint);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

        $response = curl_exec($ch);

        if (curl_errno($ch)) {
            // Обработка ошибки cURL
            return false;
        }

        curl_close($ch);

        return $response;
    }
    public static function sendPush($iin, $orderId, $tplId = 1): bool|string
    {
        $phoneNumber = '77010000000';
        $eventId = 2;
        $moduleId = \Hfs\Integration\General::MODULE_ID;

        if(self::getTestMode())
            $iin = Option::get($moduleId, 'push_api_iin_test', '');

        $api = self::getApi();
        $tpl = $api['tpl_' . $tplId];
        $message = 'title=Halyk Market;';
        $message .= "advertiseText=" . str_replace('{{order_id}}', $orderId, $tpl) . ";";
        $message .= "imageHeight=0;";
        $message .= "onlyPush=true";

        return (new self())->send($iin, $message, $phoneNumber, $eventId);
    }
}