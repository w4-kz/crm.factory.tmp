<?php
defined('B_PROLOG_INCLUDED') || die;
/** *ACHTUNG!!!
 *  For coding in this file, necessary to add in a business-process this link:
 * require_once ($_SERVER['DOCUMENT_ROOT'] . "/local/php_interface/include/hfs/bp/crm_deal_278/check_afm.php");
 *
 *
 *
 */

// --- Настройки Config ---
$url = '';
if(\Bitrix\Main\Loader::includeModule('hfs.main')) {
    $url = \Hfs\Main\Config::getOption('URL_COMPLIANCE_CHECK_BY_BIN');
}

// get current BP
$rootActivity = $this->GetRootActivity();

// get document's fields
$iin = $rootActivity->GetVariable('IIN');

// URL API
$apiUrl = $url . '?bin=' . urlencode($iin);

// Инициализация cURL
$ch = curl_init();

curl_setopt_array($ch, [
    CURLOPT_URL => $apiUrl,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 15,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => false,
]);

$response = curl_exec($ch);
$error = curl_error($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

curl_close($ch);

$data = json_decode($response, true);

// Проверка доступности API
if ($response !== false && empty($error) && $httpCode === 200) {
    $data = json_decode($response, true);

    // Если JSON корректный и есть нужное поле
    if (json_last_error() === JSON_ERROR_NONE && isset($data['is_blacklisted'])) {
        $is_blacklisted = $data['is_blacklisted'];

        if ($is_blacklisted == 'true') {
            $result = 'Не пройдено';
            $isOk = 'Y';
        } else {
            $result = 'Пройдено';
            $isOk = 'Y';
        }
    } else {
        $result = 'API недоступна';
        $isOk = 'N';
    }
} else {
    $result = 'API недоступна';
    $isOk = 'N';
}

// --- Лог ---
\Bitrix\Main\Diag\Debug::writeToFile(
    [
        'apiUrl' => $apiUrl,
        'response' => $response,
        'httpCode' => $httpCode,
        'error' => $error,
        'result' => $result,
        'isOk' => $isOk,
    ],
    'afm.log:' . date('d.m.Y H:i:s'),
    "/local/test/logs/afm/__debugStatus_" . date('Y-m-d') . ".log"
);

$rootActivity->SetVariable('response', $result);
$rootActivity->SetVariable('IsOk', $isOk);
