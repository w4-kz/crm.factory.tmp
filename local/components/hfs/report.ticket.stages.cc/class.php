<?php
use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use Bitrix\Highloadblock\HighloadBlockTable;
use Bitrix\Crm\Service;

Loader::includeModule('crm');

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) die();

class CHfsReportTicketStagesCc extends CBitrixComponent
{
    private $_request;

    /** Заголовки (группы стадий) для таблицы: groupKey => title */
    private static array $stages = [];

    /** Карты стадий по воронкам */
    private static array $stages_cc = [];
    private static array $stages_b2b = [];
    private static array $stages_logistic = [];

    /** Группировки */
    private static array $stageIdToGroupKey = [];   // stageId => groupKey
    private static array $groupKeyToStageIds = [];  // groupKey => [stageIds]
    private static array $allStagesById = [];       // stageId => title (резерв)

    private static array $resumeEnumMap = [];

    /** Нормализация названий в ключи групп */
    private static array $titleKeyMap = [
        'Новый'        => 'NEW',
        'В работе'     => 'WORK',
        'On Hold'      => 'HOLD',
        'Передан в SD' => 'TO_SD',
        'Обработан'    => 'PROCESSED',
        'Закрыто'      => 'SUCCESS',
        'Отменен'      => 'FAIL',
        //'Передать тикет' => 'SUBMIT_TICKET', // если такая стадия нужна
    ];

    /** Фильтры */
    private static array $uf_crm_6_1740582961 = [];
    private static array $category_id = []; // пусто => все

    /** Глобальный кеш названий отделов */
    private static array $deptCache = [];

    public static function initializeStages(): void
    {
        // КЦ (13)
        self::$stages_cc = [
            'DT1050_13:NEW'         => 'Новый',
            'DT1050_13:PREPARATION' => 'В работе',
            'DT1050_13:CLIENT'      => 'On Hold',
            'DT1050_13:UC_BY4TU6'   => 'Передан в SD',
            'DT1050_13:UC_D1A3N5'   => 'Обработан',
            //'DT1050_13:UC_9LCQH0'   => 'Передать тикет', // для межвороночных переходов
            'DT1050_13:SUCCESS'     => 'Закрыто',
            'DT1050_13:FAIL'        => 'Отменен',
        ];

        // B2B (14)
        self::$stages_b2b = [
            'DT1050_14:NEW'         => 'Новый',
            'DT1050_14:PREPARATION' => 'В работе',
            'DT1050_14:CLIENT'      => 'On Hold',
            'DT1050_14:UC_GMR1Z8'   => 'Передан в SD',
            'DT1050_14:UC_2DXRU7'   => 'Обработан',
            //'DT1050_14:UC_VD8HPR'   => 'Передать тикет',
            'DT1050_14:SUCCESS'     => 'Закрыто',
            'DT1050_14:FAIL'        => 'Отменен',
        ];

        // Logistic (15)
        self::$stages_logistic = [
            'DT1050_15:NEW'         => 'Новый',
            'DT1050_15:PREPARATION' => 'В работе',
            'DT1050_15:CLIENT'      => 'On Hold',
            'DT1050_15:UC_WSNV50'   => 'Передан в SD',
            'DT1050_15:UC_P57S0B'   => 'Обработан',
            //'DT1050_15:UC_S83GYX'   => 'Передать тикет',
            'DT1050_15:SUCCESS'     => 'Закрыто',
            'DT1050_15:FAIL'        => 'Отменен',
        ];
    }

    /** Объединяем одинаковые стадии разных воронок в одну колонку */
    private function buildStageGrouping(?int $categoryId): void
    {
        $maps = [];
        if ($categoryId === 13) { $maps[] = self::$stages_cc; }
        elseif ($categoryId === 14) { $maps[] = self::$stages_b2b; }
        elseif ($categoryId === 15) { $maps[] = self::$stages_logistic; }
        else { $maps = [self::$stages_cc, self::$stages_b2b, self::$stages_logistic]; }

        $groups = []; // groupKey => ['title'=>..., 'ids'=>[]]
        foreach ($maps as $map) {
            foreach ($map as $stageId => $title) {
                $key = self::$titleKeyMap[$title] ?? preg_replace('~\W+~', '_', mb_strtoupper($title));
                if (!isset($groups[$key])) {
                    $groups[$key] = ['title' => $title, 'ids' => []];
                }
                $groups[$key]['ids'][] = $stageId;
                self::$stageIdToGroupKey[$stageId] = $key;
            }
        }

        // Порядок колонок
        $order = ['NEW','WORK','HOLD','TO_SD','PROCESSED','SUCCESS','FAIL'];
        $headers = [];
        foreach ($order as $k) {
            if (isset($groups[$k])) { $headers[$k] = $groups[$k]['title']; }
        }
        foreach ($groups as $k => $g) {
            if (!isset($headers[$k])) { $headers[$k] = $g['title']; }
        }

        self::$stages = $headers; // groupKey => title
        self::$groupKeyToStageIds = array_map(fn($g) => $g['ids'], $groups);
    }

