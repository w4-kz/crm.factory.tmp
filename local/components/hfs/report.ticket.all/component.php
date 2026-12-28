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

# Pipeline
$catId = (int)$filter['pipeline_id'];
if(isset($filter['pipeline_id']) && in_array($catId, $arParams['CATEGORY_ID']))
    $arFilter['CATEGORY_ID'] = [$catId];

# Assigned
$arFilterForUsers = $arFilter; // Копируем фильтр без assigned для получения всех возможных пользователей

$filterAssignedId = (int)$filter['assigned_id'];
if(!empty($filterAssignedId) && $filterAssignedId > 0)
    $arFilter['=ASSIGNED_BY_ID'] = $filterAssignedId;

// Получаем dataClass для ORM-запросов
$dataClass = $factory->getDataClass();

// Сначала получаем уникальные ASSIGNED_BY_ID эффективно
$userIds = [];
$rsUsersIds = $dataClass::getList([
    'select' => ['ASSIGNED_BY_ID'],
    'filter' => $arFilterForUsers,
    'group' => ['ASSIGNED_BY_ID'],
]);
while ($arUserId = $rsUsersIds->fetch()) {
    if ($arUserId['ASSIGNED_BY_ID'] > 0) {
        $userIds[] = $arUserId['ASSIGNED_BY_ID'];
    }
}

// Если userIds пустой, то нет данных, можно прервать
if (empty($userIds)) {
    $arAssignedUsers = [];
} else {
    // Получаем данные пользователей одним запросом
    $arUsers = [];
    $rsUsers = \CUser::GetList(
        $by = 'id',
        $order = 'asc',
        ['ID' => implode('|', array_unique($userIds))],
        ['SELECT' => ['ID', 'NAME', 'LAST_NAME', 'WORK_DEPARTMENT', 'WORK_POSITION']]
    );
    while ($arUser = $rsUsers->Fetch()) {
        $arUsers[$arUser['ID']] = $arUser;
        $arAssignedUsers[$arUser['ID']] = $arUser['LAST_NAME'] . ' ' . $arUser['NAME'];
    }
    asort($arAssignedUsers);
}

$arRes = [];
$total = 0;
$arItems = [];

/**
 * @var bool $isFirstTouchData = false;
 * Согласно задаче: BS-689: Убрать из “детализации” время первой реакции. Будем отображать ее в другом отчете
 * TRUE - Использовать для построения в отчете с данными по первой реакции на тикет
 */
