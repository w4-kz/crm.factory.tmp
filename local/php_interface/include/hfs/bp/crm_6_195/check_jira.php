<?php
defined('B_PROLOG_INCLUDED') || die;
/** *ACHTUNG!!!
 *  For coding in this file, necessary to add in a business-process this link:
 * require_once ($_SERVER['DOCUMENT_ROOT'] . "/local/php_interface/include/hfs/bp/crm_6_195/check_jira.php");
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

$VarSdIssueKey = $rootActivity->GetVariable('VarSdIssueKey');
$isIssueDone = false;
if(!empty($VarSdIssueKey)){
    //$isIssueDone = \Hfs\Integration\Jira\Issue::isIssueDone($VarSdIssueKey);
    $issueClass = new \Hfs\Integration\Jira\Issue();
    $isIssueDone = $issueClass->isIssueDone($VarSdIssueKey);
} else{
    $this->WriteToTrackingService('ERROR: ' . 'Empty: VarSdIssueKey');
    return false;
}

# set VarIsDone
if($isIssueDone) {
    $rootActivity->SetVariable('VarIsDone', 'Y');
}
else{
    $rootActivity->SetVariable('VarIsDone', 'N');
}