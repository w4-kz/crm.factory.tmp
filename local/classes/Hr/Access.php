<?php

namespace Hfs\Hr;

class Access
{
    private static null|bool $isHr = null;

    /**
     * @return bool
     * @description Проверяет имеет ли сотрудник доступ к Подбору кадров
     */
    public static function isHrVacancy(): bool
    {
        global $USER;
        if(self::$isHr !== null)
            return self::$isHr;

        $res = false;
        $arUserGroups = \CUser::GetUserGroup($USER->GetID());

        $arHrGroups = [
            \Hfs\Utils\Helper\User::getGroupByCode('HFS_VACANCY'), // ID группы HalykMarket: Подбор кадров
            \Hfs\Utils\Helper\User::getGroupByCode('HFS_VACANCY_CANDIDATES'), // ID группы HalykMarket: База кандидатов
        ];
        foreach ($arHrGroups as $groupId){
            if(!empty($groupId)){
                //Определяем является ли сотрудник в нужной группе
                if (in_array($groupId, $arUserGroups)) {
                    $res = true;
                    break;
                }
            }
        }
        self::$isHr = $res;
        return self::$isHr;
    }
    public static function vacancyAnalytic(): string
    {
        global $USER;
        $isAdmin = \Hfs\Utils\Helper\User::IsAdmin();
        $res = "D";
        $arUserGroups = \CUser::GetUserGroup($USER->GetID());

        $groupId =  \Hfs\Utils\Helper\User::getGroupByCode('HFS_VACANCY_ANALYTIC_ALL');
        if (in_array($groupId, $arUserGroups) || $isAdmin)
            $res = "ALL";
        else{
            $groupId =  \Hfs\Utils\Helper\User::getGroupByCode('HFS_VACANCY_ANALYTIC_SELF');
            if (in_array($groupId, $arUserGroups))
                $res = "SELF";
        }
        return $res;
    }
}
