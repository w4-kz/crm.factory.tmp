<?php

namespace Hfs\Main;

use Bitrix\Main\ArgumentException;
use Bitrix\Main\ObjectPropertyException;
use Bitrix\Main\SystemException;
use Hfs\Main\Entity\ConfigUfTable;

class ConfigUf
{

    public static function getTableName(): string
    {
        return ConfigUfTable::getTableName();
    }

    /**
     * @throws ObjectPropertyException
     * @throws SystemException
     * @throws ArgumentException
     */
    public static function get($filter=array()): array
    {
        $result = ConfigUfTable::getList(
            array(
                'select' => array('*'),
                'filter' => $filter
            ));
        return $result->fetchAll();
    }
}
