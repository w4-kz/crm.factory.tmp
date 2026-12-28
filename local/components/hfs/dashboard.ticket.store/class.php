<?php

use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use Bitrix\Main\Type\DateTime;
use Bitrix\Main\UserTable;
use Bitrix\Crm\Service\Container;
use Bitrix\Main\UI\PageNavigation;
use Bitrix\Main\GroupTable;
use Bitrix\Main\Grid\Options as GridOptions;
use Bitrix\Main\ORM\Fields\ExpressionField;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

Loader::includeModule('crm');
Loader::includeModule('main');

class CHfsDashboardTicketStore extends CBitrixComponent
{
    protected const ENTITY_TYPE_ID    = 1050;
    protected const UF_STORE_FIELD    = 'UF_CRM_6_1740585308';
    protected const EMPTY_STORE_LABEL = '(Без магазина)';
    protected const STORE_COUNT_LIMIT = 20000;
    protected const STATS_LIMIT       = 50000;
    protected const GRID_PAGE_SIZE_DEFAULT = 50;

    protected const CATEGORY_CODES = [
        13 => 'Тикеты-КЦ',
        14 => 'Тикеты-B2B',
        15 => 'Тикеты-Logistic',
        16 => 'Тикеты-Бухгалтерия',
        17 => 'Тикеты-Юристы',
        18 => 'Тикеты-Маркетинг',
    ];

    protected const GROUP_CODES = [
        'EMPLOYEES_TICKET_CC',
        'EMPLOYEES_TICKET_B2B',
        'EMPLOYEES_TICKET_LOGISTIC',
        'EMPLOYEES_TICKET_ACCOUNTING',
        'EMPLOYEES_TICKET_LAWYERS',
        'EMPLOYEES_TICKET_MARKETING',
    ];

    /** @var \Bitrix\Main\HttpRequest */
    protected $request;

    protected string  $F_CREATED_TIME = 'CREATED_TIME';
    protected ?string $F_ASSIGNED_BY  = null;
    protected ?string $F_CREATED_BY   = null;
    protected ?string $F_STAGE_ID     = null;


    protected function checkModules(): void
    {
        foreach (['crm', 'main'] as $module) {
            if (!Loader::includeModule($module)) {
                throw new \RuntimeException("Module '{$module}' is not installed");
            }
        }
    }

    protected function initOrmFieldNames(): void
    {
        $factory = Container::getInstance()->getFactory(self::ENTITY_TYPE_ID);
        if (!$factory) {
            return;
        }

        $entity = $factory->getDataClass()::getEntity();

        $this->F_CREATED_TIME = $this->resolveField($entity, ['CREATED_TIME', 'DATE_CREATE']) ?? 'CREATED_TIME';
        $this->F_ASSIGNED_BY  = $this->resolveField($entity, ['ASSIGNED_BY_ID', 'ASSIGNED_BY']);
        $this->F_CREATED_BY   = $this->resolveField($entity, ['CREATED_BY_ID', 'CREATED_BY']);
        $this->F_STAGE_ID     = $this->resolveField($entity, ['STAGE_ID']);
    }

    /**
     * Return the first field that exists in the entity, or null.
     */
    private function resolveField($entity, array $candidates): ?string
    {
        foreach ($candidates as $name) {
            if ($entity->hasField($name)) {
                return $name;
            }
        }
        return null;
    }

    protected function getCategoryItems(): array
    {
        return self::CATEGORY_CODES;
    }

    protected function getGroupIdByCode(string $code): ?int
    {
        $row = GroupTable::getRow([
            'select' => ['ID'],
            'filter' => ['=STRING_ID' => $code],
        ]);
        return $row ? (int)$row['ID'] : null;
    }

