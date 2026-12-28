<?php

namespace Hfs\External\HalykMarket\Rest\Api;

use Hfs\External\HalykMarket\Rest\BaseRest;
use Bitrix\Main\Loader;
use Bitrix\Highloadblock\HighloadBlockTable;
use Bitrix\Main\Web\HttpClient;

const CATEGORY_ID = 1;
const USER_ID = 249;
const HL_CODE = 'HlbB2BHalykMarketLog';

class AddDeal extends BaseRest
{
    /**
     * @param $params
     * @return array
     */
    private static string $stageNewLidTailId = '';
    private static int $hlId = 0;
    private static array $fileErrors = [];

    public static function addDeal($params): array
    {
        if (!Loader::includeModule('crm')) {
            die('Модуль crm не подключен');
        }

        self::$fileErrors = [];
        $result = [];

        $stageNewLidTailId = self::getStageNewLidTailId(); // Стадия лид-новый партнер хвостик

        $title = $params['title'] ?? '';
        $trade_name = $params['trade_name'] ?? '';
        $bin = $params['bin'] ?? '';
        $phone = $params['phone'] ?? '';
        $email = $params['email'] ?? '';
        $referral_code = $params['referral_code'] ?? '';

        $documents = $params['documents'] ?? [];

        $documentsData = self::prepareAdditionalFiles($documents);
        $additionalFiles = $documentsData['files'];
        $fileLinks = $documentsData['links'];

        $UF_CRM_IIC = $params['iik'] ?? '';

        $dealFields = [
            'TITLE' => $title,
            'STAGE_ID' => $stageNewLidTailId,
            'CATEGORY_ID' => CATEGORY_ID,
            'ASSIGNED_BY_ID' => USER_ID,
            'UF_CRM_1749038731828' => $trade_name, // Торговое наименование
            'UF_CRM_1749038790079' => $bin, // БИН/ИИН
            'UF_CRM_1749038774310' => $phone, // Номер телефона руководителя
            'UF_CRM_1751013441377' => $email, // Email
            'UF_REFERRAL_CODE' => $referral_code, // Реферальный код
            'UF_CRM_IS_TAIL' => 1, // ЛИД-Новый партнер хвостик?
            'UF_CRM_IIC' => $UF_CRM_IIC, // ИИК (номер тенгового счета)
        ];

        if (!empty($additionalFiles)) {
            $dealFields['UF_CRM_1740383110773'] = $additionalFiles;
        }

        $deal = new \CCrmDeal(false);

        $dealId = $deal->Add(
            $dealFields,
            true,
            [
                'CURRENT_USER' => USER_ID,
            ]
        );

        $fileErrorText = self::getFileErrorText();

        $logResult = $dealId ? 'OK' : 'ERROR: ' . $deal->LAST_ERROR;
        if ($fileErrorText !== '') {
            $logResult .= ' | FILE_ERROR: ' . $fileErrorText;
        }

        $paramsForLog = $params;
        if (!empty($paramsForLog['documents'])) {
            foreach ($paramsForLog['documents'] as &$doc) {
                if (!empty($doc['content'])) {
                    $doc['content'] = '[BASE64, ' . round(strlen($doc['content']) / 1024) . ' KB]';
                }
            }
            unset($doc);
        }

        $arLogFields = [
            'UF_B2B_JSON' => \Bitrix\Main\Web\Json::encode($paramsForLog, JSON_UNESCAPED_UNICODE),
            'UF_B2B_RESULT' => $logResult,
            'UF_B2B_DEAL' => $dealId ?: null,
            'UF_B2B_DATE_TIME' => self::getCurrentDateTime(),
            'UF_B2B_LINK_FILE' => $fileLinks,
        ];

        if ($dealId) {
            $result[] = 'Сделка создана. ID: ' . $dealId;
            if ($fileErrorText !== '') {
                $result[] = 'Но не все файлы сохранились: ' . $fileErrorText;
            }
        } else {
            $result[] = 'Ошибка создания сделки: ' . $deal->LAST_ERROR;
            if ($fileErrorText !== '') {
                $result[] = 'Ошибки по файлам: ' . $fileErrorText;
            }
        }

        // --- Лог ---
        \Bitrix\Main\Diag\Debug::writeToFile(
            [
                'params' => $params,
                'file_errors' => self::$fileErrors,
                'file_error_text' => $fileErrorText,
            ],
            'b2bhalykmarket.log:' . date('d.m.Y H:i:s'),
            "/upload/halykmarket/logs/b2bhalykmarket/__debugStatus_" . date('Y-m-d') . ".log"
        );

        self::addHl($arLogFields);

        return $result;
    }

    private static function prepareAdditionalFiles(array $documents): array
    {
        $result = [
            'files' => [],
            'links' => [],
        ];

        foreach ($documents as $index => $document) {
            if (!is_array($document)) {
                self::addFileError('Документ #' . $index . ': некорректный формат');
                continue;
            }

            $prepared = self::prepareOneFile($document, $index);

            if (!empty($prepared['file']) && is_array($prepared['file'])) {
                $prepared['file']['MODULE_ID'] = 'crm';
                $result['files'][] = $prepared['file'];

                if (!empty($prepared['link'])) {
                    $result['links'][] = $prepared['link'];
                }
            } else {
                $name = trim((string)($document['name'] ?? ''));
                self::addFileError(
                    'Документ #' . $index .
                    ($name !== '' ? ' (' . $name . ')' : '') .
                    ': файл не сохранился'
                );
            }
        }

        $result['links'] = array_values(array_unique($result['links']));

        return $result;
    }

