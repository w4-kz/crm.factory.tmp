<?php
namespace Hfs\Main\Entity;

use Bitrix\Main\Entity\DataManager;
use Bitrix\Main\Entity\IntegerField;
use Bitrix\Main\Entity\StringField;
use Bitrix\Main\SystemException;

/**
 * @description Class ConfigTable
 * @package \Hfs\Main\Entity\Config
 **/

class ConfigTable extends DataManager
{
    /**
     * @description Returns DB table name for entity.
     *
     * @return string
     */
    public static function getTableName(): string
    {
        return 'hfs_main_config';
    }

    /**
     * @description Returns entity map definition.
     *
     * @return array
     * @throws SystemException
     */
    public static function getMap(): array
    {
        return array(
            new IntegerField('ID', array('primary' => true, 'autocomplete' => true)),
            new StringField('NAME'),
            new StringField('VALUE'),
            new IntegerField('SORT'),
            new StringField('DESCRIPTION'),
        );
    }
}