    /**
     * Users who belong to ticket-related groups.
     *
     * @return array<int, string> userId => display name
     */
    protected function getResponsiblesFromGroups(): array
    {
        $groupIds = array_values(array_unique(array_filter(
            array_map([$this, 'getGroupIdByCode'], self::GROUP_CODES)
        )));

        if (empty($groupIds)) {
            return [];
        }

        $by    = 'last_name';
        $order = 'asc';
        $rs    = \CUser::GetList($by, $order,
            ['ACTIVE' => 'Y', 'GROUPS_ID' => $groupIds],
            ['FIELDS' => ['ID', 'NAME', 'LAST_NAME']]
        );

        $result = [];
        while ($u = $rs->Fetch()) {
            $fio = trim(($u['NAME'] ?? '') . ' ' . ($u['LAST_NAME'] ?? ''));
            $result[(int)$u['ID']] = $fio !== '' ? $fio : 'Пользователь #' . (int)$u['ID'];
        }

        asort($result, SORT_LOCALE_STRING);
        return $result;
    }

    protected function buildFilterState(): array
    {
        $now = new DateTime();

        $dateFromUi = trim((string)$this->request->get('date_from')) ?: $now->format('d.m.Y');
        $dateToUi   = trim((string)$this->request->get('date_to'))   ?: $now->format('d.m.Y');

        $fromObj = $this->parseDate($dateFromUi . ' 00:00:00', new DateTime());
        $toObj   = $this->parseDate($dateToUi   . ' 23:59:59', clone $fromObj);

        // swap if inverted
        if ($toObj->getTimestamp() < $fromObj->getTimestamp()) {
            $toObj = clone $fromObj;
            $toObj->setTime(23, 59, 59);
        }

        return [
            'DATE_FROM_UI'   => $dateFromUi,
            'DATE_TO_UI'     => $dateToUi,
            'FROM_OBJ'       => $fromObj,
            'TO_OBJ'         => $toObj,
            'CATEGORY_ID'    => (int)$this->request->get('category_id'),
            'STAGE_ID'       => trim((string)$this->request->get('stage_id')),
            'RESPONSIBLE'    => (int)$this->request->get('responsible'),
            'CREATED_BY'     => (int)$this->request->get('created_by'),
            'STORE_SEARCH'   => trim((string)$this->request->get('store_search')),
            'STORE_SELECTED' => trim((string)$this->request->get('store_selected')),
        ];
    }

    private function parseDate(string $value, DateTime $fallback): DateTime
    {
        try {
            return new DateTime($value, 'd.m.Y H:i:s');
        } catch (\Throwable $e) {
            return $fallback;
        }
    }

    protected function buildBaseCrmFilter(array $fs): array
    {
        $filter = [
            '>=' . $this->F_CREATED_TIME => $fs['FROM_OBJ'],
            '<=' . $this->F_CREATED_TIME => $fs['TO_OBJ'],
        ];

        if ($fs['CATEGORY_ID'] > 0) {
            $filter['=CATEGORY_ID'] = $fs['CATEGORY_ID'];
        }

        if ($fs['STAGE_ID'] !== '' && $this->F_STAGE_ID) {

            $selectedStageId   = $fs['STAGE_ID'];
            $selectedStageName = $this->getAllStageNames()[$selectedStageId] ?? $selectedStageId;

            $allStageIds = [];
            foreach ($this->getAllStageNames() as $sid => $sname) {
                // Если воронка выбрана — берём только стадии этой воронки
                if ($fs['CATEGORY_ID'] > 0) {
                    $prefix = 'DT1050_' . $fs['CATEGORY_ID'] . ':';
                    if (!str_starts_with($sid, $prefix)) {
                        continue;
                    }
                }
                if ($sname === $selectedStageName) {
                    $allStageIds[] = $sid;
                }
            }

            if (count($allStageIds) === 1) {
                $filter['=' . $this->F_STAGE_ID] = $allStageIds[0];
            } elseif (count($allStageIds) > 1) {
                $filter['@' . $this->F_STAGE_ID] = $allStageIds;
            } else {
                $filter['=' . $this->F_STAGE_ID] = $selectedStageId;
            }
        }

        if ($fs['RESPONSIBLE'] > 0 && $this->F_ASSIGNED_BY) {
            $filter['=' . $this->F_ASSIGNED_BY] = $fs['RESPONSIBLE'];
        }

        if ($fs['CREATED_BY'] > 0 && $this->F_CREATED_BY) {
            $filter['=' . $this->F_CREATED_BY] = $fs['CREATED_BY'];
        }

        return $filter;
    }

