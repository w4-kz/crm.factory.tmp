<?

namespace OneBit\HalykMarket\Utils;

use Bitrix\Main\Loader;

class Contact
{
    public static function getById(int $id)
    {
        if (Loader::includeModule('crm'))
            return \CCrmContact::GetListEx([], ["ID" => $id, 'CHECK_PERMISSIONS' => 'N'], false, false, ['*', 'UF_*'])->fetch();

        return false;
    }

    public static function getList($arOrder = array(), $arFilter = array(), $arGroupBy = false, $arNavStartParams = false, $arSelectFields = array(), $arOptions = array())
    {
        if (Loader::includeModule('crm'))
            return \CCrmContact::GetListEx($arOrder, $arFilter, $arGroupBy, $arNavStartParams, $arSelectFields, $arOptions);

        return false;
    }

    public static function getInnField()
    {
        return \CUserTypeEntity::GetList(['SORT' => 'ASC'], ['ENTITY_ID' => 'CRM_CONTACT', 'XML_ID' => 'IIN', 'LANG' => LANGUAGE_ID])->fetch();
    }

    public static function getSyncField()
    {
        return \CUserTypeEntity::GetList(['SORT' => 'ASC'], ['ENTITY_ID' => 'CRM_CONTACT', 'XML_ID' => 'SYNC_CONTACT', 'LANG' => LANGUAGE_ID])->fetch();
    }

    public static function getPhoneList($contactId)
    {
        $result = [];

        if (Loader::includeModule('crm'))
        {
            $res = \CCrmFieldMulti::GetList(['ID' => 'asc'], ['ENTITY_ID' => 'CONTACT', 'TYPE_ID' => 'PHONE', 'ELEMENT_ID' => $contactId]);

            while ($item = $res->fetch())
            {
                $result[] = $item;
            }
        }
        
        return $result;
    }
}

?>