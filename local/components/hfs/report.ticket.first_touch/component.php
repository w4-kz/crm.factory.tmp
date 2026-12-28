<?php
if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

ini_set('max_execution_time', '600');

use Bitrix\Main\Type\DateTime;
use Bitrix\Main\UserTable;
use Bitrix\Crm\Service;
use Bitrix\Crm\EventRelationsTable;
use Bitrix\Main\Loader;

Loader::includeModule('crm');

$filter = $_REQUEST;

// ---------------------------------------------------------------------
// 0. Настройки: какая смена считается "первой реакцией"
// ---------------------------------------------------------------------
$FIRST_TOUCH_FROM_STAGE_NAME = 'Новый';
$FIRST_TOUCH_TO_STAGE_NAME   = 'В работе';

// pipeline filter
$selectedPipelineId = (int)($_REQUEST['pipeline_id'] ?? 0);
$hasPipelineFilter  = array_key_exists('pipeline_id', $_REQUEST); // отличаем "не передали" от "передали 0"

// ВАЖНО: фильтр "Ответственный" = кто сделал первую реакцию (перевёл Новый -> В работе)
$filterResponsibleId = (int)($filter['assigned_id'] ?? 0);

// ---------------------------------------------------------------------
// 1. Справочник интервалов по времени первой реакции
// ---------------------------------------------------------------------
$rows = [
    '<05H' => "<30 мин",
    '<1H'  => "<1 часа",
    '<3H'  => "<3 часов",
    '<5H'  => "<5 часов",
    '<8H'  => "<8 часов",
    '<12H' => "<12 часов",
    '<18H' => "<18 часов",
    '<24H' => "<24 часов",
    '>24H' => ">24 часов",
];

// ---------------------------------------------------------------------
// 2. Даты (фильтр по ДАТЕ СОЗДАНИЯ ТИКЕТА)
// ---------------------------------------------------------------------
$dateFrom = !empty($_REQUEST['date_from']) ? $_REQUEST['date_from'] : date('d.m.Y');
$dateTo   = !empty($_REQUEST['date_to'])   ? $_REQUEST['date_to']   : date('d.m.Y');

$fromDt = new DateTime($dateFrom . ' 00:00:00', 'd.m.Y H:i:s');
$toDt   = new DateTime($dateTo   . ' 23:59:59', 'd.m.Y H:i:s');

// ---------------------------------------------------------------------
// 3. Базовый фильтр по тикетам (без responsible)
//    Даты — по CREATED_TIME (созданию тикета)
//    Воронка:
//      - если pipeline_id=0 ("Все") => берём только 13,14,15
//      - если pipeline_id=13/14/15 => НЕ режем тут, позже режем по "воронке на момент реакции"
//      - если pipeline_id вообще не передали => используем $arParams['CATEGORY_ID'] (если задан)
// ---------------------------------------------------------------------
$container = Service\Container::getInstance();
$factory   = $container->getFactory(1050);
$dataClass = $factory->getDataClass();

$paramCategoryId = (int)($arParams['CATEGORY_ID'] ?? 0);

$arFilterBase = [
    '!=STAGE_ID'     => $arParams['NO_STAGE_ID'],
    '!=CREATED_TIME' => null,
    '>=CREATED_TIME' => $fromDt,
    '<=CREATED_TIME' => $toDt,
];

if ($hasPipelineFilter && $selectedPipelineId === 0) {
    $arFilterBase['@CATEGORY_ID'] = [13, 14, 15];
} elseif ($selectedPipelineId > 0) {
    // ничего: позже фильтруем по "воронке на момент реакции"
} elseif ($paramCategoryId > 0) {
    $arFilterBase['=CATEGORY_ID'] = $paramCategoryId;
}

// Резюме [UF_CRM_6_1740582961]
if (is_array($filter['resume']) && !empty($filter['resume'])) {
    $arFilterBase['=UF_CRM_6_1740582961'] = $filter['resume'];
}

// ---------------------------------------------------------------------
// 4. Берём тикеты по CREATED_TIME (в диапазоне) — получаем их ID
// ---------------------------------------------------------------------
$createdTicketIds = [];

