<?php

use Bitrix\Main\Localization\Loc;
use Bitrix\Main\Application;
use Bitrix\Main\Web\Json;
use Bitrix\Main\Page\Asset;
use OneBit\HalykMarket\Config;
use OneBit\HalykMarket\Services\OrderFetcher;
use OneBit\HalykMarket\Utils\Helpers as HelpersUtil;
use OneBit\HalykMarket\Utils\Contact as ContactUtil;
use OneBit\HalykMarket\Utils\Company as CompanyUtil;
use OneBit\HalykMarket\Utils\Deal as DealUtil;

define('NO_KEEP_STATISTIC', 'Y');
define('NO_AGENT_STATISTIC', 'Y');
define('NO_AGENT_CHECK', true);
define('PUBLIC_AJAX_MODE', true);
define('DisableEventsCheck', true);

$siteID = isset($_REQUEST['site']) ? mb_substr(preg_replace('/[^a-z0-9_]/i', '', $_REQUEST['site']), 0, 2) : '';

if ($siteID !== '') {
    define('SITE_ID', $siteID);
}

require_once($_SERVER['DOCUMENT_ROOT'] . '/bitrix/modules/main/include/prolog_before.php');

if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) {
    die();
}

/**
 * Проверка сессии
 */
if (!check_bitrix_sessid()) {
    die();
}

Loc::loadMessages(__FILE__);
$locMessages = Loc::loadLanguageFile(__FILE__);
$locMessages = array_merge($locMessages, Loc::loadLanguageFile($_SERVER['DOCUMENT_ROOT'] . '/local/modules/'.Config::MODULE_ID.'/tools/ajax_orders_tab.php'));

Header('Content-Type: text/html; charset=' . LANG_CHARSET);

global $APPLICATION;
$APPLICATION->ShowAjaxHead();

$assetManager = Asset::getInstance();

CModule::includeModule('crm');
CModule::includeModule('onebit.halykmarket');

\Bitrix\Main\UI\Extension::load("ui.dialogs.messagebox");
\Bitrix\Main\UI\Extension::load('ui.entity-selector');
\Bitrix\Main\UI\Extension::load("ui.hint");

$request = Application::getInstance()->getContext()->getRequest();

$params = $request->get('params');
$PARAMS = $request->get('PARAMS');

$iin = null;
$orderNumber = null;

if ($params['ENTITY_TYPE_ID'])
{
    if ($params['ENTITY_TYPE_ID'] == \CCrmOwnerType::Contact)
    {
        // $iinField = \CUserTypeEntity::GetList(['SORT' => 'ASC'], ['ENTITY_ID' => 'CRM_CONTACT', 'XML_ID' => 'IIN', 'LANG' => LANGUAGE_ID])->fetch();
        $iinField = ContactUtil::getInnField();

        if ($iinField)
        {
            $arContact = \CCrmContact::GetListEx([], ['ID' => $params['ENTITY_ID']], false, false, ['ID', $iinField['FIELD_NAME']])->fetch();
            if ($arContact[$iinField['FIELD_NAME']]) $iin = $arContact[$iinField['FIELD_NAME']];
        }
    }

    if ($params['ENTITY_TYPE_ID'] == \CCrmOwnerType::Company)
    {
        // $iinField = \CUserTypeEntity::GetList(['SORT' => 'ASC'], ['ENTITY_ID' => 'CRM_COMPANY', 'XML_ID' => 'IIN', 'LANG' => LANGUAGE_ID])->fetch();
        $iinField = CompanyUtil::getInnField();

        if ($iinField)
        {
            $arCompany = \CCrmCompany::GetListEx([], ['ID' => $params['ENTITY_ID']], false, false, ['ID', $iinField['FIELD_NAME']])->fetch();
            if ($arCompany[$iinField['FIELD_NAME']]) $iin = $arCompany[$iinField['FIELD_NAME']];
        }
    }
}

