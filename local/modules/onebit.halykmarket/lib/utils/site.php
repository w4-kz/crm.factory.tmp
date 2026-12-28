<?

namespace OneBit\HalykMarket\Utils;

class Site
{
    public static function getDefaultSite()
    {
        return static::_getDefaultSiteArray();
    }

    public static function getDefaultSiteId()
    {
        return static::_getDefaultSiteArray()['ID'];
    }

    private static function _getDefaultSiteArray()
    {
        return \CSite::GetList($by = "sort", $order = "asc", ['ACTIVE' => 'Y', 'DEFAULT' => 'Y'])->fetch();
    }
}

?>