    /**
     * Полная карта stage_id => название для всех категорий.
     */
    protected function getAllStageNames(): array
    {
        return [
            // CC (13)
            'DT1050_13:NEW'         => 'Новый',
            'DT1050_13:PREPARATION' => 'В работе',
            'DT1050_13:UC_BY4TU6'   => 'Передан в SD',
            'DT1050_13:UC_D1A3N5'   => 'Обработан',
            'DT1050_13:SUCCESS'     => 'Успешно завершён',
            'DT1050_13:FAIL'        => 'Отменён',

            // B2B (14)
            'DT1050_14:NEW'         => 'Новый',
            'DT1050_14:PREPARATION' => 'В работе',
            'DT1050_14:UC_GMR1Z8'   => 'Передан в SD',
            'DT1050_14:UC_2DXRU7'   => 'Обработан',
            'DT1050_14:SUCCESS'     => 'Успешно завершён',
            'DT1050_14:FAIL'        => 'Отменён',

            // Logistic (15)
            'DT1050_15:NEW'         => 'Новый',
            'DT1050_15:PREPARATION' => 'В работе',
            'DT1050_15:UC_WSNV50'   => 'Передан в SD',
            'DT1050_15:UC_P57S0B'   => 'Обработан',
            'DT1050_15:SUCCESS'     => 'Успешно завершён',
            'DT1050_15:FAIL'        => 'Отменён',

            // Бухгалтерия (16)
            'DT1050_16:NEW'         => 'Новый',
            'DT1050_16:PREPARATION' => 'В работе',
            'DT1050_16:UC_07GRQF'   => 'Обработан',
            'DT1050_16:SUCCESS'     => 'Успешно завершён',
            'DT1050_16:FAIL'        => 'Отменён',

            // Юристы (17)
            'DT1050_17:NEW'         => 'Новый',
            'DT1050_17:PREPARATION' => 'В работе',
            'DT1050_17:UC_YHDYE6'   => 'Обработан',
            'DT1050_17:SUCCESS'     => 'Успешно завершён',
            'DT1050_17:FAIL'        => 'Отменён',

            // Маркетинг (18)
            'DT1050_18:NEW'         => 'Новый',
            'DT1050_18:PREPARATION' => 'В работе',
            'DT1050_18:UC_UQSGF5'   => 'Обработан',
            'DT1050_18:SUCCESS'     => 'Успешно завершён',
            'DT1050_18:FAIL'        => 'Отменён',
        ];
    }

    protected function loadStageItemsForCategory(int $categoryId): array
    {
        if ($categoryId <= 0 || !$this->F_STAGE_ID) {
            return [];
        }
        $prefix = 'DT1050_' . $categoryId . ':';
        $result = [];
        foreach ($this->getAllStageNames() as $stageId => $name) {
            if (str_starts_with($stageId, $prefix)) {
                $result[$stageId] = $name;
            }
        }
        return $result;
    }

    /**
     * Карта stage_id => name для набора категорий.
     * Если категории не указаны — возвращает всю карту.
     */
    protected function loadStageNamesForCategories(array $categoryIds): array
    {
        if (!$this->F_STAGE_ID) {
            return [];
        }
        $all = $this->getAllStageNames();

        $categoryIds = array_values(array_unique(array_filter(array_map('intval', $categoryIds))));
        if (empty($categoryIds)) {
            return $all;
        }

        $prefixes = array_map(static fn(int $cid) => 'DT1050_' . $cid . ':', $categoryIds);
        $map = [];
        foreach ($all as $stageId => $name) {
            foreach ($prefixes as $pfx) {
                if (str_starts_with($stageId, $pfx)) {
                    $map[$stageId] = $name;
                    break;
                }
            }
        }
        return $map;
    }

