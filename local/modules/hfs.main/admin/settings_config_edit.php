<?php
require_once($_SERVER["DOCUMENT_ROOT"] . "/bitrix/modules/main/include/prolog_admin_before.php");
use Bitrix\Main;
use Bitrix\Main\Localization\Loc;
use Hfs\Main as HfsMain;

if (!Main\Loader::includeModule("hfs.main")) {
    die('Module not found: hfs.main');
}

echo HfsMain\Config::getTest();