<?php
namespace Hfs\Main\Entity;

use Bitrix\Main\Entity\DataManager;
use Bitrix\Main\Entity\IntegerField;
use Bitrix\Main\Entity\StringField;
use Bitrix\Main\SystemException;

/**
 * Class ConfigUfTable
 *
 * @package \Hfs\Main\Entity\ConfigUf
 **/

class ConfigUfTable extends DataManager
{
    /**
     * @description Returns DB table name for entity.
     *
     * @return string
     */
    public static function getTableName(): string
    {
        return 'hfs_main_config_uf';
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
            new StringField('UF_NAME'),
            new StringField('UF_VALUE'),
            new StringField('UF_OWNER_TYPE'),
            new StringField('UF_DESCRIPTION'),
        );
    }
}