    private static function prepareOneFile(array $document, int|string|null $index = null): array
    {
        // 1. Уже есть ID файла в Bitrix
        if (!empty($document['fileId'])) {
            $fileId = (int)$document['fileId'];
            $file = \CFile::MakeFileArray($fileId);

            if (is_array($file) && !empty($file)) {
                return [
                    'file' => $file,
                    'link' => \CFile::GetPath($fileId),
                ];
            }

            self::addFileError('Документ #' . $index . ': не удалось подготовить файл по fileId=' . $fileId);
            return [];
        }

        // 2. Абсолютный путь на сервере
        if (!empty($document['path'])) {
            $path = (string)$document['path'];

            if (!file_exists($path)) {
                self::addFileError('Документ #' . $index . ': файл по path не существует');
                return [];
            }

            if (!is_readable($path)) {
                self::addFileError('Документ #' . $index . ': файл по path недоступен для чтения');
                return [];
            }

            $file = \CFile::MakeFileArray($path);
            if (is_array($file) && !empty($file)) {
                return [
                    'file' => $file,
                    'link' => $path,
                ];
            }

            self::addFileError('Документ #' . $index . ': MakeFileArray(path) вернул пустой результат');
            return [];
        }

        // 3. Внешний URL
        if (!empty($document['url'])) {
            $url = (string)$document['url'];

            try {
                $httpClient = new HttpClient([
                    'socketTimeout' => 30,
                    'streamTimeout' => 30,
                    'redirect' => true,
                    'redirectMax' => 5,
                    'disableSslVerification' => true,
                ]);

                $httpClient->setHeader('User-Agent', 'Bitrix/HalykMarket', true);
                $httpClient->setHeader('Accept', '*/*', true);

                $content = $httpClient->get($url);
                $status = $httpClient->getStatus();

                if ((int)$status !== 200) {
                    self::addFileError('Документ #' . $index . ': URL вернул статус ' . $status);
                    return [];
                }

                if ($content === false || $content === '') {
                    self::addFileError('Документ #' . $index . ': по URL пришел пустой ответ');
                    return [];
                }

                $fileName = trim((string)($document['name'] ?? ''));
                if ($fileName === '') {
                    $path = parse_url($url, PHP_URL_PATH);
                    $fileName = basename((string)$path) ?: ('file_' . $index);
                }

                if (mb_strpos($fileName, '.') === false) {
                    $contentType = '';
                    $headers = $httpClient->getHeaders();
                    if ($headers) {
                        $contentType = (string)$headers->get('content-type');
                    }

                    $ext = self::detectExtensionByContentType($contentType);
                    if ($ext) {
                        $fileName .= '.' . $ext;
                    }
                }

                $saveFile = [
                    'name' => $fileName,
                    'type' => $document['type'] ?? 'application/octet-stream',
                    'MODULE_ID' => 'crm',
                    'description' => $document['description'] ?? '',
                    'content' => $content,
                ];

                $fileId = \CFile::SaveFile($saveFile, 'crm');

                if ((int)$fileId <= 0) {
                    $bitrixError = self::getLastBitrixException();
                    self::addFileError(
                        'Документ #' . $index . ': SaveFile не сохранил файл' .
                        ($bitrixError !== '' ? ' (' . $bitrixError . ')' : '')
                    );
                    return [];
                }

                if ((int)$fileId > 0) {
                    $file = \CFile::MakeFileArray((int)$fileId);

                    if (is_array($file) && !empty($file)) {
                        return [
                            'file' => $file,
                            'link' => \CFile::GetPath((int)$fileId), // внутренний путь в Битриксе
                        ];
                    }
                }

                self::addFileError('Документ #' . $index . ': файл сохранился, но MakeFileArray(fileId) вернул пусто');
                return [];
            } catch (\Throwable $e) {
                self::addFileError('Документ #' . $index . ': исключение при скачивании по URL - ' . $e->getMessage());
                return [];
            }
        }

        // 4. base64-контент
        if (!empty($document['name']) && !empty($document['content'])) {
            $encodedContent = (string)$document['content'];

            if (strpos($encodedContent, 'base64,') !== false) {
                $parts = explode('base64,', $encodedContent, 2);
                $encodedContent = $parts[1] ?? '';
            }

            $content = base64_decode($encodedContent, true);
            if ($content === false) {
                self::addFileError('Документ #' . $index . ': base64_decode вернул false');
                return [];
            }

            $originalName = basename((string)$document['name']);
            $mimeType = (string)($document['type'] ?? 'application/octet-stream');

            $fileName = self::prepareFileName($originalName, $mimeType);

            $saveFile = [
                'name' => $fileName,
                'type' => $mimeType,
                'MODULE_ID' => 'crm',
                'description' => $document['description'] ?? '',
                'content' => $content,
            ];

            $fileId = \CFile::SaveFile($saveFile, 'crm');
            if ((int)$fileId > 0) {
                $file = \CFile::MakeFileArray((int)$fileId);

                if (is_array($file) && !empty($file)) {
                    return [
                        'file' => $file,
                        'link' => \CFile::GetPath((int)$fileId),
                    ];
                }

                self::addFileError('Документ #' . $index . ': файл сохранился из base64, но MakeFileArray(fileId) вернул пусто');
                return [];
            }

            $bitrixError = self::getLastBitrixException();
            self::addFileError(
                'Документ #' . $index . ': SaveFile вернул пустой fileId' .
                ($bitrixError !== '' ? ' (' . $bitrixError . ')' : '')
            );
            return [];
        }

        self::addFileError('Документ #' . $index . ': не содержит поддерживаемых полей fileId/path/url/name+content');
        return [];
    }

