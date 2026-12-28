<?php if(!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED!==true)die();

try {
    \Bitrix\Main\Loader::requireModule('crm');
} catch (\Bitrix\Main\LoaderException $e) {
    die($e);
}

$db = \CCrmCompany::GetListEx(
    ['TITLE' => 'ASC'],
    [
        'IS_MY_COMPANY' => "Y",
        'CHECK_PERMISSIONS' => 'N'
    ],
    false,
    false,
    [
        'ID',
        'TITLE'
    ],
    [
        'order' => ['ID' => 'DESC']
    ]
);
while( $entity = $db->fetch() )
{
    $arResult['MY_COMPANIES'][] = $entity;
}
$arCompanyStructure = \Hfs\Hr\Widget::getCompanyStructure();
$arResult['MY_COMPANY_STRUCTURE'] = $arCompanyStructure;
$this->IncludeComponentTemplate();