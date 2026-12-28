<?php
defined('B_PROLOG_INCLUDED') || die;
/** *ACHTUNG!!!
 *  Для кодирования в этом файле необходимо добавить в бизнес-процесс эту ссылку в php код:
 * $fileName =($_SERVER['DOCUMENT_ROOT'] . "/local/php_interface/include/hfs/robots/crm_deal_135/to_admin_halykmarket.php");
 * if (file_exists($fileName))
 * {
 * require_once ($fileName);
 * };
 * Для сделок Б2Б привлечение, стадия "Промежуточный".
 *
 *
 */

use Bitrix\Main\Web\HttpClient;

// --- Настройки запроса ---
$url = '';
$cookie = '';
if(\Bitrix\Main\Loader::includeModule('hfs.main')) {
    $url = \Hfs\Main\Config::getOption('URL_ADMIN_HALYKMARKET');
    $cookie = \Hfs\Main\Config::getOption('COOKIE_ADMIN_HALYKMARKET');
}

// get current BP
$rootActivity = $this->GetRootActivity();

//Записываем ИИН/БИН
$iin = $rootActivity->GetVariable('IIN');

$payload = [
    'documentId' => $iin,
    'status'     => 'APPROVED',
];

$json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

// --- HTTP ---
$http = new HttpClient([
    'socketTimeout' => 20,
    'streamTimeout' => 20,
    'redirect'      => true,
    // если SSL нормальный — лучше поставить false
    'disableSslVerification' => true,
]);

$http->setHeader('Content-Type', 'application/json', true);
$http->setHeader('Cookie', $cookie, true);

$t0 = microtime(true);
$ok = $http->query('POST', $url, $json);
$ms = (microtime(true) - $t0) * 1000;

$statusCode = (int)$http->getStatus();
$respBody   = (string)$http->getResult();
$errors     = $http->getError();

// --- Лог ---
\Bitrix\Main\Diag\Debug::writeToFile(
    [
        'url' => $url,
        'request_headers' => [
            'Content-Type' => 'application/json',
            'Cookie' => $cookie,
        ],
        'request_body' => $payload,
        'request_json' => $json,
        'http_ok' => $ok,
        'status' => $statusCode,
        'time_ms' => round($ms, 2),
        'response_body' => $respBody,
        'errors' => $errors,
    ],
    'to_admin_halykmarket.log:' . date('d.m.Y H:i:s'),
    "/local/test/logs/admin_halykmarket/__debugStatus_" . date('Y-m-d') . ".log"
);

$rootActivity->SetVariable('status', $statusCode);