<?php

use Bitrix\Main\ArgumentException;
use Bitrix\Main\ObjectPropertyException;
use Bitrix\Main\SystemException;
use Hfs\Main\Entity\ConfigTable;

class CHfsMainTest{

    public static function getTableName(): string
    {
        return  ConfigTable::getTableName();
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
    public static function debug($arData,$arName='$arData'): void
    {
        echo "<div>$arName</div>";
        echo '<pre>';
        print_r($arData);
        echo '</pre>';
    }
    public static function getTest(): string
    {
        return 'CHfsMainTest::getTest(): entity tableName: ' . self::getTableName();
    }
}
