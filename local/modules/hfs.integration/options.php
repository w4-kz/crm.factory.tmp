<?php
/**
 * @var string $mid module id from GET
 */
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\HttpApplication;
use Bitrix\Main\Loader;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Page\Asset;
global $APPLICATION, $USER;
Loc::loadMessages(__FILE__);
\Bitrix\Main\UI\Extension::load("ui.alerts");

$request = HttpApplication::getInstance()->getContext()->getRequest();
$module_id = htmlspecialcharsbx($request["mid"] != "" ? $request["mid"] : $request["id"]);

try {
    Loader::includeModule($module_id);
} catch (\Bitrix\Main\LoaderException $e) {
    die($e->getMessage());
}

# region # Save Options (table: b_option)
$postList = $request->getPostList();


// Если нажата кнопка "Авторизоваться в HH"
if ($request->get('auth_hh') === 'Y') {
    \Hfs\Integration\Hh\Main::authorizeInline();
}

// Проверка возврата из HH с кодом авторизации
if ($request->get('code')) {
    $result = \Hfs\Integration\Hh\Main::authorizeInline($request->get('code'));
    \CAdminMessage::ShowMessage([
            "MESSAGE" => $result,
            "TYPE" => (str_starts_with($result, '✅') ? "OK" : "ERROR")
    ]);
}


foreach ($postList as $key => $arParams){
    if($key == 'main'){
        foreach ($arParams as $paramName => $paramVal)
        {
            Option::set($module_id, $paramName, $paramVal);
        }
    }
    elseif($key == 'jira'){
        foreach ($arParams as $paramName => $paramVal)
        {
            Option::set($module_id, $paramName, $paramVal);
        }
        # for checkbox fields:
        if(!isset($arParams['jira_test_mode']) || $arParams['jira_test_mode'] == 'N')
            Option::set($module_id, 'jira_test_mode', 'N');
    }
    elseif($key == 'kafka'){
        foreach ($arParams as $paramName => $paramVal)
        {
            Option::set($module_id, $paramName, $paramVal);
        }
        # for checkbox fields:
        if(!isset($arParams['kafka_test_mode']) || $arParams['kafka_test_mode'] == 'N')
            Option::set($module_id, 'kafka_test_mode', 'N');
    }
    elseif($key == 'push'){
        foreach ($arParams as $paramName => $paramVal)
        {
            Option::set($module_id, $paramName, $paramVal);
        }
        # for checkbox fields:
        if(!isset($arParams['push_test_mode']) || $arParams['push_test_mode'] == 'N')
            Option::set($module_id, 'push_test_mode', 'N');
    }
    elseif ($key == 'hh') {
        foreach ($arParams as $paramName => $paramVal) {
            Option::set($module_id, $paramName, $paramVal);
        }
    }
    elseif ($key == 'c1') {
        foreach ($arParams as $paramName => $paramVal) {
            Option::set($module_id, $paramName, $paramVal);
        }
    }
}
// Обновление токена вручную
if ($request->isPost() && check_bitrix_sessid() && $request->getPost('refresh_hh_token') === 'Y') {
    $result = \Hfs\Integration\Hh\Main::refreshToken();
    \CAdminMessage::ShowMessage([
            "MESSAGE" => $result,
            "TYPE" => (str_starts_with($result, '✅') ? "OK" : "ERROR")
    ]);
}

# endregion Save Options