$createdRows = $dataClass::getList([
    'select' => ['ID'],
    'filter' => $arFilterBase,
    'order'  => ['CREATED_TIME' => 'ASC'],
])->fetchAll();

foreach ($createdRows as $r) {
    $id = (int)$r['ID'];
    if ($id > 0) $createdTicketIds[] = $id;
}
unset($createdRows);

// ---------------------------------------------------------------------
// 5. Первая реакция = первый переход STAGE_ID "Новый" -> "В работе"
// ---------------------------------------------------------------------
$arEventFirstTouches = [];
$ticketIdsFromEvents = [];

if (!empty($createdTicketIds)) {
    $eventRes = EventRelationsTable::getList([
        'select' => [
            'ENTITY_ID',
            'EVENT_DATE_CREATE'    => 'EVENT_BY.DATE_CREATE',
            'EVENT_CREATED_BY_ID'  => 'EVENT_BY.CREATED_BY_ID',
            'EVENT_NAME'           => 'EVENT_BY.EVENT_NAME',
            'EVENT_TEXT_1'         => 'EVENT_BY.EVENT_TEXT_1',
            'EVENT_TEXT_2'         => 'EVENT_BY.EVENT_TEXT_2',
        ],
        'filter' => [
            '=ENTITY_TYPE'  => 'DYNAMIC_1050',
            '=ENTITY_FIELD' => 'STAGE_ID',
            '@ENTITY_ID'    => $createdTicketIds,
        ],
        'order' => [
            'ENTITY_ID' => 'ASC',
            'ID'        => 'ASC',
        ],
    ])->fetchAll();

    $needFrom = mb_strtolower(trim($FIRST_TOUCH_FROM_STAGE_NAME));
    $needTo   = mb_strtolower(trim($FIRST_TOUCH_TO_STAGE_NAME));

    foreach ($eventRes as $ev) {
        $ticketId = (int)$ev['ENTITY_ID'];
        if ($ticketId <= 0) continue;

        if (isset($arEventFirstTouches[$ticketId])) {
            continue; // уже нашли первую реакцию
        }

        $from = mb_strtolower(trim((string)($ev['EVENT_TEXT_1'] ?? '')));
        $to   = mb_strtolower(trim((string)($ev['EVENT_TEXT_2'] ?? '')));

        if ($from !== $needFrom || $to !== $needTo) {
            continue;
        }

        $arEventFirstTouches[$ticketId] = $ev;
        $ticketIdsFromEvents[$ticketId] = true;
    }
    unset($eventRes);
}

$ticketIdList = array_keys($ticketIdsFromEvents);

// ---------------------------------------------------------------------
// 5.1 CATEGORY_ID на момент первой реакции (маппим названия -> ID)
// ---------------------------------------------------------------------
$categoryAtFirstTouchByTicket = [];

// справочник: "название категории" => ID
$categoryNameToId = [];
$categoryNameToIdSimple = [];

$categories = $factory->getCategories();
foreach ($categories as $cat) {
    $id   = (int)$cat->getId();
    $name = (string)$cat->getName();

    $key = mb_strtolower(trim($name));
    if ($key !== '') {
        $categoryNameToId[$key] = $id;

        $simple = mb_strtolower($name);
        $simple = str_replace([" ", "\t", "\n", "\r"], '', $simple);
        $simple = preg_replace('/^тикеты-?/u', '', $simple);
        $simple = trim($simple);

        if ($simple !== '') {
            $categoryNameToIdSimple[$simple] = $id;
        }
    }
}

$resolveCategoryId = function ($raw) use ($categoryNameToId, $categoryNameToIdSimple): int {
    $v = trim((string)$raw);
    if ($v === '') return 0;

    if (ctype_digit($v)) return (int)$v;

    $k = mb_strtolower($v);
    if (isset($categoryNameToId[$k])) return (int)$categoryNameToId[$k];

    $simple = mb_strtolower($v);
    $simple = str_replace([" ", "\t", "\n", "\r"], '', $simple);
    $simple = preg_replace('/^тикеты-?/u', '', $simple);
    $simple = trim($simple);

    return (int)($categoryNameToIdSimple[$simple] ?? 0);
};

