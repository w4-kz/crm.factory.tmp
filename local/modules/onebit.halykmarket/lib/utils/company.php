<?

namespace OneBit\HalykMarket\Utils;

use Bitrix\Main\Loader;

class Company
{
    public static function getById(int $id)
    {
        if (Loader::includeModule('crm'))
            return \CCrmCompany::GetListEx([], ["ID" => $id, 'CHECK_PERMISSIONS' => 'N'], false, false, ['*', 'UF_*'])->fetch();

        return false;
    }

    public static function getList($arOrder = array(), $arFilter = array(), $arGroupBy = false, $arNavStartParams = false, $arSelectFields = array(), $arOptions = array())
    {
        if (Loader::includeModule('crm'))
            return \CCrmCompany::GetListEx($arOrder, $arFilter, $arGroupBy, $arNavStartParams, $arSelectFields, $arOptions);

        return false;
    }

    public static function getInnField()
    {
        return \CUserTypeEntity::GetList(['SORT' => 'ASC'], ['ENTITY_ID' => 'CRM_COMPANY', 'XML_ID' => 'IIN', 'LANG' => LANGUAGE_ID])->fetch();
    }

    public static function getPhoneList($companyId)
    {
        $result = [];
        
        if (Loader::includeModule('crm'))
        {
            $res = \CCrmFieldMulti::GetList(['ID' => 'asc'], ['ENTITY_ID' => 'COMPANY', 'TYPE_ID' => 'PHONE', 'ELEMENT_ID' => $companyId]);

            while ($item = $res->fetch())
            {
                $result[] = $item;
            }
        }
        
        return $result;
    }
}

?>