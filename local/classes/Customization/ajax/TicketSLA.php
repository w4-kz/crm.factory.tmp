<?php

use Bitrix\Main\ArgumentException;
use Bitrix\Main\LoaderException;
use Bitrix\Main\SystemException;
use \Hfs\Customization;
use JetBrains\PhpStorm\NoReturn;
use \Bitrix\Crm\Service;

const EXTRANET_NO_REDIRECT = true;
const STOP_STATISTICS = true;
const BX_SECURITY_SHOW_MESSAGE = true;

require_once($_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/prolog_before.php');
const NO_KEEP_STATISTIC = 'Y';
const NO_AGENT_STATISTIC = 'Y';
const NO_AGENT_CHECK = true;
const DisableEventsCheck = true;

if (!CModule::IncludeModule('hfs.main')
    || !CModule::IncludeModule('crm'))
{
    return;
}
global $USER, $APPLICATION;

if(!function_exists('__W4aActionsEndResponse'))
{
    /**
     * @throws ArgumentException
     */
    #[NoReturn]
    function __W4aActionsEndResponse($result): void
    {
        $GLOBALS['APPLICATION']->RestartBuffer();
        header('Content-Type: application/x-javascript; charset='.LANG_CHARSET);
        if(!empty($result))
        {
            echo \Bitrix\Main\Web\Json::encode($result);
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
    try {
        __W4aActionsEndResponse(array('ERROR' => 'ACCESS_DENIED'));
    } catch (ArgumentException $e) {
        echo $e->getMessage();
    }
}
#todo: Method 'JSPostUnescape' is deprecated
//CUtil::JSPostUnescape();
$APPLICATION->RestartBuffer();
header('Content-Type: application/x-javascript; charset='.LANG_CHARSET);
$mode = $_POST['MODE'] ?? '';
if(!isset($mode[0]))
{
    try {
        __W4aActionsEndResponse(array('ERROR' => 'MODE_NOT_FOUND_0'));
    } catch (ArgumentException $e) {
        echo $e->getMessage();
    }
}

$viewType = $_POST['VIEW_TYPE'] ?? '';
$arResult = array();
if($viewType == 'TICKET_VIEW_KANBAN'):
    $categoryId = (int)$_REQUEST['categoryId'];
    if(empty($categoryId)){
        try {
            __W4aActionsEndResponse(array('ERROR' => 'categoryId is empty'));
        } catch (ArgumentException $e) {
            echo $e->getMessage();
        }
    }
    $slaByCategory = \Hfs\Customization\TicketKanbanSLA::getSlaTimeByCategory($categoryId);
    switch($mode)
    {
        case 'ON_ITEM_MOVED':
            $itemId = (int)$_REQUEST['itemId'] ?? 0;
            if(empty($itemId)){
                try {
                    __W4aActionsEndResponse(array('ERROR' => ' Empty $itemId'));
                } catch (ArgumentException $e) {
                    echo $e->getMessage();
                }
            }
            #DATA
            $container = Service\Container::getInstance();
            $factory = $container->getFactory( Hfs\Customization\TicketSLA::TICKET_ENTITY_TYPE_ID );;
            $filter = [
                'ID' => $itemId,
            ];

            $element = $factory->getItem($itemId);
            $stageId = $element->getStageId();
            $categoryId = $element->getCategoryId();
            $movedTime = $element->getMovedTime();
            $createdTime = $element->getCreatedTime();
            $elementData = $element->getData();
            try {
                $deadline = \Hfs\Customization\TicketKanbanSLA::getSlaDeadline($itemId, $stageId, 'objDateTime');
            } catch (\Bitrix\Main\ObjectPropertyException|ArgumentException|LoaderException|SystemException $e) {
                __W4aActionsEndResponse(array('ERROR' => '[getSlaDeadline()]' . $e->getMessage()));
            }
            $ufResumeName = \Hfs\Customization\TicketKanbanSLA::getUfResumeName();
            $arRes = [
                'ID' => $itemId,
                'TITLE' => $element->getTitle(),
                'CREATED_TIME' => $createdTime,
                'CATEGORY_ID' => $categoryId,
                'STAGE_ID' => $stageId,
                'MOVED_TIME' => $movedTime,
                "$ufResumeName" => $elementData["$ufResumeName"] ?? "",
            ];
            try {
                $slaTimeByCategory = \Hfs\Customization\TicketKanbanSLA::getSlaTimeByCategory($categoryId);
            } catch (\Bitrix\Main\ObjectPropertyException|ArgumentException|LoaderException|SystemException $e) {
                __W4aActionsEndResponse(array('ERROR' => '[getSlaTimeByCategory()]' . $e->getMessage()));
            }
            $slaTimeDefault = $slaTimeByCategory[$stageId] ?? "";
            $arRes['SLA_TIME_DEFAULT'] = $slaTimeDefault;
            $arResult = [
                'itemId' => $itemId,
                'slaTimerData' => \Hfs\Customization\TicketKanbanSLA::prepareDataForeJS($arRes, 'KanbanGridOnItemMoved'),

            ];
            break;
        default:
            try {
                __W4aActionsEndResponse(array('ERROR' => 'MODE_NOT_FOUND'));
            } catch (ArgumentException $e) {
                echo $e->getMessage();
            }
            break;
    }
elseif ($viewType == 'TICKET_VIEW_DETAILS'):
    // code for Ticket Detail
    switch($mode) {
        case 'SET_TIMER':
            #todo: заготовка для Details
            $arResult = [];
            break;
        default:
            try {
                __W4aActionsEndResponse(array('ERROR' => 'MODE_NOT_FOUND'));
            } catch (ArgumentException $e) {
                echo $e->getMessage();
            }
            break;
    }
endif;
$arResult = array(
    'RESULT' => $arResult,
    'POST' => $_POST,
    'ERROR' => false,
);

try {
    __W4aActionsEndResponse($arResult);
} catch (ArgumentException $e) {
    echo $e->getMessage();
}