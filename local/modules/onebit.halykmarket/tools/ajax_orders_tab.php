<?require_once($_SERVER['DOCUMENT_ROOT'] . "/bitrix/modules/main/include/prolog_before.php");

use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Localization\Loc;
use OneBit\HalykMarket\Services\OrderFetcher;
use OneBit\HalykMarket\Services\ClientFetcher;
use OneBit\HalykMarket\Utils\Contact as ContactUtil;
use OneBit\HalykMarket\Utils\Company as CompanyUtil;
use OneBit\HalykMarket\Utils\Deal as DealUtil;

$app = Application::getInstance();
$context = $app->getContext();
$request = $context->getRequest();

global $DB;

if (Loader::IncludeModule('crm') && check_bitrix_sessid())
{
    if ($request->getQuery('action') == 'bindDeals' && $request->isPost())
    {
        $dealIds = [];

        if (is_array($request->getPost('ids')))
            $dealIds = $request->getPost('ids');

        $entityType = strip_tags($request->getPost('entityType'));
        $entityId = strip_tags($request->getPost('entityId'));
        $orderNumber = strip_tags($request->getPost('ORDER_NUMBER'));

        $data = [
            'ORDER_ID' => strip_tags($request->getPost('ID')),
            'ORDER_DATE' => strip_tags($request->getPost('ORDER_DATE')),
            'ORDER_STATUS' => strip_tags($request->getPost('ORDER_STATUS')),
            'MERCHANT_NAME' => strip_tags($request->getPost('SHOP_NAME')),
            'PAYMENT_TYPE' => strip_tags($request->getPost('PAYMENT_TYPE')),
            'DELIVERY_TYPE' => strip_tags($request->getPost('DELIVERY_TYPE')),
            'PROMO_PRICE' => strip_tags($request->getPost('PROMO_PRICE')),
            'PROMO_CODE' => strip_tags($request->getPost('PROMO_CODE')),
            'LOAN_TERM' => strip_tags($request->getPost('LOAN_PERIOD')),
            'ADDRESS' => strip_tags($request->getPost('ADDRESS')),
        ];

        $orderNumberField = DealUtil::getFieldByCode('ORDER_NUMBER');

        if (!$orderNumberField)
        {
            echo json_encode(['error' => true, 'message' => Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_AJAX_ORDERS_TAB_ORDER_NUMBER_FIELD_ABSENT')]);
            exit();
        }

        if (!$orderNumber)
        {
            echo json_encode(['error' => true, 'message' => Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_AJAX_ORDERS_TAB_ORDER_NUMBER_EMPTY')]);
            exit();
        }

        $arFields = [
            ($orderNumberField['FIELD_NAME']) => $orderNumber
        ];

        if ($entityType == 'CONTACT')
            $arFields['CONTACT_ID'] = $entityId;
        elseif ($entityType == 'COMPANY')
            $arFields['COMPANY_ID'] = $entityId;

        foreach ($data as $code => $value)
        {
            $field = DealUtil::getFieldByCode($code);

            if ($field)
            {
                if ($field['USER_TYPE_ID'] == 'string')
                    $arFields[$field['FIELD_NAME']] = $value;
                elseif ($field['USER_TYPE_ID'] == 'date')
                {
                    $arFields[$field['FIELD_NAME']] = $value;
                }
            }
        }

        // if (empty($dealIds)) $dealIds = [38];
        // echo json_encode(['success' => true, 'links' => DealUtil::getDealHtmlLinkList($dealIds)]);
        // exit();

        // echo '<pre>';
        // print_r($arFields);
        // echo '</pre>';
        // exit();

        if (empty($dealIds))
        {
            $deal = new CCrmDeal();

            $id = $deal->add($arFields);

            if ($id)
            {
                $startParameters = [];

                \CCrmBizProcHelper::AutoStartWorkflows(
                    \CCrmOwnerType::Deal,
                    $id,
                    \CCrmBizProcEventType::Create,
                    $errors,
                    $startParameters
                );

                $starter = new \Bitrix\Crm\Automation\Starter(\CCrmOwnerType::Deal, $id);
                $starter->runOnAdd();

                echo json_encode(['success' => true, 'links' => [DealUtil::getDealHtmlLink($id)]]);
                exit();
            }
            else
            {
                echo json_encode(['error' => true, 'message' => $deal->LAST_ERROR]);
                exit();
            }
        }
        else
        {
            $foundIds = [];
            $res = DealUtil::getList(['ID' => 'ASC'], ['ID' => $dealIds, ('='.$orderNumberField['FIELD_NAME']) => false], false, false, ['ID']);
            while ($item = $res->fetch())
            {
                $foundIds[] = $item['ID'];
            }

            if (empty($foundIds))
            {
                echo json_encode(['error' => true, 'message' => Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_AJAX_ORDERS_TAB_BINDING_SELECTED_EMPTY')]);
                exit();
            }

            $currentFields = [];
            $previousFields = [];

            $DB->StartTransaction();

            foreach ($foundIds as $id)
            {
                $previousFields[$id] = DealUtil::getList([], ['ID' => $id], false, false, array_keys($arFields))->fetch();

                $deal = new CCrmDeal();

                $fields = $arFields;

                if (!$deal->update($id, $fields))
                {
                    $DB->Rollback();

                    echo json_encode(['error' => true, 'message' => '['.$id.'] ' . $deal->LAST_ERROR]);
                    exit();
                }
            }

            $DB->Commit();

            foreach ($foundIds as $id)
            {
                $startParameters = [];

                \CCrmBizProcHelper::AutoStartWorkflows(
                    \CCrmOwnerType::Deal,
                    $id,
                    \CCrmBizProcEventType::Edit,
                    $errors,
                    $startParameters
                );

                $starter = new \Bitrix\Crm\Automation\Starter(CCrmOwnerType::Deal, $id);
                $starter->runOnUpdate($arFields, $previousFields[$id]);
            }

            echo json_encode(['success' => true, 'links' => DealUtil::getDealHtmlLinkList($foundIds)]);
            exit();
        }

        echo json_encode(['error' => true, 'message' => Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_AJAX_ORDERS_TAB_BINDING_ERROR')]);
        exit();
    }
}
else
{
    if (!check_bitrix_sessid())
    {
        echo json_encode(['error' => true, 'message' => Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_AJAX_ORDERS_TAB_SESSION_ERR_MSG')]);
        exit();
    }
}

?>