<?php

namespace Hfs\Customization;
use Bitrix\Main\ArgumentException;
use Bitrix\Main\Loader;
use Bitrix\Main\LoaderException;
use Bitrix\Main\Page\Asset;

class UserAccount
{
    private static null|bool $isDev = null;

    /**
     * @throws ArgumentException
     * @throws LoaderException
     */
    public static function Init(): void
    {
        global $USER;
        if (!$USER->IsAuthorized())
            return; // Иначе ошибка в форме авторизации

        if(!self::checkUserAccountUrl())
            return;

        if(!Loader::includeModule('hfs.integration'))
            return;

        if(!self::isDev()) { // не применяем общую CSS для разаботчиков
            $arJsConfig['HfsCustomizationUserAccountNoAdmin'] = [
                'css' => '/local/classes/Customization/css/UserAccountNoAdmin.css',
            ];
            foreach ($arJsConfig as $ext => $arExt) {
                \CJSCore::RegisterExt($ext, $arExt);
            }
            \CJSCore::Init(["HfsCustomizationUserAccountNoAdmin"]);
        }

        $arJsConfig['HfsCustomizationUserAccount'] = [
            'js' => '/local/classes/Customization/js/UserAccount.js',
            'css' => '/local/classes/Customization/css/UserAccount.css',
            'lang' => '/local/classes/Customization/lang/' . LANGUAGE_ID . '/UserAccount.php',
            'rel' => ['jquery', 'ajax']
        ];
        foreach ($arJsConfig as $ext => $arExt) {
            \CJSCore::RegisterExt($ext, $arExt);
        }
        \CJSCore::Init(["HfsCustomizationUserAccount"]);

        $workInfo = self::getWorkInfo();

        $sessionId = bitrix_sessid();
        $id = 0;
        $editorCfg = array(
            'id' => $id,
            'sessId' => $sessionId,
            'serviceUrl' => '/local/classes/Customization/ajax/UserAccount.php?' . bitrix_sessid_get(),
            'siteId' => SITE_ID,
            'ownerType' => 'USER',
            'viewMode' => 'USER_ACCOUNT',
            'viewType' => 'USER_ACCOUNT_VIEW',
            'isDev' => self::isDev(),
            'workInfo' => $workInfo, // С кол-вом дней отпуска
            'userId' => $USER->GetID(),
            'userAccountId' => self::getUserAccountId(),
        );
        $config = \Bitrix\Main\Web\Json::encode($editorCfg, JSON_UNESCAPED_UNICODE);

        $js = "<script type='text/javascript'>" . "BX.HfsCustomizationUserAccountOn = {}; BX.ready(function(){BX.HfsCustomizationUserAccountOn = BX.HfsCustomizationUserAccount.create($id, $config)});" . "</script>";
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

    /**
     * @return bool
     * @description Возвращает TRUE, если открыт слайдер Карточки сотрудника
     */
    private static function checkUserAccountUrl(): bool
    {
        if(self::checkUrl('/company/personal/user/')
            && $_REQUEST['IFRAME'] == 'Y'
            && $_REQUEST['IFRAME_TYPE'] == 'SIDE_SLIDER') {
            return true;
        }
        return false;
    }

    /**
     * @return bool
     * @description Возвращает TRUE, если сотрудник открыл свою карточку
     */
    private static function checkUserAccountSelf(): bool
    {
        global $USER;
        if(self::checkUrl('/company/personal/user/' . $USER->GetID() . '/')
            && $_REQUEST['IFRAME'] == 'Y'
            && $_REQUEST['IFRAME_TYPE'] == 'SIDE_SLIDER') {
            return true;
        }
        return false;
    }
    private static function getUserAccountId(): int
    {
        $url = \Hfs\Utils\Helper\General::getUrl();
        $userId = 0;
        if(preg_match('~/company/personal/user/(\d+)/~', $url, $m))
            $userId = (int)$m[1];

        return $userId;
    }
    /**
     * @description # Если пользователь открыл свою карточку, то в выборку добавляем кол-во дней отпуска
     * @param bool $isSelfAccount
     * @return array|string[]
     * @throws LoaderException
     */
    private static function getUf(bool $isSelfAccount = false): array
    {
        if (!Loader::includeModule('hfs.integration')){
            return [];
        }
        if(!$isSelfAccount)
            return \Hfs\Integration\C1\User::$uf;

        $uf = [];
        foreach (\Hfs\Integration\C1\User::$uf as $ufName) {
            $uf[] = $ufName;
            if($ufName == 'UF_USR_HIRING_DATE') { // Поле, после которого вставляем кол-во дней отпуска
                $uf[] = \Hfs\Integration\C1\User::$ufVacationDays;
                $uf[] = \Hfs\Integration\C1\User::$ufVacationDaysForYear;
            }

        }
        return $uf;
    }
    /**
     * @return float|int
     * @description получение/вывод поля: UF_USR_VACATION_DAYS (Количество отпускных дней на текущий момент;)
     */
    private static function getVacationDays(): float|int
    {
        global $USER;
        $res = \CUser::GetByID($USER->GetID());
        $arUser = $res->Fetch();
        return (float)$arUser[\Hfs\Integration\C1\User::$ufVacationDays];
    }
    private static function getWorkInfo(): array
    {
        $userAccountId = self::getUserAccountId();
        if(empty($userAccountId))
            return [];

        $isSelfAccount = self::checkUserAccountSelf();
        return self::getWorkInfoById($userAccountId, $isSelfAccount);
    }

    /**
     * @param int $userAccountId
     * @param bool $isSelfAccount
     * @return array
     * @throws LoaderException
     */
    public static function getWorkInfoById(int $userAccountId, bool $isSelfAccount=false): array
    {
        $res = \CUser::GetByID($userAccountId);
        $arUser = $res->Fetch();

        $uf = self::getUf($isSelfAccount);

        $arResult = [];
        foreach ($uf as $ufName) {
            if(isset($arUser[$ufName])) {
                $arResult[] = [
                    'name' => $ufName,
                    'value' => empty($arUser[$ufName])? 'Не установлено': $arUser[$ufName],
                ];
            }
        }
        return $arResult;
    }

    private static function getHiringDate()
    {
    }
}