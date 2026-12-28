<?require_once($_SERVER['DOCUMENT_ROOT'] . "/bitrix/modules/main/include/prolog_before.php");

use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Localization\Loc;
use OneBit\HalykMarket\Services\OrderFetcher;
use OneBit\HalykMarket\Services\ClientFetcher;
use OneBit\HalykMarket\Utils\Contact as ContactUtil;

$app = Application::getInstance();
$context = $app->getContext();
$request = $context->getRequest();

if (Loader::IncludeModule('crm') && Loader::IncludeModule('socialnetwork') && check_bitrix_sessid())
{
    if ($request->getQuery('action') == 'findContacts' && $request->getQuery('orderNumber'))
    {
        if ($_COOKIE['debug'] == 'y' && 1 == 2)
        {
            $result = [
                'items' => []
            ];

            $result['items'][] = [
                'id' => 10,
                'name' => 'МЕДЕТ',
                'lastName' => 'ЕЛЕУЛИЕВ',
                'secondName' => 'МАДИЕВИЧ',
                'fullName' => 'МЕДЕТ ЕЛЕУЛИЕВ',
                'iin' => '880305302303',
                'findKey' => 'iin'
            ];

            $result['items'][] = [
                'id' => 8,
                'name' => 'МЕДЕТ',
                'lastName' => 'ЕЛЕУЛИЕВ',
                'secondName' => 'МАДИЕВИЧ',
                'fullName' => 'МЕДЕТ ЕЛЕУЛИЕВ',
                'iin' => '123456789',
                'clientIin' => '880305302303',
                'phoneNumber' => '7016145454',
                'findKey' => 'phone'
            ];

            $result['items'][] = [
                'id' => 9,
                'name' => 'МЕДЕТ',
                'lastName' => 'ЕЛЕУЛИЕВ',
                'secondName' => 'МАДИЕВИЧ',
                'fullName' => 'МЕДЕТ ЕЛЕУЛИЕВ',
                'iin' => '123456789',
                'clientIin' => '880305302303',
                'findKey' => 'fullName'
            ];

            $contactRef = [];
            foreach ($result['items'] as $key => $item)
            {
                $contactRef[$item['id']] = $key;
            }

            $contactIds = array_values(array_flip($contactRef));

            if (!empty($contactIds))
            {
                $items = array_map(function($item) { return ['id' => $item->getId(), 'title' => $item->getTitle(), 'avatar' => $item->getAvatar(), 'url' => Bitrix\Socialnetwork\Integration\UI\EntitySelector\UserProvider::getUserUrl($item->getId())]; }, (new Bitrix\Crm\Integration\UI\EntitySelector\ContactProvider())->getItems($contactIds));

                foreach ($items as $item)
                {

                    $result['items'][$contactRef[$item['id']]]['avatar'] = $item['avatar'];
                    $result['items'][$contactRef[$item['id']]]['url'] = '/crm/contact/details/' . $item['id'] . '/';
                }
                
            }

            $result['client'] = [
                'firstName' => 'МЕДЕТ',
                'lastName' => 'ЕЛЕУЛИЕВ',
                'middleName' => 'МАДИЕВИЧ',
                'iin' => '880305302303',
                'phoneNumber' => '7016145454',
            ];

            echo json_encode(['success' => true, 'result' => $result]);
            exit();
        }

        $result = [
            'items' => []
        ];

        $iinField = ContactUtil::getInnField();

        if (!$iinField)
        {
            echo json_encode(['error' => true, 'message' => Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_INN_FIELD_ABSENT')]);
            exit();
        }

        $orderNumber = trim(strip_tags($request->getQuery('orderNumber')));

        $filter = [];

        $filter['orderNumber'] = $orderNumber;

        $orderFetcher = new OrderFetcher(['filter' => $filter, 'size' => 1, 'limit' => 1, 'page' => 1]);

        $order = $orderFetcher->fetch();

        $arLastError = $orderFetcher->getLastError();

        if (!empty($arLastError))
        {
            echo json_encode(['error' => true, 'message' => Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_ORDER_FETCHER_ERR_MSG'), 'description' => '['.$arLastError['code'].'] '.$arLastError['message'].' ('.$arLastError['error_code'].')']);
            exit();
        }

        if ($order && $order['iin'])
        {
            $res = ContactUtil::getList([], [($iinField['FIELD_NAME']) => $order['iin']], false, false, ['ID', 'NAME', 'LAST_NAME', 'SECOND_NAME', 'FULL_NAME', ($iinField['FIELD_NAME'])]);

            while ($contact = $res->fetch())
            {
                $result['items'][] = [
                    'id' => $contact['ID'],
                    'name' => $contact['NAME'],
                    'lastName' => $contact['LAST_NAME'],
                    'secondName' => $contact['SECOND_NAME'],
                    'fullName' => $contact['FULL_NAME'],
                    'iin' => $contact[$iinField['FIELD_NAME']],
                    'findKey' => 'iin'
                ];
            }

            if (empty($result['items']))
            {
                $clientFetcher = new ClientFetcher(['filter' => ['iin' => $order['iin']], 'size' => 1, 'limit' => 1, 'page' => 1]);

                $client = $clientFetcher->fetch();

                $arLastError = $orderFetcher->getLastError();

                if (!empty($arLastError))
                {
                    echo json_encode(['error' => true, 'message' => Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_FETCHER_ERR_MSG'), 'description' => '['.$arLastError['code'].'] '.$arLastError['message'].' ('.$arLastError['error_code'].')']);
                    exit();
                }

                if ($client)
                {
                    $result['client'] = $client;
                }

                if ($result['client'])
                {
                    if ($result['client']['phoneNumber'])
                    {
                        $res = \CCrmFieldMulti::GetList(['ID' => 'asc'], ['ENTITY_ID' => 'CONTACT', 'TYPE_ID' => 'PHONE', 'VALUE' => $result['client']['phoneNumber']]);

                        $contactIds = [];

                        while ($item = $res->fetch())
                        {
                            $contactIds[$item['ELEMENT_ID']] = '';
                        }

                        $contactIds = array_values(array_flip($contactIds));

                        if (!empty($contactIds))
                        {
                            $res = ContactUtil::getList([], ['ID' => $contactIds], false, false, ['ID', 'NAME', 'LAST_NAME', 'SECOND_NAME', 'FULL_NAME', ($iinField['FIELD_NAME'])]);

                            while ($contact = $res->fetch())
                            {
                                $result['items'][] = [
                                    'id' => $contact['ID'],
                                    'name' => $contact['NAME'],
                                    'lastName' => $contact['LAST_NAME'],
                                    'secondName' => $contact['SECOND_NAME'],
                                    'fullName' => $contact['FULL_NAME'],
                                    'iin' => $contact[$iinField['FIELD_NAME']],
                                    'clientIin' => $result['client']['iin'],
                                    'phoneNumber' => $result['client']['phoneNumber'],
                                    'findKey' => 'phone'
                                ];
                            }
                        }
                    }
                    
                    if (empty($result['items']))
                    {
                        $filter = [];

                        if ($result['client']['firstName'])
                            $filter['NAME'] = $result['client']['firstName'];

                        if ($result['client']['lastName'])
                            $filter['LAST_NAME'] = $result['client']['lastName'];

                        if ($result['client']['middleName'])
                            $filter['SECOND_NAME'] = $result['client']['middleName'];

                        if (!empty($filter))
                        {
                            $res = ContactUtil::getList([], $filter, false, false, ['ID', 'NAME', 'LAST_NAME', 'SECOND_NAME', 'FULL_NAME', ($iinField['FIELD_NAME'])]);

                            while ($contact = $res->fetch())
                            {
                                $result['items'][] = [
                                    'id' => $contact['ID'],
                                    'name' => $contact['NAME'],
                                    'lastName' => $contact['LAST_NAME'],
                                    'secondName' => $contact['SECOND_NAME'],
                                    'fullName' => $contact['FULL_NAME'],
                                    'iin' => $contact[$iinField['FIELD_NAME']],
                                    'clientIin' => $result['client']['iin'],
                                    'findKey' => 'fullName'
                                ];
                            }
                        }
                    }
                }
            }
        }
        else
        {
            echo json_encode(['error' => true, 'message' => Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_ORDER_FETCHER_NOT_FOUND_MSG')]);
            exit();
        }

        if ($result['items'])
        {
            $contactRef = [];
            foreach ($result['items'] as $key => $item)
            {
                $contactRef[$item['id']] = $key;
            }

            $contactIds = array_values(array_flip($contactRef));

            if (!empty($contactIds))
            {
                $items = array_map(function($item) { return ['id' => $item->getId(), 'title' => $item->getTitle(), 'avatar' => $item->getAvatar(), 'url' => Bitrix\Socialnetwork\Integration\UI\EntitySelector\UserProvider::getUserUrl($item->getId())]; }, (new Bitrix\Crm\Integration\UI\EntitySelector\ContactProvider())->getItems($contactIds));

                foreach ($items as $item)
                {

                    $result['items'][$contactRef[$item['id']]]['avatar'] = $item['avatar'];
                    $result['items'][$contactRef[$item['id']]]['url'] = '/crm/contact/details/' . $item['id'] . '/';
                }
                
            }
        }
        
        echo json_encode(['success' => true, 'result' => $result]);
        exit();
    }

    if ($request->getQuery('action') == 'createContact' && $request->isPost())
    {
        $name = $request->getPost('name');
        $lastName = $request->getPost('lastName');
        $secondName = $request->getPost('secondName');
        $iin = $request->getPost('iin');
        $phoneNumber = $request->getPost('phoneNumber');

        $iinField = ContactUtil::getInnField();
        $syncField = ContactUtil::getSyncField();

        if (!$iinField)
        {
            echo json_encode(['error' => true, 'message' => Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_INN_FIELD_ABSENT')]);
            exit();
        }

        if (!$name || !$iin)
        {
            echo json_encode(['error' => true, 'message' => Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_REQUIRED_FIELD_ABSENT')]);
            exit();
        }

        $res = ContactUtil::getList([], [($iinField['FIELD_NAME']) => $iin], false, false, ['ID', 'NAME', 'LAST_NAME', 'SECOND_NAME', 'FULL_NAME', ($iinField['FIELD_NAME'])]);
        if ($res->selectedRowsCount() > 0)
        {
            echo json_encode(['error' => true, 'message' => Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_IIN_EXISTS_MSG', ['#IIN#' => $iin])]);
            exit();
        }
        else
        {
            $arFields = [
                'NAME' => $name,
                'LAST_NAME' => $lastName,
                'SECOND_NAME' => $secondName,
                ($iinField['FIELD_NAME']) => $iin,
            ];

            if ($phoneNumber)
            {
                $arFields['FM'] = [
                    'PHONE' => [
                        'n0' => ['VALUE' => $phoneNumber, 'VALUE_TYPE' => 'MOBILE']
                    ]
                ];
            }

            if ($syncField)
            {
                $arFields[$syncField['FIELD_NAME']] = false;
            }

            $contact = new CCrmContact(false);

            if ($_COOKIE['debug'] == 'y' && 1 == 2)
            {
                sleep(2);
                $newId = 10;
            }
            else
            {
                $newId = $contact->add($arFields);
            }

            if ($newId)
            {
                $result = [];

                $res = ContactUtil::getList([], ['ID' => $newId], false, false, ['ID', 'NAME', 'LAST_NAME', 'SECOND_NAME', 'FULL_NAME', ($iinField['FIELD_NAME'])]);

                if ($item = $res->fetch())
                {
                    $result = [
                        'id' => $item['ID'],
                        'name' => $item['NAME'],
                        'lastName' => $item['LAST_NAME'],
                        'secondName' => $item['SECOND_NAME'],
                        'fullName' => $item['FULL_NAME'],
                        'iin' => $item[$iinField['FIELD_NAME']],
                        'new' => true
                    ];

                    $data = array_map(function($item) { return ['id' => $item->getId(), 'title' => $item->getTitle(), 'avatar' => $item->getAvatar(), 'url' => Bitrix\Socialnetwork\Integration\UI\EntitySelector\UserProvider::getUserUrl($item->getId())]; }, (new Bitrix\Crm\Integration\UI\EntitySelector\ContactProvider())->getItems([$item['ID']]))[0];

                    $result['avatar'] = $data['avatar'];
                    $result['url'] = '/crm/contact/details/' . $data['id'] . '/';

                    echo json_encode(['success' => true, 'item' => $result]);
                    exit();
                }
            }
            else
            {
                echo json_encode(['error' => true, 'message' => $contact->LAST_ERROR]);
                exit();
            }
        }

        echo json_encode(['error' => true, 'message' => Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_CREATE_NEW_ERR')]);
        exit();
    }
}
else
{
    if (!check_bitrix_sessid())
    {
        echo json_encode(['error' => true, 'message' => Loc::getMessage('ONEBIT_HALYKMARKET_TOOLS_AJAX_FIND_CONTACT_SESSION_ERR_MSG')]);
        exit();
    }
}

?>