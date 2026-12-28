<?php
defined('B_PROLOG_INCLUDED') || die;
/** *ACHTUNG!!!
 *  For coding in this file, necessary to add in a business-process this link:
 * require_once ($_SERVER['DOCUMENT_ROOT'] . "/local/php_interface/include/hfs/bp/crm_deal_264/check_aml_list.php");
 *
 *
 *
 */
use Bitrix\Highloadblock\HighloadBlockTable;
use Bitrix\Main\Loader;

$code = 'HlbStopListAML';

// get current BP
$rootActivity = $this->GetRootActivity();

// get document's fields
$iin = $rootActivity->GetVariable('IIN');

if(Loader::includeModule("highloadblock")){
    $result = HighloadBlockTable::getList([ 'filter' => [ '=NAME' => $code ] ]);
    if ( $row = $result->fetch() ) {
        $hlId = (int)$row[ "ID" ];
    }
}

$hlBlock = HighloadBlockTable::getById($hlId)->fetch();
$entity = HighloadBlockTable::compileEntity($hlBlock);
$entityDataClass = $entity->getDataClass();

$res = $entityDataClass::getList([
    'select' => ['ID', 'UF_AML_BIN'],
    'filter' => [
        '=UF_AML_BIN' => $iin,
    ],
    'limit' => 1,
]);

$activeDealIds = [];
while ($log = $res->fetch()) {
    $activeDealIds[] = $log['ID'];
}

if ($activeDealIds) {
    $result = 'Не пройдено';
} else {
    $result = 'Пройдено';
}

$rootActivity->SetVariable('response', $result);
