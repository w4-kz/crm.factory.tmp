<?php

namespace OneBIt\HalykMarket;

use Bitrix\Main\Loader;
use Bitrix\Main\EventManager;
use OneBit\HalykMarket\Events\{
	Main, 
	Crm
};

class Events
{
	public static function registerEvents(): void
	{
		Main::initialize();
		Crm::initialize();
	}
}