# region # Tab: Settings (Main Options)
$userBotId = Option::get($module_id, 'user_bot_id', '');
$userBot = $USER->GetByID($userBotId)->Fetch();
$mainOptions = array(
        Loc::getMessage("TAB_BASE_GROUPFIELD_NAME_GENERAL"),
        array(
                "main[user_bot_id]",
                Loc::getMessage("TAB_BASE_FIELD_USER_BOT_ID"),
                Option::get($module_id, 'user_bot_id', ''),
                array('text', '50'),
        ),
        array("note" => Loc::getMessage("TAB_BASE_FIELD_ENABLED_ALERT",
                [
                        "#USER_BOT#" => $userBot['NAME'] . ' ' . $userBot['LAST_NAME'] . ' [' . $userBot['ID'] . ']',
                ]
        )),
);
$testUserIDs = explode(',', Option::get($module_id, 'jira_test_users', ''));
$testUsers = '';
if(is_array($testUserIDs) && count($testUserIDs) > 0){
    $arTestUsers = \Bitrix\Main\UserTable::getList(
            array(
                    'filter' => array('ID' => $testUserIDs),
                    'select' => array('ID', 'LOGIN', 'NAME', 'LAST_NAME', 'EMAIL'),
                    'order' => array('NAME' => 'ASC', 'LAST_NAME' => 'ASC')
            )
    )->fetchAll();
    $i = 1;
    foreach ($arTestUsers as $arUser) {

        if($arUser){
            $testUsers .= '<br />' . $i . ') <a href="/bitrix/admin/user_edit.php?lang=ru&ID='.$arUser['ID'].'" target="_blank">'
                    .$arUser['NAME'].' '.$arUser['LAST_NAME'].'['.$arUser['ID'].']</a>, ';
        }
        $i++;
    }
    $testUsers = rtrim($testUsers, ', ');
}
# Check access Jira
$checkAccess = \Hfs\Integration\Jira\Main::checkAccess();
$checkTokenExpiry = \Hfs\Integration\Jira\Main::checkTokenExpiry();
# Fields
$arFields = \Hfs\Integration\Jira\Config::getFields();
$fields = '';
$i = 1;
foreach ($arFields as $fieldBx => $arFieldJira) {
    $fields .= '<br />' . $i . ') ' . $fieldBx . ' - ' . $arFieldJira['FIELD'] . ' (' . $arFieldJira['TYPE'] . ')';
    $i++;
}
$jiraOptions = array(
    # option field: "JIRA"
        Loc::getMessage("TAB_JIRA_GROUPFIELD_NAME_GENERAL"),
        array(
                "jira[jira_api_url]",
                Loc::getMessage("TAB_JIRA_FIELD_API_URL"),
                Option::get($module_id, 'jira_api_url', ''),
                array('text', '50'),
        ),
        array(
                "jira[jira_api_email]",
                Loc::getMessage("TAB_JIRA_FIELD_API_EMAIL"),
                Option::get($module_id, 'jira_api_email', ''),
                array('text', '50'),
        ),
        array(
                "jira[jira_api_token]",
                Loc::getMessage("TAB_JIRA_FIELD_API_TOKEN"),
                Option::get($module_id, 'jira_api_token', ''),
                array('textarea', '5'),
        ),
        array("note" => Loc::getMessage("TAB_JIRA_FIELD_CHECK_ACCESS",
                array(
                        "#MSG#" => $checkAccess['message'],
                        '#WARNING#' => $checkAccess['success']?'success':'warning'
                ))),
        array(
                "jira[jira_api_token_date_end]",
                Loc::getMessage("TAB_JIRA_FIELD_API_TOKEN_DATE_END"),
                Option::get($module_id, 'jira_api_token_date_end', ''),
                array('text', '50'),
        ),
        array("note" => GetMessage("TAB_JIRA_FIELD_API_TOKEN_ALERT",
                array(
                        "#MSG#" => $checkTokenExpiry['message'],
                        '#WARNING#' => (!$checkTokenExpiry['success'] || $checkTokenExpiry['expired'] || $checkTokenExpiry['soon'])?'warning':'success'
                ))),

    # option field: "JIRA: Boards"
        Loc::getMessage("TAB_JIRA_GROUPFIELD_NAME_SD_BOARD"),
        array(
                "jira[jira_crm_stages]",
                Loc::getMessage("TAB_JIRA_FIELD_CRM_STAGES"),
                Option::get($module_id, 'jira_crm_stages', ''),
                array('text', '75'),
        ),
        array("note" => Loc::getMessage("TAB_JIRA_FIELD_CRM_STAGES_ALERT")),
        array(
                "jira[jira_sd_board_id]",
                Loc::getMessage("TAB_JIRA_FIELD_SD_BOARD_ID"),
                Option::get($module_id, 'jira_sd_board_id', ''),
                array('text', '50'),
        ),array(
                "jira[jira_sd_project_key]",
                Loc::getMessage("TAB_JIRA_FIELD_SD_PROJECT_KEY"),
                Option::get($module_id, 'jira_sd_project_key', ''),
                array('text', '50'),
        ),
        array("note" => Loc::getMessage("TAB_JIRA_FIELD_SD_BOARD_ALERT", array("#FIELDS#" => $fields))),
    # option field: JIRA: Test Mode
        Loc::getMessage("TAB_JIRA_GROUPFIELD_NAME_TEST"),
        array(
                "jira[jira_test_mode]",
                Loc::getMessage("TAB_JIRA_FIELD_TEST_MODE"),
                Option::get($module_id, 'jira_test_mode', 'N'),
                array("checkbox")
        ),
        array(
                "jira[jira_test_users]",
                Loc::getMessage("TAB_JIRA_FIELD_TEST_USERS"),
                Option::get($module_id, 'jira_test_users', ''),
                array('text', '50'),
        ),
        array("note" => Loc::getMessage("TAB_JIRA_FIELD_TEST_USERS_ALERT", array("#USERS#" => $testUsers))),
);

