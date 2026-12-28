<?php
/**
 * @var string $mid module id from GET
 */
use Bitrix\Main\Localization\Loc;
use Bitrix\Main\HttpApplication;
use Bitrix\Main\Loader;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Page\Asset;
global $APPLICATION;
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
$request = $request->getPostList();
echo '$request:<pre>';
print_r($request);
echo '</pre>';


Option::set($module_id, 'enabled', 'N');
Option::set($module_id, 'agent_log_on', 'N');

foreach ($request as $key => $arParams){
    if($key == 'main'){
        foreach ($arParams as $paramName => $paramVal)
        {
            Option::set($module_id, $paramName, $paramVal);
        }
    }
    elseif($key == 'page'){
        foreach ($arParams as $paramName => $paramVal)
        {
            Option::set($module_id, $paramName, $paramVal);
        }
    }
}
# endregion Save Options

# region # Tab: Settings (Main Options)
$mainOptions = array(
    Loc::getMessage("TAB_BASE_GROUPFIELD_NAME_GENERAL"),
    # option field: Enable|Disable
    array(
        "main[enabled]",
        Loc::getMessage("TAB_BASE_FIELD_ENABLED"),
        Option::get($module_id, 'enabled', 'N'),
        array("checkbox")
    ),
    # option field: "In the registry" (field code)
    array("note" => GetMessage("TAB_BASE_FIELD_ENABLED_ALERT")),

    Loc::getMessage("TAB_BASE_GROUPFIELD_NAME_AGENT"),
    # option field: Agent starting time

    # option field: Enable|Disable Agent Log
    array(
        "main[agent_log_on]",
        Loc::getMessage("TAB_BASE_FIELD_AGENT_LOG_ON"),
        Option::get($module_id, 'agent_log_on', 'N'),
        array("checkbox")
    ),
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
        "DIV" => "page",
        "TAB" => Loc::getMessage("TAB_PAGE_NAME"),
        "TITLE" => Loc::getMessage("TAB_PAGE_TITLE"),
        "OPTIONS" => $pageOptions,
    ),
);
unset($mainOptions, $pageOptions);

$tabControl = new CAdminTabControl(
    "tabControl",
    $aTabs
);
# endregion tabControl

# region # Display Interface
$APPLICATION->SetAdditionalCSS('/local/modules/' . $module_id . '/options/style.css');
Asset::getInstance()->addJs( '/local/modules/' . $module_id . '/options/script.js');

$tabControl->Begin(); ?>
    <form class="rules_form" action="<? echo($APPLICATION->GetCurPage()); ?>?mid=<?=$module_id; ?>&lang=<?=LANG;?>" method="post">
        <? foreach($aTabs as $aTab) :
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