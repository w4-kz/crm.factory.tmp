<?php

namespace Hfs\Hr;
use Bitrix\Main\ArgumentException;
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Page\Asset;
use Bitrix\Main\Config\Option;

class Comment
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

            $arJsConfig = [
                'HfsHrComment' => [
                    'js' => '/local/classes/Hr/js/Comment.js',
                    'css' => '/local/classes/Hr/css/Comment.css',
                    'lang' => '/local/classes/Hr/lang/' . LANGUAGE_ID . '/Comment.php',
                    'rel' => [ 'jquery', 'ajax' ]
                ]
            ];
            foreach ( $arJsConfig as $ext => $arExt ) {
                \CJSCore::RegisterExt($ext, $arExt);
            }
            \CJSCore::Init([ "HfsHrComment" ]);

            $sessionId = bitrix_sessid();
            $id = self::parseIdFromUri('HR_VACANCY_URL');
            $editorCfg = array(
                'id' => $id,
                'sessId' => $sessionId,
                'serviceUrl' => '/local/classes/Hr/ajax/Comment.php?' . bitrix_sessid_get(),
                'siteId' => SITE_ID,
                'ownerType' => 'HR',
                'viewMode' => 'HR_VACANCY',
                'viewType' => 'HR_VACANCY_VIEW',
                'entityTypeId' => self::getEntityTypeId('vacancy'),
                'commentId' => 'crm_scope_timeline_c_dynamic_1058_19__comment',
                'userId' => $USER->GetID(),
            );

            $config = \Bitrix\Main\Web\Json::encode($editorCfg, JSON_UNESCAPED_UNICODE);

            $js = "<script type='text/javascript'>" . "BX.HfsHrCommentOn = {}; BX.ready(function(){BX.HfsHrCommentOn = BX.HfsHrComment.create($id, $config)});" . "</script>";
            Asset::getInstance()->addString($js);
        } else if ( self::checkUrlCandidate()) {

            $arJsConfig = [
                'HfsHrComment' => [
                    'js' => '/local/classes/Hr/js/Comment.js',
                    'css' => '/local/classes/Hr/css/Comment.css',
                    'lang' => '/local/classes/Hr/lang/' . LANGUAGE_ID . '/Comment.php',
                    'rel' => [ 'jquery', 'ajax' ]
                ]
            ];
            foreach ( $arJsConfig as $ext => $arExt ) {
                \CJSCore::RegisterExt($ext, $arExt);
            }
            \CJSCore::Init([ "HfsHrComment" ]);

            $sessionId = bitrix_sessid();
            $id = self::parseIdFromUriCandidate();
            $editorCfg = array(
                'id' => $id,
                'sessId' => $sessionId,
                'serviceUrl' => '/local/classes/Hr/ajax/Comment.php?' . bitrix_sessid_get(),
                'siteId' => SITE_ID,
                'ownerType' => 'HR',
                'viewMode' => 'HR_CANDIDATE',
                'viewType' => 'HR_CANDIDATE_VIEW',
                'entityTypeId' => self::getEntityTypeId('candidate'),
                'commentId' => 'crm_scope_timeline_c_dynamic_1062_20__comment',
                'userId' => $USER->GetID(),
            );

            $config = \Bitrix\Main\Web\Json::encode($editorCfg, JSON_UNESCAPED_UNICODE);

            $js = "<script type='text/javascript'>" . "BX.HfsHrCommentOn = {}; BX.ready(function(){BX.HfsHrCommentOn = BX.HfsHrComment.create($id, $config)});" . "</script>";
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
    private static function getEntityTypeId($type = 'vacancy'): int
    {
        //hh_api_crm_hfs_hr_candidate_database
        $moduleId = 'hfs.integration';
        switch ($type) {
            case 'candidate':
                $optionName = 'hh_api_crm_hfs_hr_candidate_database';
                break;
            case 'vacancy':
                $optionName = 'hh_api_crm_hfs_hr_recruitment';
                break;
            default:
                return 0;
        }
        return (int)Option::get($moduleId, "$optionName", '');
    }
}
