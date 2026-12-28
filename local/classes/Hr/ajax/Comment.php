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
    __W4aActionsEndResponse(array('ERROR'=>'MODE_NOT_FOUND_0'));
}
\Bitrix\Main\Loader::includeModule('crm');
$arResult = array();
switch($mode)
{
    case 'ADD_COMMENT':
        if(empty($_REQUEST['commentText'])
            || empty((int)$_REQUEST['entityTypeId'])
            || empty((int)$_REQUEST['entityId'])
            || empty((int)$_REQUEST['userId']))
        {
            __W4aActionsEndResponse(array('ERROR'=>'PARAMS_NOT_FOUND'));
        }
        $params = array (
            'TEXT' => $_REQUEST['commentText'],
            'FILES' =>
                array (
                ),
            'SETTINGS' =>
                array (
                    'HAS_FILES' => 'N',
                ),
            'BINDINGS' =>
                array (
                    0 =>
                        array (
                            'ENTITY_TYPE_ID' => (int)$_REQUEST['entityTypeId'],
                            'ENTITY_ID' => (int)$_REQUEST['entityId'],
                        ),
                ),
            'AUTHOR_ID' => (int)$_REQUEST['userId'],
        );
        try {
            $arResult = \Bitrix\Crm\Timeline\CommentEntry::create($params);
            $arResult =[
                'SOURCES' => true,
                'ERRORS' => ''
            ];
        } catch (\Bitrix\Main\ArgumentException $e) {
            $arResult =[
                'SOURCES' => false,
                'ERROR' => $e->getMessage()
            ];
        }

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