if ($params['ORDER_NUMBER'] || $PARAMS['ORDER_NUMBER'])
{
    $orderNumber = $params['ORDER_NUMBER'] ?? $PARAMS['ORDER_NUMBER'];
    $orderNumber = trim($orderNumber);
}

if (!$iin)
{
    if ($arContact || $arCompany):?>
        <h3><?=Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_ORDERSTAB_ORDER_CONTACT_IIN_EMPTY_BTN')?></h3>
    <?else:?>
        <h3><?=Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_ORDERSTAB_ORDER_IIN_EMPTY_BTN')?></h3>
    <?endif;
    die();
}

$gridId = 'halyk_orders_grid';

$filter = ['iin' => $iin];

if ($orderNumber)
{
    $filter['orderNumber'] = $orderNumber;
    unset($filter['iin']);
}

$arLastError = [];

$orderNumberField = DealUtil::getFieldByCode('ORDER_NUMBER');

if ($_COOKIE['debug'] == 'y' & 1 == 1)
{
    foreach (['ID', 'ORDER_NUMBER', 'DEAL', 'ORDER_DATE', 'ORDER_STATUS', 'IIN', 'FULL_NAME', 'SHOP_NAME', 'PAYMENT_TYPE', 'DELIVERY_TYPE', 'PROMO_PRICE', 'PROMO_CODE', 'LOAN_PERIOD', 'ADDRESS'] as $field)
    {
        if (!$orderNumberField && $field == 'DEAL') continue;

        $fld = HelpersUtil::toUpperSnakeCase($field);

        $columns[] = [
            "id" => $fld,
            "name" => Loc::getMessage("ONEBIT_HALYKMARKET_TOOLS_ORDERSTAB_" . $fld . "_FIELD_LABEL") ?? $fld,
            "sort" => false,
            "default" =>  true,
        ];
    }

    $rows = json_decode('[{"data":{"ID":27410565,"ORDER_NUMBER":"0009541133-1","ORDER_DATE":"28.02.2025 07:54:34","ORDER_STATUS":"COMPLETED","IIN":"880305302303","FULL_NAME":"\u0415\u041b\u0415\u0423\u041b\u0418\u0415\u0412 \u041c\u0415\u0414\u0415\u0422 \u041c\u0410\u0414\u0418\u0415\u0412\u0418\u0427","SHOP_NAME":"1.kz","PAYMENT_TYPE":"\u041a\u0430\u0440\u0442\u0430","DELIVERY_TYPE":null,"PROMO_PRICE":null,"PROMO_CODE":null,"LOAN_PERIOD":null,"ADDRESS":"\u041a\u0443\u043b\u044c\u0441\u0430\u0440\u044b, \u0443\u043b\u0438\u0446\u0430 \u0420\u0430\u0445\u043c\u0435\u0442\u043e\u043b\u043b\u044b \u041a\u0430\u0440\u0430\u043c\u0430\u043d\u043e\u0432\u0430 633, "},"columns":{"ID":27410565,"ORDER_NUMBER":"0009541133-1","ORDER_DATE":"28.02.2025 07:54:34","ORDER_STATUS":"COMPLETED","IIN":"880305302303","FULL_NAME":"\u0415\u041b\u0415\u0423\u041b\u0418\u0415\u0412 \u041c\u0415\u0414\u0415\u0422 \u041c\u0410\u0414\u0418\u0415\u0412\u0418\u0427","SHOP_NAME":"1.kz","PAYMENT_TYPE":"\u041a\u0430\u0440\u0442\u0430","DELIVERY_TYPE":null,"PROMO_PRICE":null,"PROMO_CODE":null,"LOAN_PERIOD":null,"ADDRESS":"\u041a\u0443\u043b\u044c\u0441\u0430\u0440\u044b, \u0443\u043b\u0438\u0446\u0430 \u0420\u0430\u0445\u043c\u0435\u0442\u043e\u043b\u043b\u044b \u041a\u0430\u0440\u0430\u043c\u0430\u043d\u043e\u0432\u0430 633, "},"actions":[]},{"data":{"ID":27410297,"ORDER_NUMBER":"0009541028-1","ORDER_DATE":"28.02.2025 07:47:12","ORDER_STATUS":"CANCELLED","IIN":"880305302303","FULL_NAME":"\u0415\u041b\u0415\u0423\u041b\u0418\u0415\u0412 \u041c\u0415\u0414\u0415\u0422 \u041c\u0410\u0414\u0418\u0415\u0412\u0418\u0427","SHOP_NAME":"1.kz","PAYMENT_TYPE":"\u041a\u0430\u0440\u0442\u0430","DELIVERY_TYPE":null,"PROMO_PRICE":null,"PROMO_CODE":null,"LOAN_PERIOD":null,"ADDRESS":"\u041a\u0443\u043b\u044c\u0441\u0430\u0440\u044b, \u0443\u043b\u0438\u0446\u0430 \u0420\u0430\u0445\u043c\u0435\u0442\u043e\u043b\u043b\u044b \u041a\u0430\u0440\u0430\u043c\u0430\u043d\u043e\u0432\u0430 633, "},"columns":{"ID":27410297,"ORDER_NUMBER":"0009541028-1","ORDER_DATE":"28.02.2025 07:47:12","ORDER_STATUS":"CANCELLED","IIN":"880305302303","FULL_NAME":"\u0415\u041b\u0415\u0423\u041b\u0418\u0415\u0412 \u041c\u0415\u0414\u0415\u0422 \u041c\u0410\u0414\u0418\u0415\u0412\u0418\u0427","SHOP_NAME":"1.kz","PAYMENT_TYPE":"\u041a\u0430\u0440\u0442\u0430","DELIVERY_TYPE":null,"PROMO_PRICE":null,"PROMO_CODE":null,"LOAN_PERIOD":null,"ADDRESS":"\u041a\u0443\u043b\u044c\u0441\u0430\u0440\u044b, \u0443\u043b\u0438\u0446\u0430 \u0420\u0430\u0445\u043c\u0435\u0442\u043e\u043b\u043b\u044b \u041a\u0430\u0440\u0430\u043c\u0430\u043d\u043e\u0432\u0430 633, "},"actions":[]},{"data":{"ID":25444913,"ORDER_NUMBER":"0008828589-1","ORDER_DATE":"03.01.2025 18:39:24","ORDER_STATUS":"COMPLETED","IIN":"880305302303","FULL_NAME":"\u0415\u041b\u0415\u0423\u041b\u0418\u0415\u0412 \u041c\u0415\u0414\u0415\u0422 \u041c\u0410\u0414\u0418\u0415\u0412\u0418\u0427","SHOP_NAME":"Thermomix","PAYMENT_TYPE":"\u0420\u0430\u0441\u0441\u0440\u043e\u0447\u043a\u0430","DELIVERY_TYPE":"\u0421\u0430\u043c\u043e\u0432\u044b\u0432\u043e\u0437","PROMO_PRICE":null,"PROMO_CODE":null,"LOAN_PERIOD":24,"ADDRESS":"\u0410\u0442\u044b\u0440\u0430\u0443, \u0443\u043b\u0438\u0446\u0430 \u042e\u0440\u0438\u044f \u0413\u0430\u0433\u0430\u0440\u0438\u043d\u0430 118, "},"columns":{"ID":25444913,"ORDER_NUMBER":"0008828589-1","ORDER_DATE":"03.01.2025 18:39:24","ORDER_STATUS":"COMPLETED","IIN":"880305302303","FULL_NAME":"\u0415\u041b\u0415\u0423\u041b\u0418\u0415\u0412 \u041c\u0415\u0414\u0415\u0422 \u041c\u0410\u0414\u0418\u0415\u0412\u0418\u0427","SHOP_NAME":"Thermomix","PAYMENT_TYPE":"\u0420\u0430\u0441\u0441\u0440\u043e\u0447\u043a\u0430","DELIVERY_TYPE":"\u0421\u0430\u043c\u043e\u0432\u044b\u0432\u043e\u0437","PROMO_PRICE":null,"PROMO_CODE":null,"LOAN_PERIOD":24,"ADDRESS":"\u0410\u0442\u044b\u0440\u0430\u0443, \u0443\u043b\u0438\u0446\u0430 \u042e\u0440\u0438\u044f \u0413\u0430\u0433\u0430\u0440\u0438\u043d\u0430 118, "},"actions":[]},{"data":{"ID":10072513,"ORDER_NUMBER":"0004150232-1","ORDER_DATE":"02.11.2023 17:01:18","ORDER_STATUS":"MERCHANT_COMPLETED","IIN":"880305302303","FULL_NAME":"\u0415\u041b\u0415\u0423\u041b\u0418\u0415\u0412 \u041c\u0415\u0414\u0415\u0422 \u041c\u0410\u0414\u0418\u0415\u0412\u0418\u0427","SHOP_NAME":"AQUALUXE","PAYMENT_TYPE":"\u0420\u0430\u0441\u0441\u0440\u043e\u0447\u043a\u0430","DELIVERY_TYPE":"\u0421\u0430\u043c\u043e\u0432\u044b\u0432\u043e\u0437","PROMO_PRICE":null,"PROMO_CODE":null,"LOAN_PERIOD":24,"ADDRESS":"\u0410\u0442\u044b\u0440\u0430\u0443, \u0443\u043b. \u0421\u0435\u0432\u0430\u0441\u0442\u043e\u043f\u043e\u043b\u044c, 1\u0412 , "},"columns":{"ID":10072513,"ORDER_NUMBER":"0004150232-1","ORDER_DATE":"02.11.2023 17:01:18","ORDER_STATUS":"MERCHANT_COMPLETED","IIN":"880305302303","FULL_NAME":"\u0415\u041b\u0415\u0423\u041b\u0418\u0415\u0412 \u041c\u0415\u0414\u0415\u0422 \u041c\u0410\u0414\u0418\u0415\u0412\u0418\u0427","SHOP_NAME":"AQUALUXE","PAYMENT_TYPE":"\u0420\u0430\u0441\u0441\u0440\u043e\u0447\u043a\u0430","DELIVERY_TYPE":"\u0421\u0430\u043c\u043e\u0432\u044b\u0432\u043e\u0437","PROMO_PRICE":null,"PROMO_CODE":null,"LOAN_PERIOD":24,"ADDRESS":"\u0410\u0442\u044b\u0440\u0430\u0443, \u0443\u043b. \u0421\u0435\u0432\u0430\u0441\u0442\u043e\u043f\u043e\u043b\u044c, 1\u0412 , "},"actions":[]},{"data":{"ID":10071241,"ORDER_NUMBER":"0004149989-1","ORDER_DATE":"02.11.2023 16:43:24","ORDER_STATUS":"CANCELLED","IIN":"880305302303","FULL_NAME":"\u0415\u041b\u0415\u0423\u041b\u0418\u0415\u0412 \u041c\u0415\u0414\u0415\u0422 \u041c\u0410\u0414\u0418\u0415\u0412\u0418\u0427","SHOP_NAME":"AQUALUXE","PAYMENT_TYPE":"\u0420\u0430\u0441\u0441\u0440\u043e\u0447\u043a\u0430","DELIVERY_TYPE":"\u0421\u0430\u043c\u043e\u0432\u044b\u0432\u043e\u0437","PROMO_PRICE":null,"PROMO_CODE":null,"LOAN_PERIOD":24,"ADDRESS":"\u0410\u0442\u044b\u0440\u0430\u0443, \u0443\u043b. \u0421\u0435\u0432\u0430\u0441\u0442\u043e\u043f\u043e\u043b\u044c, 1\u0412 , "},"columns":{"ID":10071241,"ORDER_NUMBER":"0004149989-1","ORDER_DATE":"02.11.2023 16:43:24","ORDER_STATUS":"CANCELLED","IIN":"880305302303","FULL_NAME":"\u0415\u041b\u0415\u0423\u041b\u0418\u0415\u0412 \u041c\u0415\u0414\u0415\u0422 \u041c\u0410\u0414\u0418\u0415\u0412\u0418\u0427","SHOP_NAME":"AQUALUXE","PAYMENT_TYPE":"\u0420\u0430\u0441\u0441\u0440\u043e\u0447\u043a\u0430","DELIVERY_TYPE":"\u0421\u0430\u043c\u043e\u0432\u044b\u0432\u043e\u0437","PROMO_PRICE":null,"PROMO_CODE":null,"LOAN_PERIOD":24,"ADDRESS":"\u0410\u0442\u044b\u0440\u0430\u0443, \u0443\u043b. \u0421\u0435\u0432\u0430\u0441\u0442\u043e\u043f\u043e\u043b\u044c, 1\u0412 , "},"actions":[]}]', true);

    $nav = null;
}
else
{

    $columns = [];

    $page_size = 10;
    $nav = new \Bitrix\Main\UI\PageNavigation($gridId);
    $nav->allowAllrecords(false)->setPageSize($page_size)->initFromUri();

    // get total record count
    $res = new OrderFetcher(['filter' => $filter, 'size' => 1, 'limit' => $nav->getLimit(), 'page' => 1]);

    $order = $res->fetch();

    $arLastError = $res->getLastError();

    /*if (!$order)
    {
        ?><h3>Нет заказов</h3><?
        die();
    }*/

    if ($order)
    {
        foreach (array_keys($order) as $key => $field)
        {
            if ($key == 1 && $orderNumberField)
            {
                $columns[] = [
                    "id" => 'DEAL',
                    "name" => Loc::getMessage("ONEBIT_HALYKMARKET_TOOLS_ORDERSTAB_DEAL_FIELD_LABEL") ?? 'DEAL',
                    "sort" => false,
                    "default" =>  true,
                ];
            }

            $fld = HelpersUtil::toUpperSnakeCase($field);

            $columns[] = [
                "id" => $fld,
                "name" => Loc::getMessage("ONEBIT_HALYKMARKET_TOOLS_ORDERSTAB_" . $fld . "_FIELD_LABEL") ?? $fld,
                "sort" => false,
                "default" =>  true,
            ];
        }

        $meta = $res->getMeta();

        $nav->setRecordCount($meta['totalElements']);

        if ($filter['orderNumber'])
        {
            if ($order['iin'] == $iin)
            {
                $data = [];
                $coldata = [];

                foreach (array_keys($order) as $field)
                {
                    $fld = HelpersUtil::toUpperSnakeCase($field);

                    $data[$fld] = $order[$field];

                    $coldata[$fld] = $order[$field];
                }

                $actions = [];

                $rows[] = [
                    'data' => $data,
                    'columns' => $coldata,
                    'actions' => $actions,
                ];
            }
            
        }
        else
        {
            $res = new OrderFetcher(['filter' => $filter, 'size' => $nav->getPageSize(), 'limit' => $nav->getLimit(), 'page' => $nav->getCurrentPage()]);

            $rows = [];

            while ($order = $res->fetch())
            {
                $data = [];
                $coldata = [];

                foreach (array_keys($order) as $field)
                {
                    $fld = HelpersUtil::toUpperSnakeCase($field);

                    $data[$fld] = $order[$field];

                    $coldata[$fld] = $order[$field];
                }

                $actions = [];

                $rows[] = [
                    'data' => $data,
                    'columns' => $coldata,
                    'actions' => $actions,
                ];
            }

            $arLastError = $res->getLastError();
        }
    }
    else
        $empty = true;
}


