<?php

namespace Hfs\Integration\C1;

use Bitrix\Main\ArgumentException;
use Bitrix\Main\ArgumentNullException;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\LoaderException;
use Bitrix\Main\ObjectPropertyException;
use Bitrix\Main\SystemException;
use Bitrix\Main\Web\HttpClient;
use Bitrix\Main\Web\Json;

class Main{
    /** @var string  */
    const MODULE_ID = 'hfs.integration';
    /** @var array */
    protected static array $api = [];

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

        $moduleId = self::MODULE_ID;
        $api = [
            'url' => Option::get($moduleId, 'c1_api_url', ''),
            'user' => Option::get($moduleId, 'c1_api_user', ''),
            'pwr' => Option::get($moduleId, 'c1_api_pwr', ''),
        ];
        self::$api = $api;
        return $api;
    }

    /**
     * Проверка доступа к 1C через Web service.
     * Делает запрос к 1C, используя Basic-авторизацию (user:pwr).
     *
     * @return array{
     *     success: bool,
     *     status: int|null,
     *     message: string,
     *     data?: array|null
     * }
     * @throws ArgumentException
     */
    public static function checkAccess(): array
    {
        $api = self::getApi();

        // Базовая валидация настроек
        if (empty($api['url']) || empty($api['user']) || empty($api['pwr'])) {
            return [
                'success' => false,
                'status' => null,
                'message' => 'Не заданы параметры подключения к 1С: URL, User или Password.',
                'data' => null,
            ];
        }
        $data = ['values' => ['123456789012']]; // Данные для отправки
        $check = self::send($data);
        if(!$check['success']){
            return [
                'success' => false,
                'status' => $check['status'] ?? null,
                'message' => 'API 1С НЕ доступна (status: ' . $check['status'] . ').',
                'data' => null,
            ];
        }
        return [
            'success' => true,
            'status' => 200,
            'message' => 'API 1С доступна.',
            'data' => null,
        ];
    }

    /**
     * @param array $data
     *   ['values' => ['123456789012']]
     *   ['values' => []]
     *@throws ArgumentException
     */
    public static function send(array $data): array
    {
        $url = self::getApi()['url'];
        $user = self::getApi()['user'];
        $pwr = self::getApi()['pwr'];

        // Инициализация cURL
        $ch = curl_init($url);

        // Настройка заголовков
        $headers = [
            'Content-Type: application/json',
            'Authorization: Basic ' . base64_encode("$user:$pwr") // Базовая авторизация [6]
        ];

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data)); // Отправка JSON
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30); // Таймаут
        curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC); // Способ авторизации


        // Выполнение запроса
        $response = curl_exec($ch);
        curl_close($ch);

        if (curl_errno($ch)) {
            return [
                'success' => false,
                'status' => 401,
                'result' => curl_error($ch),
            ];
        }
        if (empty($response)) {
            return [
                'success' => false,
                'status' => 402,
                'result' => null,
            ];
        }

        $arResult = Json::decode($response);
        return [
            'success' => true,
            'status' => 200,
            'result' => $arResult,
        ];
    }
}