    /** Надёжный резолвер groupKey по stageId (прямая карта → по названию) */
    private static function groupKeyByStageId(string $stageId): ?string
    {
        if (isset(self::$stageIdToGroupKey[$stageId])) {
            return self::$stageIdToGroupKey[$stageId];
        }
        $title = self::$allStagesById[$stageId] ?? null;
        if ($title && isset(self::$titleKeyMap[$title])) {
            return self::$titleKeyMap[$title];
        }
        return null;
    }

    private function _checkModules() {
        if (!Loader::includeModule('crm')) {
            throw new \Exception('CRM module not found');
        }
        if (!Loader::includeModule('iblock')) {
            throw new \Exception('Iblock module not found');
        }
        if (!Loader::includeModule('intranet')) {
            throw new \Exception('Intranet module not found');
        }
        return true;
    }

    public function onPrepareComponentParams($arParams) {
        $currentDate = new \Bitrix\Main\Type\DateTime();

        $arParams['DATE_FROM'] = isset($arParams['DATE_FROM']) && !empty($arParams['DATE_FROM'])
            ? trim($arParams['DATE_FROM'])
            : $currentDate->format('d.m.Y');

        $arParams['DATE_TO'] = isset($arParams['DATE_TO']) && !empty($arParams['DATE_TO'])
            ? trim($arParams['DATE_TO'])
            : $currentDate->format('d.m.Y');

        if ($arParams['DATE_FROM'] && !\Bitrix\Main\Type\DateTime::isCorrect($arParams['DATE_FROM'])) {
            $arParams['DATE_FROM'] = $currentDate->format('d.m.Y');
        }
        if ($arParams['DATE_TO'] && !\Bitrix\Main\Type\DateTime::isCorrect($arParams['DATE_TO'])) {
            $arParams['DATE_TO'] = $currentDate->format('d.m.Y');
        }

        return $arParams;
    }

    public function executeComponent() {
        $this->_checkModules();
        $this->_request = Application::getInstance()->getContext()->getRequest();

        $filter = $this->_request;

        // Резюме [UF_CRM_6_1740582961]
        if (is_array($filter['resume']) && !empty($filter['resume'])) {
            self::$uf_crm_6_1740582961 = $filter['resume'];
        }

        // pipeline_id — выбор воронки
        $catId = (int)$filter['pipeline_id'];
        if (isset($filter['pipeline_id']) && in_array($catId, $this->arParams['CATEGORY_ID'])) {
            self::$category_id = [$catId];
        } else {
            self::$category_id = []; // все воронки
        }

        self::initializeStages();
        self::$allStagesById = array_merge(self::$stages_cc, self::$stages_b2b, self::$stages_logistic);

        $selectedCatId = !empty(self::$category_id) ? (int)self::$category_id[0] : null;
        $this->buildStageGrouping($selectedCatId);

        $this->arResult['REPORT']         = $this->getElements();
        $this->arResult['STAGES']         = self::$stages;             // groupKey => title
        $this->arResult['STAGE_GROUPS']   = self::$groupKeyToStageIds; // groupKey => [stageIds]
        $this->arResult['STAGES_BY_ID']   = self::$allStagesById;      // stageId => title
        $this->arResult['FILTER']         = $this->getFilter();

        $this->includeComponentTemplate();
    }

    /** Вернёт карту enumId => VALUE для UF_CRM_6_1740582961 (USER_FIELD_ID = 194) */
    private static function getResumeEnumMap(): array
    {
        if (!empty(self::$resumeEnumMap)) {
            return self::$resumeEnumMap;
        }
        $rs = \CUserFieldEnum::GetList(
            ['SORT' => 'ASC', 'ID' => 'ASC'],
            ['USER_FIELD_ID' => 194]
        );
        $map = [];
        while ($ar = $rs->Fetch()) {
            $map[(string)$ar['ID']] = (string)$ar['VALUE'];
        }
        return self::$resumeEnumMap = $map;
    }