$checkAccessKafka = \Hfs\Integration\Kafka\Main::checkAccess();
$checkAccessKafkaSocket = \Hfs\Integration\Kafka\Main::checkAccess(true);
$testMode = !(Option::get($module_id, 'kafka_test_mode', 'N') === 'N');

$assignedUserId = Option::get($module_id, 'kafka_assigned_by_id', '');
$assignedBy = $USER->GetByID($assignedUserId)->Fetch();
$kafkaOptions = array(
    # option field: "Kafka"
        Loc::getMessage("TAB_KAFKA_GROUPFIELD_NAME_GENERAL"),
        array(
                "kafka[kafka_api_host]",
                Loc::getMessage("TAB_KAFKA_FIELD_API_HOST"),
                Option::get($module_id, 'kafka_api_host', ''),
                array('text', '50'),
        ),
        array(
                "kafka[kafka_api_port]",
                Loc::getMessage("TAB_KAFKA_FIELD_API_PORT"),
                Option::get($module_id, 'kafka_api_port', ''),
                array('text', '50'),
        ),
        array(
                "kafka[kafka_api_login]",
                Loc::getMessage("TAB_KAFKA_FIELD_API_LOGIN"),
                Option::get($module_id, 'kafka_api_login', ''),
                array('text', '50'),
        ),
        array(
                "kafka[kafka_api_password]",
                Loc::getMessage("TAB_KAFKA_FIELD_API_PASSWORD"),
                Option::get($module_id, 'kafka_api_password', ''),
                array('text', '50'),
        ),
        array(
                "kafka[kafka_api_group_id]",
                Loc::getMessage("TAB_KAFKA_FIELD_API_GROUP_ID"),
                Option::get($module_id, 'kafka_api_group_id', ''),
                array('text', '50'),
        ),
    # option field: Kafka: Тикеты
        Loc::getMessage("TAB_KAFKA_GROUPFIELD_NAME_TICKET"),
        array(
                "kafka[kafka_assigned_by_id]",
                Loc::getMessage("TAB_KAFKA_FIELD_TICKET_ASSIGNED_BY_ID"),
                Option::get($module_id, 'kafka_assigned_by_id', ''),
                array('text', '50'),
        ),
        array("note" => Loc::getMessage("TAB_KAFKA_TICKET_ALERT",
                [
                        "#ASSIGNED_BY#" => $assignedBy['NAME'] . ' ' . $assignedBy['LAST_NAME'] . ' [' . $assignedBy['ID'] . ']',
                ]
        )),
    # option field: Kafka: Test Mode
        Loc::getMessage("TAB_KAFKA_GROUPFIELD_NAME_TEST"),
        array(
                "kafka[kafka_test_mode]",
                Loc::getMessage("TAB_KAFKA_FIELD_TEST_MODE"),
                Option::get($module_id, 'kafka_test_mode', 'N'),
                array("checkbox")
        ),
        array(
                "kafka[kafka_api_host_test]",
                Loc::getMessage("TAB_KAFKA_FIELD_API_HOST_TEST"),
                Option::get($module_id, 'kafka_api_host_test', ''),
                array('text', '50'),
        ),
        array(
                "kafka[kafka_api_port_test]",
                Loc::getMessage("TAB_KAFKA_FIELD_API_PORT_TEST"),
                Option::get($module_id, 'kafka_api_port_test', ''),
                array('text', '50'),
        ),
        array("note" => Loc::getMessage("TAB_KAFKA_FIELD_TEST_MODE_ALERT",
                array("#BOOTSTRAP_SERVERS_TEST#" => Option::get($module_id, 'kafka_api_host_test', '')))),

        Loc::getMessage("TAB_KAFKA_GROUPFIELD_ACCESS"),
        array("note" => Loc::getMessage("TAB_KAFKA_ACCESS_ALERT",
                [
                        "#ACCESS_RDKAFKA#" => $checkAccessKafka['message'],
                        "#ACCESS_SOCKET#" => $checkAccessKafkaSocket['message'],
                ]
        )),
);

