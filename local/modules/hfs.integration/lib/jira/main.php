<?php

namespace Hfs\Integration\Jira;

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
            'url' => Option::get($moduleId, 'jira_api_url', ''),
            'email' => Option::get($moduleId, 'jira_api_email', ''),
            'token' => Option::get($moduleId, 'jira_api_token', ''),
        ];
        self::$api = $api;
        return $api;
    }

    /**
     * Проверка доступа к Jira через REST API.
     * Делает запрос к /rest/api/3/myself, используя Basic-авторизацию (email:token).
     *
     * @return array{
     *     success: bool,
     *     status: int|null,
     *     message: string,
     *     data?: array|null
     * }
     */
    public static function checkAccess(): array
    {
        $api = self::getApi();

        // Базовая валидация настроек
        if (empty($api['url']) || empty($api['email']) || empty($api['token'])) {
            return [
                'success' => false,
                'status' => null,
                'message' => 'Не заданы параметры подключения к Jira: URL, Email или Token.',
                'data' => null,
            ];
        }

        $baseUrl = rtrim((string)$api['url'], '/');
        $endpoint = $baseUrl . '/rest/api/3/myself';

        $http = new HttpClient([
            'timeout' => 10,
            'streamTimeout' => 10,
            'socketTimeout' => 10,
        ]);

        // Заголовки
        $http->setHeader('Accept', 'application/json', true);
        $http->setHeader('Content-Type', 'application/json', true);

        // Basic auth (email:token)
        $auth = base64_encode($api['email'] . ':' . $api['token']);
        $http->setHeader('Authorization', 'Basic ' . $auth, true);

        try {
            $response = $http->get($endpoint);
            $status = (int)$http->getStatus();

            if ($response === false) {
                return [
                    'success' => false,
                    'status' => $status ?: null,
                    'message' => 'Не удалось выполнить запрос к Jira API.',
                    'data' => null,
                ];
            }

            // Попробуем распарсить ответ как JSON
            $decoded = null;
            try {
                $decoded = $response !== '' ? Json::decode($response) : null;
            } catch (\Throwable $e) {
                // Ответ не JSON — оставим как есть
                $decoded = false;
            }

            // Разбор статусов
            if ($status === 200) {
                return [
                    'success' => true,
                    'status' => $status,
                    'message' => 'Подключение к Jira успешно.',
                    'data' => is_array($decoded) ? $decoded : null,
                ];
            }

            if ($status === 401) {
                return [
                    'success' => false,
                    'status' => $status,
                    'message' => 'Ошибка авторизации в Jira (401). Проверьте Email/Token.',
                    'data' => is_array($decoded) ? $decoded : null,
                ];
            }

            if ($status === 403) {
                return [
                    'success' => false,
                    'status' => $status,
                    'message' => 'Доступ к Jira запрещён (403). Недостаточно прав или ограничения IP.',
                    'data' => is_array($decoded) ? $decoded : null,
                ];
            }

            if ($status === 404) {
                return [
                    'success' => false,
                    'status' => $status,
                    'message' => 'Эндпоинт Jira не найден (404). Проверьте URL и версию API.',
                    'data' => is_array($decoded) ? $decoded : null,
                ];
            }

            return [
                'success' => false,
                'status' => $status,
                'message' => 'Неуспешный ответ Jira API: ' . $status,
                'data' => is_array($decoded) ? $decoded : null,
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'status' => null,
                'message' => 'Исключение при обращении к Jira API: ' . $e->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * Проверка срока действия токена Jira.
     * Ожидаемый формат даты в настройке: DD.MM.YYYY (до конца дня 23:59:59).
     *
     * @param int $warnDays за сколько дней до окончания считать "скоро истекает"
     * @return array{
     *   success: bool,
     *   expired: bool,
     *   soon: bool,
     *   daysLeft: int|null,
     *   validUntil: string|null,
     *   message: string
     * }
     */
    public static function checkTokenExpiry(int $warnDays = 30): array
    {
        $moduleId = self::MODULE_ID;
        $dateStr = Option::get($moduleId, 'jira_api_token_date_end', '');

        if ($dateStr === '') {
            return [
                'success' => false,
                'expired' => false,
                'soon' => false,
                'daysLeft' => null,
                'validUntil' => null,
                'message' => 'Не указана дата окончания срока токена.',
            ];
        }

        // Парсим дату, считаем окончание дня 23:59:59
        $dt = \DateTimeImmutable::createFromFormat('d.m.Y H:i:s', $dateStr . ' 23:59:59');
        if (!$dt) {
            // Попытка распарсить без времени, на случай лишних пробелов
            $dtBase = \DateTimeImmutable::createFromFormat('d.m.Y', trim($dateStr));
            if ($dtBase) {
                $dt = $dtBase->setTime(23, 59, 59);
            }
        }

        if (!$dt) {
            return [
                'success' => false,
                'expired' => false,
                'soon' => false,
                'daysLeft' => null,
                'validUntil' => $dateStr,
                'message' => 'Неверный формат даты окончания токена. Ожидается DD.MM.YYYY.',
            ];
        }

        $now = new \DateTimeImmutable('now');
        $expired = $dt < $now;

        $daysLeft = null;
        $soon = false;

        if (!$expired) {
            $interval = $now->diff($dt);
            // $interval->days всегда неотрицательное; токен не истёк, значит корректно
            $daysLeft = (int)$interval->days;
            $soon = $daysLeft <= $warnDays;
        } else {
            $daysLeft = 0;
        }

        $message = $expired
            ? 'Срок действия токена истёк.'
            : ($soon ? 'Срок действия токена скоро истекает.' : 'Срок действия токена в норме.');

        return [
            'success' => !$expired,
            'expired' => $expired,
            'soon' => $soon,
            'daysLeft' => $daysLeft,
            'validUntil' => $dt->format('d.m.Y'),
            'message' => $message,
        ];
    }

    /**
     * @description Метод перенесен в class: \Hfs\Integration\Jira\Issue::createIssue()
     * @param array $payload
     * @return array{
     *   success: bool,
     *   status: int|null,
     *   message: string,
     *   key?: string|null,
     *   id?: string|null,
     *   self?: string|null,
     *   data?: array|null
     * }
     */
    public static function createIssue(array $payload): array
    {
        return \Hfs\Integration\Jira\Issue::createIssue($payload);
    }
}