    /** Основные данные для отчёта */
    public function getElements(): array
    {
        $stages = self::$stages; // groupKey => title

        // Заготовка счётчиков по группам
        $stagesQty = [];
        foreach ($stages as $groupKey => $title) {
            $stagesQty[$groupKey] = ['TITLE' => $title, 'QTY' => 0];
        }

        $arItem = $this->getTickets();

        if (empty($arItem)) {
            return [];
        }

        // HL-block: History Log
        if (!$hlId = \Hfs\History\Log::getHlId()) {
            die('$hlId is empty');
        }

        $hlBlock = HighloadBlockTable::getById($hlId)->fetch();
        $entity = HighloadBlockTable::compileEntity($hlBlock);
        $entity_data_class = $entity->getDataClass();

        $itemIDs = array_column($arItem, 'ID');

        $filter = [
            '=UF_ENTITY_TYPE'  => 'TICKET',
            '=UF_ENTITY_ID'    => $itemIDs,
            '=UF_ENTITY_FIELD' => 'STAGE_ID',
        ];

        $changedIds = [];

        $res = $entity_data_class::getList([
            'select' => [
                'ID',
                'UF_ENTITY_ID',
                'UF_DATE_FROM',
                'UF_DATE_TO',
                'UF_VALUE_FROM',
                'UF_VALUE_TO',
                'UF_CHANGED_BY_ID'
            ],
            'filter' => $filter,
            'order'  => ['UF_ENTITY_ID' => 'ASC', 'UF_DATE_FROM' => 'ASC'],
        ]);

        $arLogByItem = [];
        while ($log = $res->fetch()) {
            if (!empty($log['UF_CHANGED_BY_ID'])) {
                $changedIds[(int)$log['UF_CHANGED_BY_ID']] = true; // ⬅️ копим id
            }
            $arLogByItem[$log['UF_ENTITY_ID']][] = $log;
        }

        // Подтянем данные о пользователях, которые меняли стадии
        $changedUsers = [];
        if (!empty($changedIds)) {
            $rsUsers = \CUser::GetList(
                $by = 'id',
                $order = 'asc',
                ['ID' => implode('|', array_keys($changedIds))],
                [
                    'FIELDS' => ['ID','NAME','LAST_NAME'],
                    'SELECT' => ['UF_DEPARTMENT'],
                ]
            );
            while ($u = $rsUsers->Fetch()) {
                $u['DEPT_NAME'] = self::resolveDeptNames($u['UF_DEPARTMENT']);
                $changedUsers[(int)$u['ID']] = $u;
            }
        }

        $objCurrentDateTime = new \Bitrix\Main\Type\DateTime();
        $currentTs = $objCurrentDateTime->getTimestamp();

        foreach ($arLogByItem as $dealId => &$arLog) {
            foreach ($arLog as &$log) {
                $tsFrom = $log['UF_DATE_FROM']->getTimestamp();
                $tsTo = $log['UF_DATE_TO'] ? $log['UF_DATE_TO']->getTimestamp() : $currentTs;
                $log['tsFrom'] = $tsFrom;
                $log['tsTo'] = $tsTo;
                $log['tsDiff'] = max(0, $tsTo - $tsFrom);

                // ⬇️ Исполнитель из UF_CHANGED_BY_ID
                $uid = (int)$log['UF_CHANGED_BY_ID'];
                $log['CHANGED_BY_ID'] = $uid;
                if ($uid && isset($changedUsers[$uid])) {
                    $u = $changedUsers[$uid];
                    $log['CHANGED_BY_NAME']      = $u['NAME'];
                    $log['CHANGED_BY_LAST_NAME'] = $u['LAST_NAME'];
                    $log['CHANGED_BY_DEPT']      = $u['DEPT_NAME'];
                } else {
                    $log['CHANGED_BY_NAME'] = $log['CHANGED_BY_LAST_NAME'] = $log['CHANGED_BY_DEPT'] = '';
                }
                unset($log['UF_DATE_FROM'], $log['UF_DATE_TO']); // Освобождаем память от объектов DateTime
            }
        }
        unset($arLog);

        // Формируем пользователей и их тикеты
        $arResult = [];
        foreach ($arItem as $deal) {
            $dealId = $deal['ID'];
            $userId = $deal['ASSIGNED_BY_ID'];

            // Добавляем только если есть история стадий
            if (empty($arLogByItem[$dealId])) {
                continue;
            }

            if (!isset($arResult['USER_' . $userId])) {
                $arResult['USER_' . $userId] = [
                    'USER_ID'   => $userId,
                    'USER_NAME' => $deal['ASSIGNED_BY_NAME'] . ' ' . $deal['ASSIGNED_BY_LAST_NAME'],
                    'DEAL_QTY'  => 0,
                    'BY_STAGES' => $stagesQty,
                    'DEALS'     => [],
                ];
            }

            $deal['HISTORY_BY_STAGE'] = $arLogByItem[$dealId];
            $arResult['USER_' . $userId]['DEAL_QTY']++;
            $arResult['USER_' . $userId]['DEALS'][] = $deal;
        }

        unset($arLogByItem, $arItem); // Освобождаем память

        // Подсчёт количества по группам стадий — по АКТУАЛЬНОЙ стадии из истории (последняя запись)
        foreach ($arResult as &$userData) {
            foreach ($userData['DEALS'] as $deal) {
                $logs = $deal['HISTORY_BY_STAGE'] ?? [];
                if (empty($logs)) { continue; }
                $last = end($logs);
                if (!$last || empty($last['UF_VALUE_FROM'])) { continue; }

                $stageId  = (string)$last['UF_VALUE_FROM'];
                $groupKey = self::groupKeyByStageId($stageId);

                if ($groupKey && isset($userData['BY_STAGES'][$groupKey])) {
                    $userData['BY_STAGES'][$groupKey]['QTY']++;
                }
            }
        }
        unset($userData);

        return $arResult;
    }

