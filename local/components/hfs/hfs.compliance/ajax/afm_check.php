<?php
const EXTRANET_NO_REDIRECT = true;
const STOP_STATISTICS = true;
const BX_SECURITY_SHOW_MESSAGE = true;

define('NO_KEEP_STATISTIC', 'Y');
define('NO_AGENT_STATISTIC', 'Y');
define('NO_AGENT_CHECK', true);
define('DisableEventsCheck', true);

require_once($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');

use Bitrix\Main\Loader;
use Bitrix\Main\Web\HttpClient;
use Bitrix\Main\Web\Json;
use Bitrix\Highloadblock\HighloadBlockTable;

global $USER, $APPLICATION;

if (!function_exists('__HfsComplianceEndResponse'))
{
    function __HfsComplianceEndResponse(array $result): void
    {
        $GLOBALS['APPLICATION']->RestartBuffer();
        header('Content-Type: application/json; charset=' . (defined('LANG_CHARSET') ? LANG_CHARSET : 'UTF-8'));

        echo Json::encode($result);

        require_once($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/epilog_after.php');
        die();
    }
}

if (!function_exists('__HfsComplianceSendBinaryResponse'))
{
    function __HfsComplianceSendBinaryResponse(string $body, string $contentType, string $downloadFileName): void
    {
        global $APPLICATION;

        if (is_object($APPLICATION)) {
            $APPLICATION->RestartBuffer();
        }

        while (ob_get_level()) {
            ob_end_clean();
        }

        $safeAsciiName = preg_replace('/[^A-Za-z0-9\._-]/', '_', $downloadFileName);
        if ($safeAsciiName === '') {
            $safeAsciiName = 'result.bin';
        }

        header('Content-Description: File Transfer');
        header('Content-Type: ' . ($contentType ?: 'application/octet-stream'));
        header('Content-Disposition: attachment; filename="' . $safeAsciiName . '"; filename*=UTF-8\'\'' . rawurlencode($downloadFileName));
        header('Content-Length: ' . strlen($body));
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');
        header('X-Content-Type-Options: nosniff');

        echo $body;
        die();
    }
}

/**
 * ONLY POST SUPPORTED
 */
if (!$USER->IsAuthorized() || !check_bitrix_sessid() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST')
{
    __HfsComplianceEndResponse(['ERROR' => 'ACCESS_DENIED']);
}

CUtil::JSPostUnescape();

// MODE (оставил, как во втором примере). Чтобы не ломать текущий JS — дефолт CHECK_BIN
$mode = (string)($_POST['MODE'] ?? 'CHECK_BIN');
if (!isset($mode[0]))
{
    __HfsComplianceEndResponse(['ERROR' => 'MODE_NOT_FOUND']);
}

switch ($mode)
{
    case 'CHECK_BIN':
        $bin = (string)($_POST['bin'] ?? $_REQUEST['bin'] ?? '');
        $bin = preg_replace('/\D+/', '', $bin);

        if ($bin === '')
        {
            __HfsComplianceEndResponse(['ERROR' => 'EMPTY_BIN']);
        }

        $urlComplianceCheckByBin = '';
        if (Loader::includeModule('hfs.main'))
        {
            $urlComplianceCheckByBin = (string)\Hfs\Main\Config::getOption('URL_COMPLIANCE_CHECK_BY_BIN');
        }

        if ($urlComplianceCheckByBin === '')
        {
            __HfsComplianceEndResponse(['ERROR' => 'CONFIG_URL_EMPTY']);
        }

        $url  = $urlComplianceCheckByBin . '?bin=' . urlencode($bin);
        $http = new HttpClient(['socketTimeout' => 5, 'streamTimeout' => 10]);

        $res    = $http->get($url);
        $status = (int)$http->getStatus();

        if ($res === false || $status < 200 || $status >= 300)
        {
            __HfsComplianceEndResponse([
                'ERROR'  => 'API_ERROR',
                'STATUS' => $status,
            ]);
        }

        try {
            $data = Json::decode($res);
        } catch (\Throwable $e) {
            __HfsComplianceEndResponse(['ERROR' => 'BAD_JSON']);
        }

        __HfsComplianceEndResponse([
            'ERROR'  => false,
            'RESULT' => [
                'ok'            => true,
                'bin'           => $bin,
                'is_blacklisted'=> (bool)($data['is_blacklisted'] ?? false),
            ],
            'POST'   => $_POST,
        ]);

        break;

    case 'CHECK_AML_BIN':
        $bin = (string)($_POST['bin'] ?? $_REQUEST['bin'] ?? '');
        $bin = preg_replace('/\D+/', '', $bin);

        if ($bin === '')
        {
            __HfsComplianceEndResponse(['ERROR' => 'EMPTY_BIN']);
        }

        if (!Loader::includeModule('highloadblock'))
        {
            __HfsComplianceEndResponse(['ERROR' => 'HIGHLOADBLOCK_MODULE_NOT_FOUND']);
        }

        $code = 'HlbStopListAML';

        if(Loader::includeModule("highloadblock")){
            $result = HighloadBlockTable::getList([ 'filter' => [ '=NAME' => $code ] ]);
            if ( $row = $result->fetch() ) {
                $hlId = (int)$row[ "ID" ];
            }
        }

        $hlBlock = HighloadBlockTable::getById($hlId)->fetch();
        $entity = HighloadBlockTable::compileEntity($hlBlock);
        $dataClass = $entity->getDataClass();

        $row = $dataClass::getList([
            'select' => ['ID', 'UF_AML_BIN'],
            'filter' => ['=UF_AML_BIN' => $bin],
            'limit'  => 1,
        ])->fetch();

        __HfsComplianceEndResponse([
            'ERROR'  => false,
            'RESULT' => [
                'ok'             => true,
                'bin'            => $bin,
                'is_blacklisted' => (bool)$row,
                'found_id'       => $row['ID'] ?? null,
            ],
        ]);
        break;

    case 'CHECK_FROM_FILE':
        $urlComplianceCheckFromFile = '';
        if (Loader::includeModule('hfs.main'))
        {
            $urlComplianceCheckFromFile = (string)\Hfs\Main\Config::getOption('URL_COMPLIANCE_CHECK_FROM_FILE');
        }

        if ($urlComplianceCheckFromFile === '')
        {
            __HfsComplianceEndResponse(['ERROR' => 'CONFIG_URL_EMPTY']);
        }

        if (empty($_FILES['file']) || !is_uploaded_file($_FILES['file']['tmp_name']))
        {
            __HfsComplianceEndResponse(['ERROR' => 'FILE_NOT_FOUND']);
        }

        $file = $_FILES['file'];

        $httpClient = new HttpClient([
            'socketTimeout' => 60,
            'streamTimeout' => 60,
        ]);

        $fileResource = fopen($file['tmp_name'], 'rb');
        if (!$fileResource)
        {
            __HfsComplianceEndResponse(['ERROR' => 'FILE_OPEN_ERROR']);
        }

        $postData = [
            'file' => [
                'resource'    => $fileResource,
                'filename'    => $file['name'],
                'contentType' => $file['type'] ?: 'application/octet-stream',
            ],
        ];

        $response = $httpClient->post($urlComplianceCheckFromFile, $postData, true);
        $status   = (int)$httpClient->getStatus();

        if (is_resource($fileResource)) {
            fclose($fileResource);
        }

        $headers = $httpClient->getHeaders();
        $contentType = '';
        $contentDisposition = '';

        if (is_object($headers)) {
            $contentType = (string)$headers->get('content-type');
            $contentDisposition = (string)$headers->get('content-disposition');
        }

        if ($response === false || $status < 200 || $status >= 300)
        {
            __HfsComplianceEndResponse([
                'ERROR'  => 'API_ERROR',
                'STATUS' => $status,
                'BODY'   => is_string($response) ? $response : '',
            ]);
        }

        // Если сервис вернул файл
        if (
            $response !== ''
            && stripos($contentType, 'application/json') === false
            && stripos($contentType, 'text/') === false
        ) {
            $downloadFileName = 'result.bin';

            if (
                $contentDisposition
                && preg_match('/filename\*?=(?:UTF-8\'\')?"?([^";]+)"?/i', $contentDisposition, $matches)
            ) {
                $downloadFileName = rawurldecode(trim($matches[1], "\"' "));
            } else {
                $ext = pathinfo((string)$file['name'], PATHINFO_EXTENSION);

                if ($ext) {
                    $downloadFileName = 'result.' . $ext;
                }

                if (stripos($contentType, 'spreadsheetml.sheet') !== false) {
                    $downloadFileName = 'result.xlsx';
                } elseif (stripos($contentType, 'pdf') !== false) {
                    $downloadFileName = 'result.pdf';
                } elseif (
                    stripos($contentType, 'msword') !== false
                    || stripos($contentType, 'wordprocessingml.document') !== false
                ) {
                    $downloadFileName = 'result.docx';
                } elseif (stripos($contentType, 'zip') !== false) {
                    $downloadFileName = 'result.zip';
                }
            }

            __HfsComplianceSendBinaryResponse(
                (string)$response,
                (string)$contentType,
                (string)$downloadFileName
            );
        }

        // Если пришел JSON или текст
        $decoded = null;
        if ($response !== '' && stripos($contentType, 'application/json') !== false) {
            try {
                $decoded = Json::decode($response);
            } catch (\Throwable $e) {
                $decoded = null;
            }
        }

        __HfsComplianceEndResponse([
            'ERROR'  => false,
            'RESULT' => [
                'ok'           => true,
                'status'       => $status,
                'content_type' => $contentType,
                'body'         => $response,
                'decoded'      => $decoded,
            ],
        ]);
        break;

    default:
        __HfsComplianceEndResponse(['ERROR' => 'MODE_NOT_FOUND']);
}