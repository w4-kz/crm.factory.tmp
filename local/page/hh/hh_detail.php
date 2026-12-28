<?php
require_once($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_before.php");
$arParams = [
    "IBLOCK_CODE" => "VACANCY_RESUME",
    "OPEN_STAGE_ID" => "DT1058_19:NEW",
];
$APPLICATION->IncludeComponent(
    'bitrix:ui.sidepanel.wrapper',
    '',
    [
        'POPUP_COMPONENT_NAME' => 'hfs:hfs_hh_detail',
        'POPUP_COMPONENT_TEMPLATE_NAME' => '.default',
        'POPUP_COMPONENT_PARAMS' => $arParams
    ]
);