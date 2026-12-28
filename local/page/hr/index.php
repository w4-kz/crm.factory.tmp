<?php
//require($_SERVER["DOCUMENT_ROOT"]."/bitrix/header.php");
require_once($_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/prolog_before.php');
$eventName = $_REQUEST['eventName'];
$APPLICATION->SetTitle("HR: " . $_REQUEST['title']);

$componentTemplate = '.default';
switch ($eventName){
    case 'DOCS':
        $componentTemplate = '.docs';
        break;
    case 'VACANCY':
        $componentTemplate = '.vacancy';
        break;
    case 'LAYOFF':
        $componentTemplate = '.layoff';
        break;
    case 'WORKPLACE':
        $componentTemplate = '.workplace';
        break;
    case 'RESULT':
        $componentTemplate = '.result';
        break;
    default:
        echo 'Under construction';
        break;
}
$arParams = [
    'EVENT_NAME' => $_REQUEST['eventName'],
];
$APPLICATION->IncludeComponent(
    'bitrix:ui.sidepanel.wrapper',
    '',
    [
        'POPUP_COMPONENT_NAME' => 'w4a:hr.request',
        'POPUP_COMPONENT_TEMPLATE_NAME' => $componentTemplate,
        'POPUP_COMPONENT_PARAMS' => $arParams
    ]
);
