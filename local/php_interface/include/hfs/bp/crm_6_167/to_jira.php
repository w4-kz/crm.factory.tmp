<?php
defined('B_PROLOG_INCLUDED') || die;
/** *ACHTUNG!!!
 *  For coding in this file, necessary to add in a business-process this link:
 * require_once ($_SERVER['DOCUMENT_ROOT'] . "/local/php_interface/include/hfs/bp/crm_6_167/to_jira.php");
 *
 *
 *
 */
global $USER, $DB;
$DEBUGGER = false;

// DEBUGGER: handler path to log
if($DEBUGGER)
    $this->WriteToTrackingService('HANDLER: ' . str_replace($_SERVER['DOCUMENT_ROOT'],'',__FILE__));

use Bitrix\Main\Loader;

try {
    Loader::includeModule("hfs.integration");
} catch (\Bitrix\Main\LoaderException $e) {
    $this->WriteToTrackingService('ERROR: ' . 'not installed module hfs.integration');
}

// get current BP
$rootActivity = $this->GetRootActivity();

// get document's fields
$documentId = $rootActivity->GetDocumentId();
$documentService = $this->workflow->GetService("DocumentService");
$arDocumentFields = $documentService->GetDocument($documentId);

$ENTITY_ID = intval($arDocumentFields['ID']);
$sdUserId = $rootActivity->GetVariable('VarJiraUserId');
$sdUserName = $rootActivity->GetVariable('VarJiraUserName');
$sdRequest = $rootActivity->GetVariable('VarSdRequest');

$fields = \Hfs\Integration\Jira\Config::getFields();


if($DEBUGGER) {
    $this->WriteToTrackingService('$sdRequest: ' . print_r($sdRequest, true));
    \Bitrix\Main\Diag\Debug::writeToFile(print_r($sdUserId, true), '$sdUserId: ' . date('d.m.Y H:i:s'), "__w4a_to_jira.log");
    \Bitrix\Main\Diag\Debug::writeToFile(print_r($sdRequest, true), '$sdRequest: ' . date('d.m.Y H:i:s'), "__w4a_to_jira.log");
    \Bitrix\Main\Diag\Debug::writeToFile(print_r($fields, true), '$fields: ' . date('d.m.Y H:i:s'), "__w4a_to_jira.log");
}
$arRes = [];
foreach ($fields as $bxField => $arJiraField) {
    $value = null;
    switch ($bxField) {
        case 'UF_CRM_6_1740582961': // Резюме (field: enum)
            $value = $rootActivity->GetVariable('VarResumeStr');
            break;
        case 'UF_CRM_6_1753437725604': // Отдел (field: enum)
            $value = $rootActivity->GetVariable('VarDeptStr');
            break;
        case 'CREATED_BY': // Пользователь создавший тикет
            $userId = (int)(str_replace('user_','',$arDocumentFields[$bxField]));
            $u = $USER->GetById($userId)->Fetch();
            $value = $u['NAME'] . ' ' . $u['LAST_NAME'];
            break;
        case 'UF_CRM_6_SD_REQUEST_USER': // ID Инициатора запроса в SD
            $userId = (int)$rootActivity->GetVariable('VarUserId');
            $u = $USER->GetById($userId)->Fetch();
            $value = $u['NAME'] . ' ' . $u['LAST_NAME'];
            break;
        case 'ASSIGNED_BY_ID': // Ответственный
            $value = array("id" => "$sdUserId");
            break;
        case 'UF_CRM_6_SD_EXECUTOR': // ID Исполнитель SD
            $value = $sdUserName;
            break;
        case 'CREATED_TIME': // Дата создания тикета
            $dateTime = $arDocumentFields[$bxField];
            if(empty($dateTime))
                $value = date("Y-m-d H:i:s");
            else
                #ACHTUNG!!! для поля типа “Дата/время” в Jira Cloud
                # нужно передавать значение в формате ISO‑8601 с временем и часовым поясом
                $value = $DB->FormatDate("$dateTime", "DD.MM.YYYY HH:MI:SS", "YYYY-MM-DD")
                    . "T" . $DB->FormatDate("$dateTime", "DD.MM.YYYY HH:MI:SS", "HH:MI:SS") . ".000+0500";
            break;
        # ADF - format
        case 'description':

            break;
        case 'comments':

            break;
        default:
            $value = $arDocumentFields[$bxField];
            break;
    }
    $arRes[$arJiraField['FIELD']] = $value;
}
if($DEBUGGER) {
    \Bitrix\Main\Diag\Debug::writeToFile(print_r($arRes, true), '$arRes: ' . date('d.m.Y H:i:s'), "__w4a_to_jira.log");
}
$contactName = $rootActivity->GetVariable('VarContactName');
$contactPhone = $rootActivity->GetVariable('VarContactPhone');

