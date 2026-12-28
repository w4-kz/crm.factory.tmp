<?

namespace OneBit\HalykMarket\Utils;

class Helpers
{
    public static function toUpperSnakeCase($string)
    {
        return strtoupper(preg_replace('/([a-z])([A-Z])/', '$1_$2', $string));
    }
}

?>