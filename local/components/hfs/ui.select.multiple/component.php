<? if(!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED!==true)die();
/** @var array $arParams */
/** @var array $arResult */
/** @var string $componentName */
/** @var string $componentPath */
/** @global CUser $USER */
/** @global CMain $APPLICATION */

$selectId = !empty($arParams['UF_ID'])?htmlspecialchars(str_replace(' ', '', $arParams['UF_ID'])):htmlspecialchars(str_replace(' ', '', $arParams['SELECT_NAME']));
$selectId = mb_strtolower(str_replace('-', '_', $selectId));

# generation RAND_ID
$devSign = 'developer: Akhat Bayazi mailto: a@w4.kz';
$permitted_chars = strtolower(str_replace([' ', ':', '.', '@'], '', $devSign ) .  '0123456789');
$randomId = substr(str_shuffle($permitted_chars), 0, 10);

# All Items
$arItems = [];
foreach ($arParams['ITEMS'] as $id => $name){
    $arItems[] = ['NAME' => $name, 'VALUE' => (string)$id ];
}

# Selected Items
$arSelItems = [];
foreach ($arParams['SELECTED_ITEMS'] as $id){
    $arSelItems[] = ['NAME' => $arParams['ITEMS'][$id], 'VALUE' => (string)$id ];
}
$elementId = $randomId;

$arResult = [
    'ID' => $elementId,
    'PREFIX' => 'w4a_select_' . $elementId,
    'SELECT_ID' => $selectId,
    'SELECT_NAME' => $arParams['SELECT_NAME'],
    'SELECT_TITLE' => $arParams['SELECT_TITLE'],
    'ITEMS' => $arItems,
    'SELECTED_ITEMS' => $arSelItems,
];
$this->IncludeComponentTemplate();