if (!empty($ticketIdList)) {
    $catEvents = EventRelationsTable::getList([
        'select' => [
            'ENTITY_ID',
            'CAT_DATE' => 'EVENT_BY.DATE_CREATE',
            'FROM'     => 'EVENT_BY.EVENT_TEXT_1',
            'TO'       => 'EVENT_BY.EVENT_TEXT_2',
        ],
        'filter' => [
            '=ENTITY_TYPE'  => 'DYNAMIC_1050',
            '=ENTITY_FIELD' => 'CATEGORY_ID',
            '@ENTITY_ID'    => $ticketIdList,
        ],
        'order' => [
            'ENTITY_ID' => 'ASC',
            'ID'        => 'ASC',
        ],
    ])->fetchAll();

    $catEventsByTicket = [];
    foreach ($catEvents as $ev) {
        $tid = (int)$ev['ENTITY_ID'];
        if ($tid > 0) $catEventsByTicket[$tid][] = $ev;
    }
    unset($catEvents);

    foreach ($ticketIdList as $tid) {
        $firstTouchDt = $arEventFirstTouches[$tid]['EVENT_DATE_CREATE'] ?? null;
        if (!($firstTouchDt instanceof DateTime)) continue;

        $firstTouchTs = $firstTouchDt->getTimestamp();
        $events = $catEventsByTicket[$tid] ?? [];
        if (empty($events)) continue;

        $catAtTouch = $resolveCategoryId($events[0]['FROM'] ?? '');
        if ($catAtTouch <= 0) $catAtTouch = $resolveCategoryId($events[0]['TO'] ?? '');

        foreach ($events as $e) {
            $dt = $e['CAT_DATE'];
            if (!($dt instanceof DateTime)) continue;

            if ($dt->getTimestamp() <= $firstTouchTs) {
                $toId = $resolveCategoryId($e['TO'] ?? '');
                if ($toId > 0) $catAtTouch = $toId;
            } else {
                break;
            }
        }

        if ($catAtTouch > 0) $categoryAtFirstTouchByTicket[$tid] = $catAtTouch;
    }
}

// ---------------------------------------------------------------------
// 5.2 ФИЛЬТР pipeline_id (если выбрана конкретная 13/14/15):
//     оставляем только тикеты, где воронка НА МОМЕНТ первой реакции = выбранной.
//     Если pipeline_id=0 ("Все") — ничего не режем, т.к. уже ограничили @CATEGORY_ID=[13,14,15] выше.
// ---------------------------------------------------------------------
if ($selectedPipelineId > 0 && !empty($ticketIdList)) {
    // для тикетов без истории CATEGORY_ID надо знать текущую CATEGORY_ID
    $currentCategoryById = [];

    $rowsCat = $dataClass::getList([
        'select' => ['ID', 'CATEGORY_ID'],
        'filter' => ['@ID' => $ticketIdList],
    ])->fetchAll();

    foreach ($rowsCat as $r) {
        $tid = (int)$r['ID'];
        $currentCategoryById[$tid] = (int)$r['CATEGORY_ID'];
    }
    unset($rowsCat);

    $filtered = [];
    foreach ($ticketIdList as $tid) {
        $catAtTouch = (int)($categoryAtFirstTouchByTicket[$tid] ?? ($currentCategoryById[$tid] ?? 0));
        if ($catAtTouch === $selectedPipelineId) $filtered[] = $tid;
    }

    $ticketIdList = $filtered;

    foreach ($arEventFirstTouches as $tid => $_) {
        if (!in_array((int)$tid, $ticketIdList, true)) unset($arEventFirstTouches[$tid]);
    }
}

// ---------------------------------------------------------------------
// 5.3 Список "Ответственных" для фильтра = кто сделал первую реакцию
//     (строим ДО применения фильтра assigned_id, чтобы список был полный)
// ---------------------------------------------------------------------
$firstTouchUserIds = [];
foreach ($arEventFirstTouches as $tid => $ev) {
    $uid = (int)($ev['EVENT_CREATED_BY_ID'] ?? 0);
    if ($uid > 0) $firstTouchUserIds[$uid] = true;
}