$pushOptions = array(
    # option field: "Notification Service"
        Loc::getMessage("TAB_PUSH_GROUPFIELD_NAME_GENERAL"),
        array(
                "push[push_api_endpoint]",
                Loc::getMessage("TAB_PUSH_FIELD_API_ENDPOINT"),
                Option::get($module_id, 'push_api_endpoint', ''),
                array('text', '50'),
        ),
    # option field: Notification: Тикеты
        Loc::getMessage("TAB_PUSH_GROUPFIELD_NAME_TICKET"),
        array(
                "push[push_template_1]",
                Loc::getMessage("TAB_PUSH_FIELD_TICKET_TEMPLATE_1"),
                Option::get($module_id, 'push_template_1', ''),
                array('textarea', '5'),
        ),

        array(
                "push[push_template_2]",
                Loc::getMessage("TAB_PUSH_FIELD_TICKET_TEMPLATE_2"),
                Option::get($module_id, 'push_template_2', ''),
                array('textarea', '5'),
        ),
        array(
                "push[push_template_3]",
                Loc::getMessage("TAB_PUSH_FIELD_TICKET_TEMPLATE_3"),
                Option::get($module_id, 'push_template_3', ''),
                array('textarea', '5'),
        ),
        array("note" => Loc::getMessage("TAB_PUSH_TICKET_ALERT",
                [
                        "#MSG#" => "Message 1",
                ]
        )),
    # option field: Notification Service: Test Mode
        Loc::getMessage("TAB_PUSH_GROUPFIELD_NAME_TEST"),
        array(
                "push[push_test_mode]",
                Loc::getMessage("TAB_PUSH_FIELD_TEST_MODE"),
                Option::get($module_id, 'push_test_mode', 'N'),
                array("checkbox")
        ),
        array(
                "push[push_api_endpoint_test]",
                Loc::getMessage("TAB_PUSH_FIELD_API_ENDPOINT_TEST"),
                Option::get($module_id, 'push_api_endpoint_test', ''),
                array('text', '50'),
        ),
        array(
                "push[push_api_iin_test]",
                Loc::getMessage("TAB_PUSH_FIELD_API_IIN_TEST"),
                Option::get($module_id, 'push_api_iin_test', ''),
                array('text', '50'),
        ),
        Loc::getMessage("TAB_PUSH_GROUPFIELD_NAME_DOCS"),
        array("note" => Loc::getMessage("TAB_PUSH_DOCS_ALERT")),
        array("note" => Loc::getMessage("TAB_PUSH_TICKET_EXAMPLE")),
);

