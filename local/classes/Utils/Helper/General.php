<?php
namespace Hfs\Utils\Helper;
use Bitrix\Main\ArgumentException;
use \Bitrix\Main\Loader;
use \Bitrix\Highloadblock as HL;
use Bitrix\Main\LoaderException;
use Bitrix\Main\ObjectPropertyException;
use Bitrix\Main\SystemException;

class General
{
	/**
	 * @param      $var
	 * @param bool $stop
	 * @param bool $inconsole
	 * @param bool $UID
	 */
	public static function pre($var, $stop = false, $inconsole = false, $UID = false)
	{
		$bt = debug_backtrace();
		$bt = $bt[ 0 ];
		$dRoot = $_SERVER[ "DOCUMENT_ROOT" ];
		$dRoot = str_replace("/", "\\", $dRoot);
		$bt[ "file" ] = str_replace($dRoot, "", $bt[ "file" ]);
		$dRoot = str_replace("\\", "/", $dRoot);
		$bt[ "file" ] = str_replace($dRoot, "", $bt[ "file" ]);
		if ( $GLOBALS[ 'USER' ]->IsAdmin() ) {
			if ( $UID && intval($UID) !== $GLOBALS[ 'USER' ]->GetID() ) {
				return;
			}
			if ( $inconsole ) {
				echo "<script>console.log('File: " . $bt[ 'file' ] . " [" . $bt[ 'line' ] . "]');console.debug(" .
					json_encode($var) . ");</script>";
			} else {
				echo '<div style="padding:3px 5px; background:#99CCFF; font-weight:bold;">File: ' . $bt[ "file" ] . ' [' .
					$bt[ "line" ] . ']</div>';
				echo '<pre>';
				( ( is_array($var) || is_object($var) ) ? print_r($var) : var_dump($var) );
				echo '</pre>';
			}
			if ( $stop ) {
				exit(0);
			}
		}
	}
	
	
	/**
	 * @param        $var
	 * @param string $module
	 */
	public static function log2file($var, $module = '')
	{
		if ( !defined('LOG_FILENAME') ) {
			if ( !file_exists($_SERVER[ "DOCUMENT_ROOT" ] . "/local/log/") ) {
				mkdir($_SERVER[ "DOCUMENT_ROOT" ] . "/local/log/");
			}
			define('LOG_FILENAME', $_SERVER[ "DOCUMENT_ROOT" ] . "/local/log/log_" . date("dmY") . ".log");
		} else {
			if ( !file_exists(dirname(LOG_FILENAME)) ) {
				mkdir(dirname(LOG_FILENAME));
			}
		}
		
		$bt = debug_backtrace();
		$bt = $bt[ 0 ];
		$dRoot = $_SERVER[ "DOCUMENT_ROOT" ];
		$dRoot = str_replace("/", "\\", $dRoot);
		$bt[ "file" ] = str_replace($dRoot, "", $bt[ "file" ]);
		$dRoot = str_replace("\\", "/", $dRoot);
		$bt[ "file" ] = str_replace($dRoot, "", $bt[ "file" ]);
		
		ob_start();
		echo PHP_EOL . date('d.m.Y H:i:s') . ' ---------======= File: ' . $bt[ "file" ] . ' [' . $bt[ "line" ] .
			']=======---------' . PHP_EOL;
		if ( strlen($module) > 0 ) {
			echo '+++' . strtoupper($module) . '+++' . PHP_EOL;
		}
		( ( is_array($var) || is_object($var) ) ? print_r($var) : var_dump($var) ) . PHP_EOL;
		echo str_repeat('=', 100) . PHP_EOL;
		$out1 = ob_get_contents();
		ob_end_clean();
		
		file_put_contents(LOG_FILENAME, $out1 . PHP_EOL, FILE_APPEND | LOCK_EX);
	}

    /**
     * @param string $code
     * @return false
     * @throws LoaderException
     * @throws ArgumentException
     * @throws ObjectPropertyException
     * @throws SystemException
     */
	public static function getHlIdByCode(string $code)
	{
		global $USER;
		$cache = \Bitrix\Main\Data\Cache::createInstance(); // получаем экземпляр класса
		$ttl = 3600 * 24;
		$uniqueString = serialize($code . "|" . serialize($USER->GetUserGroupArray()));
		$initDir = "GetHlIdByCode";        //false
		$baseDir = "cache";
		if ( $cache->initCache($ttl, $uniqueString, $initDir, $baseDir) ) { // проверяем кеш и задаём настройки
			$vars = $cache->getVars();                                        // достаем переменные из кеша
			return intval($vars[ "ID" ]);
		} elseif ( $cache->startDataCache() ) {
			if ( !Loader::includeModule('highloadblock') ) {
				$cache->abortDataCache();
				return false;
			}
			if ( 0 == strlen(trim($code)) ) {
				$cache->abortDataCache();
				return false;
			}
			$result = HL\HighloadBlockTable::getList([ 'filter' => [ '=NAME' => $code ] ]);
			if ( $row = $result->fetch() ) {
				$cache->endDataCache([ "ID" => intval($row[ "ID" ]) ]); // записываем в кеш
				return intval($row[ "ID" ]);
			} else {
				$cache->abortDataCache();
				return false;
			}
		} else {
			return false;
		}
	}

