<?php

namespace Hfs\Main;

use Bitrix\Main\ArgumentException;
use Bitrix\Main\ObjectPropertyException;
use Bitrix\Main\SystemException;
use Hfs\Main\Entity\ConfigTable;

class Config{

    public static function getTableName(): string
    {
        return ConfigTable::getTableName();
    }

    /**
     * @throws ObjectPropertyException
     * @throws SystemException
     * @throws ArgumentException
     */
    public static function get(): bool|array
    {
        $result = ConfigTable::getList(
            array(
                'select' => array('*')
            ));
        return $result->fetch();
    }
    public static function getOption($name): false|string
    {
        $result = ConfigTable::getList(
            array(
                'select' => array('NAME', 'VALUE'),
                'filter' => array('NAME' => $name)
            ));
        $ar = $result->fetch();
        if(!empty($ar['NAME']))
            return $ar['VALUE'];

        return false;
    }
    /**
     * @throws \Exception
     */
    public static function update($id): bool
    {
        if(empty($id))
            return false;
        $result =  ConfigTable::update(
            $id,
            array(
                'TITLE' => 'title is updated'
            ));
        if($result->isSuccess())
            return true;
        return false;
    }
    public static function getTest(): string
    {
        return 'Hfs\Main\Config::getTest(): entity tableName: ' . self::getTableName();
    }

}