$payableApiActions = \Hfs\Integration\hh\Main::payableApiActions();
$headHunterOptions = array(
    # option field: "HH"
        Loc::getMessage("TAB_HH_GROUPFIELD_NAME_APPLICATION_HH"),
        array(
                "hh[hh_api_client_id]",
                Loc::getMessage("TAB_HH_FIELD_API_CLIENT_ID"),
                Option::get($module_id, 'hh_api_client_id', ''),
                array('text', '50'),
        ),
        array(
                "hh[hh_api_client_secret]",
                Loc::getMessage("TAB_HH_FIELD_API_CLIENT_SECRET"),
                Option::get($module_id, 'hh_api_client_secret', ''),
                array('text', '50'),
        ),
        Loc::getMessage("TAB_HH_GROUPFIELD_NAME_GENERAL"),
        array(
                "hh[hh_api_url]",
                Loc::getMessage("TAB_HH_FIELD_API_URL"),
                Option::get($module_id, 'hh_api_url', ''),
                array('text', '50'),
        ),
        array(
                "hh[hh_api_access_token]",
                Loc::getMessage("TAB_HH_FIELD_API_ACCESS_TOKEN"),
                Option::get($module_id, 'hh_api_access_token', ''),
                array('textarea', '5'),
        ),
        array(
                "hh[hh_api_token_type]",
                Loc::getMessage("TAB_HH_FIELD_API_TOKEN_TYPE"),
                Option::get($module_id, 'hh_api_token_type', ''),
                array('text', '50'),
        ),
        array(
                "hh[hh_api_refresh_token]",
                Loc::getMessage("TAB_HH_FIELD_API_REFRESH_TOKEN"),
                Option::get($module_id, 'hh_api_refresh_token', ''),
                array('textarea', '5'),
        ),
        array(
                "hh[hh_api_expires_in]",
                Loc::getMessage("TAB_HH_FIELD_API_EXPIRES_IN"),
                Option::get($module_id, 'hh_api_expires_in', ''),
                array('text', '50'),
        ),
        array(
                "note" => '
        <div style="margin-top:10px;">
            <button type="submit"
                    name="refresh_hh_token"
                    value="Y"
                    class="adm-btn adm-btn-green"
                    style="margin-right:10px;">
                Обновить токен
            </button>

            <a href="?mid=' . $module_id . '&lang=ru&auth_hh=Y" 
               class="adm-btn adm-btn-green" 
               style="text-decoration:none;">
               '.Loc::getMessage("TAB_HH_AUTH_HH").'
            </a>

            <div style="margin-top:10px;">
                📘 <a href="/local/modules/hfs.integration/lib/hh/documentation.docx" target="_blank">
                    '.Loc::getMessage("TAB_HH_DOC").'
                </a>
            </div>
        </div>
    '
        ),
        array("note" => Loc::getMessage("TAB_HH_FIELD_SD_BOARD_ALERT")),
        Loc::getMessage("TAB_HH_GROUPFIELD_NAME_CRM"),
        array(
                "hh[hh_api_hr_vacancy_url]",
                Loc::getMessage("TAB_HH_FIELD_API_HR_VACANCY_URL"),
                Option::get($module_id, 'hh_api_hr_vacancy_url', ''),
                array('text', '50'),
        ),
        array(
                "hh[hh_api_hr_candidate_url]",
                Loc::getMessage("TAB_HH_FIELD_API_HR_CANDIDATE_URL"),
                Option::get($module_id, 'hh_api_hr_candidate_url', ''),
                array('text', '50'),
        ),
        array(
                "hh[hh_api_crm_hfs_hr_candidate_database]",
                Loc::getMessage("TAB_HH_FIELD_API_CRM_HFS_HR_CANDIDATE_DATABASE"),
                Option::get($module_id, 'hh_api_crm_hfs_hr_candidate_database', ''),
                array('text', '50'),
        ),
        array(
                "hh[hh_api_crm_hfs_hr_recruitment]",
                Loc::getMessage("TAB_HH_FIELD_API_CRM_HFS_HR_RECRUITMENT"),
                Option::get($module_id, 'hh_api_crm_hfs_hr_recruitment', ''),
                array('text', '50'),
        ),
        Loc::getMessage("TAB_HH_GROUPFIELD_NAME_ACTIVE_PAYABLE_API"),
        array("note" => Loc::getMessage("TAB_HH_ACCESS_ALERT",
                [
                        "#HH_NAME_SERVICES#" => $payableApiActions['name_services'],
                        "#HH_HTTP_STATUS#" => $payableApiActions['http_status'],
                        "#HH_ACTIVATE_DATE#" => $payableApiActions['activate_date'],
                        "#HH_EXPIRES_DATE#" => $payableApiActions['expires_date'],
                        "#HH_INITIAL#" => $payableApiActions['initial'],
                        "#HH_ACTUAL#" => $payableApiActions['actual'],
                ]
        )),
);

