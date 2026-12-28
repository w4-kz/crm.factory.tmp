<?php

namespace Hfs\Integration\Hh;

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
            'url' => Option::get($moduleId, 'hh_api_url', ''),
            'access_token' => Option::get($moduleId, 'hh_api_access_token', ''),
            'token_type' => Option::get($moduleId, 'hh_api_token_type', ''),
            'refresh_token' => Option::get($moduleId, 'hh_api_refresh_token', ''),
            'expires_in' => Option::get($moduleId, 'hh_api_expires_in', ''),
            'client_id' => Option::get($moduleId, 'hh_api_client_id', ''),
            'client_secret' => Option::get($moduleId, 'hh_api_client_secret', ''),
        ];
        self::$api = $api;
        return $api;
    }

    public static function refreshToken(): string
    {
        $api = self::getApi(); // забираем все текущие настройки из b_option

        // валидация входных данных
        if (empty($api['client_id']) || empty($api['client_secret'])) {
            return "Не указаны Client ID или Client Secret в настройках.";
        }

        if (empty($api['refresh_token'])) {
            return "В настройках отсутствует refresh_token.";
        }

        // готовим запрос
        $http = new \Bitrix\Main\Web\HttpClient();
        $http->setHeader('Content-Type', 'application/x-www-form-urlencoded', true);

        $response = $http->post($api['url'] ?: 'https://api.hh.kz/token', http_build_query([
            'grant_type'    => 'refresh_token',
            'refresh_token' => $api['refresh_token'],
            'client_id'     => $api['client_id'],
            'client_secret' => $api['client_secret'],
        ]));

        $newData = json_decode($response, true);

        // обработка результата
        if (isset($newData['access_token'])) {

            $expiresTimestamp = time() + (int)$newData['expires_in'];
            $expiresFormatted = date('d.m.Y H:i', $expiresTimestamp);

            // обновляем данные в базе
            Option::set(self::MODULE_ID, 'hh_api_access_token', $newData['access_token']);
            Option::set(self::MODULE_ID, 'hh_api_refresh_token', $newData['refresh_token']);
            Option::set(self::MODULE_ID, 'hh_api_token_type', $newData['token_type'] ?? 'bearer');
            Option::set(self::MODULE_ID, 'hh_api_expires_in', $expiresFormatted);

            // синхронно обновляем self::$api, чтобы не тянуть старое
            self::$api['access_token']  = $newData['access_token'];
            self::$api['refresh_token'] = $newData['refresh_token'];
            self::$api['token_type']    = $newData['token_type'] ?? 'bearer';
            self::$api['expires_in']    = $expiresFormatted;

            return "Токен успешно обновлён. Новый срок действия: {$expiresFormatted}";
        }

        if (isset($newData['error_description'])) {
            return "Ошибка: " . $newData['error_description'];
        }

        return "Ошибка при обновлении токена: " . $response;
    }

    public static function refreshTokenAgent(): string
    {
        $api = self::getApi();

        if (empty($api['refresh_token']) || empty($api['client_id']) || empty($api['client_secret'])) {
            return '\Hfs\Integration\Hh\Main::refreshTokenAgent();';
        }

        $refresh_token = $api['refresh_token'];
        $clientId      = $api['client_id'];
        $clientSecret  = $api['client_secret'];
        $expires_in = strtotime($api['expires_in']);

        // Проверяем, если токен ещё действителен (за час)
        if (time() < $expires_in - 3600) {
            return '\Hfs\Integration\Hh\Main::refreshTokenAgent();';
        }

        $http = new HttpClient();
        $http->setHeader('Content-Type', 'application/x-www-form-urlencoded', true);

        $response = $http->post('https://api.hh.kz/token', http_build_query([
            'grant_type'    => 'refresh_token',
            'refresh_token' => $refresh_token,
            'client_id'     => $clientId,
            'client_secret' => $clientSecret,
        ]));

        $newData = json_decode($response, true);

        if (isset($newData['access_token'])) {
            // Сохраняем всё в опции

            Option::set(self::MODULE_ID, 'hh_api_access_token', $newData['access_token']);
            Option::set(self::MODULE_ID, 'hh_api_refresh_token', $newData['refresh_token']);
            Option::set(self::MODULE_ID, 'hh_api_token_type', $newData['token_type'] ?? 'bearer');
            Option::set(self::MODULE_ID, 'hh_api_expires_in', date('d.m.Y H:i', time() + $newData['expires_in']));
        }

        return '\Hfs\Integration\Hh\Main::refreshTokenAgent();';
    }

    /**
     * Авторизация работодателя HH прямо из админки (inline)
     * Обрабатывает redirect от HH и сохраняет токен
     *
     * @param string|null $code Код авторизации HH из $_GET
     * @return string HTML-сообщение для отображения в админке
     */
    public static function authorizeInline(?string $code = null): string
    {
        $api = self::getApi();

        $clientId     = $api['client_id']     ?? Option::get(self::MODULE_ID, 'hh_api_client_id', '');
        $clientSecret = $api['client_secret'] ?? Option::get(self::MODULE_ID, 'hh_api_client_secret', '');
        $redirectUri  = self::getAdminRedirectUri();

        if (!$clientId || !$clientSecret) {
            return "⚠️ Укажите Client ID и Client Secret в настройках.";
        }

        // Если нет кода — просто редиректим на HH
        if (empty($code)) {
            $authUrl = 'https://hh.ru/oauth/authorize?response_type=code'
                . '&client_id=' . urlencode($clientId)
                . '&redirect_uri=' . urlencode($redirectUri)
                . '&scope=employer_resumes';

            LocalRedirect($authUrl);
            exit;
        }

        // Если есть код — обменять его на токен
        $http = new \Bitrix\Main\Web\HttpClient();
        $http->setHeader('Content-Type', 'application/x-www-form-urlencoded', true);

        $response = $http->post('https://api.hh.kz/token', http_build_query([
            'grant_type' => 'authorization_code',
            'client_id' => $clientId,
            'client_secret' => $clientSecret,
            'code' => $code,
            'redirect_uri' => $redirectUri
        ]));

        $data = json_decode($response, true);

        if (isset($data['access_token'])) {
            $expiresAt = time() + (int)$data['expires_in'];
            $expiresFormatted = date('d.m.Y H:i', $expiresAt);

            // Сохраняем в Bitrix
            Option::set(self::MODULE_ID, 'hh_api_access_token', $data['access_token']);
            Option::set(self::MODULE_ID, 'hh_api_refresh_token', $data['refresh_token']);
            Option::set(self::MODULE_ID, 'hh_api_token_type', $data['token_type']);
            Option::set(self::MODULE_ID, 'hh_api_expires_in', $expiresFormatted);

            // Обновляем кэш
            self::$api['access_token']  = $data['access_token'];
            self::$api['refresh_token'] = $data['refresh_token'];
            self::$api['token_type']    = $data['token_type'];
            self::$api['expires_in']    = $expiresFormatted;

            return "✅ Авторизация успешна. Токен действует до {$expiresFormatted}";
        }

        return "❌ Ошибка авторизации: " . htmlspecialchars($response);
    }

    /**
     * Возвращает redirect_uri для админки Bitrix
     * Используется для inline-авторизации HH
     *
     * @return string
     */
    public static function getAdminRedirectUri(): string
    {
        global $APPLICATION;
        $curPage = $APPLICATION->GetCurPage();
        $moduleId = self::MODULE_ID;
        return (isset($_SERVER['HTTPS']) ? 'https://' : 'http://') .
            $_SERVER['HTTP_HOST'] . $curPage . '?mid=' . $moduleId . '&lang=ru';
    }

    /**
     * Возвращает Активные платные API-услуги для админки Bitrix
     *
     * @return array
     */
    public static function payableApiActions(): array
    {
        $result = [];

        $api = self::getApi(); // забираем все текущие настройки из b_option

        if (empty($api['access_token'])) {
            return [];
        }

        $accessToken = $api['access_token'];

        $http = new HttpClient([
            'streamTimeout' => 30,
            'socketTimeout' => 30,
        ]);

        $http->setHeader('User-Agent', 'BitrixEmployerIntegration/1.0');
        $http->setHeader('Authorization', 'Bearer '.$accessToken);
        $http->setHeader('Accept', 'application/json');

        //Вначале получаем id пользователя в HH
        $meUrl = 'https://api.hh.ru/me'; //Узнаём employer_id через /me
        $meResponse = $http->get($meUrl);

        $meData = json_decode($meResponse, true);
        $employerId   = $meData['employer']['id'] ?? null;

        // 2) Получаем активные платные услуги API
        $servicesUrl = 'https://api.hh.ru/employers/'.$employerId.'/services/payable_api_actions/active';
        $servicesResponse = $http->get($servicesUrl);
        $statusServices   = $http->getStatus();

        $servicesData = json_decode($servicesResponse, true);
        // Приводим к массиву items
        $items = [];
        if (isset($servicesData['items']) && is_array($servicesData['items'])) {
            $items = $servicesData['items'];
        } elseif (is_array($servicesData)) {
            $items = $servicesData;
        }

        // Ищем конкретно пакет API_LIMITED (если есть)
        $apiPackage = null;
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            if (($item['service_type']['id'] ?? null) === 'API_LIMITED') {
                $apiPackage = $item;
                break;
            }
        }
        // Если не нашли API_LIMITED — берём первый для отображения
        if (!$apiPackage && !empty($items)) {
            $apiPackage = $items[0];
        }

        $serviceName = '';
        $activatedAt = null;
        $expiresAt   = null;
        $initial = null;
        $actual  = null;

        if ($apiPackage) {
            $serviceName = $apiPackage['service_type']['name'] ?? $apiPackage['service_type']['id'] ?? 'Сервис';
            $activatedAt = $apiPackage['activated_at'];
            $expiresAt   = $apiPackage['expires_at'];

            $initial = (int)($apiPackage['balance']['initial'] ?? 0);
            $actual  = (int)($apiPackage['balance']['actual'] ?? 0);
        }

        $result['name_services'] = $serviceName;
        $result['http_status'] = $statusServices;
        $result['activate_date'] = $activatedAt;
        $result['expires_date'] = $expiresAt;
        $result['initial'] = $initial;
        $result['actual'] = $actual;

        return $result;
    }

}
