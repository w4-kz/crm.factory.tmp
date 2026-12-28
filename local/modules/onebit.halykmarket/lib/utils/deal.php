<?

namespace OneBit\HalykMarket\Utils;

use Bitrix\Main\Loader;

class Deal
{
    public static function getById(int $id)
    {
        if (Loader::includeModule('crm'))
            return \CCrmDeal::GetListEx([], ["ID" => $id/*, 'CHECK_PERMISSIONS' => 'N'*/], false, false, ['*', 'UF_*'])->fetch();

        return false;
    }

    public static function getList($arOrder = array(), $arFilter = array(), $arGroupBy = false, $arNavStartParams = false, $arSelectFields = array(), $arOptions = array())
    {
        if (Loader::includeModule('crm'))
            return \CCrmDeal::GetListEx($arOrder, $arFilter, $arGroupBy, $arNavStartParams, $arSelectFields, $arOptions);

        return false;
    }

    public static function getFieldByCode($code)
    {
        if ($code)
            return \CUserTypeEntity::GetList(['SORT' => 'ASC'], ['ENTITY_ID' => 'CRM_DEAL', 'XML_ID' => $code, 'LANG' => LANGUAGE_ID])->fetch();

        return false;
    }

    public static function getDealHtmlLink($id)
    {
        if (intval($id) > 0)
        {
            $links = self::getDealHtmlLinkList([$id]);

            if ($links[0]) return $links[0];
        }

        return '';
    }

    public static function getDealHtmlLinkList(array $ids = [])
    {
        if (empty($ids)) return [];

        $links = [];

        $res = self::getList(['ID' => 'ASC'], ['ID' => $ids, 'CHECK_PERMISSIONS' => 'N'], false, false, ['ID', 'TITLE', 'OPENED', 'CLOSED', 'STAGE_ID', 'STAGE_SEMANTIC_ID']);

        while ($item = $res->fetch())
        {
            $colorClass = 'ui-btn-secondary';
            $iconClass = 'ui-btn-icon-info';

            if ($item['STAGE_SEMANTIC_ID'] == 'S')
            {
                $colorClass = 'ui-btn-success-light';
                $iconClass = 'ui-btn-icon-success';
            }
            elseif ($item['STAGE_SEMANTIC_ID'] == 'F')
            {
                $colorClass = 'ui-btn-danger-light';
                $iconClass = 'ui-btn-icon-fail';
            }

            $links[] = '<span class="halyk-order-crm-deal-link"><a class="ui-btn ' . $colorClass . ' ui-btn-xs ui-btn-round ' . $iconClass . '" href="/crm/deal/details/' . $item['ID'] . '/">' . $item['TITLE'] . '</a></span>';
        }

        return $links;
    }
}

?>