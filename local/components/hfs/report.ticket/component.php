<? if(!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED!==true)die();
/** @var array $arParams */
/** @var array $arResult */
/** @var string $componentName */
/** @var string $componentPath */
/** @global CUser $USER */
/** @global CMain $APPLICATION */

use Bitrix\Main\Page\Asset;
use Bitrix\Main\Web\Json;
use \Bitrix\Crm\Service;
\Bitrix\Main\Loader::includeModule('crm');

$filter = $_REQUEST;

$rows = [
    '<24H' => "<24 часов",
    '<3D' => "<3 дней",
    '<7D' => "<7 дней",
    '<10D' => "<10 дней",
    '<20D' => "<20 дней",
    '<30D' => "<30 дней",
    '<60D' => "<60 дней",
    '>60D' => ">60 дней",
];

$dateFrom = !empty($_REQUEST['date_from'])?$_REQUEST['date_from']:'01.' . date('m.Y');
$dateTo = !empty($_REQUEST['date_to'])?$_REQUEST['date_to']:date('d.m.Y');
#DATA
$container = Service\Container::getInstance();
$factory = $container->getFactory( 1050 );


$arFilter = [
    'CATEGORY_ID' => $arParams['CATEGORY_ID'], // Тикеты КЦ
    'STAGE_ID' => $arParams['STAGE_ID'], // Закрытые в воронке "Тикеты КЦ"
    '!=UF_CRM_6_CLOSED_DATE' => null, // не пустые значения
    '>UF_CRM_6_CLOSED_DATE' => $dateFrom . ' 00:00:00',
    '<UF_CRM_6_CLOSED_DATE' => $dateTo . ' 23:59:59',
];
// Резюме [UF_CRM_6_1740582961]
if(is_array($filter['resume']) && !empty($filter['resume']))
    $arFilter['=UF_CRM_6_1740582961'] = $filter['resume'];

# Assigned
$elements = $factory->getItems([
    'filter' => $arFilter,
    'order' => [
        'UF_CRM_6_CLOSED_DATE' => 'ASC'
    ]
]);
$arAssignedUsers = [];
foreach ($elements as $element)
{
    $userId = $element->getAssignedById();
    if(!is_set($arAssignedUsers[$userId])) {
        $userAssigned = \CUser::GetByID($userId)->Fetch();
        $arAssignedUsers[$userId] = $userAssigned['LAST_NAME'] . ' ' . $userAssigned['NAME'];
    }
}
asort($arAssignedUsers);

$filterAssignedId = (int)$filter['assigned_id'];
if(!empty($filterAssignedId) && $filterAssignedId > 0)
    $arFilter['=ASSIGNED_BY_ID'] = $filterAssignedId;

