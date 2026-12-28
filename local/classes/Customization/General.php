<?php

namespace Hfs\Customization;
use Bitrix\Main\Page\Asset;

class General
{
    private static null|bool $isPn = null;
    private static null|bool $isDev = null;
    private static null|bool $isTicketUser = null;
    private static null|bool $isCrmStages = null;
    public static function Init(): void
    {
        global $USER;
        if (!$USER->IsAuthorized())
            return; // Иначе ошибка в форме авторизации


        #todo: uncomment return
        if(self::isDev()) { // не применяем для разаботчиков
            #todo: добавить возможность тестирования под админами
            return;
        }

        $isHfsPn = self::isPn();

        # Общий Custom применяется на всех страницах портала
        $arJsConfig = [
            'HfsCustomizationGeneral' => [
                'js' => '/local/classes/Customization/js/General.js',
                'css' => '/local/classes/Customization/css/General.css',
                'lang' => '/local/classes/Customization/lang/' . LANGUAGE_ID . '/General.php',
                'rel' => ['jquery', 'ajax']
            ]
        ];
        foreach ($arJsConfig as $ext => $arExt) {
            \CJSCore::RegisterExt($ext, $arExt);
        }
        \CJSCore::Init(["HfsCustomizationGeneral"]);

        # Custom для главной страницы
        if(self::checkMainPage()){
            $arJsConfig['HfsCustomizationMainPage'] = [
                'css' => '/local/classes/Customization/css/MainPage.css',
            ];
            foreach ($arJsConfig as $ext => $arExt) {
                \CJSCore::RegisterExt($ext, $arExt);
            }
            \CJSCore::Init(["HfsCustomizationMainPage"]);
        }

        $sessionId = bitrix_sessid();
        $id = 0;
        $editorCfg = array(
            'id' => $id,
            'sessId' => $sessionId,
            'serviceUrl' => '/local/classes/Customization/ajax/General.php?' . bitrix_sessid_get(),
            'siteId' => SITE_ID,
            'ownerType' => 'GENERAL',
            'viewMode' => 'GENERAL_VIEW',
            'viewType' => 'GENERAL_VIEW',
            'isHfsPn' => $isHfsPn,
            'isDev' => self::isDev(),
        );
        $config = \Bitrix\Main\Web\Json::encode($editorCfg, JSON_UNESCAPED_UNICODE);

        $js = "<script type='text/javascript'>" . "BX.HfsCustomizationGeneralOn = {}; BX.ready(function(){BX.HfsCustomizationGeneralOn = BX.HfsCustomizationGeneral.create($id, $config)});" . "</script>";
        Asset::getInstance()->addString($js);
    }

    /**
     * @param $url
     * @return bool
     */
    private static function checkUrl($url): bool
    {
        $currentUrl = \Hfs\Utils\Helper\General::getUrl();
        if (mb_strpos($currentUrl, $url) !== false)
            return true;
        return false;
    }

    private static function isDev(): bool
    {
        if(self::$isDev !== null)
            return self::$isDev;

        self::$isDev = \Hfs\Utils\Helper\User::isDev();
        return self::$isDev;
    }

    private static function isPn(): bool
    {
        global $USER;
        if(self::$isPn !== null)
            return self::$isPn;

        $res = false;
        # ID группы HalykMarket: Новости
        $PnGroupId = \Hfs\Utils\Helper\User::getGroupByCode('PERSONNEL_NEWS');
        if(!empty($PnGroupId)){
            //Определяем является ли сотрудник в группе HalykMarket: Новости
            $arGroups = \CUser::GetUserGroup($USER->GetID());
            if (in_array($PnGroupId, $arGroups)) {
                $res = true;
            }
            self::$isPn = $res;
        }
        return $res;
    }

    /**
     * @return bool
     * @description Возвращает TRUE, если открыт слайдер Карточки сотрудника
     */
    private static function checkUserAccountUrl(): bool
    {
        // IFRAME=Y&IFRAME_TYPE=SIDE_SLIDER
        if(self::checkUrl('/company/personal/user/')
            && $_REQUEST['IFRAME'] == 'Y'
            && $_REQUEST['IFRAME_TYPE'] == 'SIDE_SLIDER')
            return true;
        return false;
    }

    /**
     * @return bool
     * @description Возвращает TRUE, если открыта главная страница
     */
    private static function checkMainPage(): bool
    {
        if(self::checkUrl('/halykfinservice/'))
            return true;
        return false;
    }


}