if ($orderNumberField)
{
    $orderNumbers = [];
    $ref = [];

    foreach ($rows as $key => $row)
    {
        if ($row['data']['ORDER_NUMBER'])
        {
            $orderNumbers[] = $row['data']['ORDER_NUMBER'];
            $ref[trim(mb_strtolower($row['data']['ORDER_NUMBER']))][] = $key;

            $data = htmlspecialchars(json_encode($row['data']), ENT_QUOTES, 'UTF-8');

            $rows[$key]['columns']['DEAL'] = '<button class="ui-btn ui-btn-primary ui-btn-xs ui-btn-round ui-btn-icon-add halyk-order-create-deal" data-order="' . $data . '">Добавить связь</button>';
        }
    }

    if (!empty($orderNumberField))
    {
        $res = DealUtil::getList(['ID' => 'ASC'], [($orderNumberField['FIELD_NAME']) => $orderNumbers], false, false, ['ID', ($orderNumberField['FIELD_NAME'])]);
        while ($item = $res->fetch())
        {
            $orNb = trim(mb_strtolower($item[$orderNumberField['FIELD_NAME']]));

            if (isset($ref[$orNb]))
            {
                foreach ($ref[$orNb] as $key)
                {
                    $rows[$key]['data']['DEAL'] = $item['ID'];

                    if (!is_array($rows[$key]['columns']['DEAL']))
                        $rows[$key]['columns']['DEAL'] = [$rows[$key]['columns']['DEAL']];


                    $html = DealUtil::getDealHtmlLink($item['ID']);

                    array_splice(
                        $rows[$key]['columns']['DEAL'], 
                        -1, 
                        0, 
                        DealUtil::getDealHtmlLink($item['ID'])
                    );

                    // $rows[$key]['columns']['DEAL'][] = '<span class="halyk-order-crm-deal-link"><a class="ui-btn ui-btn-danger-light ui-btn-xs ui-btn-round ui-btn-icon-fail" href="/crm/deal/details/' . $item['ID'] . '/">' . $item['TITLE'] . '</a></span>';
                    // $rows[$key]['columns']['DEAL'][] = '<span class="halyk-order-crm-deal-link"><a class="ui-btn ui-btn-success-light ui-btn-xs ui-btn-round ui-btn-icon-success" href="/crm/deal/details/' . $item['ID'] . '/">' . $item['TITLE'] . '</a></span>';
                    // $rows[$key]['columns']['DEAL'][] = '<span class="halyk-order-crm-deal-link"><a class="ui-btn ui-btn-secondary ui-btn-xs ui-btn-round ui-btn-icon-info" href="/crm/deal/details/' . $item['ID'] . '/">' . $item['TITLE'] . '</a></span>';
                }
            }
        }

        foreach ($rows as $key => $row)
        {
            if ($row['columns']['DEAL'])
            {
                if (is_array($row['columns']['DEAL']))
                    $rows[$key]['columns']['DEAL'] = implode("\n", $row['columns']['DEAL']);
            }
        }
    }

    // echo '<pre>';
    // print_r($rows);
    // echo '</pre>';
}

