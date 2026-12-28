<?php
defined('B_PROLOG_INCLUDED') || die;
IncludeModuleLangFile(__FILE__);

use Bitrix\Main\ArgumentException;
use Bitrix\Main\DB\SqlQueryException;
use Bitrix\Main\LoaderException;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Main\SystemException;

Class hfs_integration extends CModule
{
    const MODULE_ID = 'hfs.integration';
    var $MODULE_ID = self::MODULE_ID;
    var $MODULE_VERSION;
    var $MODULE_VERSION_DATE;
    var $MODULE_NAME;
    var $MODULE_DESCRIPTION;
    var $PARTNER_NAME;
    var $PARTNER_URI;
    var string $strError = "";

    function __construct()
    {
        include(dirname(__FILE__) . '/version.php');
        if(!isset($arModuleVersion['VERSION']))
        {
            $arModuleVersion = array(
               'VERSION' => '1.0.0',
                'VERSION_DATE' => '1972-09-30 07:20:00'
            );
        }
        $this->MODULE_VERSION = $arModuleVersion['VERSION'];
        $this->MODULE_VERSION_DATE = $arModuleVersion['VERSION_DATE'];
        $this->MODULE_NAME = Loc::getMessage('HFS_BLANK.MODULE_NAME');
        $this->MODULE_DESCRIPTION = Loc::getMessage('HFS_BLANK.MODULE_DESC');
        $this->PARTNER_NAME = Loc::getMessage('HFS_BLANK.PARTNER_NAME');
        $this->PARTNER_URI = Loc::getMessage('HFS_BLANK.PARTNER_URI');
    }

    function DoInstall(): bool
    {
        RegisterModule($this->MODULE_ID);
        $this->InstallDB();
        $this->InstallEvents();
        $this->InstallFiles();
        return true;
    }

    function DoUninstall(): bool
    {
        $this->UnInstallDB();
        $this->UnInstallEvents();
        $this->UnInstallFiles();
        UnRegisterModule($this->MODULE_ID);
        return true;
    }

    function InstallDB(): bool
    {
        return true;
    }

    function UnInstallDB(): bool
    {
        return true;
    }

    function InstallEvents(): bool
    {
        return true;
    }

    function UnInstallEvents(): bool
    {
        return true;
    }

    function InstallFiles(): bool
    {
        return true;
    }

    function UnInstallFiles(): bool
    {
        return true;
    }
}
