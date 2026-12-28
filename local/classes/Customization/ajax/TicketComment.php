<?php
define('EXTRANET_NO_REDIRECT', true);
define('STOP_STATISTICS', true);
define('NO_KEEP_STATISTIC', 'Y');
define('NO_AGENT_STATISTIC', 'Y');
define('NO_AGENT_CHECK', true);
define('DisableEventsCheck', true);
define('BX_SECURITY_SHOW_MESSAGE', true);

require_once($_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/prolog_before.php');

global $USER, $APPLICATION;

if (!function_exists('__W4aActionsEndResponse'))
{
    function __W4aActionsEndResponse($result)
    {
        global $APPLICATION;
        $APPLICATION->RestartBuffer();
        header('Content-Type: application/json; charset='.LANG_CHARSET);
        echo \Bitrix\Main\Web\Json::encode($result, JSON_UNESCAPED_UNICODE);
        require_once($_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/epilog_after.php');
        die();
    }
}

if (!$USER->IsAuthorized() || !check_bitrix_sessid() || $_SERVER['REQUEST_METHOD'] !== 'POST')
{
    __W4aActionsEndResponse(['ERROR' => 'ACCESS_DENIED']);
}

\CUtil::JSPostUnescape();

$mode = (string)($_POST['MODE'] ?? '');
if ($mode === '') {
    __W4aActionsEndResponse(['ERROR' => 'MODE_NOT_FOUND']);
}

\Bitrix\Main\Loader::includeModule('crm');

use Bitrix\Crm\Timeline\CommentEntry;

$result = [];

switch ($mode)
{
    case 'ADD_COMMENT':

        $text = (string)($_REQUEST['commentText'] ?? '');
        $entityTypeId = (int)($_REQUEST['entityTypeId'] ?? 0);
        $entityId = (int)($_REQUEST['entityId'] ?? 0);

        $authorId = (int)$USER->GetID();

        if ($text === '' || $entityTypeId <= 0 || $entityId <= 0 || $authorId <= 0) {
            __W4aActionsEndResponse(['ERROR' => 'PARAMS_NOT_FOUND']);
        }

        $bFileIds = \Hfs\Customization\TicketComment::parseFileIds($_REQUEST['fileIds'] ?? null);

        $diskValues = [];
        $fileErrors = [];

        foreach ($bFileIds as $fid) {
            try {
                $diskValues[] = \Hfs\Customization\TicketComment::bFileIdToDiskValueByMakeFileArray((int)$fid, (int)$USER->GetID());
            } catch (\Throwable $e) {
                $fileErrors[] = ['FILE_ID' => (int)$fid, 'ERROR' => $e->getMessage()];
            }
        }

        $diskValues = array_values(array_unique($diskValues));

        $arComment = [
            'TEXT'      => (string)$_REQUEST['commentText'],
            'AUTHOR_ID' => (int)$USER->GetID(),
            'BINDINGS'  => [
                [
                    'ENTITY_TYPE_ID' => (int)$_REQUEST['entityTypeId'],
                    'ENTITY_ID'      => (int)$_REQUEST['entityId'],
                ]
            ],
            'FILES' => $diskValues,
        ];

        if (!empty($diskValues)) {
            $arComment['SETTINGS'] = ['HAS_FILES' => 'Y'];
        }

        try {
            $entryId = CommentEntry::create($arComment);

            $result = [
                'SOURCES'      => true,
                'CREATE'       => $entryId,
                'B_FILE_IDS'   => $bFileIds,
                'DISK_VALUES'  => $diskValues,
                'FILE_ERRORS'  => $fileErrors,
                'ERROR'        => '',
            ];
        } catch (\Throwable $e) {
            $result = [
                'SOURCES'      => false,
                'B_FILE_IDS'   => $bFileIds,
                'DISK_VALUES'  => $diskValues,
                'FILE_ERRORS'  => $fileErrors,
                'ERROR'        => $e->getMessage(),
            ];
        }

        break;

    default:
        __W4aActionsEndResponse(['ERROR' => 'MODE_NOT_FOUND']);
}

__W4aActionsEndResponse([
    'ERROR'  => false,
    'RESULT' => $result,
    'POST'   => $_POST,
]);
