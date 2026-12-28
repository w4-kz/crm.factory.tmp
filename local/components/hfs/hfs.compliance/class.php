<?php
use \Bitrix\Main\Loader;
use \Bitrix\Main\Application;
use Bitrix\Main\Config\Option;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

class CHfsCompliance extends CBitrixComponent
{
    private \Bitrix\Main\HttpRequest $_request;

    /**
     * @throws LoaderException
     * @throws Exception
     */
    private function checkModules(): void
    {
        if (!Loader::includeModule('iblock')) {
            throw new \Exception('Iblock module not found');
        }
        if (!Loader::includeModule('intranet')) {
            throw new \Exception('Intranet module not found');
        }
    }

    public function onPrepareComponentParams($arParams)
    {
        return $arParams;
    }

    /**
     * @throws LoaderException
     */
    public function executeComponent(): void
    {
        $this->checkModules();
        $this->_request = Application::getInstance()->getContext()->getRequest();

        $this->arResult[] = [];

        $this->includeComponentTemplate();
    }
}
