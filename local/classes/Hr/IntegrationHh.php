<?php

namespace Hfs\Hr;
use Bitrix\Main\ArgumentException;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Page\Asset;
use Bitrix\Main\Config\Option;

class IntegrationHh
{
    private static string|null $url = null;
    private static string|null $urlCandidate = null;

    public function __construct()
    {
        \Bitrix\Main\Loader::includeModule('crm');
        \Bitrix\Main\Loader::includeModule('hfs.main');
    }

    /**
     * @throws ArgumentException
     */
    public static function Init(): void
    {
        global $USER;
        if (!$USER->IsAuthorized())
            return; // Иначе ошибка в форме авторизации

        $self = new self();

        if ( self::checkUrl()) {

            if (!self::checkAccess())
                return;
            
            \CJSCore::init("sidepanel");
            self::setBtn();

            $arJsConfig = [
                'HfsHrIntegrationHh' => [
                    'js' => '/local/classes/Hr/js/IntegrationHh.js',
                    'css' => '/local/classes/Hr/css/IntegrationHh.css',
                    'lang' => '/local/classes/Hr/lang/' . LANGUAGE_ID . '/IntegrationHh.php',
                    'rel' => [ 'jquery', 'ajax' ]
                ]
            ];
            foreach ( $arJsConfig as $ext => $arExt ) {
                \CJSCore::RegisterExt($ext, $arExt);
            }
            \CJSCore::Init([ "HfsHrIntegrationHh" ]);

            $sessionId = bitrix_sessid();
            $id = self::parseIdFromUri('HR_VACANCY_URL');
            $editorCfg = array(
                'id' => $id,
                'sessId' => $sessionId,
                'serviceUrl' => '/local/classes/Hr/ajax/IntegrationHh.php?' . bitrix_sessid_get(),
                'siteId' => SITE_ID,
                'ownerType' => 'HR',
                'viewMode' => 'HR_WIDGET',
                'viewType' => 'HR_WIDGET_VIEW',
                'isDev' => $USER->GetID() == 230, // developer ID (Bayazi Akhat)
            );

            $config = \Bitrix\Main\Web\Json::encode($editorCfg, JSON_UNESCAPED_UNICODE);

            $js = "<script type='text/javascript'>" . "BX.HfsHrIntegrationHhOn = {}; BX.ready(function(){BX.HfsHrIntegrationHhOn = BX.HfsHrIntegrationHh.create($id, $config)});" . "</script>";
            Asset::getInstance()->addString($js);
        } else if ( self::checkUrlCandidate()) {

            \CJSCore::init("sidepanel");
            self::setBtnCandidate();

            $arJsConfig = [
                'HfsHrIntegrationHh' => [
                    'js' => '/local/classes/Hr/js/IntegrationHh.js',
                    'css' => '/local/classes/Hr/css/IntegrationHh.css',
                    'lang' => '/local/classes/Hr/lang/' . LANGUAGE_ID . '/IntegrationHh.php',
                    'rel' => [ 'jquery', 'ajax' ]
                ]
            ];
            foreach ( $arJsConfig as $ext => $arExt ) {
                \CJSCore::RegisterExt($ext, $arExt);
            }
            \CJSCore::Init([ "HfsHrIntegrationHh" ]);

            $sessionId = bitrix_sessid();
            $id = self::parseIdFromUriCandidate();
            $editorCfg = array(
                'id' => $id,
                'sessId' => $sessionId,
                'serviceUrl' => '/local/classes/Hr/ajax/IntegrationHh.php?' . bitrix_sessid_get(),
                'siteId' => SITE_ID,
                'ownerType' => 'HR',
                'viewMode' => 'HR_WIDGET',
                'viewType' => 'HR_WIDGET_VIEW',
                'isDev' => $USER->GetID() == 230, // developer ID (Bayazi Akhat)
            );

            $config = \Bitrix\Main\Web\Json::encode($editorCfg, JSON_UNESCAPED_UNICODE);

            $js = "<script type='text/javascript'>" . "BX.HfsHrIntegrationHhOn = {}; BX.ready(function(){BX.HfsHrIntegrationHhOn = BX.HfsHrIntegrationHh.create($id, $config)});" . "</script>";
            Asset::getInstance()->addString($js);
        }
    }
    private static function getUrl(): false|string|null
    {
        if(self::$url !== null && self::$url != "")
            return self::$url;

        $moduleId = 'hfs.integration';
        $api = [
            'hh_api_hr_vacancy_url' => Option::get($moduleId, 'hh_api_hr_vacancy_url', ''),
        ];

        $url = $api['hh_api_hr_vacancy_url'];
        self::$url = $url;
        return $url;
    }
    private static function getUrlCandidate(): false|string|null
    {
        if(self::$urlCandidate !== null && self::$urlCandidate != "")
            return self::$urlCandidate;

        $moduleId = 'hfs.integration';
        $api = [
            'hh_api_hr_candidate_url' => Option::get($moduleId, 'hh_api_hr_candidate_url', ''),
        ];

        $urlCandidate = $api['hh_api_hr_candidate_url'];
        self::$urlCandidate = $urlCandidate;
        return $urlCandidate;
    }
    private static function checkUrl(): bool
    {
        $url = self::getUrl();
        if(str_contains($_SERVER["REQUEST_URI"], $url) && $_REQUEST['IFRAME'] === 'Y')
            return true;
        return false;
    }
    private static function checkUrlCandidate(): bool
    {
        $url = self::getUrlCandidate();
        if(str_contains($_SERVER["REQUEST_URI"], $url) && $_REQUEST['IFRAME'] === 'Y')
            return true;
        return false;
    }
    private static function setBtn(): void
    {
        global $APPLICATION;
        $APPLICATION->AddViewContent('below_pagetitle',
            '<button id="hfs-open-hh" class="ui-btn ui-btn-icon-search ui-btn-xs ui-btn-danger-dark">'
            . Loc::getMessage('HR_HH_SEARCH')
            . '</button>', 100);
    }
    private static function setBtnCandidate(): void
    {
        global $APPLICATION;
        $APPLICATION->AddViewContent('below_pagetitle',
            '<button id="hfs-open-hh-detail" class="ui-btn ui-btn-xs ui-btn-danger">'
            . Loc::getMessage('HR_HH_DETAIL')
            . '</button>', 100);
    }
    private static function parseIdFromUri(): int
    {
        $needleMask = self::getUrl();
        $uri = $_SERVER[ "REQUEST_URI" ];
        # calculate position of Meeting ID in URI
        $pos = mb_strpos($uri,$needleMask) + mb_strlen($needleMask);
        return intval(mb_substr($uri,$pos,-1));
    }
    private static function parseIdFromUriCandidate(): int
    {
        $needleMask = self::getUrlCandidate();
        $uri = $_SERVER[ "REQUEST_URI" ];
        # calculate position of Meeting ID in URI
        $pos = mb_strpos($uri,$needleMask) + mb_strlen($needleMask);
        return intval(mb_substr($uri,$pos,-1));
    }
    public static function checkAccess(): bool
    {
        if(\Hfs\Utils\Helper\User::isDev())
            return true;
        return \Hfs\Hr\Access::isHrVacancy();
    }
}