    protected static function formatStoreValue($v): string
    {
        if (is_array($v)) {
            $v = implode(', ', array_filter(array_map('trim', $v), static fn($x) => $x !== ''));
        }
        $v = trim((string)$v);
        return $v !== '' ? $v : self::EMPTY_STORE_LABEL;
    }

    /**
     * SUCCESS = Успешно завершён, FAIL = Отменён.
     */
    private const CLOSED_STAGE_SUFFIXES = [':SUCCESS', ':FAIL'];

    /**
     * Тикет считается закрытым, если его STAGE_ID заканчивается на
     * :SUCCESS или :FAIL.
     */
    protected function isItemClosed($item): bool
    {
        if ($this->F_STAGE_ID) {
            try {
                $stageId = (string)$item->get($this->F_STAGE_ID);
                if ($stageId !== '') {
                    return $this->isClosedStage($stageId);
                }
            } catch (\Throwable $e) {}
        }

        return false;
    }

    /**
     * 'DT1050_13:SUCCESS' → true,  'DT1050_13:NEW' → false
     */
    protected function isClosedStage(string $stageId): bool
    {
        foreach (self::CLOSED_STAGE_SUFFIXES as $suffix) {
            if (str_ends_with($stageId, $suffix)) {
                return true;
            }
        }
        return false;
    }

    private function applyEmptyStoreFilter(array &$filter): void
    {
        $filter[] = [
            'LOGIC' => 'OR',
            ['=' . self::UF_STORE_FIELD => false],
            ['=' . self::UF_STORE_FIELD => ''],
            ['=' . self::UF_STORE_FIELD => null],
        ];
    }

    /**
     * Применяет фильтр по магазину.
     *
     * $storeRawValues содержит ВСЕ сырые значения поля, которые
     * loadStoreCounters нормализовал в одно имя магазина.
     * Пример: ['TopShop', 'TopShop ', ' TopShop'] — всё это один магазин.
     *
     * Если список пустой → фильтруем по пустым значениям (тикеты без магазина).
     * Иначе → IN-фильтр (@) чтобы не потерять тикеты с разным написанием.
     */
    private function applyStoreFilter(array &$filter, array $storeRawValues): void
    {
        if (empty($storeRawValues)) {
            // Нет сырых значений — значит это "(Без магазина)"
            $this->applyEmptyStoreFilter($filter);
            return;
        }

        if (count($storeRawValues) === 1) {
            // Одно значение — точное совпадение
            $filter['=' . self::UF_STORE_FIELD] = $storeRawValues[0];
        } else {
            // Несколько вариантов написания — IN-фильтр
            $filter['@' . self::UF_STORE_FIELD] = $storeRawValues;
        }
    }

    /**
     * Safely get item count, falling back to zero on failure.
     */
    private function getItemsCount($factory, array $filter): int
    {
        $dataClass = $factory->getDataClass();
        return (int)$dataClass::getCount($filter);
    }

