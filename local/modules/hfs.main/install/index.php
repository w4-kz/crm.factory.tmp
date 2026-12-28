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

Class hfs_main extends CModule
{
    const MODULE_ID = 'hfs.main';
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
        $this->MODULE_NAME = Loc::getMessage('HFS_MAIN.MODULE_NAME');
        $this->MODULE_DESCRIPTION = Loc::getMessage('HFS_MAIN.MODULE_DESC');
        $this->PARTNER_NAME = Loc::getMessage('HFS_MAIN.PARTNER_NAME');
        $this->PARTNER_URI = Loc::getMessage('HFS_MAIN.PARTNER_URI');
    }

    /**
     * @throws LoaderException
     * @throws SystemException
     */
    function DoInstall(): bool
    {
        RegisterModule($this->MODULE_ID);
        $this->InstallDB();
        $this->InstallEvents();
        $this->InstallFiles();
        return true;
    }

    /**
     * @throws LoaderException
     * @throws ArgumentException
     * @throws SqlQueryException
     * @throws SystemException
     */
    function DoUninstall(): bool
    {
        $this->UnInstallDB();
        $this->UnInstallEvents();
        $this->UnInstallFiles();
        UnRegisterModule($this->MODULE_ID);
        return true;
    }

    /**
     * @throws LoaderException
     * @throws SystemException
     */
    function InstallDB(): bool
    {
        Loader::includeModule($this->MODULE_ID);
        $db = Application::getConnection();

        $Entity = Hfs\Main\Entity\ConfigTable::getEntity();
        if (!$db->isTableExists($Entity->getDBTableName())) {
            $Entity->createDbTable();
        }
        $Entity = Hfs\Main\Entity\ConfigUfTable::getEntity();
        if (!$db->isTableExists($Entity->getDBTableName())) {
            $Entity->createDbTable();
        }
        return true;
    }

    /**
     * @throws LoaderException
     * @throws ArgumentException
     * @throws SqlQueryException
     * @throws SystemException
     */
    function UnInstallDB(): bool
    {
        Loader::includeModule($this->MODULE_ID);
        $db = Application::getConnection();

        $Entity = Hfs\Main\Entity\ConfigTable::getEntity();
        if ($db->isTableExists($Entity->getDBTableName())) {
            $db->dropTable($Entity->getDBTableName());
        }

        $Entity = Hfs\Main\Entity\ConfigUfTable::getEntity();
        if ($db->isTableExists($Entity->getDBTableName())) {
            $db->dropTable($Entity->getDBTableName());
        }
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
