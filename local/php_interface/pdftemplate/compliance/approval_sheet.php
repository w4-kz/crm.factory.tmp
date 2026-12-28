<?php

use Bitrix\Main\Loader;

require_once($_SERVER['DOCUMENT_ROOT'].'/bitrix/modules/main/include/prolog_before.php');
global $USER;

try {
    Loader::includeModule("crm");
} catch (\Bitrix\Main\LoaderException $e) {
    die('CRM module is not installed');
}
try {
    Loader::includeModule("iblock");
} catch (\Bitrix\Main\LoaderException $e) {
    die('CRM module is not installed');
}

# Получаем данные из Активити
$dealId = (int)'#ID#';
$goodsCategory = '#UF_CRM_1749040237#';
$scoring = '#UF_CRM_SCORING_SCORE#';
$reqBic = '#UF_CRM_BIC#';
$reqIic = '#UF_CRM_IIC#';
$tradeName = '#UF_CRM_1749038731828#';
$name = '#NAME#';
$legalAddress = '#UF_CRM_1751013472688#';
$resident = '#UF_CRM_RESIDENT#';

$ibCode = 'APPROVAL_SHEET';
$ibId = (int)\Hfs\Utils\Helper\General::getIbIdByCode($ibCode);
if(empty($ibId))
    die('IBLOCK_ID not found');

$arFilter = [
    'IBLOCK_ID' => $ibId,
    'PROPERTY_DEAL' => $dealId,
    'ACTIVE' => 'Y',
    'CHECK_PERMISSIONS' => 'N',
];
$arSelectFields = [
        'ID','NAME', 'DATE_CREATE', 'CREATED_BY',
        'PROPERTY_DEAL',
        'PROPERTY_USER', 'PROPERTY_USER_DEPT', 'PROPERTY_USER_POS',
        'PROPERTY_DATE_TIME_START', 'PROPERTY_DATE_TIME_END',
        'PROPERTY_RESULT_API', 'PROPERTY_STATUS', 'PROPERTY_COMMENT',
];
$res =\CIBlockElement::GetList(
        $arOrder = Array("DATE_CREATE"=>"ASC"),
        $arFilter,
        false,
        false,
        $arSelectFields
);
$arResult = [];
$dateTimeStart = '';
$dateTimeEnd = '';
while($ar = $res->GetNext())
{
    if(empty($arResult))
        $dateTimeStart = $ar['PROPERTY_DATE_TIME_START_VALUE']; // Дата запуска заявки

    $arResult[] = $ar;
    $dateTimeEnd = $ar['PROPERTY_DATE_TIME_END_VALUE'];
}


/**
 * -Номер заявки
 * -Дата запуска заявки
 * -Дата окончания заявки
 * -Торговое наименвание
 * -Название
 * -Юридический адрес
 * -Вид деятельности предприятия(категория товаров)
 * -БИК Банка
 * -ИИК(номер тенгового счета)
 * -Резидент/Нерезидент
 * -Уровень риска
 * -Комментарии согласующих
 */


?>
<style type="text/css">
	html {
		font-size: 13px;
        /*font-family: 'DejaVu Serif';*/
        font-family: 'Times New Roman';
	}
</style>
<h1>Лист согласования</h1>
<table border="1" width="100%" cellspacing="0">
    <tr>
        <td>
            <b>Номер заявки:</b> <?= $dealId; ?>
        </td>
    </tr>
    <tr>
        <td>
            <b>Дата запуска заявки:</b> <?= $dateTimeStart; ?>
        </td>
    </tr>
    <tr>
        <td>
            <b>Дата окончания заявки:</b> <?= $dateTimeEnd; ?>
        </td>
    </tr>
    <tr>
        <td>
            <b>Торговое наименвание:</b> <?= $tradeName; ?>
        </td>
    </tr>
    <tr>
        <td>
            <b>Название:</b> <?= $name; ?>
        </td>
    </tr>
    <tr>
        <td>
            <b>Юридический адрес:</b> <?= $legalAddress; ?>
        </td>
    </tr>
    <tr>
        <td>
            <b>Вид деятельности предприятия(категория товаров):</b> <?= $goodsCategory; ?>
        </td>
    </tr>
    <tr>
        <td>
            <b>Резидент/Нерезидент:</b> <?= $resident; ?>
        </td>
    </tr>
    <tr>
        <td>
            <b>БИК Банка:</b> <?= $reqBic; ?>
        </td>
    </tr>
    <tr>
        <td>
            <b>ИИК(номер тенгового счета):</b> <?= $reqIic; ?>
        </td>
    </tr>
    <tr>
        <td>
            <b>Уровень риска:</b> <?= $scoring; ?>
        </td>
    </tr>

</table>
<br>
<h2>Этапы согласования</h2>
<table border="1" cellpadding="5" width="100%" cellspacing="0">
    <tr align="center" style="font-weight: bold;">
        <th>Этап проверки</th>
        <th>Результат</th>
        <th>Функциональная роль</th>
        <th>Подтверждение</th>
        <th>Должность</th>
        <th>Дата запуска</th>
        <th>Дата окончания</th>
        <th>Комментарий</th>
    </tr>

    <?php foreach ($arResult as $row):
        $userId = (int)$row['PROPERTY_USER_VALUE'];
        $user = $USER->GetById($userId)->Fetch();
        $userName = $user['LAST_NAME'] . ' ' . $user['NAME'] . ' ' . $user['SECOND_NAME'];

        #todo: раскомментировать, когда будет настроена запись в ИБ Должность и Подразделение
        #    Пока вытаскиваем из карточки сотрудника
        //$userPos = htmlspecialchars(empty($row['PROPERTY_USER_POS_VALUE'])?$user['WORK_POSITION']:$row['PROPERTY_USER_POS_VALUE']);
        //$userDept = htmlspecialchars(empty($row['PROPERTY_USER_DEPT_VALUE'])?$user['WORK_DEPARTMENT']:$row['PROPERTY_USER_DEPT_VALUE']);
        $userPos = htmlspecialchars($user['WORK_POSITION']);
        $userDept = htmlspecialchars($user['WORK_DEPARTMENT']);
        ?>
        <tr align="center">
            <td width="15%">
                <?= htmlspecialchars($row['NAME']) ?>
            </td>
            <td align="justify" width="5%">
                <?= htmlspecialchars(trim($row['PROPERTY_STATUS_VALUE'])) ?>
            </td>
            <td width="10%">
                <?= $userDept ?>
            </td>
            <td width="15%">
                <?= $userName ?>
            </td>
            <td width="10%">
                <?= $userPos ?>
            </td>
            <td width="15%">
                <?= htmlspecialchars(trim($row['PROPERTY_DATE_TIME_START_VALUE'])) ?>
            </td>
            <td width="15%">
                <?= htmlspecialchars(trim($row['PROPERTY_DATE_TIME_END_VALUE'])) ?>
            </td>
            <td width="15%">
                <?= htmlspecialchars(trim($row['PROPERTY_COMMENT_VALUE'])) ?>
            </td>
        </tr>
    <?php endforeach; ?>
</table>