<?

IncludeModuleLangFile(__FILE__);

if (!check_bitrix_sessid())
	return;

global $obModule;

if ($obModule->errors != false)
	echo CAdminMessage::ShowMessage(["TYPE" => "ERROR", "MESSAGE" => GetMessage("ONEBIT_HALYKMARKET_INSTALATION_ERROR"), "DETAILS" => implode("<br/>", $obModule->errors), "HTML" => true]);
else
	echo CAdminMessage::ShowNote(GetMessage("ONEBIT_HALYKMARKET_INSTALATION_COMPLETE"));

?>

<a href="/bitrix/admin/settings.php?lang=<?= LANGUAGE_ID ?>&mid=<?= $obModule->MODULE_ID ?>">перейти в настройки
	модуля</a>
<hr>

<form action="<?= $APPLICATION->GetCurPage() ?>">
	<input type="hidden" name="lang" value="<?= LANG ?>">
	<input type="submit" name="" value="<?= GetMessage("ONEBIT_HALYKMARKET_INSTALATION_BACK_BTN") ?>">
	<form>