<?php

namespace Hfs\Integration\Jira;

use Bitrix\Main\ArgumentException;
use Bitrix\Main\ArgumentNullException;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Crm\Service\Container;
use Bitrix\Main\LoaderException;
use Bitrix\Main\ObjectPropertyException;
use Bitrix\Main\SystemException;
use Bitrix\Main\Web\HttpClient;
use Bitrix\Main\Web\Json;
use Bitrix\Crm\Service;
use Bitrix\Main\Diag\Debug;
use Bitrix\Main\UserGroupTable;

class Issue{
    /** @var array */
    protected static array $api = [];
    protected static int $ticketLimitRequest = 5;
    const TICKET_ENTITY_TYPE_ID = 1050;
    private static string $jiraDebugLog = '';
    private static string $entityTypeId     = '';
    private static string $templateId     = '';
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
        if(!empty(self::$api))
            return self::$api;

        $api = \Hfs\Integration\Jira\Main::getApi();
        self::$api = $api;
        return $api;
    }
    private static function getJiraDebugLog(): string
    {
        if(!empty(self::$jiraDebugLog))
            return self::$jiraDebugLog;

        $jiraDebugLog = '';
        if(\Bitrix\Main\Loader::includeModule('hfs.main')) {
            $jiraDebugLog = \Hfs\Main\Config::getOption('JIRA_DEBUG_LOG');

            self::$jiraDebugLog = $jiraDebugLog;
        }
        return $jiraDebugLog;
    }
    /**
     * Создание задачи в Jira через REST API.
     *
     * Пример вызова (короткая форма):
     * Hfs\Integration\Jira\Main::createIssue([
     *   'projectKey' => 'TEST',
     *   'issueTypeId' => '10001', // либо 'issueTypeName' => 'Task'
     *   'summary' => 'Тестовая задача',
     *   'description' => 'Описание задачи',
     *   'assigneeAccountId' => 'accountId_assignee',
     *   'reporterAccountId' => 'accountId_reporter',
     *   'priorityId' => '3',
     *   'labels' => ['from-b24'],
     *   'custom' => ['customfield_12345' => 'value']
     * ]);
     *
     * Либо передать готовое тело через 'fields':
     * Hfs\Integration\Jira\Main::createIssue([
     *   'fields' => [
     *     'project' => ['key' => 'TEST'],
     *     'issuetype' => ['id' => '10001'],
     *     'summary' => '...',
     *     'description' => [...ADF...],
     *     // и т.д.
     *   ]
     * ]);
     *
     * @param array $payload
     *   Поддерживаемые ключи:
     *   - fields (array) — если указан, отправляется как есть
     *   - projectKey (string)
     *   - issueTypeId (string) | issueTypeName (string)
     *   - summary (string)
     *   - description (string|array) — строка будет преобразована в ADF; массив отправится как есть
     *   - assigneeAccountId (string)
     *   - reporterAccountId (string)
     *   - priorityId (string)
     *   - labels (string[])
     *   - custom (array) — любые доп. поля вида ['customfield_XXXXX' => mixed]
     *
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
        $api = self::getApi();

        // Валидация настроек
        if (empty($api['url']) || empty($api['email']) || empty($api['token'])) {
            return [
                'success' => false,
                'status' => null,
                'message' => 'Не заданы параметры подключения к Jira: URL, Email или Token.',
                'key' => null,
                'id' => null,
                'self' => null,
                'data' => null,
            ];
        }

        $baseUrl = rtrim((string)$api['url'], '/');
        $endpoint = $baseUrl . '/rest/api/3/issue';

        // Формирование полей
        if (isset($payload['fields']) && is_array($payload['fields'])) {
            $fields = $payload['fields'];
        } else {
            $fields = [];

            if (!empty($payload['projectKey'])) {
                $fields['project'] = ['key' => (string)$payload['projectKey']];
            }

            if (!empty($payload['issueTypeId'])) {
                $fields['issuetype'] = ['id' => (string)$payload['issueTypeId']];
            } elseif (!empty($payload['issueTypeName'])) {
                $fields['issuetype'] = ['name' => (string)$payload['issueTypeName']];
            }

            if (!empty($payload['summary'])) {
                $fields['summary'] = (string)$payload['summary'];
            }

            if (array_key_exists('description', $payload)) {
                // Если массив — предполагаем ADF и передаем как есть.
                // Если строка — завернем в минимальный ADF-документ.
                if (is_array($payload['description'])) {
                    $fields['description'] = $payload['description'];
                } else {
                    $desc = trim((string)$payload['description']);
                    if ($desc !== '') {
                        $fields['description'] = self::makeAdfText($desc);
                    }
                }
            }

            if (!empty($payload['assigneeAccountId'])) {
                $fields['assignee'] = ['accountId' => (string)$payload['assigneeAccountId']];
            }

            if (!empty($payload['reporterAccountId'])) {
                $fields['reporter'] = ['accountId' => (string)$payload['reporterAccountId']];
            }

            if (!empty($payload['priorityId'])) {
                $fields['priority'] = ['id' => (string)$payload['priorityId']];
            }

            if (!empty($payload['labels']) && is_array($payload['labels'])) {
                $fields['labels'] = array_values(array_filter(array_map('strval', $payload['labels']), static function ($v) {
                    return $v !== '';
                }));
            }

            if (!empty($payload['custom']) && is_array($payload['custom'])) {
                foreach ($payload['custom'] as $k => $v) {
                    $fields[$k] = $v;
                }
            }
        }

        // Базовая проверка минимально необходимых полей
        $missing = [];
        if (empty($fields['project']['key'])) {
            $missing[] = 'project.key';
        }
        if (empty($fields['issuetype']['id']) && empty($fields['issuetype']['name'])) {
            $missing[] = 'issuetype.id|issuetype.name';
        }
        if (empty($fields['summary'])) {
            $missing[] = 'summary';
        }

        if ($missing) {
            return [
                'success' => false,
                'status' => null,
                'message' => 'Отсутствуют обязательные поля: ' . implode(', ', $missing),
                'key' => null,
                'id' => null,
                'self' => null,
                'data' => ['fields' => $fields],
            ];
        }

        $body = ['fields' => $fields];

        // HTTP клиент
        $http = new \Bitrix\Main\Web\HttpClient([
            'timeout' => 15,
            'streamTimeout' => 15,
            'socketTimeout' => 15,
        ]);
        $http->setHeader('Accept', 'application/json', true);
        $http->setHeader('Content-Type', 'application/json', true);

        // Basic auth (email:token)
        $auth = base64_encode($api['email'] . ':' . $api['token']);
        $http->setHeader('Authorization', 'Basic ' . $auth, true);

        try {
            $payloadJson = \Bitrix\Main\Web\Json::encode($body, JSON_UNESCAPED_UNICODE);
            $response = $http->post($endpoint, $payloadJson);
            $status = (int)$http->getStatus();

            $decoded = null;
            if ($response !== false && $response !== '') {
                try {
                    $decoded = \Bitrix\Main\Web\Json::decode($response);
                } catch (\Throwable $e) {
                    $decoded = false;
                }
            }

            if ($status === 201) {
                // Успех создания
                return [
                    'success' => true,
                    'status' => 201,
                    'message' => 'Задача успешно создана.',
                    'key' => $decoded['key'] ?? null,
                    'id' => $decoded['id'] ?? null,
                    'self' => $decoded['self'] ?? null,
                    'data' => is_array($decoded) ? $decoded : null,
                ];
            }

            // Частые ошибки: 400 (валидация), 401 (авторизация), 403 (права), 404 (проект/тип задачи)
            $errMsg = 'Неуспешный ответ Jira API при создании задачи: ' . $status;
            if (is_array($decoded) && isset($decoded['errors'])) {
                $errMsg .= '. Ошибки: ' . json_encode($decoded['errors'], JSON_UNESCAPED_UNICODE);
            } elseif (is_array($decoded) && isset($decoded['errorMessages'])) {
                $errMsg .= '. Сообщения: ' . json_encode($decoded['errorMessages'], JSON_UNESCAPED_UNICODE);
            }

            return [
                'success' => false,
                'status' => $status ?: null,
                'message' => $errMsg,
                'key' => null,
                'id' => null,
                'self' => null,
                'data' => is_array($decoded) ? $decoded : ['request' => $body],
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'status' => null,
                'message' => 'Исключение при создании задачи в Jira: ' . $e->getMessage(),
                'key' => null,
                'id' => null,
                'self' => null,
                'data' => ['request' => $body],
            ];
        }
    }

    /**
     * Преобразует простой текст в минимальный ADF-документ для Jira.
     * @param string $text
     * @return array
     */
    private static function makeAdfText(string $text): array
    {
        return \Hfs\Integration\Jira\Config::makeAdfText($text);
    }


    /**
     * Получить информацию о задаче по ключу (включая статус).
     *
     * Пример вызова:
     * $result = Hfs\Integration\Jira\Main::getIssue('PROJ-123');
     *
     * @param string $issueKey Ключ задачи в Jira (например: PROJ-123)
     * @param array $fields Список полей для получения (если пусто — все основные поля)
     *   Примеры: ['summary', 'status', 'assignee', 'priority']
     *
     * @return array{
     *   success: bool,
     *   status: int|null,
     *   message: string,
     *   key?: string|null,
     *   id?: string|null,
     *   fields?: array|null,
     *   data?: array|null
     * }
     */
    private static function getIssue(string $issueKey, array $fields = []): array
    {
        $api = self::getApi();

        // Валидация настроек
        if (empty($api['url']) || empty($api['email']) || empty($api['token'])) {
            return [
                'success' => false,
                'status' => null,
                'message' => 'Не заданы параметры подключения к Jira: URL, Email или Token.',
                'data' => null,
            ];
        }

        // Валидация ключа задачи
        if (empty($issueKey) || trim($issueKey) === '') {
            return [
                'success' => false,
                'status' => null,
                'message' => 'Не указан ключ задачи.',
                'data' => null,
            ];
        }

        $baseUrl = rtrim((string)$api['url'], '/');
        $endpoint = $baseUrl . '/rest/api/3/issue/' . urlencode(trim($issueKey));

        // Если указаны конкретные поля, добавляем их в запрос
        if (!empty($fields)) {
            $endpoint .= '?fields=' . urlencode(implode(',', $fields));
        }

        // HTTP клиент
        $http = new HttpClient([
            'timeout' => 10,
            'streamTimeout' => 10,
            'socketTimeout' => 10,
        ]);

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

            // Парсинг JSON
            $decoded = null;
            try {
                $decoded = $response !== '' ? Json::decode($response) : null;
            } catch (\Throwable $e) {
                $decoded = false;
            }

            // Обработка успешного ответа
            if ($status === 200) {
                return [
                    'success' => true,
                    'status' => 200,
                    'message' => 'Задача успешно получена.',
                    'key' => $decoded['key'] ?? null,
                    'id' => $decoded['id'] ?? null,
                    'fields' => $decoded['fields'] ?? null,
                    'data' => is_array($decoded) ? $decoded : null,
                ];
            }

            // Обработка ошибок
            if ($status === 401) {
                return [
                    'success' => false,
                    'status' => 401,
                    'message' => 'Ошибка авторизации в Jira (401). Проверьте Email/Token.',
                    'data' => is_array($decoded) ? $decoded : null,
                ];
            }

            if ($status === 403) {
                return [
                    'success' => false,
                    'status' => 403,
                    'message' => 'Доступ к задаче запрещён (403). Недостаточно прав.',
                    'data' => is_array($decoded) ? $decoded : null,
                ];
            }

            if ($status === 404) {
                return [
                    'success' => false,
                    'status' => 404,
                    'message' => 'Задача не найдена (404). Проверьте ключ задачи: ' . $issueKey,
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
                'message' => 'Исключение при получении задачи из Jira: ' . $e->getMessage(),
                'data' => null,
            ];
        }
    }

    /**
     * Получить только статус задачи по ключу.
     * Упрощенный метод, возвращающий только информацию о статусе.
     *
     * Пример вызова:
     * $result = Hfs\Integration\Jira\Main::getIssueStatus('PROJ-123');
     *
     * @param string $issueKey Ключ задачи в Jira (например: PROJ-123)
     *
     * @return array{
     *   success: bool,
     *   status: int|null,
     *   message: string,
     *   issueKey?: string|null,
     *   statusId?: string|null,
     *   statusName?: string|null,
     *   statusDescription?: string|null,
     *   statusCategory?: string|null,
     *   statusCategoryKey?: string|null,
     *   statusColorName?: string|null,
     *   data?: array|null
     * }
     */
    private static function getIssueStatus(string $issueKey): array
    {
        // Запрашиваем только поле status для оптимизации
        $result = self::getIssue($issueKey, ['status']);

        $jiraDebugLog = self::getJiraDebugLog();

        if ($jiraDebugLog == 'Y') {
            $logFile = '/local/test/logs/jira/debugGetIssueStatus_' . date('Y-m-d') . '.log';

            \Bitrix\Main\Diag\Debug::writeToFile(
                [
                    'ts'       => date('Y-m-d H:i:s'),
                    'issueKey' => $issueKey,
                    'result'   => $result,
                ],
                'Jira::getIssueStatus',
                $logFile
            );
        }

        if (!$result['success']) {
            return $result;
        }

        // Извлекаем информацию о статусе
        $status = $result['fields']['status'] ?? null;

        if (empty($status)) {
            return [
                'success' => false,
                'status' => null,
                'message' => 'Статус не найден в ответе от Jira.',
                'data' => $result,
            ];
        }

        return [
            'success' => true,
            'status' => 200,
            'message' => 'Статус задачи успешно получен.',
            'issueKey' => $issueKey,
            'statusId' => $status['id'] ?? null,
            'statusName' => $status['name'] ?? null,
            'statusDescription' => $status['description'] ?? null,
            'statusCategory' => $status['statusCategory']['name'] ?? null,
            'statusCategoryKey' => $status['statusCategory']['key'] ?? null,
            'statusColorName' => $status['statusCategory']['colorName'] ?? null,
            'data' => [
                'status' => $status,
                'key' => $result['key'] ?? null,
                'id' => $result['id'] ?? null,
            ],
        ];
    }

    public function isIssueDone(string $issueKey, $doneKey = 'done'): bool
    {
        $result = self::getIssueStatus($issueKey);

        $jiraDebugLog = self::getJiraDebugLog();

        if ($jiraDebugLog == 'Y') {

            $statusCategoryKey = $result['statusCategoryKey'] ?? null;
            $success = ($result['success'] ?? false) === true;

            $logFile = '/local/test/logs/jira/debugIsIssueDone_' . date('Y-m-d') . '.log';

            \Bitrix\Main\Diag\Debug::writeToFile(
                [
                    'ts'       => date('Y-m-d H:i:s'),
                    'issueKey'          => $issueKey,
                    'statusCategoryKey' => $statusCategoryKey,
                    'doneKey'           => $doneKey,
                    'success'           => $success,
                    'result'            => $result,
                ],
                'Jira::isIssueDone',
                $logFile
            );
        }

        return $result['success'] && $result['statusCategoryKey'] === $doneKey;
    }

    private static function parseIdFromUri($uri): string
    {
        $needleMask = 'halykmarket.atlassian.net/browse/';
        # calculate the position of Issue Key in URI
        $pos = mb_strpos($uri,$needleMask) + mb_strlen($needleMask);
        return (string)(mb_substr($uri,$pos));
    }
    public static function getIssueKey($uri): string
    {
        return self::parseIdFromUri($uri);
    }

    public static function agent(int $ticketId = 0): string
    {
        if ($ticketId <= 0) {
            return '';
        }

        global $USER;
        if (!($USER instanceof \CUser)) {
            $USER = new \CUser();
        }
        $USER->Authorize(249);

        $issueService = new self();

        $ENTITY_TYPE_ID = self::entityTypeId();

        $result = [];

        $factory = Container::getInstance()->getFactory($ENTITY_TYPE_ID);

        $select = ['ID', 'CATEGORY_ID', 'STAGE_ID', 'UF_CRM_6_SD_ISSUE_KEY','UF_CRM_6_SD_LINK','CREATED_BY','ASSIGNED_BY_ID','UF_CRM_6_SECOND_ASSIGNED'];

        $items = $factory->getItems([
            'select' => $select,
            'filter' => ['ID' => $ticketId],
            'limit'  => '1'
        ]);

        $done = false;
        foreach ($items as $item)
        {
            $isIssueDone = false;
            $VarSdIssueKey = '';

            $UF_CRM_6_SD_ISSUE_KEY = $item->get('UF_CRM_6_SD_ISSUE_KEY');
            $UF_CRM_6_SD_LINK = $item->get('UF_CRM_6_SD_LINK');

            $id = $item->getId();
            $createdUserId = $item->getCreatedBy();

            $error = '';
            $success = '';
            $status = false;

            if(empty($UF_CRM_6_SD_ISSUE_KEY)) {
                if(empty($UF_CRM_6_SD_LINK)) {
                    $error = 'Ошибка: пустые поля UF_CRM_6_SD_LINK & UF_CRM_6_SD_ISSUE_KEY';
                }else{
                    #получаем Issue Key из URL
                    $VarSdIssueKey = self::getIssueKey($UF_CRM_6_SD_LINK);
                    if(empty($VarSdIssueKey)) {
                        $error = 'Не получилось расчитать $VarSdIssueKey';
                    }else{
                        # set VarSdIssueKey
                        $item->set('UF_CRM_6_SD_ISSUE_KEY', $VarSdIssueKey);

                        $operation = $factory->getUpdateOperation($item);
                        $saveResult = $operation->launch();
                        if (!$saveResult->isSuccess())
                        {
                            $error = 'Не сохранился UF_CRM_6_SD_ISSUE_KEY' . ' ' . $saveResult->getErrorMessages();
                        }
                        else
                        {
                            $success = 'UF_CRM_6_SD_ISSUE_KEY сохранен';
                        }
                    }
                }
            }else{
                $VarSdIssueKey = $UF_CRM_6_SD_ISSUE_KEY;

                $isIssueDone = $issueService->isIssueDone($VarSdIssueKey);

                if ($isIssueDone) {
                    $status = 'Задача в jira готова, переводим тикет в "Обработан" по группе (воронка + стадия)';

                    // Группы
                    $groupCzId         = (int)\Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_CC');          // Тикеты КЦ
                    $groupB2bId        = (int)\Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_B2B');         // Тикеты B2B
                    $groupLogisticId   = (int)\Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_LOGISTIC');    // Тикеты logistic
                    $groupAccountingId = (int)\Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_ACCOUNTING');  // Тикеты Бухгалтерия
                    $groupLawyersId    = (int)\Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_LAWYERS');     // Тикеты Юристы
                    $groupMarketingId  = (int)\Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_MARKETING');   // Тикеты Маркетинг

                    $map = [
                        $groupCzId         => ['funnel' => 13, 'stage' => 'DT1050_13:UC_D1A3N5'],
                        $groupB2bId        => ['funnel' => 14, 'stage' => 'DT1050_14:UC_2DXRU7'],
                        $groupLogisticId   => ['funnel' => 15, 'stage' => 'DT1050_15:UC_P57S0B'],
                        $groupAccountingId => ['funnel' => 16, 'stage' => 'DT1050_16:UC_07GRQF'],
                        $groupLawyersId    => ['funnel' => 17, 'stage' => 'DT1050_17:UC_YHDYE6'],
                        $groupMarketingId  => ['funnel' => 18, 'stage' => 'DT1050_18:UC_UQSGF5'],
                    ];

                    $createdUserId = (int)($createdUserId ?: (int)$item->get('CREATED_BY'));

                    // группа кто создал
                    $row = \Bitrix\Main\UserGroupTable::getList([
                        'filter' => [
                            '=USER_ID'  => $createdUserId,
                            '=GROUP_ID' => array_keys($map),
                        ],
                        'select' => ['GROUP_ID'],
                        'limit'  => 1,
                    ])->fetch();

                    if (!$row) {
                        $error = 'Ошибка: создатель не входит в группу. CREATED_BY=' . $createdUserId;
                    } else {
                        $assignedGroupId = (int)$row['GROUP_ID'];

                        if (!isset($map[$assignedGroupId])) {
                            $error = 'Ошибка: не найдено с группой GROUP_ID=' . $assignedGroupId;
                        } else {
                            $targetCategoryId = (int)$map[$assignedGroupId]['funnel'];
                            $targetStageId    = (string)$map[$assignedGroupId]['stage'];

                            // Ответственный из uf_crm_6_second_assigned
                            $secondAssigned = $item->get('UF_CRM_6_SECOND_ASSIGNED');

                            if ($secondAssigned > 0) {
                                $item->set('ASSIGNED_BY_ID', $secondAssigned);
                            }

                            // Смена воронки (если стадия в другой воронке)
                            $curCategoryId = (int)$item->get('CATEGORY_ID');
                            if ($curCategoryId !== $targetCategoryId) {
                                $item->set('CATEGORY_ID', $targetCategoryId);
                            }

                            // Смена стадии
                            if (empty($error)) {
                                $item->setStageId($targetStageId);

                                $op = $factory->getUpdateOperation($item);

                                $res = $op->launch();

                                if (!$res->isSuccess()) {
                                    $error = 'Ошибка обновления стадии: ' . implode('; ', $res->getErrorMessages());
                                } else {
                                    $success = 'Готово: перевод в CATEGORY_ID=' . $targetCategoryId . ', STAGE_ID=' . $targetStageId;
                                    $done = true;
                                }
                            }
                        }
                    }
                }else{
                    $status = 'Задача в jira не готова';
                }
            }

            $result['ITEMS'][] = [
                'ID' => $id,
                'UF_CRM_6_SD_ISSUE_KEY' => $UF_CRM_6_SD_ISSUE_KEY,
                'VarSdIssueKey' => $VarSdIssueKey,
                'UF_CRM_6_SD_LINK' => $UF_CRM_6_SD_LINK,
                'error' => $error,
                'success' => $success,
                'status' => $status,
                'isIssueDone' => $isIssueDone,
            ];
        }

        $result['DONE'] = $done;
        Debug::writeToFile(
            $result,
            'CheckJiraDone: Передан в SD ' . date('d.m.Y H:i:s'),
            '/local/test/logs/jira/checkJiraDone_' . date('Y-m-d') . '.log'
        );

        if ($done) {
            return '';
        }else{
            return '\Hfs\Integration\Jira\Issue::agent(' . $ticketId . ');';
        }
    }

    public static function entityTypeId(): int|false
    {
        if(!empty(self::$entityTypeId))
            return self::$entityTypeId;
        if(Loader::includeModule('hfs.main')) {
            self::$entityTypeId = \Hfs\Main\Config::getOption('SP_TICKET_ENTITY_TYPE_ID');
            return self::$entityTypeId;
        }
        return false;
    }
    public static function templateId(): int|false
    {
        if(!empty(self::$templateId))
            return self::$templateId;
        if(Loader::includeModule('hfs.main')) {
            self::$templateId = \Hfs\Main\Config::getOption('CRM_BP_IN_SD_PROCESSED_ID');
            return self::$templateId;
        }
        return false;
    }
}
