<?php
defined('B_PROLOG_INCLUDED') || die;
/** *ACHTUNG!!!
 *  For coding in this file, necessary to add in a business-process this link:
 * require_once ($_SERVER['DOCUMENT_ROOT'] . "/local/php_interface/include/hfs/bp/crm_6_195/setVarSdIssueKey.php");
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

$UF_CRM_6_SD_LINK = $arDocumentFields['UF_CRM_6_SD_LINK'];
$UF_CRM_6_SD_ISSUE_KEY = $arDocumentFields['UF_CRM_6_SD_ISSUE_KEY'];

if(empty($UF_CRM_6_SD_ISSUE_KEY)) {
    if(empty($UF_CRM_6_SD_LINK)) {
        $this->WriteToTrackingService('ERROR: ' . 'Empty: UF_CRM_6_SD_LINK & UF_CRM_6_SD_ISSUE_KEY');
        return false;
    }
    else {
        #получаем Issue Key из URL
        $VarSdIssueKey = \Hfs\Integration\Jira\Issue::getIssueKey($UF_CRM_6_SD_LINK);
        if(empty($VarSdIssueKey)) {
            $this->WriteToTrackingService('ERROR: ' . 'Не получилось расчитать $VarSdIssueKey');
            return false;
        }

    }
}
else{
    $VarSdIssueKey = $UF_CRM_6_SD_ISSUE_KEY;
}
# set VarSdIssueKey
$rootActivity->SetVariable('VarSdIssueKey', $VarSdIssueKey);
$checkVarSdIssueKey = $rootActivity->GetVariable('VarSdIssueKey');
$this->WriteToTrackingService('Issue Key: ' . print_r($checkVarSdIssueKey, true));

if($DEBUGGER) {
    $this->WriteToTrackingService('$UF_CRM_6_SD_LINK: ' . print_r($UF_CRM_6_SD_LINK, true));
    $this->WriteToTrackingService('$UF_CRM_6_SD_ISSUE_KEY: ' . print_r($UF_CRM_6_SD_ISSUE_KEY, true));
    $this->WriteToTrackingService('$VarSdIssueKey: ' . print_r($VarSdIssueKey, true));
}
return true;