    /**
     * Fetch users by IDs in one query.
     *
     * @param int[] $ids
     * @return array<int, array>
     */
    private function fetchUsers(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }
        $users = [];
        $res   = UserTable::getList([
            'select' => ['ID', 'NAME', 'LAST_NAME', 'SECOND_NAME', 'LOGIN'],
            'filter' => ['@ID' => $ids],
        ]);
        while ($u = $res->fetch()) {
            $users[(int)$u['ID']] = $u;
        }
        return $users;
    }

    // ----------------------------------------------------------------
    // Store counters (left panel)
    // ----------------------------------------------------------------

    protected function loadStoreCounters(array $fs): array
    {
        $factory = Container::getInstance()->getFactory(self::ENTITY_TYPE_ID);
        if (!$factory) {
            return ['STORES' => [], 'STORE_RAW_VALUES' => [], 'TRUNCATED' => false];
        }

        $filter = $this->buildBaseCrmFilter($fs);

        if ($fs['STORE_SEARCH'] !== '') {
            $filter['%' . self::UF_STORE_FIELD] = $fs['STORE_SEARCH'];
        }

        $dataClass = $factory->getDataClass();

        $res = $dataClass::getList([
            'select'  => [self::UF_STORE_FIELD, 'CNT'],
            'runtime' => [
                new ExpressionField('CNT', 'COUNT(*)'),
            ],
            'filter' => $filter,
            'group'  => [self::UF_STORE_FIELD],
            'order'  => ['CNT' => 'DESC'],
        ]);

        // нормализованное имя => ['COUNT' => int, 'RAW' => string[]]
        $map = [];
        while ($row = $res->fetch()) {
            $raw   = $row[self::UF_STORE_FIELD];
            $cnt   = (int)$row['CNT'];
            $store = self::formatStoreValue($raw);

            // Не показывать "(Без магазина)"
            if ($store === self::EMPTY_STORE_LABEL) continue;

            if (!isset($map[$store])) {
                $map[$store] = ['COUNT' => 0, 'RAW' => []];
            }
            $map[$store]['COUNT'] += $cnt;

            $rawStr = is_array($raw) ? implode(',', $raw) : (string)$raw;
            if ($rawStr !== '' && !in_array($rawStr, $map[$store]['RAW'], true)) {
                $map[$store]['RAW'][] = $rawStr;
            }
        }

        uksort($map, static function (string $a, string $b) use ($map): int {
            return $map[$b]['COUNT'] <=> $map[$a]['COUNT'] ?: strcmp($a, $b);
        });

        $stores = [];
        $storeRawValues = [];
        foreach ($map as $name => $data) {
            $stores[] = ['NAME' => $name, 'COUNT' => (int)$data['COUNT']];
            $storeRawValues[$name] = $data['RAW']; // для applyStoreFilter()
        }

        return [
            'STORES'           => $stores,
            'STORE_RAW_VALUES' => $storeRawValues,
            'TRUNCATED'        => false, // больше не режем по 20000 тикетам
        ];
    }

    // ----------------------------------------------------------------
    // Stats for selected store
    // ----------------------------------------------------------------

    /**
     * @param array $storeRawValues  Все сырые значения поля для выбранного магазина.
     *                               Один и тот же магазин может храниться с пробелами,
     *                               в разных регистрах и т.д. — используем IN-фильтр.
     */
    protected function loadStoreStats(array $fs, array $storeRawValues, array $stageNamesMap): array
    {
        $empty = [
            'TOTAL'        => 0,
            'OPEN'         => 0,
            'CLOSED'       => 0,
            'CLOSED_PCT'   => 0,
            'BY_CATEGORY'  => [],
            'BY_STAGE'     => [],
            'TOP_ASSIGNED' => [],
            'USERS'        => [],
            'TRUNCATED'    => false,
        ];

        $factory = Container::getInstance()->getFactory(self::ENTITY_TYPE_ID);
        if (!$factory) {
            return $empty;
        }

        $filter = $this->buildBaseCrmFilter($fs);
        $this->applyStoreFilter($filter, $storeRawValues);

        $total = $this->getItemsCount($factory, $filter);
        $limit = $total > 0 ? min($total, self::STATS_LIMIT) : self::STATS_LIMIT;

        $select = ['ID', 'CATEGORY_ID'];
        foreach ([$this->F_ASSIGNED_BY, $this->F_STAGE_ID] as $f) {
            if ($f) $select[] = $f;
        }

        $items = $factory->getItems([
            'filter' => $filter,
            'select' => $select,
            'order'  => ['ID' => 'DESC'],
            'limit'  => $limit,
        ]);

        $catNames   = $this->getCategoryItems();
        $closed     = $open = 0;
        $byCategory = $byStage = $byAssigned = [];
        $userIds    = [];
        $countedItems = 0;

        foreach ($items as $item) {
            $countedItems++;
            $isClosed = $this->isItemClosed($item);
            $isClosed ? $closed++ : $open++;

            $catId = 0;
            try { $catId = (int)$item->get('CATEGORY_ID'); } catch (\Throwable $e) {}

            if (!isset($byCategory[$catId])) {
                $byCategory[$catId] = ['COUNT' => 0, 'CLOSED' => 0, 'OPEN' => 0];
            }
            $byCategory[$catId]['COUNT']++;
            $isClosed ? $byCategory[$catId]['CLOSED']++ : $byCategory[$catId]['OPEN']++;

            if ($this->F_STAGE_ID) {
                $stageId = '';
                try { $stageId = (string)$item->get($this->F_STAGE_ID); } catch (\Throwable $e) {}
                if ($stageId !== '') {
                    // Группируем по имени стадии, чтобы «Новый» из разных
                    // воронок объединялся в одну строку таблицы.
                    $stageName = (string)($stageNamesMap[$stageId] ?? $stageId);
                    if (!isset($byStage[$stageName])) {
                        $byStage[$stageName] = ['NAME' => $stageName, 'COUNT' => 0];
                    }
                    $byStage[$stageName]['COUNT']++;
                }
            }

            if ($this->F_ASSIGNED_BY) {
                $uid = 0;
                try { $uid = (int)$item->get($this->F_ASSIGNED_BY); } catch (\Throwable $e) {}
                if ($uid > 0) {
                    $byAssigned[$uid] = ($byAssigned[$uid] ?? 0) + 1;
                    $userIds[$uid]    = true;
                }
            }
        }

        // Build category list
        $byCategoryList = [];
        foreach ($byCategory as $cid => $row) {
            $byCategoryList[] = [
                'ID'     => (int)$cid,
                'NAME'   => (string)($catNames[(int)$cid] ?? ('Категория ' . (int)$cid)),
                'COUNT'  => (int)$row['COUNT'],
                'CLOSED' => (int)$row['CLOSED'],
                'OPEN'   => (int)$row['OPEN'],
            ];
        }
        usort($byCategoryList, static fn($a, $b) => $b['COUNT'] <=> $a['COUNT'] ?: strcmp($a['NAME'], $b['NAME']));

        // Build stage list
        $byStageList = array_values($byStage);
        usort($byStageList, static fn($a, $b) => $b['COUNT'] <=> $a['COUNT'] ?: strcmp($a['NAME'], $b['NAME']));

        // Top-10 assigned
        arsort($byAssigned);
        $topAssigned = [];
        foreach ($byAssigned as $uid => $cnt) {
            $topAssigned[] = ['USER_ID' => (int)$uid, 'COUNT' => (int)$cnt];
            if (count($topAssigned) >= 10) break;
        }

        $realTotal = $total > 0 ? $total : $countedItems;

        return [
            'TOTAL'        => $realTotal,
            'OPEN'         => $open,
            'CLOSED'       => $closed,
            'CLOSED_PCT'   => $realTotal > 0 ? (int)round(($closed / $realTotal) * 100) : 0,
            'BY_CATEGORY'  => $byCategoryList,
            'BY_STAGE'     => $byStageList,
            'TOP_ASSIGNED' => $topAssigned,
            'USERS'        => $this->fetchUsers(array_keys($userIds)),
            'TRUNCATED'    => $countedItems >= self::STATS_LIMIT,
        ];
    }

    /**
     * @param array $storeRawValues  Все сырые значения поля для выбранного магазина.
     */
    protected function loadTicketsForStore(array $fs, array $storeRawValues, PageNavigation $nav): array
    {
        $factory = Container::getInstance()->getFactory(self::ENTITY_TYPE_ID);
        if (!$factory) {
            return ['TICKETS' => [], 'USERS' => [], 'TOTAL' => 0];
        }

        $filter = $this->buildBaseCrmFilter($fs);
        $this->applyStoreFilter($filter, $storeRawValues);

        $total = $this->getItemsCount($factory, $filter);
        if ($total > 0) {
            $nav->setRecordCount($total);
        }

        $select = ['ID', 'TITLE', 'CATEGORY_ID', self::UF_STORE_FIELD, $this->F_CREATED_TIME];
        foreach ([$this->F_ASSIGNED_BY, $this->F_CREATED_BY, $this->F_STAGE_ID] as $f) {
            if ($f) $select[] = $f;
        }

        $items = $factory->getItems([
            'filter' => $filter,
            'select' => $select,
            'order'  => [$this->F_CREATED_TIME => 'DESC', 'ID' => 'DESC'],
            'offset' => $nav->getOffset(),
            'limit'  => $nav->getLimit(),
        ]);

        $tickets = [];
        $userIds = [];

        foreach ($items as $item) {
            $createdObj  = $item->get($this->F_CREATED_TIME);
            $created     = $createdObj instanceof DateTime ? $createdObj->format('d.m.Y H:i') : '';
            $assignedId  = $this->F_ASSIGNED_BY ? (int)$item->get($this->F_ASSIGNED_BY) : 0;
            $createdById = $this->F_CREATED_BY  ? (int)$item->get($this->F_CREATED_BY)  : 0;

            if ($assignedId > 0)  $userIds[$assignedId]  = true;
            if ($createdById > 0) $userIds[$createdById] = true;

            $stageId = '';
            if ($this->F_STAGE_ID) {
                try { $stageId = (string)$item->get($this->F_STAGE_ID); } catch (\Throwable $e) {}
            }

            $isClosed  = $this->isItemClosed($item);

            $tickets[] = [
                'ID'             => (int)$item->getId(),
                'TITLE'          => (string)$item->getTitle(),
                'CATEGORY_ID'    => (int)$item->get('CATEGORY_ID'),
                'STORE'          => self::formatStoreValue($item->get(self::UF_STORE_FIELD)),
                'CREATED'        => $created,
                'ASSIGNED_BY_ID' => $assignedId,
                'CREATED_BY_ID'  => $createdById,
                'STAGE_ID'       => $stageId,
                'IS_CLOSED'      => $isClosed ? 1 : 0,
            ];
        }

        $realTotal = $total > 0 ? $total : count($tickets);

        $nav->setRecordCount($realTotal);

        return [
            'TICKETS' => $tickets,
            'USERS'   => $this->fetchUsers(array_keys($userIds)),
            'TOTAL'   => $realTotal,
        ];
    }

    public function executeComponent(): void
    {
        $this->checkModules();
        $this->request = Application::getInstance()->getContext()->getRequest();
        $this->initOrmFieldNames();

        $fs = $this->buildFilterState();

        // Left panel: store list + counts
        $storeData       = $this->loadStoreCounters($fs);
        $stores          = $storeData['STORES'] ?? [];
        $truncatedStores = (bool)($storeData['TRUNCATED'] ?? false);

        // Resolve selected store (default to first in list)
        $selectedStore = $fs['STORE_SELECTED'] !== '' ? $fs['STORE_SELECTED'] : '';
        if ($selectedStore === '' && !empty($stores)) {
            $selectedStore = (string)$stores[0]['NAME'];
        }

        // Stage name maps
        $categoryIdsForStages = $fs['CATEGORY_ID'] > 0
            ? [$fs['CATEGORY_ID']]
            : array_keys($this->getCategoryItems());

        $stageNamesMap       = $this->loadStageNamesForCategories($categoryIdsForStages);
        // Если воронка не выбрана — показываем стадии всех воронок,
        // схлопывая дубли по названию (оставляем первый встреченный ID).
        if ($fs['CATEGORY_ID'] > 0) {
            $stageItemsForFilter = $this->loadStageItemsForCategory($fs['CATEGORY_ID']);
        } else {
            $stageItemsForFilter = [];
            $seenNames = [];
            foreach ($this->getAllStageNames() as $stageId => $stageName) {
                if (!isset($seenNames[$stageName])) {
                    $stageItemsForFilter[$stageId] = $stageName;
                    $seenNames[$stageName] = true;
                }
            }
        }

        // Paginated ticket list
        $gridId = 'HFS_TICKET_STORE_ONE_GRID';

        // Берём настройки грида (в т.ч. выбранный пользователем размер страницы)
        $gridOptions = new GridOptions($gridId);
        $navParams = $gridOptions->getNavParams([
            'nPageSize' => self::GRID_PAGE_SIZE_DEFAULT,
        ]);

        $nav = new PageNavigation($gridId);
        $nav->allowAllRecords(false)
            ->setPageSize((int)$navParams['nPageSize'])
            ->initFromUri();

        $ticketsData = ['TICKETS' => [], 'USERS' => [], 'TOTAL' => 0];
        $stats       = [
            'TOTAL' => 0, 'OPEN' => 0, 'CLOSED' => 0, 'CLOSED_PCT' => 0,
            'BY_CATEGORY' => [], 'BY_STAGE' => [], 'TOP_ASSIGNED' => [],
            'USERS' => [], 'TRUNCATED' => false,
        ];

        $storeRawValues = $storeData['STORE_RAW_VALUES'] ?? [];

        if ($selectedStore !== '') {
            // Сырые значения поля для выбранного магазина — могут быть несколько
            // вариантов написания (с пробелами, разный регистр и т.д.).
            $selectedRawValues = array_key_exists($selectedStore, $storeRawValues)
                ? $storeRawValues[$selectedStore]     // может быть []
                : [$selectedStore];
            $ticketsData = $this->loadTicketsForStore($fs, $selectedRawValues, $nav);
            $stats       = $this->loadStoreStats($fs, $selectedRawValues, $stageNamesMap);
        }

        // Merge user caches from both queries
        $usersAll = array_replace((array)($ticketsData['USERS'] ?? []), (array)($stats['USERS'] ?? []));

        $responsibles = $this->getResponsiblesFromGroups();

        // ---- Populate arResult ----
        $this->arResult = [
            'FILTER' => [
                'DATE_FROM' => $fs['DATE_FROM_UI'],
                'DATE_TO'   => $fs['DATE_TO_UI'],
                'CATEGORY'  => [
                    'ITEMS'    => $this->getCategoryItems(),
                    'SELECTED' => $fs['CATEGORY_ID'],
                ],
                'STAGE' => [
                    'ENABLED'  => (bool)$this->F_STAGE_ID,
                    'ITEMS'    => $stageItemsForFilter,
                    'SELECTED' => $fs['STAGE_ID'],
                ],
                'RESPONSIBLE' => [
                    'ITEMS'    => $responsibles,
                    'SELECTED' => $fs['RESPONSIBLE'],
                ],
                'CREATED_BY' => [
                    'ITEMS'    => $responsibles,
                    'SELECTED' => $fs['CREATED_BY'],
                    'ENABLED'  => (bool)$this->F_CREATED_BY,
                ],
                'STORE_SEARCH'   => $fs['STORE_SEARCH'],
                'STORE_SELECTED' => $selectedStore,
            ],

            'STORES'           => $stores,
            'TRUNCATED_STORES' => $truncatedStores,

            'TICKETS' => $ticketsData['TICKETS'] ?? [],
            'USERS'   => $usersAll,
            'TOTAL'   => (int)($ticketsData['TOTAL'] ?? 0),

            'NAV'     => $nav,
            'GRID_ID' => $gridId,

            'STATS'          => $stats,
            'STATS_TRUNCATED' => (bool)($stats['TRUNCATED'] ?? false),

            'STAGE_NAMES'      => $stageNamesMap,
            'STORE_COUNT_LIMIT' => self::STORE_COUNT_LIMIT,
            'EMPTY_STORE_LABEL' => self::EMPTY_STORE_LABEL,
            'HAS_STAGE_FIELD'   => (bool)$this->F_STAGE_ID,
        ];

        $this->includeComponentTemplate();
    }
}