    private static function resolveDeptNames($val): string
    {
        if (empty($val)) return '';
        $ids = is_array($val) ? $val : [$val];
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) return '';

        $names = [];
        $missing = [];
        foreach ($ids as $d) {
            if (isset(self::$deptCache[$d])) {
                $names[$d] = self::$deptCache[$d];
            } else {
                $missing[] = $d;
            }
        }

        if ($missing) {
            $ib = (int)\Bitrix\Main\Config\Option::get('intranet', 'iblock_structure', 0);
            if ($ib > 0) {
                $rs = \Bitrix\Iblock\SectionTable::getList([
                    'select' => ['ID','NAME'],
                    'filter' => ['=IBLOCK_ID'=>$ib, '=ID'=>$missing],
                ]);
                while ($r = $rs->fetch()) {
                    self::$deptCache[(int)$r['ID']] = $r['NAME'];
                    $names[(int)$r['ID']] = $r['NAME'];
                }
                $missing = array_values(array_diff($missing, array_keys($names)));
            }

            if ($missing && class_exists('\CIntranetUtils') && method_exists('\CIntranetUtils','GetDepartmentName')) {
                foreach ($missing as $d) {
                    $n = \CIntranetUtils::GetDepartmentName($d);
                    if ($n) {
                        self::$deptCache[$d] = $n;
                        $names[$d] = $n;
                    }
                }
                $missing = array_values(array_diff($missing, array_keys($names)));
            }

            foreach ($missing as $d) {
                self::$deptCache[$d] = 'Отдел #'.$d;
                $names[$d] = 'Отдел #'.$d;
            }
        }