$isFirstTouchData = $arParams['IS_FIRST_TOUCH_DATA'];
if ($isFirstTouchData) // Старая логика: Детализация по времени первой реакции
{
    // Получаем данные напрямую через ORM для оптимизации
    $rsElements = $dataClass::getList([
        'select' => ['ID', 'CATEGORY_ID', 'TITLE', 'STAGE_ID', 'ASSIGNED_BY_ID', 'UF_CRM_6_CLOSED_DATE', 'CREATED_TIME'],
        'filter' => $arFilter,
        'order' => ['UF_CRM_6_CLOSED_DATE' => 'ASC']
    ]);

    while ($elementData = $rsElements->fetch()) {
        $ticketId = $elementData['ID'];
        $userId = $elementData['ASSIGNED_BY_ID'];
        $stageId = $elementData['STAGE_ID'];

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
            'CATEGORY_ID' => $elementData['CATEGORY_ID'],
            'TITLE' => $elementData['TITLE'],
            'STAGE_ID' => $stageId,
            'ASSIGNED_BY_ID' => $userId,
            'UF_CRM_6_CLOSED_DATE' => is_object($objDateClosed)?$objDateClosed->toString():'',
            '$tsStart' => $tsStart,
            '$tsEnd' => $tsEnd,
            'DIF_DAYS' => $DIF_DAYS,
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
        $FIRST_TOUCH_USER = $arUsers[$FIRST_TOUCH_USER_ID] ?? \CUser::GetByID($FIRST_TOUCH_USER_ID)->Fetch(); // fallback, если не в prefetch

        # First Touch Data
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
                'ID' => $FIRST_TOUCH_USER_ID,
                'NAME' => $FIRST_TOUCH_USER['NAME'],
                'LAST_NAME' => $FIRST_TOUCH_USER['LAST_NAME'],
                'FULL_NAME' => $FIRST_TOUCH_USER['NAME'] . ' ' . $FIRST_TOUCH_USER['LAST_NAME'],
                'WORK_DEPARTMENT' => $FIRST_TOUCH_USER['WORK_DEPARTMENT'],
                'WORK_POSITION' => $FIRST_TOUCH_USER['WORK_POSITION'],
            ]
        ];
        $total++;
    }
}
else // Новая логика: Детализация по ответственным за Тикет.
{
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

// Получаем данные напрямую через ORM для оптимизации
    $rsElements = $dataClass::getList([
        'select' => ['ID', 'CATEGORY_ID', 'TITLE', 'STAGE_ID', 'ASSIGNED_BY_ID', 'UF_CRM_6_CLOSED_DATE', 'CREATED_TIME','UF_CRM_6_1740582961'],
        'filter' => $arFilter,
        'order' => ['UF_CRM_6_CLOSED_DATE' => 'ASC']
    ]);

    while ($elementData = $rsElements->fetch()) {
        $ticketId = $elementData['ID'];
        $userId = $elementData['ASSIGNED_BY_ID'];
        $stageId = $elementData['STAGE_ID'];

        $objDateStart = $elementData['CREATED_TIME'];
        $objDateClosed = $elementData['UF_CRM_6_CLOSED_DATE'];

        $tsStart = $objDateStart->getTimestamp();
        $tsEnd = $objDateClosed->getTimestamp();
        $DIF_DAYS = ($tsEnd - $tsStart) / (60 * 60 * 24);
        $diff = $tsEnd - $tsStart;

        // Получаем часы, минуты и секунды
        $hours   = floor($diff / 3600);
        $minutes = floor(($diff % 3600) / 60);
        $seconds = $diff % 60;

        $time = sprintf("%02d:%02d:%02d", $hours, $minutes, $seconds);

        $FIRST_TOUCH_DIF_S = 0;

        // Преобразуем ID резюме в значение (учитывая возможный multiple)
        $resumeRaw = $elementData['UF_CRM_6_1740582961'];
        $resumeValue = '';
        if ($resumeRaw) {
            if (is_array($resumeRaw)) {
                $resumeValues = [];
                foreach ($resumeRaw as $resumeId) {
                    $resumeValues[] = $arMultiSelect[$resumeId] ?? $resumeId; // fallback на ID, если не найдено
                }
                $resumeValue = implode(', ', $resumeValues); // Склеиваем множественные значения
            } else {
                $resumeValue = $arMultiSelect[$resumeRaw] ?? 'Не выбрано';
            }
        }

        $item = [
            'ID' => $ticketId,
            'CATEGORY_ID' => $elementData['CATEGORY_ID'],
            'RESUME' => $resumeValue, // Здесь уже значение, а не ID
            'STAGE_ID' => $stageId,
            'ASSIGNED_BY_ID' => $userId,
            'UF_CRM_6_CLOSED_DATE' => is_object($objDateClosed)?$objDateClosed->toString():'',
            '$tsStart' => $tsStart,
            '$tsEnd' => $tsEnd,
            'DIF_DAYS' => $DIF_DAYS,
            'TIME' => $time,
        ];
        $key = '>60D';
        $float_days = '>60 дней';
        if ($DIF_DAYS < 1) {
            $key = '<24H';
            $float_days = '<24 часов';
        } elseif ($DIF_DAYS < 3) {
            $key = '<3D';
            $float_days = '<3 дней';
        } elseif ($DIF_DAYS < 7) {
            $key = '<7D';
            $float_days = '<7 дней';
        } elseif ($DIF_DAYS < 10) {
            $key = '<10D';
            $float_days = '<10 дней';
        } elseif ($DIF_DAYS < 20) {
            $key = '<20D';
            $float_days = '<20 дней';
        } elseif ($DIF_DAYS < 30) {
            $key = '<30D';
            $float_days = '<30 дней';
        } elseif ($DIF_DAYS < 60) {
            $key = '<60D';
            $float_days = '<60 дней';
        }

        $arRes[$key][] = $item;

        $category_id = $item['CATEGORY_ID'];
        $category_name = 'Не относится';
        if ($category_id == 13){
            $category_name = 'Контакт Центр';
        }elseif ($category_id == 14){
            $category_name = 'B2B';
        }elseif ($category_id == 15){
            $category_name = 'Logistic';
        }

        $FIRST_TOUCH_USER_ID = $userId;
        $FIRST_TOUCH_USER = $arUsers[$FIRST_TOUCH_USER_ID] ?? []; // Из prefetch, fallback пустой

        # First Touch Data
        $arItems[$key][] = [
            'ID' => $item['ID'],
            'RESUME' => $item['RESUME'], // Здесь уже значение, а не ID
            'CREATED_TIME' => $objDateStart->toString(),
            'DIF_DAYS' => round($item['DIF_DAYS'], 1),
            'TIME' => $item['TIME'],
            'FLOAT_DAYS' => $float_days,
            'CATEGORY_NAME' => $category_name,
            'FIRST_TOUCH_DATE' => $objDateClosed->toString(), // Дата закрытия (Ключ не менял, чтобы не править JS)
            'FIRST_TOUCH_DIF' => [
                'S' => $FIRST_TOUCH_DIF_S,
                'M' => round($FIRST_TOUCH_DIF_S / (60)),
                'H' => round($FIRST_TOUCH_DIF_S / (60 * 60), 1),
                'D' => round($FIRST_TOUCH_DIF_S / (60 * 60 * 24), 1),
            ],
            'FIRST_TOUCH_USER' => [
                'ID' => $FIRST_TOUCH_USER_ID,
                'NAME' => $FIRST_TOUCH_USER['NAME'] ?? '',
                'LAST_NAME' => $FIRST_TOUCH_USER['LAST_NAME'] ?? '',
                'FULL_NAME' => ($FIRST_TOUCH_USER['NAME'] ?? '') . ' ' . ($FIRST_TOUCH_USER['LAST_NAME'] ?? ''),
                'WORK_DEPARTMENT' => $FIRST_TOUCH_USER['WORK_DEPARTMENT'] ?? '',
                'WORK_POSITION' => $FIRST_TOUCH_USER['WORK_POSITION'] ?? '',
            ]
        ];
        $total++;
    }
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