// ---------------------------------------------------------------------
// 5.4 Применяем фильтр "Ответственный" (assigned_id) по EVENT_CREATED_BY_ID
// ---------------------------------------------------------------------
if ($filterResponsibleId > 0 && !empty($ticketIdList)) {
    $filtered = [];
    foreach ($ticketIdList as $tid) {
        $uid = (int)($arEventFirstTouches[$tid]['EVENT_CREATED_BY_ID'] ?? 0);
        if ($uid === $filterResponsibleId) $filtered[] = $tid;
    }
    $ticketIdList = $filtered;

    foreach ($arEventFirstTouches as $tid => $_) {
        if (!in_array((int)$tid, $ticketIdList, true)) unset($arEventFirstTouches[$tid]);
    }
}

// ---------------------------------------------------------------------
// 6. Теперь тянем тикеты ТОЛЬКО по тем ID, у которых была реакция и прошли фильтры
// ---------------------------------------------------------------------
$arFilterAll = $arFilterBase;
$arFilterAll['@ID'] = !empty($ticketIdList) ? $ticketIdList : [-1];

// ---------------------------------------------------------------------
// 7. Префетчим пользователей (для фильтра и деталки первой реакции)
// ---------------------------------------------------------------------
$allUserIds = $firstTouchUserIds;

// (если выбран конкретный ответственный, пусть он точно будет подтянут)
if ($filterResponsibleId > 0) $allUserIds[$filterResponsibleId] = true;

$arUsers = [];
if (!empty($allUserIds)) {
    $userRows = UserTable::getList([
        'select' => ['ID', 'NAME', 'LAST_NAME', 'WORK_POSITION', 'WORK_DEPARTMENT'],
        'filter' => ['@ID' => array_keys($allUserIds)],
    ])->fetchAll();

    foreach ($userRows as $u) {
        $arUsers[(int)$u['ID']] = $u;
    }
}

// Список для выпадашки "Ответственный" (на самом деле: кто сделал первую реакцию)
$arAssignedUsers = [];
foreach (array_keys($firstTouchUserIds) as $uid) {
    if (isset($arUsers[$uid])) {
        $arAssignedUsers[$uid] = trim($arUsers[$uid]['NAME'] . ' ' . $arUsers[$uid]['LAST_NAME']);
    }
}
asort($arAssignedUsers);

// ---------------------------------------------------------------------
// 8. Тянем тикеты полно
// ---------------------------------------------------------------------
$elements = $dataClass::getList([
    'select' => [
        'ID',
        'TITLE',
        'STAGE_ID',
        'PREVIOUS_STAGE_ID',
        'ASSIGNED_BY_ID',
        'CREATED_TIME',
        'UF_CRM_6_CLOSED_DATE',
        'CATEGORY_ID', // текущая
        'UPDATED_TIME',
        'UF_CRM_6_1740582961',
    ],
    'filter' => $arFilterAll,
    'order'  => ['CREATED_TIME' => 'ASC'],
])->fetchAll();

// ---------------------------------------------------------------------
// 9. Подтягиваем мультиселект "Резюме" (UF_CRM_6_1740582961)
// ---------------------------------------------------------------------
$rsEnum = \CUserFieldEnum::GetList(
    ['SORT' => 'ASC', 'ID' => 'ASC'],
    ['USER_FIELD_ID' => 194]
);

$arMultiSelect = [];
while ($ar = $rsEnum->Fetch()) {
    $arMultiSelect[$ar['ID']] = $ar['VALUE'];
}

$arSelected = [];
if (is_array($filter['resume']) && !empty($filter['resume'])) {
    $arSelected = $filter['resume'];
}

// ---------------------------------------------------------------------
// 10. Обработка тикетов
// ---------------------------------------------------------------------
$arBuckets = [];
$arItems   = [];
$total     = 0;

foreach ($rows as $key => $title) {
    $arBuckets[$key] = [];
}