    private static function prepareFileName(string $fileName, string $mimeType): string
    {
        $fileName = trim($fileName);
        if ($fileName === '') {
            $fileName = 'file';
        }

        $extension = self::getExtensionByMimeType($mimeType);

        // Если расширение уже есть — оставляем как есть
        if (pathinfo($fileName, PATHINFO_EXTENSION) !== '') {
            return $fileName;
        }

        // Если смогли определить расширение — дописываем
        if ($extension !== '') {
            return $fileName . '.' . $extension;
        }

        return $fileName;
    }

    private static function getExtensionByMimeType(string $mimeType): string
    {
        $map = [
            'application/pdf' => 'pdf',
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            'application/msword' => 'doc',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
            'application/vnd.ms-excel' => 'xls',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
            'application/zip' => 'zip',
            'application/x-rar-compressed' => 'rar',
            'text/plain' => 'txt',
            'text/csv' => 'csv',
        ];

        $mimeType = strtolower(trim($mimeType));

        return $map[$mimeType] ?? '';
    }

    private static function detectExtensionByContentType(string $contentType): string
    {
        $contentType = mb_strtolower(trim($contentType));

        return match (true) {
            str_contains($contentType, 'pdf') => 'pdf',
            str_contains($contentType, 'jpeg') => 'jpg',
            str_contains($contentType, 'jpg') => 'jpg',
            str_contains($contentType, 'png') => 'png',
            str_contains($contentType, 'gif') => 'gif',
            str_contains($contentType, 'webp') => 'webp',
            str_contains($contentType, 'msword') => 'doc',
            str_contains($contentType, 'wordprocessingml') => 'docx',
            str_contains($contentType, 'excel') => 'xls',
            str_contains($contentType, 'spreadsheetml') => 'xlsx',
            default => '',
        };
    }

    private static function addFileError(string $message): void
    {
        self::$fileErrors[] = $message;
    }

    private static function getFileErrorText(): string
    {
        if (empty(self::$fileErrors)) {
            return '';
        }

        $errors = array_unique(self::$fileErrors);
        return mb_substr(implode(' | ', $errors), 0, 2000);
    }

    private static function getLastBitrixException(): string
    {
        global $APPLICATION;

        if (is_object($APPLICATION) && method_exists($APPLICATION, 'GetException')) {
            $exception = $APPLICATION->GetException();
            if ($exception) {
                return (string)$exception->GetString();
            }
        }

        return '';
    }

    public static function getStageNewLidTailId(): string
    {
        if (!empty(self::$stageNewLidTailId)) {
            return self::$stageNewLidTailId;
        }

        $uNewLidTailId = '';
        if (\Bitrix\Main\Loader::includeModule('hfs.main')) {
            $uNewLidTailId = \Hfs\Main\Config::getOption('STAGE_NEW_LID_TAIL_ID');

            self::$stageNewLidTailId = $uNewLidTailId;
        }
        return $uNewLidTailId;
    }

    private static function getHlId(): bool|int
    {
        if (!empty(self::$hlId)) {
            return self::$hlId;
        }

        $hlId = self::getHlIdByCode(HL_CODE);
        if (empty($hlId)) {
            return false;
        }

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
        if (Loader::includeModule("highloadblock")) {
            $result = HighloadBlockTable::getList(['filter' => ['=NAME' => $code]]);
            if ($row = $result->fetch()) {
                return (int)$row["ID"];
            }
        }
        return 0;
    }

    private static function addHl($arFields): bool|int
    {
        Loader::includeModule("highloadblock");
        if (!$hlId = self::getHlId()) {
            return false;
        }

        $hlBlock = HighloadBlockTable::getById($hlId)->fetch();
        $entity = HighloadBlockTable::compileEntity($hlBlock);
        $entity_data_class = $entity->getDataClass();

        $res = $entity_data_class::add($arFields);
        if ($res->isSuccess()) {
            return (int)$res->getId();
        }

        return false;
    }

    private static function getCurrentDateTime(): string
    {
        global $DB;
        return date($DB->DateFormatToPHP(\CSite::GetDateFormat()), time());
    }
}