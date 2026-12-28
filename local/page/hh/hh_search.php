<?php
require_once($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_before.php");
$arParams = [
    "PER_PAGE" => 20,
    "DEFAULT_AREA" => 160, // Алматы
    "IBLOCK_CODE" => "VACANCY_RESUME",
];
$APPLICATION->IncludeComponent(
    'bitrix:ui.sidepanel.wrapper',
    '',
    [
        'POPUP_COMPONENT_NAME' => 'hfs:hr.hh.search', // original: hfs:hfs_hh_search
        'POPUP_COMPONENT_TEMPLATE_NAME' => '.default',
        'POPUP_COMPONENT_PARAMS' => $arParams
    ]
);