<?php

use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\ModuleManager;
use Bitrix\Main\UrlRewriter;

Loc::loadMessages(__FILE__);
class onebit_halykmarket extends CModule
{
    const MODULE_ID = 'onebit.halykmarket';
    var $MODULE_ID = self::MODULE_ID;
    var $MODULE_VERSION;
    var $MODULE_VERSION_DATE;
    var $MODULE_NAME;
    var $MODULE_DESCRIPTION;
    var $MODULE_CSS;
    var $errors = [];
    var $strError = '';
    var $MODULE_GROUP_RIGHTS = "Y";

    public function __construct()
    {
        $arModuleVersion = array();

        include __DIR__ . '/version.php';

        if (is_array($arModuleVersion) && array_key_exists('VERSION', $arModuleVersion)) {
            $this->MODULE_VERSION = $arModuleVersion['VERSION'];
            $this->MODULE_VERSION_DATE = $arModuleVersion['VERSION_DATE'];
        }

        $this->MODULE_ID = static::MODULE_ID;
        $this->MODULE_NAME = Loc::getMessage('ONEBIT_HALYKMARKET_MODULE_NAME');
        $this->MODULE_DESCRIPTION = Loc::getMessage('ONEBIT_HALYKMARKET_MODULE_DESCRIPTION');
        $this->MODULE_GROUP_RIGHTS = 'Y';
        $this->PARTNER_NAME = Loc::getMessage('ONEBIT_HALYKMARKET_MODULE_PARTNER_NAME');
        $this->PARTNER_URI = 'https://www.1cbit.kz/';
    }

    public function doInstall()
    {
        global $APPLICATION;

        $GLOBALS["obModule"] = $this;

        $this->errors = false;

        // checking if required modules are installed
        foreach (['iblock', 'catalog', 'sale'] as $moduleId) {
            if (!Loader::IncludeModule($moduleId))
                $this->errors[] = Loc::getMessage('ONEBIT_HALYKMARKET_MODULE_ABSENCE_ERROR', ['MODULE_ID' => $moduleId]);
        }

        // stopping and show errors, before trying to install module
        if ($this->errors !== false) {
            $APPLICATION->IncludeAdminFile(Loc::getMessage('ONEBIT_HALYKMARKET_ERROR', ['MODULE_NAME' => $this->MODULE_NAME]), $_SERVER["DOCUMENT_ROOT"] . "/local/modules/" . $this->MODULE_ID . "/install/step1.php");
            return;
        }

        // register events here
        RegisterModuleDependences('main', "onBeforeProlog", $this->MODULE_ID, "OneBIt\HalykMarket\Events", "registerEvents");

        // beginning the installation
        ModuleManager::registerModule($this->MODULE_ID);

        $this->InstallFiles();
        $this->InstallDB();

        $APPLICATION->IncludeAdminFile(Loc::getMessage('ONEBIT_HALYKMARKET_INSTALL_FINISH', ['MODULE_NAME' => $this->MODULE_NAME]), $_SERVER["DOCUMENT_ROOT"] . "/local/modules/" . $this->MODULE_ID . "/install/step1.php");
    }

    public function doUninstall(): void
    {
        global $APPLICATION;

        $GLOBALS["obModule"] = $this;

        $this->errors = false;

        // beginning the uninstallation

        // unregister events here
        unRegisterModuleDependences('main', "onBeforeProlog", $this->MODULE_ID, "OneBIt\HalykMarket\Events", "registerEvents");

        ModuleManager::unRegisterModule($this->MODULE_ID);

        $this->UnInstallFiles();
        $this->UnInstallDB();

        $APPLICATION->IncludeAdminFile(Loc::getMessage('ONEBIT_HALYKMARKET_UNINSTALL_FINISH', ['MODULE_NAME' => $this->MODULE_NAME]), $_SERVER["DOCUMENT_ROOT"] . "/local/modules/" . $this->MODULE_ID . "/install/unstep1.php");
    }

    function InstallFiles()
    {
        // if ($_ENV["COMPUTERNAME"]!='BX')
        // {
        //     CopyDirFiles($_SERVER["DOCUMENT_ROOT"]."/local/modules/".$this->MODULE_ID."/install/admin", $_SERVER['DOCUMENT_ROOT']."/bitrix/admin");
        //     CopyDirFiles($_SERVER["DOCUMENT_ROOT"]."/local/modules/".$this->MODULE_ID."/install/themes", $_SERVER['DOCUMENT_ROOT']."/bitrix/themes", true, true);
        // }

        return true;
    }

    function UnInstallFiles()
    {
        // if ($_ENV["COMPUTERNAME"]!='BX')
        // {
        //     DeleteDirFilesEx($_SERVER["DOCUMENT_ROOT"]."/bitrix/themes/.default/icons/".$this->MODULE_ID."/");
        //     DeleteDirFiles($_SERVER["DOCUMENT_ROOT"]."/local/modules/".$this->MODULE_ID."/install/admin", $_SERVER['DOCUMENT_ROOT']."/bitrix/admin");
        //     DeleteDirFiles($_SERVER["DOCUMENT_ROOT"]."/local/modules/".$this->MODULE_ID."/install/themes/.default/", $_SERVER['DOCUMENT_ROOT']."/bitrix/themes/.default");
        // }

        return true;
    }

    public function InstallDB(): void
    {
        $connection = Application::getConnection();

        // if (!$connection->isTableExists('cstm_product_rows_comments'))
        // {
        //     $connection->queryExecute("
        //         create table cstm_product_rows_comments
        //         (
        //             ID int auto_increment
        //                 primary key,
        //             ENTITY_ID int NOT NULL,
        //             ENTITY_TYPE varchar(255) NOT NULL,
        //             PRODUCT_ID int NOT NULL,
        //             SORT int NOT NULL,
        //             COMMENT varchar(255) null
        //         )
        //     ");
        // }
    }

    public function UnInstallDB(): void
    {
        // $connection = Application::getConnection();

        // if ($connection->isTableExists('cstm_product_rows_comments'))
        // {
        //     $connection->queryExecute('DROP TABLE cstm_product_rows_comments;');
        // }
    }
}
