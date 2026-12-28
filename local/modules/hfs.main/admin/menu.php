<?php
defined('B_PROLOG_INCLUDED') and (B_PROLOG_INCLUDED === true) or die();
use Bitrix\Main\Localization\Loc;
Loc::loadMessages(__FILE__);
if (!CModule::IncludeModule("hfs.main")) {
    return;
}

$aMenu = array(
    "parent_menu" => "global_menu_settings",
    "section" => "HFS_MAIN",
    "sort" => 9000,
    "text" => GetMessage("HFS_MAIN_MENU_MAIN"),
    "title" => "",
    "icon" => "hfs_main_menu_menu_icon",
    "page_icon" => "hfs_main_menu_page_icon",
    "items_id" => "menu_hfs_main_list",
    "items" => array()
);
$aMenu["items"][1] = array(
    "text" => GetMessage("HFS_MAIN_MENU_SETTING"),
    "items_id" => "menu_ir_settings",
    "items" => array()
);
$aMenu["items"][1]["items"][] = array(
    "text" => GetMessage("HFS_MAIN_MENU_SETTING_CONFIG"),
    "url" => "perfmon_table.php?lang=ru&table_name=hfs_main_config&lang=" . LANGUAGE_ID,
    //"url" => "hfs_main_settings_config.php?lang=" . LANGUAGE_ID,
    //"more_url" => Array("settings_config_edit.php"),
);
return $aMenu;