# Check access 1C
$checkAccess = \Hfs\Integration\C1\Main::checkAccess();

$c1Options = array(
    # option field: "1C"
        Loc::getMessage("TAB_C1_GROUPFIELD_NAME_GENERAL"),
        array(
                "c1[c1_api_url]",
                Loc::getMessage("TAB_C1_FIELD_API_URL"),
                Option::get($module_id, 'c1_api_url', ''),
                array('text', '50'),
        ),
        array(
                "c1[c1_api_user]",
                Loc::getMessage("TAB_C1_FIELD_API_USER"),
                Option::get($module_id, 'c1_api_user', ''),
                array('text', '50'),
        ),
        array(
                "c1[c1_api_pwr]",
                Loc::getMessage("TAB_C1_FIELD_API_PWR"),
                Option::get($module_id, 'c1_api_pwr', ''),
                array('text', '50'),
        ),
        array("note" => Loc::getMessage("TAB_C1_FIELD_CHECK_ACCESS",
                array(
                        "#MSG#" => $checkAccess['message'],
                        '#WARNING#' => $checkAccess['success']?'success':'warning'
                ))),
);
# endregion: Tab: Settings

# region # tabControl
$aTabs = array(
        array(
                "DIV" => "main",
                "TAB" => Loc::getMessage("TAB_BASE_NAME"),
                "TITLE" => Loc::getMessage("TAB_BASE_TITLE"),
                "OPTIONS" => $mainOptions,
        ),
        array(
                "DIV" => "jira",
                "TAB" => Loc::getMessage("TAB_JIRA_NAME"),
                "TITLE" => Loc::getMessage("TAB_JIRA_TITLE"),
                "OPTIONS" => $jiraOptions,
        ),
        array(
                "DIV" => "kafka",
                "TAB" => Loc::getMessage("TAB_KAFKA_NAME"),
                "TITLE" => Loc::getMessage("TAB_KAFKA_TITLE"),
                "OPTIONS" => $kafkaOptions,
        ),
        array(
                "DIV" => "push",
                "TAB" => Loc::getMessage("TAB_PUSH_NAME"),
                "TITLE" => Loc::getMessage("TAB_PUSH_TITLE"),
                "OPTIONS" => $pushOptions,
        ),
        array(
                "DIV" => "hh",
                "TAB" => Loc::getMessage("TAB_HH_NAME"),
                "TITLE" => Loc::getMessage("TAB_HH_TITLE"),
                "OPTIONS" => $headHunterOptions,
        ),
        array(
                "DIV" => "c1",
                "TAB" => Loc::getMessage("TAB_C1_NAME"),
                "TITLE" => Loc::getMessage("TAB_C1_TITLE"),
                "OPTIONS" => $c1Options,
        ),
);
unset($mainOptions, $jiraOptions, $kafkaOptions, $pushOptions, $headHunterOptions, $c1Options);

$tabControl = new CAdminTabControl(
    "tabControl",
    $aTabs
);
# endregion tabControl

# region # Display Interface
$APPLICATION->SetAdditionalCSS('/local/modules/' . $module_id . '/options/style.css');
Asset::getInstance()->addJs( '/local/modules/' . $module_id . '/options/script.js');

$tabControl->Begin(); ?>
    <form class="rules_form" action="<?php echo($APPLICATION->GetCurPage()); ?>?mid=<?=$module_id; ?>&lang=<?=LANG;?>" method="post">
        <?php foreach($aTabs as $aTab) :
            if($aTab["OPTIONS"])
            {
                $tabControl->BeginNextTab();
                __AdmSettingsDrawList($module_id, $aTab["OPTIONS"]);
            }
        endforeach;
        $tabControl->Buttons();
        ?>
        <input type="submit" value="<?=Loc::getMessage("SUBMIT_OK")?>" class="adm-btn-save" />
        <?=bitrix_sessid_post();?>
    </form>
<?php $tabControl->End();
# endregion Display Interface