$elements = $factory->getItems([
    'filter' => $arFilter,
    'order' => [
        'UF_CRM_6_CLOSED_DATE' => 'ASC'
    ]
]);
$arRes = [];
$i = 0;
$total = 0;
$arErr = [];
$arItems = [];
foreach ($elements as $element)
{
    $ticketId = $element->getId();
    $userId = $element->getAssignedById();
    $stageId = $element->getStageId();

    $elementData = $element->getData();
    $objDateStart = $elementData['CREATED_TIME'];
    $objDateClosed = $elementData['UF_CRM_6_CLOSED_DATE'];

    $tsStart = $objDateStart->getTimestamp();
    $tsEnd = $objDateClosed->getTimestamp();
    $DIF_DAYS = ($tsEnd - $tsStart) / (60 * 60 * 24);

    # First Touch
    $arEventFirstTouch = \Bitrix\Crm\EventRelationsTable::getList(
        [
            'select' => [
                'ENTITY_ID',
                'EVENT_DATE_CREATE'=>'EVENT_BY.DATE_CREATE',
                'EVENT_CREATED_BY_ID'=>'EVENT_BY.CREATED_BY_ID',
                'EVENT_NAME' => 'EVENT_BY.EVENT_NAME',
                'EVENT_TEXT_1'=>'EVENT_BY.EVENT_TEXT_1',
                'EVENT_TEXT_2'=>'EVENT_BY.EVENT_TEXT_2',
            ],
            'filter' => [
                '=ENTITY_ID' => $ticketId,
                '=ENTITY_TYPE' => 'DYNAMIC_1050',
                '=ENTITY_FIELD' => 'STAGE_ID',
            ],
            'order' => ['ID' => 'ASC'],
            'limit' => 1,
        ]
    )->fetch();
    $tsFirstTouch = $arEventFirstTouch['EVENT_DATE_CREATE']->getTimestamp();
    $FIRST_TOUCH_DIF_S = ($tsFirstTouch - $tsStart);
    $item = [
        'ID' => $ticketId,
        'CATEGORY_ID' => $element->getCategoryId(),
        'TITLE' => $element->getTitle(),
        'STAGE_ID' => $stageId,
        'ASSIGNED_BY_ID' => $userId,
        'UF_CRM_6_CLOSED_DATE' => is_object($objDateClosed)?$objDateClosed->toString():'',
        '$tsStart' => $tsStart,
        '$tsEnd' => $tsEnd,
        'DIF_DAYS' => $DIF_DAYS,
        'ELEMENT_DATA' => $elementData
    ];
    $key = '>60D';
    if($DIF_DAYS < 1)
        $key = '<24H';
    elseif($DIF_DAYS < 3)
        $key = '<3D';
    elseif($DIF_DAYS < 7)
        $key = '<7D';
    elseif($DIF_DAYS < 10)
        $key = '<10D';
    elseif($DIF_DAYS < 20)
        $key = '<20D';
    elseif($DIF_DAYS < 30)
        $key = '<30D';
    elseif($DIF_DAYS < 60)
        $key = '<60D';

    $arRes[$key][] = $item;

    $FIRST_TOUCH_USER_ID = $arEventFirstTouch['EVENT_CREATED_BY_ID'];
    $FIRST_TOUCH_USER = \CUser::GetByID($FIRST_TOUCH_USER_ID)->Fetch();
    if(empty($test))
        $test = $FIRST_TOUCH_USER;
    $arItems[$key][] = [
        'ID' => $item['ID'],
        'TITLE' => $item['TITLE'],
        'CREATED_TIME' => $objDateStart->toString(),
        'DIF_DAYS' => round($item['DIF_DAYS'], 1),
        'FIRST_TOUCH_DATE' => $arEventFirstTouch['EVENT_DATE_CREATE']->toString(),
        'FIRST_TOUCH_DIF' => [
            'S' => $FIRST_TOUCH_DIF_S,
            'M' => round($FIRST_TOUCH_DIF_S / (60)),
            'H' => round($FIRST_TOUCH_DIF_S / (60 * 60), 1),
            'D' => round($FIRST_TOUCH_DIF_S / (60 * 60 * 24), 1),
        ],
        'FIRST_TOUCH_USER' => [
            'ID' => $arEventFirstTouch['EVENT_CREATED_BY_ID'],
            'NAME' => $FIRST_TOUCH_USER['NAME'],
            'LAST_NAME' => $FIRST_TOUCH_USER['LAST_NAME'],
            'FULL_NAME' => $FIRST_TOUCH_USER['NAME'] . ' ' . $FIRST_TOUCH_USER['LAST_NAME'],
            'WORK_DEPARTMENT' => $FIRST_TOUCH_USER['WORK_DEPARTMENT'],
            'WORK_POSITION' => $FIRST_TOUCH_USER['WORK_POSITION'],
        ]
    ];
    $total++;
}

$arResult = [];
foreach ($rows as $key => $value)
{
    $qty = 0;
    if(!empty($arRes[$key]))
        $qty = count($arRes[$key]);

    $arResult[$key] = [
        'ROW_TITLE' => $value,
        'QTY' => $qty,
        'PERCENT' =>empty($total)? 0.00:round((($qty/$total) * 100), 2),
    ];
}

$arResult['TOTAL']['ROW_TITLE'] = 'TOTAL';
$arResult['TOTAL']['QTY'] = $total;
$arResult['TOTAL']['PERCENT'] = '100%';

# RESUME в Тикетах
$rs = \CUserFieldEnum::GetList(
    $aSort = array( 'SORT' => 'ASC', 'ID' => 'ASC'),
    $aFilter = array(
        'USER_FIELD_ID' => 194
    )
);

$arMultiSelect = [];
$arSelected = [];
if(is_array($filter['resume']) && !empty($filter['resume']))
    $arSelected = $filter['resume'];

while ($ar = $rs->Fetch()){
    $arMultiSelect[$ar['ID']] = $ar['VALUE'];
}




$arResult = [
    'DATA' => $arResult,

    'FILTER' => [
        'DATE_FROM' => $dateFrom,
        'DATE_TO' => $dateTo,
        'RESUME' => [
            'ITEMS' => $arMultiSelect,
            'SELECTED_ITEMS' => $arSelected,
        ]
    ],
    'FULL_DATA' => $arRes,
    'ASSIGNED_USERS' => $arAssignedUsers,
    'REQUEST' => $_REQUEST,
    'ITEMS' => $arItems,
];
$this->IncludeComponentTemplate();
