<?php
defined('B_PROLOG_INCLUDED') || die;
/** *ACHTUNG!!!
 *  For coding in this file, necessary to add in a business-process this link:
 * require_once ($_SERVER['DOCUMENT_ROOT'] . "/local/php_interface/include/hfs/bp/crm_8_276/related_candidates.php");
 *
 *
 *
 */
global $USER, $DB;
$DEBUGGER = true;

use \Bitrix\Crm\Service;

// DEBUGGER: handler path to log
if($DEBUGGER)
    $this->WriteToTrackingService('HANDLER: ' . str_replace($_SERVER['DOCUMENT_ROOT'],'',__FILE__));

// get current BP
$rootActivity = $this->GetRootActivity();

// get document's fields
$documentId = $rootActivity->GetDocumentId();
$documentService = $this->workflow->GetService("DocumentService");
$arDocumentFields = $documentService->GetDocument($documentId);

$ENTITY_ID = intval($arDocumentFields['ID']);

#DATA
$container = Service\Container::getInstance();
$factory = $container->getFactory( 1062 );

$filter = [
    'CATEGORY_ID' => 20,
    '=PARENT_ID_1058' => $ENTITY_ID,
];
$elements = $factory->getItems([
    'filter' => $filter,
    'order' => [
        'ID' => 'ASC'
    ]
]);
$VarCandidateIDs = [];
foreach ($elements as $element)
{
    $VarCandidateIDs[] = $element->getId();
}
$rootActivity->SetVariable('VarCandidateIDs', $VarCandidateIDs);