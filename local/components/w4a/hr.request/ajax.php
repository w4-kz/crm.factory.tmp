<?php
const EXTRANET_NO_REDIRECT = true;
const STOP_STATISTICS = true;
const BX_SECURITY_SHOW_MESSAGE = true;

require_once($_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/prolog_before.php');
const NO_KEEP_STATISTIC = 'Y';
const NO_AGENT_STATISTIC = 'Y';
const NO_AGENT_CHECK = true;
const DisableEventsCheck = true;

global $USER, $APPLICATION;

if(!function_exists('__W4aActionsEndResponse'))
{
    function __W4aActionsEndResponse($result)
    {
        $GLOBALS['APPLICATION']->RestartBuffer();
        header('Content-Type: application/x-javascript; charset='.LANG_CHARSET);
        if(!empty($result))
        {
            echo CUtil::PhpToJSObject($result);
        }
        require_once($_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/epilog_after.php');
        die();
    }
}

/**
 * ONLY 'POST' SUPPORTED
 */

if (!$USER->IsAuthorized() || !check_bitrix_sessid() || $_SERVER['REQUEST_METHOD'] != 'POST')
{
    __W4aActionsEndResponse(array('ERROR' => 'ACCESS_DENIED'));
}

CUtil::JSPostUnescape();
$APPLICATION->RestartBuffer();
header('Content-Type: application/x-javascript; charset='.LANG_CHARSET);
$mode = $_POST['MODE'] ?? '';
if(!isset($mode[0]))
{
    __W4aActionsEndResponse(array('ERROR'=>'MODE_NOT_FOUND_0', '$mode' => $mode, '$_REQUEST' => $_REQUEST));
}


/**
 * @var Service\Container
 */
//$container = Service\Container::getInstance();


switch($mode)
{
    case 'TEST':
        $arResult = [1,2,3];
        break;
    case 'HR_REQUEST_VACANCY':

        $arResult = [111,222,333];
        // FIELDS
        #todo: add check fields code!!!

        break;
    default:
        __W4aActionsEndResponse(array('ERROR'=>'MODE_NOT_FOUND'));
        break;
}

$arResult = array(
    'RESULT' => $arResult,
    'POST' => $_POST,
    'ERROR' => false,
);

__W4aActionsEndResponse($arResult);