foreach ($elements as $row) {
    $ticketId = (int)$row['ID'];

    $objDateStart  = $row['CREATED_TIME'];
    $objDateClosed = $row['UF_CRM_6_CLOSED_DATE'];

    $tsStart = $objDateStart instanceof DateTime ? $objDateStart->getTimestamp() : 0;
    $tsEnd   = $objDateClosed instanceof DateTime ? $objDateClosed->getTimestamp() : 0;

    $DIF_SEC  = empty($tsEnd) || empty($tsStart) ? 0 : max(0, $tsEnd - $tsStart);
    $DIF_MIN  = $DIF_SEC / 60;
    $DIF_HOUR = $DIF_SEC / 3600;
    $DIF_DAYS = $DIF_SEC / 86400;

    // первая реакция
    $eventFirstTouch = $arEventFirstTouches[$ticketId] ?? null;
    if (!$eventFirstTouch || !($eventFirstTouch['EVENT_DATE_CREATE'] instanceof DateTime)) {
        continue;
    }

    $EVENT_DATE_CREATE = $eventFirstTouch['EVENT_DATE_CREATE'];
    $tsFirstTouch      = $EVENT_DATE_CREATE->getTimestamp();
    $FIRST_TOUCH_DIF_S = max(0, $tsFirstTouch - $tsStart);

    // резюме
    $resumeRaw   = $row['UF_CRM_6_1740582961'];
    $resumeValue = '';
    if ($resumeRaw) {
        if (is_array($resumeRaw)) {
            $resumeValues = [];
            foreach ($resumeRaw as $resumeId) {
                $resumeValues[] = $arMultiSelect[$resumeId] ?? $resumeId;
            }
            $resumeValue = implode(', ', $resumeValues);
        } else {
            $resumeValue = $arMultiSelect[$resumeRaw] ?? 'Не выбрано';
        }
    }

    // категория на момент первой реакции
    $category_id_current    = (int)$row['CATEGORY_ID'];
    $category_id_firstTouch = (int)($categoryAtFirstTouchByTicket[$ticketId] ?? $category_id_current);

    $item = [
        'ID'                      => $ticketId,
        'CATEGORY_ID'             => $category_id_current,
        'CATEGORY_ID_FIRST_TOUCH' => $category_id_firstTouch,
        'RESUME'                  => $resumeValue,
        'TITLE'                   => $row['TITLE'],
        'STAGE_ID'                => $row['STAGE_ID'],
        'PREVIOUS_STAGE_ID'       => $row['PREVIOUS_STAGE_ID'],
        'ASSIGNED_BY_ID'          => (int)$row['ASSIGNED_BY_ID'], // текущий ответственный тикета (для справки)
        'UF_CRM_6_CLOSED_DATE'    => $objDateClosed instanceof DateTime ? $objDateClosed->toString() : '',
        'CREATED_TIME'            => $objDateStart instanceof DateTime ? $objDateStart->toString() : '',
        'DIF_SEC'                 => $DIF_SEC,
        'DIF_MIN'                 => $DIF_MIN,
        'DIF_HOUR'                => $DIF_HOUR,
        'DIF_DAYS'                => $DIF_DAYS,
    ];

    // корзина по времени первой реакции
    $FIRST_TOUCH_DIF_H = $FIRST_TOUCH_DIF_S / 3600;
    $key = '>24H';

    if ($FIRST_TOUCH_DIF_H < 0.5) {
        $key = '<05H';
    } elseif ($FIRST_TOUCH_DIF_H < 1) {
        $key = '<1H';
    } elseif ($FIRST_TOUCH_DIF_H < 3) {
        $key = '<3H';
    } elseif ($FIRST_TOUCH_DIF_H < 5) {
        $key = '<5H';
    } elseif ($FIRST_TOUCH_DIF_H < 8) {
        $key = '<8H';
    } elseif ($FIRST_TOUCH_DIF_H < 12) {
        $key = '<12H';
    } elseif ($FIRST_TOUCH_DIF_H < 18) {
        $key = '<18H';
    } elseif ($FIRST_TOUCH_DIF_H < 24) {
        $key = '<24H';
    }

    $float_days = $rows[$key];
    $arBuckets[$key][] = $item;

    // показываем воронку НА МОМЕНТ реакции
    $category_id = $category_id_firstTouch;

    $category_name = 'Не относится';
    if ($category_id === 13) {
        $category_name = 'Контакт Центр';
    } elseif ($category_id === 14) {
        $category_name = 'B2B';
    } elseif ($category_id === 15) {
        $category_name = 'Logistic';
    }

    // кто сделал первую реакцию
    $FIRST_TOUCH_USER_ID = (int)($eventFirstTouch['EVENT_CREATED_BY_ID'] ?? 0);
    $FIRST_TOUCH_USER    = ($FIRST_TOUCH_USER_ID > 0 && isset($arUsers[$FIRST_TOUCH_USER_ID]))
        ? $arUsers[$FIRST_TOUCH_USER_ID]
        : ['NAME' => '', 'LAST_NAME' => '', 'WORK_DEPARTMENT' => '', 'WORK_POSITION' => ''];

    $arItems[$key][] = [
        'ID'                     => $ticketId,
        'RESUME'                 => $resumeValue,
        'FLOAT_DAYS'             => $float_days,

        'CATEGORY_ID_CURRENT'     => $category_id_current,
        'CATEGORY_ID_FIRST_TOUCH' => $category_id_firstTouch,
        'CATEGORY_NAME'           => $category_name,

        'CREATED_TIME'           => $objDateStart instanceof DateTime ? $objDateStart->toString() : '',
        'DIF_DAYS'               => round($DIF_DAYS, 1),

        'FIRST_TOUCH_DATE'       => $EVENT_DATE_CREATE->toString(),
        'FIRST_TOUCH_DIF'        => [
            'S' => $FIRST_TOUCH_DIF_S,
            'M' => round($FIRST_TOUCH_DIF_S / 60),
            'H' => round($FIRST_TOUCH_DIF_S / 3600, 1),
            'D' => round($FIRST_TOUCH_DIF_S / 86400, 1),
        ],
        'FIRST_TOUCH_USER' => [
            'ID'              => $FIRST_TOUCH_USER_ID,
            'NAME'            => $FIRST_TOUCH_USER['NAME'],
            'LAST_NAME'       => $FIRST_TOUCH_USER['LAST_NAME'],
            'FULL_NAME'       => trim($FIRST_TOUCH_USER['NAME'] . ' ' . $FIRST_TOUCH_USER['LAST_NAME']),
            'WORK_DEPARTMENT' => $FIRST_TOUCH_USER['WORK_DEPARTMENT'],
            'WORK_POSITION'   => $FIRST_TOUCH_USER['WORK_POSITION'],
        ],
    ];

    $total++;
}

