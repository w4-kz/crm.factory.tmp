<?php

namespace Hfs\Integration;

use Bitrix\Main\Config\Option;
use Bitrix\Main\Loader;
use Bitrix\Main\LoaderException;

class General{
    /** @var string  */
    const MODULE_ID = 'hfs.integration';
    /** @var integer */
    protected static int $userBotId = 0;

    /**
     * @throws LoaderException
     */
    public function __construct()
    {
        Loader::includeModule('crm');
    }
    public static function getBotId(): int
    {
        if(!empty(self::$userBotId))
            return self::$userBotId;

        $moduleId = self::MODULE_ID;
        self::$userBotId = (int)Option::get($moduleId, 'user_bot_id', '');
        return self::$userBotId;
    }
    public static function isProd(): bool
    {
        $envFile = '/home/bitrix/.hfs_env';
        $envCfg  = is_file($envFile) ? include $envFile : [];

        $env = $envCfg['env'] ?? 'dev';

        return $env == 'prod';
    }
}
