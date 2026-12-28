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

try {
    \Bitrix\Main\Loader::includeModule('hfs.integration');
} catch (\Bitrix\Main\LoaderException $e) {
    __W4aActionsEndResponse(['ERROR' => $e->getMessage()]);
};

$result = [];

switch ($mode)
{
    case 'UPDATE_USER_ACCOUNT':
        $userAccountId = (int)($_POST['userAccountId'] ?? 0);
        if(empty($userAccountId))
            __W4aActionsEndResponse(['ERROR' => 'USER_ACCOUNT_ID_IS_EMPTY']);

        $tabNum = $_POST['tabNum'];
        if($tabNum == 'false')
            __W4aActionsEndResponse(['ERROR' => 'USER_TAB_NUM_IS_EMPTY']);

        $sendData = ['values' => [$tabNum]];
        $data1C = \Hfs\Integration\C1\Main::send($sendData);

        $data = $data1C['result']['values'][0];
        if(empty($data)) {
            $result['success'] = false;
            $result['data'] = [];
            $result['error'] = 'EMPTY_DATA_FROM_1C';
        }
        else{
            $data = \Hfs\Integration\C1\User::update($userAccountId, $data);
            $result['success'] = true;
            $result['data'] = $data;

            $isSelfAccount=false;
            if($userAccountId == $USER->GetID())
                $isSelfAccount=true;

            try {
                $result['workInfo'] = \Hfs\Customization\UserAccount::getWorkInfoById($userAccountId, $isSelfAccount);
            } catch (\Bitrix\Main\LoaderException $e) {
                __W4aActionsEndResponse(['ERROR' => $e->getMessage()]);
            }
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