// ---------------------------------------------------------------------
// 11. Сводка
// ---------------------------------------------------------------------
$dataSummary = [];

foreach ($rows as $key => $title) {
    $qty = !empty($arBuckets[$key]) ? count($arBuckets[$key]) : 0;

    $dataSummary[$key] = [
        'ROW_TITLE' => $title,
        'QTY'       => $qty,
        'PERCENT'   => empty($total) ? 0.00 : round(($qty / $total) * 100, 2),
    ];
}

$dataSummary['TOTAL']['ROW_TITLE'] = 'TOTAL';
$dataSummary['TOTAL']['QTY']       = $total;
$dataSummary['TOTAL']['PERCENT']   = '100%';

// ---------------------------------------------------------------------
// 12. Финальный $arResult
// ---------------------------------------------------------------------
$arResult = [
    'DATA' => $dataSummary,

    'FILTER' => [
        'DATE_FROM' => $dateFrom,
        'DATE_TO'   => $dateTo,
        'RESUME'    => [
            'ITEMS'          => $arMultiSelect,
            'SELECTED_ITEMS' => $arSelected,
        ],
    ],

    'FULL_DATA'      => $arBuckets,
    'ASSIGNED_USERS' => $arAssignedUsers, // кто сделал первую реакцию
    'REQUEST'        => $_REQUEST,
    'ITEMS'          => $arItems,
];

$this->IncludeComponentTemplate();