$descriptionItems = [
    [
        'TITLE' => 'ИНФОРМАЦИЯ ПО ЗАКАЗУ',
        'VALUE' => false
    ],
    [
        'TITLE' => 'Клиент',
        'VALUE' => false
    ],
    [
        'TITLE' => 'Контакт',
        'VALUE' => "$contactName"
    ],
    [
        'TITLE' => 'Контакт:телефон',
        'VALUE' => "$contactPhone"
    ],
    [
        'TITLE' => 'Статус заказа',
        'VALUE' => "{$arDocumentFields['UF_CRM_6_1740585301']}"
    ],

    [
        'TITLE' => 'Название магазина',
        'VALUE' => "{$arDocumentFields['UF_CRM_6_1740585308']}"
    ],
    [
        'TITLE' => 'Дата заказа',
        'VALUE' => "{$arDocumentFields['UF_CRM_6_1740585293']}"
    ],
    [
        'TITLE' => 'Описание тикета',
        'VALUE' =>  "{$arDocumentFields['UF_CRM_6_1740585316']}"
    ],
    [
        'TITLE' => 'Требование для SD',
        'VALUE' =>  "$sdRequest"
    ],
];
$descriptionContent = [];
foreach ($descriptionItems as $item){
    $row = Hfs\Integration\Jira\Config::getDescriptionRow($item['TITLE'], $item['VALUE']);
    $descriptionContent = array_merge($descriptionContent, $row);
}

$description = [
    "version" => 1,
    "type" => "doc",
    "content" => [
        [
            "type" => "paragraph",
            "content" => $descriptionContent
        ]
    ]
];
$res = Hfs\Integration\Jira\Issue::createIssue([
    'projectKey' => 'BJ',
    'issueTypeId' => '11044', // либо 'issueTypeName' => 'Task'
    'summary' => "{$arRes['summary']}",
    'description' => $description,
    'assigneeAccountId' => "{$arRes['assignee']['id']}",
    //'reporterAccountId' => 'accountId_reporter',
    //'priorityId' => '3',
    //'labels' => ['from-b24'],
    'custom' => [
        'customfield_10689' => "{$arRes['customfield_10689']}", //Причина обращения
        'customfield_10690' => "{$arRes['customfield_10690']}", //Отдел
        //'customfield_10786' => "{$arRes['customfield_10786']}", //Номер заказа
        'customfield_10692' => "{$arRes['customfield_10692']}", //Автор
        'customfield_10693' => "{$arRes['customfield_10693']}", //Дата создания
        'customfield_10854' => "{$arRes['customfield_10854']}", //Инициатор запроса в SD
        'customfield_11017' => "{$arRes['customfield_11017']}", //Исполнитель SD
    ]
]);
$VarSdIssueKey = $res['key'];
# example: https://halykmarket.atlassian.net/browse/BJ-18
$VarSdLink = "https://halykmarket.atlassian.net/browse/" . $VarSdIssueKey;
$rootActivity->SetVariable('VarSdLink', $VarSdLink);
$rootActivity->SetVariable('VarSdResult', $res['message']);
$rootActivity->SetVariable('VarSdResultSys', print_r($res, true));
if(!empty($VarSdIssueKey))
    $rootActivity->SetVariable('VarSdIssueKey', $VarSdIssueKey);

if($DEBUGGER){
    \Bitrix\Main\Diag\Debug::writeToFile(print_r($arRes['assignee']['id'], true), '$arRes[\'assignee\'][\'id\']: ' . date('d.m.Y H:i:s'), "__w4a_to_jira.log");
    \Bitrix\Main\Diag\Debug::writeToFile(print_r($res, true), '$res: ' . date('d.m.Y H:i:s'), "__w4a_to_jira.log");
}