    /**
     * @param string $code
     * @return false
     * @throws LoaderException
     */
	public static function getIbIdByCode(string $code)
	{
		global $USER;
		$cache = \Bitrix\Main\Data\Cache::createInstance(); // получаем экземпляр класса
		$ttl = 3600 * 24 * 365;
		$uniqueString = serialize($code . "|" . serialize($USER->GetUserGroupArray()));
		$initDir = "GetIbIdByCode";        //false
		$baseDir = "cache";
		if ( $cache->initCache($ttl, $uniqueString, $initDir, $baseDir) ) { // проверяем кеш и задаём настройки
			$vars = $cache->getVars();                                        // достаем переменные из кеша
			return intval($vars[ "ID" ]);
		} elseif ( $cache->startDataCache() ) {
			if ( !Loader::includeModule('iblock') ) {
				$cache->abortDataCache();
				return false;
			}
			if ( 0 == strlen(trim($code)) ) {
				$cache->abortDataCache();
				return false;
			}
			$arFilter = [
				//"CHECK_PERMISSIONS" => "N",
				"=CODE" => $code
			];
			$arSelect = [
				"ID",
				"CODE"
			];
			$arIb = \Bitrix\Iblock\IblockTable::getRow([
				"select" => $arSelect,
				"filter" => $arFilter
			]);
			if ( 0 != intval($arIb[ "ID" ]) ) {
				$cache->endDataCache([ "ID" => intval($arIb[ "ID" ]) ]); // записываем в кеш
				return intval($arIb[ "ID" ]);
			} else {
				$cache->abortDataCache();
				return false;
			}
		} else {
			return false;
		}
	}

    public static function getUrl()
    {
        return $_SERVER[ "REQUEST_URI" ];
    }
    public static function checkSmartProcByUrl(): array
    {
        $url = self::getUrl();

        $success = false;
        if (preg_match('~/crm/type/(\d+)/details/(\d+)/~', $url, $m)) {
            $entityTypeId = (int)$m[1];
            $itemId = (int)$m[2];
            $categoryId = false;
            $type = 'details';
            if ($entityTypeId > 0 && $itemId > 0) {
                $success = true;
            }
        }
        elseif (preg_match('~/crm/type/(\d+)/kanban/category/(\d+)/~', $url, $m))
        {
            $entityTypeId = (int)$m[1];
            $itemId = false;
            $categoryId = (int)$m[2];
            $type = 'kanban';
            if ($entityTypeId > 0 && $categoryId > 0) {
                $success = true;
            }
        }
        elseif (preg_match('~/crm/type/(\d+)/list/category/(\d+)/~', $url, $m))
        {
            $entityTypeId = (int)$m[1];
            $categoryId = (int)$m[2];
            $itemId = false;
            $type = 'list';
            if ($entityTypeId > 0 && $categoryId > 0) {
                $success = true;
            }
        }
        else{
            $entityTypeId = 0;
            $itemId = 0;
            $categoryId = false;
            $type = '';
        }
        return [
            'success' => $success,
            'entityTypeId' => $entityTypeId,
            'itemId' => $itemId,
            'categoryId' => $categoryId,
            'type' => $type,
            'url' => $url,
        ];
    }

    public static function checkSmartProcByUrlNew(): array
    {
        $url = self::getUrl();

        $success = false;
        if (preg_match('~/type/(\d+)/details/(\d+)/~', $url, $m)) {
            $entityTypeId = (int)$m[1];
            $itemId = (int)$m[2];
            $categoryId = false;
            $type = 'details';
            if ($entityTypeId > 0 && $itemId > 0) {
                $success = true;
            }
        }
        elseif (preg_match('~/type/(\d+)/kanban/category/(\d+)/~', $url, $m))
        {
            $entityTypeId = (int)$m[1];
            $itemId = false;
            $categoryId = (int)$m[2];
            $type = 'kanban';
            if ($entityTypeId > 0 && $categoryId > 0) {
                $success = true;
            }
        }
        elseif (preg_match('~/type/(\d+)/list/category/(\d+)/~', $url, $m))
        {
            $entityTypeId = (int)$m[1];
            $categoryId = (int)$m[2];
            $itemId = false;
            $type = 'list';
            if ($entityTypeId > 0 && $categoryId > 0) {
                $success = true;
            }
        }
        else{
            $entityTypeId = 0;
            $itemId = 0;
            $categoryId = false;
            $type = '';
        }
        return [
            'success' => $success,
            'entityTypeId' => $entityTypeId,
            'itemId' => $itemId,
            'categoryId' => $categoryId,
            'type' => $type,
            'url' => $url,
        ];
    }
    /**
     * @throws ObjectPropertyException
     * @throws SystemException
     * @throws ArgumentException
     * @throws LoaderException
     */
    public static function getHlId($code): int
    {
        if(Loader::includeModule("highloadblock")){
            $result = \Bitrix\Highloadblock\HighloadBlockTable::getList([ 'filter' => [ '=NAME' => $code ] ]);
            if ( $row = $result->fetch() ) {
                return (int)$row[ "ID" ];
            }
        }
        return 0;
    }

    /**
     * @return string
     */
    public static function getCurrentDateTime(): string
    {
        global $DB;
        return date($DB->DateFormatToPHP(\CSite::GetDateFormat()), time());
    }
}