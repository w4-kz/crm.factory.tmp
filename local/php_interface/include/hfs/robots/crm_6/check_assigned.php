<?php
defined('B_PROLOG_INCLUDED') || die;
/** *ACHTUNG!!!
 *  For coding in this file, necessary to add in a business-process this link:
 * require_once ($_SERVER['DOCUMENT_ROOT'] . "/local/php_interface/include/hfs/robots/crm_6/check_assigned.php");
 * Для всех воронок тикетов, "передать тикет".
 *
 *
 */
global $USER, $DB;
$DEBUGGER = false;

use Bitrix\Main\UserGroupTable;

// DEBUGGER: handler path to log
if($DEBUGGER)
    $this->WriteToTrackingService('HANDLER: ' . str_replace($_SERVER['DOCUMENT_ROOT'],'',__FILE__));

// get current BP
$rootActivity = $this->GetRootActivity();

// get document's fields
$documentId = $rootActivity->GetDocumentId();
$documentService = $this->workflow->GetService("DocumentService");
$arDocumentFields = $documentService->GetDocument($documentId);

$assignedId = $rootActivity->GetVariable('assigned');
$ticketFunnel = '';
$assignedGroupId = '';

$groupCzId = \Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_CC'); //HalykMarket:  Тикеты КЦ
$groupB2bId = \Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_B2B'); //HalykMarket:  Тикеты B2B
$groupLogisticId = \Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_LOGISTIC'); //HalykMarket:  Тикеты logistic
$groupAccountingId = \Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_ACCOUNTING'); //HalykMarket:  Тикеты Бухгалтерия
$groupLawyersId = \Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_LAWYERS'); //HalykMarket:  Тикеты Юристы
$groupMarketingId = \Hfs\Utils\Helper\User::getGroupByCode('EMPLOYEES_TICKET_MARKETING'); //HalykMarket:  Тикеты Маркетинг

if(!empty($assignedId))

    if (preg_match('/\buser_(\d+)\b/u', $assignedId, $m)) {
        $id = (int)$m[1];
    }

    $row = UserGroupTable::getList([
        'filter' => [
            '=USER_ID'   => $id,
            '=GROUP_ID'  => [$groupCzId, $groupB2bId, $groupLogisticId,$groupAccountingId,$groupLawyersId,$groupMarketingId],
        ],
        'select' => ['GROUP_ID'],
        'limit'  => 1,
    ])->fetch();

    if(!empty($row)){
        $assignedGroupId = $row['GROUP_ID'];
    }

else{
    $this->WriteToTrackingService('ERROR: ' . 'Empty: assigned');
    return false;
}

# set VarIsDone
if($assignedGroupId==$groupCzId) {
    $rootActivity->SetVariable('IsEmployeeTicket', 'Y');
    $rootActivity->SetVariable('is_ticket_cz', 'Y');
} else if($assignedGroupId==$groupB2bId) {
    $rootActivity->SetVariable('IsEmployeeTicket', 'Y');
    $rootActivity->SetVariable('is_ticket_b2b', 'Y');
}else if($assignedGroupId==$groupLogisticId) {
    $rootActivity->SetVariable('IsEmployeeTicket', 'Y');
    $rootActivity->SetVariable('is_ticket_logistic', 'Y');
}else if($assignedGroupId==$groupAccountingId) {
    $rootActivity->SetVariable('IsEmployeeTicket', 'Y');
    $rootActivity->SetVariable('is_ticket_accounting', 'Y');
}else if($assignedGroupId==$groupLawyersId) {
    $rootActivity->SetVariable('IsEmployeeTicket', 'Y');
    $rootActivity->SetVariable('is_ticket_lawyers', 'Y');
}else if($assignedGroupId==$groupMarketingId) {
    $rootActivity->SetVariable('IsEmployeeTicket', 'Y');
    $rootActivity->SetVariable('is_ticket_marketing', 'Y');
}