<?php
namespace Hfs\Utils\Helper;
use \Bitrix\Main\Loader;

class User
{
    public static function isAdmin(): bool
    {
        global $USER;
        return $USER->IsAdmin();
    }
    // Возвращает группу по символьному идентификатору
    public static function getGroupByCode ($code): int
    {
        $rsGroups = \CGroup::GetList (
            $by = "c_sort",
            $order = "asc",
            Array ("STRING_ID" => $code),
            ["ID"]
        );
        return (int)$rsGroups->Fetch()['ID'];
    }
    // Возвращает dev из hfs_main_config
    public static function isDev (): bool
    {
        global $USER;

        $userDevIds = [];
        if(\Bitrix\Main\Loader::includeModule('hfs.main')) {
            $userDevIds = explode(",",\Hfs\Main\Config::getOption('USER_DEV_IDS'));
        }
        if (in_array($USER->GetID(), $userDevIds))
            return true;

        return false;
    }
}