?>
<div class="ui-form-row ui-form-row-line">
    <div class="ui-ctl ui-ctl-textbox ui-ctl-before-icon ui-ctl-after-icon">
        <div class="ui-ctl-before ui-ctl-icon-search"></div>
        <button class="ui-ctl-after ui-ctl-icon-clear"></button>
        <input type="text" class="ui-ctl-element" value="<?=$orderNumber?>" name="ORDER_NUMBER" placeholder="<?=Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_ORDERSTAB_ORDER_NUMBER_SEARCH_PLACEHOLDER')?>">
    </div>
    <button class="ui-btn ui-btn-primary" id="search_order_by_number_btn"><?=Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_ORDERSTAB_ORDER_NUMBER_SEARCH_BTN')?></button>
    <button class="ui-btn ui-btn-light-border" id="reset_order_by_number_btn"><?=Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_ORDERSTAB_ORDER_NUMBER_RESET_BTN')?></button>
</div>
<br>
<?
if (!$empty)
{

    if ($orderNumberField)
    {
        $assetManager->addString('
            <script type="text/javascript" src="/local/modules/'.Config::MODULE_ID.'/js/crm/orders_tab.js?'.time().'"></script>
        ');

        $parameters = [
            'assetsPath' => '/local/modules/'.Config::MODULE_ID.'/assets',
            'ajaxPath' => '/local/modules/'.Config::MODULE_ID.'/tools/ajax_orders_tab.php',
            'gridId' => $gridId,
            'entityType' => $params['ENTITY_TYPE_ID'] == \CCrmOwnerType::Contact ? 'CONTACT' : ($params['ENTITY_TYPE_ID'] == \CCrmOwnerType::Company ? 'COMPANY' : null),
            'entityId' => $arContact['ID'] ?? $arCompany['ID'],
            'bindFieldName' => $orderNumberField['FIELD_NAME'],
            'bindFieldLabel' => $orderNumberField['EDIT_FORM_LABEL'] ?? $orderNumberField['LIST_COLUMN_LABEL'] ?? $orderNumberField['LIST_FILTER_LABEL'],
        ];

        $parameters = Json::encode(
            $parameters,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );


        ?>
        <script type="text/javascript">
            BX.ready(function () {
                BX.message(<?=\CUtil::PhpToJSObject($locMessages)?>);
                new BX.OneBIt.HalykMarket.OrdersTab(<?=$parameters?>);
            });
        </script>
        <?
    }

    $APPLICATION->IncludeComponent(
        'bitrix:main.ui.grid',
        '',
        [
            'GRID_ID' => $gridId,
            'COLUMNS' => $columns,
            'ROWS' => $rows,
            'NAV_OBJECT' => $nav ? $nav : null,
            'TOTAL_ROWS_COUNT' => $nav ? $nav->getRecordCount() : null,
            'AJAX_MODE' => 'Y',
            'AJAX_ID' => \CAjax::getComponentID('bitrix:main.ui.grid', '.default', ''),
            'PAGE_SIZES' => [],
            'AJAX_OPTION_JUMP' => 'N',
            'SHOW_ROW_CHECKBOXES' => false,
            'SHOW_CHECK_ALL_CHECKBOXES' => false,
            'SHOW_ROW_ACTIONS_MENU' => false,
            'SHOW_GRID_SETTINGS_MENU' => true,
            'SHOW_NAVIGATION_PANEL' => true,
            'SHOW_PAGINATION' => ($nav && $nav->getPageCount() >= 2) ? true : false,
            'SHOW_SELECTED_COUNTER' => false,
            'SHOW_TOTAL_COUNTER' => true,
            'SHOW_PAGESIZE' => true,
            'SHOW_ACTION_PANEL' => false,
            'ACTION_PANEL' => [],
            'ALLOW_COLUMNS_SORT' => true,
            'ALLOW_COLUMNS_RESIZE' => true,
            'ALLOW_HORIZONTAL_SCROLL' => true,
            'ALLOW_SORT' => false,
            'ALLOW_PIN_HEADER' => true,
            'SHOW_GROUP_EDIT_BUTTON' => false,
            'AJAX_OPTION_HISTORY' => 'N',
        ]
    );
}
else
{
    if (!empty($arLastError))
    {
        echo '<h3 style="color: red;">'.Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_ORDERSTAB_REQUEST_FAILED_ERR').'</h3>';

        if ($arLastError['message'])
            echo '<span style="color: #8a8a8a;">['.$arLastError['code'].'] '.$arLastError['message'].' ('.$arLastError['error_code'].')</span>';
    }
    else
    {
        ?><h3>Нет заказов</h3><?
    }
}

\CMain::FinalActions();