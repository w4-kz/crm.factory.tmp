<?php
defined('B_PROLOG_INCLUDED') || die;
/** *ACHTUNG!!!
 *  For coding in this file, necessary to add in a business-process this link:
 * require_once ($_SERVER['DOCUMENT_ROOT'] . "/local/php_interface/include/hfs/bp/crm_6_176/log.php");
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
$ASSIGNED_BY_ID = $arDocumentFields['ASSIGNED_BY_ID'];
$UF_CRM_6_LAST_ASSIGNED_BY_ID = $arDocumentFields['UF_CRM_6_LAST_ASSIGNED_BY_ID'];

$assignedById = (int)str_replace('user_','',$ASSIGNED_BY_ID);
$lastAssignedById = (int)str_replace('user_','',$UF_CRM_6_LAST_ASSIGNED_BY_ID);
if($assignedById != $lastAssignedById){
    $STAGE_ID = $arDocumentFields['STAGE_ID'];
    $currentDateTime = \Hfs\Ticket\Log::getCurrentDateTime();
    $fields = [
        'UF_ENTITY_ID' => $ENTITY_ID,
        'UF_ASSIGNED_BY_ID' => $assignedById,
        'UF_STATUS_FROM' => $STAGE_ID,
        'UF_TYPE' => 'CHANGE_ASSIGNED',
        'lastAssignedById' => $lastAssignedById,
    ];
    $id = 0;
    try {
        $id = \Hfs\Ticket\Log::setChangeAssigned($fields);
    } catch (\Bitrix\Main\ObjectPropertyException|\Bitrix\Main\ArgumentException|\Bitrix\Main\LoaderException|\Bitrix\Main\SystemException $e) {
        $this->WriteToTrackingService('Error: ' . print_r($e->getMessage(), true));
    }

    if($DEBUGGER || empty($id)) {
        if(empty($id))
            $this->WriteToTrackingService('ERROR: ' . 'not set log');

        $this->WriteToTrackingService('$assignedById: ' . $assignedById);
        $this->WriteToTrackingService('$lastAssignedById: ' . $lastAssignedById);
        $this->WriteToTrackingService('$currentDateTime: ' . $currentDateTime);
        $this->WriteToTrackingService('$id: ' . $id);
    }
}