        $out = [];
        foreach ($ids as $d) { $out[] = $names[$d]; }
        return implode(', ', $out);
    }

    /** Получение тикетов */
    private function getTickets(): array
    {
        $container = Service\Container::getInstance();
        $factory   = $container->getFactory(1050);

        $currentDate = new \Bitrix\Main\Type\DateTime();

        $dateFrom = !empty($this->arParams['DATE_FROM'])
            ? $this->arParams['DATE_FROM'] . ' 00:00:00'
            : $currentDate->format("d.m.Y") . ' 00:00:00';
        $dateTo = !empty($this->arParams['DATE_TO'])
            ? $this->arParams['DATE_TO'] . ' 23:59:59'
            : $currentDate->format("d.m.Y") . ' 23:59:59';

        $filter = [
            '>CREATED_TIME'  => $dateFrom,
            '<CREATED_TIME'  => $dateTo,
        ];

        if (is_array(self::$uf_crm_6_1740582961) && !empty(self::$uf_crm_6_1740582961)) {
            $filter['=UF_CRM_6_1740582961'] = self::$uf_crm_6_1740582961;
        }
        if (is_array(self::$category_id) && !empty(self::$category_id)) {
            $filter['CATEGORY_ID'] = self::$category_id;
        }

        $elements = $factory->getItemsFilteredByPermissions([
            'filter' => $filter,
            'select' => [
                'ID', 'TITLE', 'CREATED_TIME', 'STAGE_ID', 'CATEGORY_ID', 'ASSIGNED_BY_ID', 'UF_CRM_6_1740582961'
            ],
            'order'  => ['CREATED_TIME' => 'ASC']
        ]);

        // Карта enumId => VALUE для поля резюме
        $resumeMap = self::getResumeEnumMap();

        $arResult = [];
        $userAssigned = [];
        $assignedIds = [];

        foreach ($elements as $element) {
            $userId = $element->getAssignedById();
            $assignedIds[$userId] = true;
        }

        if (!empty($assignedIds)) {
            $rsUsers = \CUser::GetList(
                $by = 'id',
                $order = 'asc',
                ['ID' => implode('|', array_keys($assignedIds))],
                [
                    'FIELDS' => ['ID','NAME','LAST_NAME'],
                    'SELECT' => ['UF_DEPARTMENT'],
                ]
            );
            while ($u = $rsUsers->Fetch()) {
                $u['DEPT_NAME'] = self::resolveDeptNames($u['UF_DEPARTMENT']);
                $userAssigned[(int)$u['ID']] = $u;
            }
        }

        foreach ($elements as $element) {
            $userId = $element->getAssignedById();
            $u = $userAssigned[$userId] ?? ['NAME' => '', 'LAST_NAME' => '', 'DEPT_NAME' => ''];

            // Резюме из UF_CRM_6_1740582961 (enum, может быть множественным)
            $resumeRaw = $element->get('UF_CRM_6_1740582961');
            $resumeIds = is_array($resumeRaw)
                ? array_values(array_filter($resumeRaw, fn($v) => $v !== null && $v !== ''))
                : (($resumeRaw !== null && $resumeRaw !== '') ? [(string)$resumeRaw] : []);

            $resumeText = '';
            if ($resumeIds) {
                $names = [];
                foreach ($resumeIds as $rid) {
                    $rid = (string)$rid;
                    $names[] = $resumeMap[$rid] ?? $rid;
                }
                $resumeText = implode(', ', $names);
            }

            $arResult[] = [
                'ID'                     => $element->getId(),
                'TITLE'                  => $element->getTitle(),
                'RESUME'                 => $resumeText,
                'DATE_CREATE'            => is_object($element->getCreatedTime()) ? $element->getCreatedTime()->format('d.m.Y H:i:s') : '',
                'STAGE_ID'               => $element->getStageId(),
                'CATEGORY_ID'            => (int)$element->getCategoryId(),
                'ASSIGNED_BY_ID'         => $userId,
                'ASSIGNED_BY_NAME'       => $u['NAME'],
                'ASSIGNED_BY_LAST_NAME'  => $u['LAST_NAME'],
                'ASSIGNED_BY_DEPT'       => $u['DEPT_NAME'],
            ];
        }
        return $arResult;
    }

    /** Фильтры */
    public function getFilter(): array
    {
        // RESUME мульти-справочник
        $rs = \CUserFieldEnum::GetList(
            ['SORT' => 'ASC', 'ID' => 'ASC'],
            ['USER_FIELD_ID' => 194]
        );

        $arMultiSelect = [];
        $arSelected = [];
        if (is_array(self::$uf_crm_6_1740582961) && !empty(self::$uf_crm_6_1740582961)) {
            $arSelected = self::$uf_crm_6_1740582961;
        }

        while ($ar = $rs->Fetch()){
            $arMultiSelect[$ar['ID']] = $ar['VALUE'];
        }

        $currentDate = new \Bitrix\Main\Type\DateTime();

        $dateFrom = !empty($this->arParams['DATE_FROM'])
            ? $this->arParams['DATE_FROM'] . ' 00:00:00'
            : $currentDate->format("d.m.Y") . ' 00:00:00';
        $dateTo = !empty($this->arParams['DATE_TO'])
            ? $this->arParams['DATE_TO'] . ' 23:59:59'
            : $currentDate->format("d.m.Y") . ' 23:59:59';

        return [
            'DATE_FROM' => $dateFrom,
            'DATE_TO'   => $dateTo,
            'RESUME'    => [
                'ITEMS'          => $arMultiSelect,
                'SELECTED_ITEMS' => $arSelected,
            ],
        ];
    }
}