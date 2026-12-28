<?php

use Bitrix\Main\Loader;
use Bitrix\Main\Application;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Type\DateTime;
use Bitrix\Highloadblock\HighloadBlockTable;
use Bitrix\Crm\Service;
use Bitrix\Main\GroupTable;

if (!defined('B_PROLOG_INCLUDED') || B_PROLOG_INCLUDED !== true) {
    die();
}

Loader::includeModule('crm');
Loader::includeModule('highloadblock');

class CHfsReportTicketSla extends CBitrixComponent
{
    protected const ENTITY_TYPE_ID = 1050; // Smart-процесс тикетов

    /** @var \Bitrix\Main\HttpRequest */
    protected $request;

    /** Карты стадий по воронкам */
    protected static array $stagesCc         = [];
    protected static array $stagesB2b        = [];
    protected static array $stagesLogistic   = [];
    protected static array $stagesAccounting = [];
    protected static array $stagesLawyers    = [];
    protected static array $stagesMARKETING  = [];

    /**
     * Логические группы стадий:
     *  groupKey => ['TITLE' => 'Новый', 'IDS' => ['DT1050_13:NEW', 'DT1050_14:NEW', ...]]
     */
    protected static array $stageGroups = [];

    /** Нормализация названия стадии в groupKey */
    protected static array $titleKeyMap = [
        'Новый'        => 'NEW',
        'В работе'     => 'WORK',
        'Передан в SD' => 'TO_SD',
        'Обработан'    => 'PROCESSED',
    ];

    /** Кеш enum'ов поля резюме (UF_CRM_6_1740582961, USER_FIELD_ID = 194) */
    protected static array $resumeEnumMap = [];
    /** Кеш соответствия ID значения поля резюме => ID элемента инфоблока "resume" */
    protected static array $resumeElementIdMap = [];

    /** Рабочее время (кеш настроек) */
    protected static ?int $workdayStartHour   = null;
    protected static ?int $workdayStartMinute = null;
    protected static ?int $workdayEndHour     = null;
    protected static ?int $workdayEndMinute   = null;
    protected static ?int $workdayStartSec    = null;
    protected static ?int $workdayEndSec      = null;

    /** Праздники из calendar.year_holidays */
    protected static bool  $holidaysLoaded = false;
    protected static array $holidayMap     = []; // 'mm-dd' => true

    protected static int   $hlIdSLA      = 0;
    protected static bool  $slaLoaded    = false;
    protected static array $slaByStageId = [];

    private static int $hlIdSLAResume = 0;

    // -------------------------------------------------------
    // БАЗА
    // -------------------------------------------------------

    protected function checkModules(): void
    {
        if (!Loader::includeModule('crm')) {
            throw new \RuntimeException('Module crm not installed');
        }
        if (!Loader::includeModule('highloadblock')) {
            throw new \RuntimeException('Module highloadblock not installed');
        }
    }

    /**
     * Элементы фильтра "Воронка"
     * @return array [CATEGORY_ID => TITLE]
     */
    protected function getCategoryFilterItems(): array
    {
        return [
            13 => 'Тикеты-КЦ',
            14 => 'Тикеты-B2B',
            15 => 'Тикеты-Logistic',
            16 => 'Тикеты-Бухгалтерия',
            17 => 'Тикеты-Юристы',
            18 => 'Тикеты-Маркетинг',
        ];
    }

    /**
     * Получить ID группы по её символьному коду (STRING_ID)
     */
    protected static function getGroupIdByCode(string $code): ?int
    {
        $row = GroupTable::getRow([
            'select' => ['ID'],
            'filter' => ['=STRING_ID' => $code],
        ]);

        return $row ? (int)$row['ID'] : null;
    }

    /**
     * Все ответственные из трёх групп тикетов:
     * EMPLOYEES_TICKET_CC, EMPLOYEES_TICKET_B2B, EMPLOYEES_TICKET_LOGISTIC
     *
     * @return array [ userId => 'ФИО' ]
     */
    protected function getResponsiblesFromGroups(): array
    {
        $codes = [
            'EMPLOYEES_TICKET_CC',
            'EMPLOYEES_TICKET_B2B',
            'EMPLOYEES_TICKET_LOGISTIC',
            'EMPLOYEES_TICKET_ACCOUNTING',
            'EMPLOYEES_TICKET_LAWYERS',
            'EMPLOYEES_TICKET_MARKETING',
            'EMPLOYEES_TICKET_SD',
        ];

        $groupIds = [];
        foreach ($codes as $code) {
            $gid = self::getGroupIdByCode($code);
            if ($gid) {
                $groupIds[] = $gid;
            }
        }
        $groupIds = array_values(array_unique($groupIds));

        if (empty($groupIds)) {
            return [];
        }

        $filter = [
            'ACTIVE'    => 'Y',
            'GROUPS_ID' => $groupIds,
        ];

        $by    = 'last_name';
        $order = 'asc';

        $rsUsers = \CUser::GetList(
            $by,
            $order,
            $filter,
            ['FIELDS' => ['ID', 'NAME', 'LAST_NAME']]
        );

        $result = [];
        while ($u = $rsUsers->Fetch()) {
            $fio = trim(($u['NAME'] ?? '') . ' ' . ($u['LAST_NAME'] ?? ''));
            if ($fio === '') {
                $fio = 'Пользователь #' . (int)$u['ID'];
            }
            $result[(int)$u['ID']] = $fio;
        }

        asort($result, SORT_LOCALE_STRING);

        return $result;
    }

    /**
     * Быстро получить ФИО по массиву userId
     * @param int[] $ids
     * @return array [id => fio]
     */
    protected static function getUsersFioByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($v) => $v > 0)));
        if (empty($ids)) {
            return [];
        }

        $result = [];
        $rsUsers = \CUser::GetList(
            $by = 'id',
            $order = 'asc',
            ['ID' => implode('|', $ids)],
            ['FIELDS' => ['ID', 'NAME', 'LAST_NAME']]
        );

        while ($u = $rsUsers->Fetch()) {
            $fio = trim(($u['NAME'] ?? '') . ' ' . ($u['LAST_NAME'] ?? ''));
            $result[(int)$u['ID']] = $fio !== '' ? $fio : ('Пользователь #' . (int)$u['ID']);
        }

        // на всякий случай — заполним отсутствующих
        foreach ($ids as $id) {
            if (!isset($result[$id])) {
                $result[$id] = 'Пользователь #' . $id;
            }
        }

        asort($result, SORT_LOCALE_STRING);

        return $result;
    }

    /**
     * Получить NAME элементов инфоблока по ID (ID уникален, IBLOCK_ID не обязателен)
     * @param int[] $ids
     * @return array [id => name]
     */
    protected static function getIblockElementNamesByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($v) => $v > 0)));
        if (empty($ids)) {
            return [];
        }

        if (!Loader::includeModule('iblock')) {
            return [];
        }

        $map = [];
        $res = \CIBlockElement::GetList(
            [],
            ['ID' => $ids],
            false,
            false,
            ['ID', 'NAME']
        );

        while ($el = $res->Fetch()) {
            $map[(int)$el['ID']] = (string)$el['NAME'];
        }

        return $map;
    }

    /**
     * Получить map elementId => userId по свойству SD_USER у элементов инфоблока.
     * Используется для стадии "Передан в SD": фильтруем/показываем по SD_USER (пользователь),
     * а не по историческому ASSIGNED_BY_ID.
     *
     * @param int[] $elementIds
     * @return array [elementId => userId]
     */
    protected static function getSdUserIdByElementIds(array $elementIds): array
    {
        $elementIds = array_values(array_unique(array_filter(array_map('intval', $elementIds), static fn($v) => $v > 0)));
        if (empty($elementIds)) {
            return [];
        }

        if (!Loader::includeModule('iblock')) {
            return [];
        }

        $map = [];

        // ВАЖНО: свойство элемента инфоблока должно иметь код SD_USER
        $res = \CIBlockElement::GetList(
            [],
            ['ID' => $elementIds],
            false,
            false,
            ['ID', 'PROPERTY_SD_USER']
        );

        while ($el = $res->GetNext()) {
            $eid = (int)$el['ID'];
            $uid = (int)($el['PROPERTY_SD_USER_VALUE'] ?? 0);
            if ($eid > 0 && $uid > 0) {
                $map[$eid] = $uid;
            }
        }

        return $map;
    }

    protected static function getHlIdByCode(string $code): int
    {
        $row = HighloadBlockTable::getList([
            'select' => ['ID'],
            'filter' => ['=NAME' => $code],
            'limit'  => 1,
        ])->fetch();

        return $row ? (int)$row['ID'] : 0;
    }

    private static function getHlIdSLA(): int
    {
        if (self::$hlIdSLA !== 0) {
            return self::$hlIdSLA;
        }

        self::$hlIdSLA = (int) self::getHlIdByCode('HlbTicketSLA');
        return self::$hlIdSLA;
    }

    protected static function loadSlaMap(): void
    {
        if (self::$slaLoaded) {
            return;
        }
        self::$slaLoaded = true;

        $hlbId = self::getHlIdSLA();
        if ($hlbId <= 0) {
            return;
        }

        $hlBlock = HighloadBlockTable::getById($hlbId)->fetch();
        if (!$hlBlock) {
            return;
        }

        $entity    = HighloadBlockTable::compileEntity($hlBlock);
        $dataClass = $entity->getDataClass();

        $res = $dataClass::getList([
            'select' => [
                'ID',
                'UF_SLA_TIME',
                'UF_STATUS_TICKET_CC',
                'UF_STATUS_TICKET_B2B',
                'UF_STATUS_TICKET_LOGISTIC',
                'UF_STATUS_TICKET_MARKETING',
            ],
            'filter' => [],
        ]);

        while ($row = $res->fetch()) {
            $raw = $row['UF_SLA_TIME'];

            // вообще не заполнено – пропускаем
            if ($raw === null || $raw === '') {
                continue;
            }

            $sla = (int)$raw;

            // если вдруг кто-то поставил отрицательное значение – игнорим
            if ($sla < 0) {
                continue;
            }

            foreach (['UF_STATUS_TICKET_CC','UF_STATUS_TICKET_B2B','UF_STATUS_TICKET_LOGISTIC','UF_STATUS_TICKET_MARKETING'] as $field) {
                if (empty($row[$field])) {
                    continue;
                }

                $val = $row[$field];

                // Привязка к справочникам CRM может вернуть строку или массив – поддержим оба варианта
                if (is_array($val)) {
                    foreach ($val as $st) {
                        if ($st) {
                            self::$slaByStageId[(string)$st] = $sla;
                        }
                    }
                } else {
                    self::$slaByStageId[(string)$val] = $sla;
                }
            }
        }
    }

    protected static function getSlaByStageId(?string $stageId): ?int
    {
        if (!$stageId) {
            return null;
        }
        self::loadSlaMap();

        return self::$slaByStageId[$stageId] ?? null;
    }

    /**
     * Находит элемент инфоблока "resume" по ID значения поля UF_CRM_6_1740582961
     * (PROPERTY_TICKET_UF_RESUME_ID = $resumeId).
     *
     * @param int $resumeId ID значения пользовательского поля (enum)
     * @return int ID элемента инфоблока resume или 0
     */
    protected static function getResumeElementId(int $resumeId): int
    {
        if ($resumeId <= 0) {
            return 0;
        }

        if (isset(self::$resumeElementIdMap[$resumeId])) {
            return self::$resumeElementIdMap[$resumeId];
        }

        if (!Loader::includeModule('iblock')) {
            self::$resumeElementIdMap[$resumeId] = 0;
            return 0;
        }

        $filter = [
            'IBLOCK_CODE'                  => 'resume',
            'ACTIVE'                       => 'Y',
            'PROPERTY_TICKET_UF_RESUME_ID' => $resumeId,
        ];

        $res = \CIBlockElement::GetList(
            [],
            $filter,
            false,
            ['nTopCount' => 1],
            ['ID']
        );

        $listResumeId = 0;
        if ($item = $res->GetNext()) {
            $listResumeId = (int)$item['ID'];
        }

        self::$resumeElementIdMap[$resumeId] = $listResumeId;

        return $listResumeId;
    }

    /**
     * Зависимость SLA-time от Резюме + Статуса.
     * Если для резюме+стадии записи нет – возвращаем дефолтное значение $slaTimeDefault.
     *
     * @param int    $resumeId       ID значения UF_CRM_6_1740582961 (enum)
     * @param string $stageId        ID стадии (DT1050_xx:STAGE)
     * @param int    $slaTimeDefault дефолтное SLA для стадии (секунды)
     *
     * @return int SLA в секундах
     */
    protected static function getSlaTimeByResume(int $resumeId, string $stageId, int $slaTimeDefault): int
    {
        // Если нет резюме или стадии – сразу дефолт
        if ($resumeId <= 0 || $stageId === '') {
            return $slaTimeDefault;
        }

        $listResumeId = self::getResumeElementId($resumeId);
        if ($listResumeId <= 0) {
            return $slaTimeDefault;
        }

        $hlbId = self::getHlbTicketSLAResume();
        if ($hlbId <= 0) {
            return $slaTimeDefault;
        }

        $hlBlock = HighloadBlockTable::getById($hlbId)->fetch();
        if (!$hlBlock) {
            return $slaTimeDefault;
        }

        $entity          = HighloadBlockTable::compileEntity($hlBlock);
        $entityDataClass = $entity->getDataClass();

        $res = $entityDataClass::getList([
            'select' => ['ID', 'UF_SLA_TIME'],
            'filter' => [
                '=UF_STAGE_ID'  => $stageId,
                '=UF_RESUME_ID' => $listResumeId,
            ],
            'order' => ['ID' => 'DESC'],
            'limit' => 1,
        ]);

        if ($row = $res->fetch()) {
            $raw = $row['UF_SLA_TIME'];

            // Если вообще не заполнено – откат к дефолту
            if ($raw === null || $raw === '') {
                return $slaTimeDefault;
            }

            $slaTime = (int)$raw;

            // 0 и любые положительные считаем валидными
            if ($slaTime >= 0) {
                return $slaTime;
            }
        }

        return $slaTimeDefault;
    }

    private static function getHlbTicketSLAResume(): int
    {
        if (self::$hlIdSLAResume != 0) {
            return self::$hlIdSLAResume;
        }
        self::$hlIdSLAResume = (int)self::getHlIdByCode('HlbTicketSLAResume');
        return self::$hlIdSLAResume;
    }

    /**
     * Для тикета из воронки $categoryId и логической стадии $groupKey
     * возвращает конкретный stageId (DT1050_13:NEW и т.п.)
     */
    protected static function resolveStageIdForTicketGroup(int $categoryId, string $groupKey): ?string
    {
        if (!isset(self::$stageGroups[$groupKey])) {
            return null;
        }

        foreach (self::$stageGroups[$groupKey]['IDS'] as $stageId) {
            if (preg_match('~^DT1050_(\d+):~', (string)$stageId, $m)) {
                if ((int)$m[1] === $categoryId) {
                    return (string)$stageId;
                }
            }
        }

        // если не нашли по воронке – вернём первый id этой группы (на всякий пожарный)
        return self::$stageGroups[$groupKey]['IDS'][0] ?? null;
    }

    /**
     * CATEGORY_ID из stageId (DT1050_14:PREPARATION -> 14)
     */
    protected static function extractCategoryIdFromStageId(?string $stageId): int
    {
        if (!$stageId) {
            return 0;
        }
        if (preg_match('~^DT1050_(\d+):~', $stageId, $m)) {
            return (int)$m[1];
        }
        return 0;
    }

    /**
     * Определяем стадии по воронкам и собираем логические группы.
     */
    protected static function initStages(): void
    {
        if (!empty(self::$stagesCc)) {
            return;
        }

        // CC (CATEGORY_ID = 13)
        self::$stagesCc = [
            'DT1050_13:NEW'         => 'Новый',
            'DT1050_13:PREPARATION' => 'В работе',
            'DT1050_13:UC_BY4TU6'   => 'Передан в SD',
            'DT1050_13:UC_D1A3N5'   => 'Обработан',
        ];

        // B2B (CATEGORY_ID = 14)
        self::$stagesB2b = [
            'DT1050_14:NEW'         => 'Новый',
            'DT1050_14:PREPARATION' => 'В работе',
            'DT1050_14:UC_GMR1Z8'   => 'Передан в SD',
            'DT1050_14:UC_2DXRU7'   => 'Обработан',
        ];

        // Logistic (CATEGORY_ID = 15)
        self::$stagesLogistic = [
            'DT1050_15:NEW'         => 'Новый',
            'DT1050_15:PREPARATION' => 'В работе',
            'DT1050_15:UC_WSNV50'   => 'Передан в SD',
            'DT1050_15:UC_P57S0B'   => 'Обработан',
        ];

        // Бухгалтерия (CATEGORY_ID = 16)
        self::$stagesAccounting = [
            'DT1050_16:NEW'         => 'Новый',
            'DT1050_16:PREPARATION' => 'В работе',
            'DT1050_16:UC_07GRQF'   => 'Обработан', // c боевого
        ];

        // Юристы (CATEGORY_ID = 17)
        self::$stagesLawyers = [
            'DT1050_17:NEW'         => 'Новый',
            'DT1050_17:PREPARATION' => 'В работе',
            'DT1050_17:UC_YHDYE6'   => 'Обработан', // c боевого
        ];

        // Маркетинг (CATEGORY_ID = 18)
        self::$stagesMARKETING = [
            'DT1050_18:NEW'         => 'Новый',
            'DT1050_18:PREPARATION' => 'В работе',
            'DT1050_18:UC_UQSGF5'   => 'Обработан', // c боевого
        ];

        // Собираем логические группы по названию стадии
        $maps   = [self::$stagesCc, self::$stagesB2b, self::$stagesLogistic, self::$stagesLawyers, self::$stagesAccounting, self::$stagesMARKETING];
        $groups = [];

        foreach ($maps as $map) {
            foreach ($map as $stageId => $title) {
                $key = self::$titleKeyMap[$title] ?? preg_replace('~\W+~', '_', mb_strtoupper($title));
                if (!isset($groups[$key])) {
                    $groups[$key] = [
                        'TITLE' => $title,
                        'IDS'   => [],
                    ];
                }
                $groups[$key]['IDS'][] = $stageId;
            }
        }

        // Порядок колонок
        $order  = ['NEW', 'WORK', 'TO_SD', 'PROCESSED'];
        $sorted = [];

        foreach ($order as $k) {
            if (isset($groups[$k])) {
                $sorted[$k] = $groups[$k];
                unset($groups[$k]);
            }
        }

        foreach ($groups as $k => $g) {
            $sorted[$k] = $g;
        }

        self::$stageGroups = $sorted;
    }

    /**
     * Enum'ы поля резюме UF_CRM_6_1740582961 (USER_FIELD_ID = 194)
     * @return array [enumId => VALUE]
     */
    protected static function getResumeEnumMap(): array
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

        self::$resumeEnumMap = $map;
        return $map;
    }

    /**
     * Форматирование секунд в строку "H ч M мин S сек"
     */
    protected static function formatSeconds(int $sec): string
    {
        if ($sec <= 0) {
            return '0 сек';
        }

        $h = intdiv($sec, 3600);
        $m = intdiv($sec % 3600, 60);
        $s = $sec % 60;

        $parts = [];
        if ($h > 0) {
            $parts[] = $h . ' ч';
        }
        if ($m > 0) {
            $parts[] = $m . ' мин';
        }
        if ($s > 0) {
            $parts[] = $s . ' сек';
        }

        if (empty($parts)) {
            return '0 сек';
        }

        return implode(' ', $parts);
    }

    // -------------------------------------------------------
    // РАБОЧЕЕ ВРЕМЯ
    // -------------------------------------------------------

    public static function workdayStartHour(): int
    {
        if (self::$workdayStartHour !== null) {
            return self::$workdayStartHour;
        }

        $value = 9;
        if (Loader::includeModule('hfs.main') && class_exists(\Hfs\Main\Config::class)) {
            $opt = \Hfs\Main\Config::getOption('WORKDAY_START_HOUR');
            if ($opt !== null && $opt !== '') {
                $opt = (int)$opt;
                if ($opt >= 0 && $opt <= 23) {
                    $value = $opt;
                }
            }
        }

        return self::$workdayStartHour = $value;
    }

    public static function workdayStartMinute(): int
    {
        if (self::$workdayStartMinute !== null) {
            return self::$workdayStartMinute;
        }

        $value = 0;
        if (Loader::includeModule('hfs.main') && class_exists(\Hfs\Main\Config::class)) {
            $opt = \Hfs\Main\Config::getOption('WORKDAY_START_MINUTE');
            if ($opt !== null && $opt !== '') {
                $opt = (int)$opt;
                if ($opt >= 0 && $opt <= 59) {
                    $value = $opt;
                }
            }
        }

        return self::$workdayStartMinute = $value;
    }

    public static function workdayEndHour(): int
    {
        if (self::$workdayEndHour !== null) {
            return self::$workdayEndHour;
        }

        $value = 18;
        if (Loader::includeModule('hfs.main') && class_exists(\Hfs\Main\Config::class)) {
            $opt = \Hfs\Main\Config::getOption('WORKDAY_END_HOUR');
            if ($opt !== null && $opt !== '') {
                $opt = (int)$opt;
                if ($opt >= 0 && $opt <= 23) {
                    $value = $opt;
                }
            }
        }

        return self::$workdayEndHour = $value;
    }

    public static function workdayEndMinute(): int
    {
        if (self::$workdayEndMinute !== null) {
            return self::$workdayEndMinute;
        }

        $value = 0;
        if (Loader::includeModule('hfs.main') && class_exists(\Hfs\Main\Config::class)) {
            $opt = \Hfs\Main\Config::getOption('WORKDAY_END_MINUTE');
            if ($opt !== null && $opt !== '') {
                $opt = (int)$opt;
                if ($opt >= 0 && $opt <= 59) {
                    $value = $opt;
                }
            }
        }

        return self::$workdayEndMinute = $value;
    }

    protected static function getWorkdayStartSeconds(): ?int
    {
        if (self::$workdayStartSec !== null) {
            return self::$workdayStartSec;
        }
        $h = self::workdayStartHour();
        $m = self::workdayStartMinute();

        return self::$workdayStartSec = $h * 3600 + $m * 60;
    }

    protected static function getWorkdayEndSeconds(): ?int
    {
        if (self::$workdayEndSec !== null) {
            return self::$workdayEndSec;
        }
        $h = self::workdayEndHour();
        $m = self::workdayEndMinute();

        return self::$workdayEndSec = $h * 3600 + $m * 60;
    }

    // ---------- праздники ----------

    protected static function parseHolidayDdMm(string $s): ?array
    {
        $s = trim($s);
        if ($s === '') {
            return null;
        }

        if (!preg_match('~^(\d{1,2})\.(\d{1,2})$~', $s, $m)) {
            return null;
        }

        $d  = (int)$m[1];
        $mo = (int)$m[2];

        if ($d < 1 || $d > 31 || $mo < 1 || $mo > 12) {
            return null;
        }

        return ['d' => $d, 'm' => $mo];
    }

    protected static function buildHolidayMapFromOption(): array
    {
        $holidaysStr = (string) Option::get('calendar', 'year_holidays', '');
        $holidaysStr = trim($holidaysStr);
        $map         = [];

        if ($holidaysStr === '') {
            return $map;
        }

        $parts    = preg_split('~\s*,\s*~', $holidaysStr);
        $baseYear = 2000;

        foreach ($parts as $part) {
            if ($part === '') {
                continue;
            }

            if (strpos($part, '-') !== false) {
                [$fromStr, $toStr] = explode('-', $part, 2);
                $from = self::parseHolidayDdMm($fromStr);
                $to   = self::parseHolidayDdMm($toStr);
                if (!$from || !$to) {
                    continue;
                }

                $start = mktime(0, 0, 0, $from['m'], $from['d'], $baseYear);
                $end   = mktime(0, 0, 0, $to['m'],   $to['d'],   $baseYear);
                if ($end < $start) {
                    $tmp   = $start;
                    $start = $end;
                    $end   = $tmp;
                }

                for ($cur = $start; $cur <= $end; $cur += 86400) {
                    $key        = date('m-d', $cur);
                    $map[$key]  = true;
                }
            } else {
                $one = self::parseHolidayDdMm($part);
                if (!$one) {
                    continue;
                }
                $key        = sprintf('%02d-%02d', $one['m'], $one['d']);
                $map[$key]  = true;
            }
        }

        return $map;
    }

    protected static function ensureHolidaysLoaded(): void
    {
        if (!self::$holidaysLoaded) {
            self::$holidayMap     = self::buildHolidayMapFromOption();
            self::$holidaysLoaded = true;
        }
    }

    protected static function isHolidayDateKey(string $mdKey): bool
    {
        self::ensureHolidaysLoaded();
        return isset(self::$holidayMap[$mdKey]);
    }

    /**
     * Рабочие секунды между двумя timestamp'ами
     */
    protected static function calcWorkingIntervalSeconds(int $tsFrom, int $tsTo): int
    {
        if ($tsTo <= $tsFrom) {
            return 0;
        }

        $workStartSec = self::getWorkdayStartSeconds();
        $workEndSec   = self::getWorkdayEndSeconds();

        if ($workStartSec === null || $workEndSec === null || $workEndSec <= $workStartSec) {
            return max(0, $tsTo - $tsFrom);
        }

        self::ensureHolidaysLoaded();

        $total           = 0;
        $currentDayStart = mktime(
            0, 0, 0,
            (int)date('m', $tsFrom),
            (int)date('d', $tsFrom),
            (int)date('Y', $tsFrom)
        );

        while ($currentDayStart < $tsTo) {
            $dayEnd = $currentDayStart + 86400;

            $rangeStart = max($tsFrom, $currentDayStart);
            $rangeEnd   = min($tsTo,   $dayEnd);

            if ($rangeEnd <= $rangeStart) {
                $currentDayStart = $dayEnd;
                continue;
            }

            $weekday = (int)date('N', $currentDayStart);
            if ($weekday >= 6) {
                $currentDayStart = $dayEnd;
                continue;
            }

            $mdKey = date('m-d', $currentDayStart);
            if (self::isHolidayDateKey($mdKey)) {
                $currentDayStart = $dayEnd;
                continue;
            }

            $workStartTs = $currentDayStart + $workStartSec;
            $workEndTs   = $currentDayStart + $workEndSec;

            $intervalStart = max($rangeStart, $workStartTs);
            $intervalEnd   = min($rangeEnd,   $workEndTs);

            if ($intervalEnd > $intervalStart) {
                $total += $intervalEnd - $intervalStart;
            }

            $currentDayStart = $dayEnd;
        }

        return $total;
    }

    // -------------------------------------------------------
    // ФИЛЬТРЫ
    // -------------------------------------------------------

    protected function buildFilterState(): array
    {
        $currentDate = new DateTime();

        $dateFromUi = trim((string)$this->request->getPost('date_from'));
        $dateToUi   = trim((string)$this->request->getPost('date_to'));

        if ($dateFromUi === '') {
            $dateFromUi = $currentDate->format('d.m.Y');
        }
        if ($dateToUi === '') {
            $dateToUi = $currentDate->format('d.m.Y');
        }

        try {
            $fromObj = new DateTime($dateFromUi . ' 00:00:00', 'd.m.Y H:i:s');
        } catch (\Exception $e) {
            $fromObj = new DateTime();
            $fromObj->setTime(0, 0, 0);
        }

        try {
            $toObj = new DateTime($dateToUi . ' 23:59:59', 'd.m.Y H:i:s');
        } catch (\Exception $e) {
            $toObj = new DateTime();
            $toObj->setTime(23, 59, 59);
        }

        if ($toObj->getTimestamp() < $fromObj->getTimestamp()) {
            $toObj = clone $fromObj;
            $toObj->setTime(23, 59, 59);
        }

        $stageKey = trim((string)$this->request->getPost('stage_key'));
        $respId   = (int)$this->request->getPost('responsible');

        $categoryId = (int)$this->request->getPost('category_id');

        $resumeIds = $this->request->getPost('resume');
        if (!is_array($resumeIds)) {
            $resumeIds = [];
        }
        $resumeIds = array_values(array_filter($resumeIds, static fn($v) => (string)$v !== ''));

        return [
            'DATE_FROM_UI'   => $dateFromUi,
            'DATE_TO_UI'     => $dateToUi,
            'DATE_FROM_STR'  => $fromObj->format('d.m.Y H:i:s'),
            'DATE_TO_STR'    => $toObj->format('d.m.Y H:i:s'),
            'PERIOD_FROM_TS' => $fromObj->getTimestamp(),
            'PERIOD_TO_TS'   => $toObj->getTimestamp(),
            'STAGE_KEY'      => $stageKey,
            'RESPONSIBLE_ID' => $respId,
            'RESUME_IDS'     => $resumeIds,
            'CATEGORY_ID'    => $categoryId,
        ];
    }

    /**
     * Загружает тикеты по дате и резюме
     *
     * @return array [ 'TICKETS' => [...], 'RESPONSIBLES' => [id => 'ФИО'] ]
     */
    protected function loadTickets(array $filterState): array
    {
        $container = Service\Container::getInstance();
        $factory   = $container->getFactory(self::ENTITY_TYPE_ID);

        if (!$factory) {
            return ['TICKETS' => [], 'RESPONSIBLES' => []];
        }

        $filter = [
            '>=CREATED_TIME' => $filterState['DATE_FROM_STR'],
            '<=CREATED_TIME' => $filterState['DATE_TO_STR'],
        ];

        /**
         * ВАЖНО:
         * Фильтр по CATEGORY_ID здесь НЕ используем, потому что тикет мог переехать в другую воронку.
         * Правильная воронка "на момент работы" берётся из истории STAGE_ID,
         * и фильтруется уже на уровне строк отчёта.
         */

        if (!empty($filterState['RESUME_IDS'])) {
            $filter['=UF_CRM_6_1740582961'] = $filterState['RESUME_IDS'];
        }

        $items = $factory->getItemsFilteredByPermissions([
            'filter' => $filter,
            'select' => [
                'ID',
                'TITLE',
                'CREATED_TIME',
                'STAGE_ID',
                'CATEGORY_ID',
                'ASSIGNED_BY_ID',
                'UF_CRM_6_1740582961',
                'UF_CRM_6_SD_USER', // привязка к элементам инфоблока
            ],
            'order' => ['CREATED_TIME' => 'ASC'],
        ]);

        $resumeMap = self::getResumeEnumMap();

        $tickets = [];
        $currentAssignedIds = [];

        foreach ($items as $item) {
            $currentAssignedIds[(int)$item->getAssignedById()] = true;
        }

        // текущие ответственные (могут пригодиться как fallback)
        $responsibles = self::getUsersFioByIds(array_keys($currentAssignedIds));

        foreach ($items as $item) {
            $userId = (int)$item->getAssignedById();
            $fio    = $responsibles[$userId] ?? ('Пользователь #' . $userId);

            $resumeRaw = $item->get('UF_CRM_6_1740582961');
            $resumeIds = is_array($resumeRaw)
                ? array_values(array_filter($resumeRaw, static fn($v) => $v !== null && $v !== ''))
                : (($resumeRaw !== null && $resumeRaw !== '') ? [(string)$resumeRaw] : []);

            $resumeTextParts = [];
            foreach ($resumeIds as $rid) {
                $rid               = (string)$rid;
                $resumeTextParts[] = $resumeMap[$rid] ?? $rid;
            }

            $sdRaw = $item->get('UF_CRM_6_SD_USER');
            $sdIds = is_array($sdRaw)
                ? array_values(array_filter(array_map('intval', $sdRaw), static fn($v) => $v > 0))
                : ((int)$sdRaw > 0 ? [(int)$sdRaw] : []);

            $tickets[] = [
                'ID'             => (int)$item->getId(),
                'TITLE'          => (string)$item->getTitle(),
                'RESUME'         => implode(', ', $resumeTextParts),
                'RESUME_IDS'     => $resumeIds,
                'CREATED_TIME'   => $item->getCreatedTime() instanceof DateTime
                    ? $item->getCreatedTime()->format('d.m.Y H:i:s')
                    : '',
                'STAGE_ID'       => (string)$item->getStageId(),
                'CATEGORY_ID'    => (int)$item->getCategoryId(),

                // текущий ответственный (fallback)
                'ASSIGNED_BY_ID' => $userId,
                'ASSIGNED_NAME'  => $fio,

                // элементы инфоблока из UF_CRM_6_SD_USER
                'SD_USER_IDS'    => $sdIds,
            ];
        }

        return [
            'TICKETS'      => $tickets,
            'RESPONSIBLES' => $responsibles,
        ];
    }

    // -------------------------------------------------------
    // РАСЧЁТ ВРЕМЕНИ В СТАДИЯХ (ИСТОРИЧЕСКИЙ ОТВЕТСТВЕННЫЙ + ВОРОНКА ИЗ ИСТОРИИ)
    // -------------------------------------------------------

    /**
     * Возвращает рабочее время в стадии, разложенное по ответственным из истории
     * и по воронке на момент стадии (categoryId берём из stageId):
     *
     *  [ticketId => [userId => [categoryId => seconds]]]
     *
     * @param int[] $ticketIds
     * @param array $filterState
     * @param array $stageIdsFilter  список стадий (UF_VALUE_FROM) для STAGE_ID
     */
    protected function loadStageTimeByAssignee(array $ticketIds, array $filterState, array $stageIdsFilter): array
    {
        if (empty($ticketIds) || !class_exists('\Hfs\History\Log')) {
            return [];
        }

        $hlId = \Hfs\History\Log::getHlId();
        if (!$hlId) {
            return [];
        }

        $hlBlock = HighloadBlockTable::getById($hlId)->fetch();
        if (!$hlBlock) {
            return [];
        }

        $entity = HighloadBlockTable::compileEntity($hlBlock);
        $dc     = $entity->getDataClass();

        $periodFromTs = (int)$filterState['PERIOD_FROM_TS'];
        $nowTs        = (new DateTime())->getTimestamp();

        // 1) интервалы стадий (берём stageId и из него вытащим categoryId)
        $stageFilter = [
            '=UF_ENTITY_TYPE'  => 'TICKET',
            '=UF_ENTITY_FIELD' => 'STAGE_ID',
            '=UF_ENTITY_ID'    => $ticketIds,
        ];
        if (!empty($stageIdsFilter)) {
            $stageFilter['=UF_VALUE_FROM'] = $stageIdsFilter;
        }

        $stageRes = $dc::getList([
            'select' => ['UF_ENTITY_ID','UF_DATE_FROM','UF_DATE_TO','UF_VALUE_FROM'],
            'filter' => $stageFilter,
            'order'  => ['UF_ENTITY_ID' => 'ASC', 'UF_DATE_FROM' => 'ASC'],
        ]);

        $stageIntervals = []; // ticketId => [[from,to,catId],...]
        while ($row = $stageRes->fetch()) {
            $ticketId = (int)$row['UF_ENTITY_ID'];
            $fromObj  = $row['UF_DATE_FROM'] ?? null;
            if (!$fromObj instanceof DateTime) {
                continue;
            }

            $stageId = (string)($row['UF_VALUE_FROM'] ?? '');
            $catId   = self::extractCategoryIdFromStageId($stageId); // 13/14/15/...

            $toObj  = $row['UF_DATE_TO'] ?? null;
            $tsFrom = $fromObj->getTimestamp();
            $tsTo   = $toObj instanceof DateTime ? $toObj->getTimestamp() : $nowTs;

            if ($tsFrom < $periodFromTs) {
                $tsFrom = $periodFromTs;
            }
            if ($tsTo > $nowTs) {
                $tsTo = $nowTs;
            }
            if ($tsTo <= $tsFrom) {
                continue;
            }

            $stageIntervals[$ticketId][] = ['from' => $tsFrom, 'to' => $tsTo, 'catId' => $catId];
        }

        if (empty($stageIntervals)) {
            return [];
        }

        $ticketIdsWithStages = array_keys($stageIntervals);

        // 2) интервалы ответственных
        $assRes = $dc::getList([
            'select' => ['UF_ENTITY_ID','UF_DATE_FROM','UF_DATE_TO','UF_VALUE_FROM'],
            'filter' => [
                '=UF_ENTITY_TYPE'  => 'TICKET',
                '=UF_ENTITY_FIELD' => 'ASSIGNED_BY_ID',
                '=UF_ENTITY_ID'    => $ticketIdsWithStages,
            ],
            'order'  => ['UF_ENTITY_ID' => 'ASC', 'UF_DATE_FROM' => 'ASC'],
        ]);

        $assIntervals = []; // ticketId => [[from,to,user],...]
        while ($row = $assRes->fetch()) {
            $ticketId = (int)$row['UF_ENTITY_ID'];
            $fromObj  = $row['UF_DATE_FROM'] ?? null;
            if (!$fromObj instanceof DateTime) {
                continue;
            }

            $userId = (int)($row['UF_VALUE_FROM'] ?? 0);
            if ($userId <= 0) {
                continue;
            }

            $toObj  = $row['UF_DATE_TO'] ?? null;
            $tsFrom = $fromObj->getTimestamp();
            $tsTo   = $toObj instanceof DateTime ? $toObj->getTimestamp() : $nowTs;

            if ($tsTo > $nowTs) {
                $tsTo = $nowTs;
            }
            if ($tsTo <= $tsFrom) {
                continue;
            }

            $assIntervals[$ticketId][] = ['from' => $tsFrom, 'to' => $tsTo, 'user' => $userId];
        }

        // 3) пересечение интервалов стадий и ответственных + накопление по categoryId
        $result = []; // ticketId => [userId => [catId => seconds]]

        foreach ($stageIntervals as $ticketId => $stList) {
            $asList = $assIntervals[$ticketId] ?? [];
            if (empty($asList)) {
                continue;
            }

            $i = 0; $j = 0;
            $stCount = count($stList);
            $asCount = count($asList);

            while ($i < $stCount && $j < $asCount) {
                $st = $stList[$i];
                $as = $asList[$j];

                $start = max($st['from'], $as['from']);
                $end   = min($st['to'],   $as['to']);

                if ($end > $start) {
                    $sec = self::calcWorkingIntervalSeconds($start, $end);
                    if ($sec > 0) {
                        $uid = (int)$as['user'];
                        $cat = (int)($st['catId'] ?? 0);

                        if (!isset($result[$ticketId])) {
                            $result[$ticketId] = [];
                        }
                        if (!isset($result[$ticketId][$uid])) {
                            $result[$ticketId][$uid] = [];
                        }
                        $result[$ticketId][$uid][$cat] = ($result[$ticketId][$uid][$cat] ?? 0) + $sec;
                    }
                }

                if ($st['to'] <= $as['to']) {
                    $i++;
                } else {
                    $j++;
                }
            }
        }

        return $result;
    }

    // -------------------------------------------------------
    // ОТЧЁТ
    // -------------------------------------------------------

    protected function buildReport(array $filterState): array
    {
        // 1) Тикеты (по дате + резюме)
        $ticketsResult = $this->loadTickets($filterState);
        $tickets       = $ticketsResult['TICKETS'];

        if (empty($tickets)) {
            return ['ROWS' => [], 'RESPONSIBLES' => []];
        }

        $categoryNames = $this->getCategoryFilterItems();

        $ticketMap = [];
        foreach ($tickets as $t) {
            $ticketMap[$t['ID']] = $t;
        }
        $ticketIds = array_keys($ticketMap);

        // --- SD: соберём (1) имена элементов и (2) userId из их свойства SD_USER ---
        $sdIdsAll = [];
        foreach ($tickets as $t) {
            foreach (($t['SD_USER_IDS'] ?? []) as $sid) {
                $sid = (int)$sid;
                if ($sid > 0) {
                    $sdIdsAll[$sid] = true;
                }
            }
        }
        $sdElementIds = array_keys($sdIdsAll);

        $sdNameMap       = self::getIblockElementNamesByIds($sdElementIds); // elementId => elementName
        $sdElementUserId = self::getSdUserIdByElementIds($sdElementIds);    // elementId => userId

        // ticketId => sdUserId (берём первый валидный userId из связанных элементов)
        $sdUserByTicketId = [];
        foreach ($ticketMap as $tid => $t) {
            $sdUid = 0;
            foreach (($t['SD_USER_IDS'] ?? []) as $eid) {
                $eid = (int)$eid;
                $uid = (int)($sdElementUserId[$eid] ?? 0);
                if ($uid > 0) {
                    $sdUid = $uid;
                    break;
                }
            }
            if ($sdUid > 0) {
                $sdUserByTicketId[(int)$tid] = $sdUid;
            }
        }

        // 2) Какие стадии считаем
        $stageKey     = $filterState['STAGE_KEY'];
        $groupsToCalc = [];

        if ($stageKey !== '' && isset(self::$stageGroups[$stageKey])) {
            $groupsToCalc[$stageKey] = self::$stageGroups[$stageKey]['IDS'];
        } else {
            foreach (self::$stageGroups as $key => $group) {
                $groupsToCalc[$key] = $group['IDS'];
            }
        }

        // 3) считаем время по каждой группе стадий с разложением по ответственным и воронкам
        $rows = [];

        foreach ($groupsToCalc as $gKey => $stageIds) {
            // ticketId => userId => categoryId => seconds
            $timeByTicketUser = $this->loadStageTimeByAssignee($ticketIds, $filterState, $stageIds);

            foreach ($timeByTicketUser as $ticketId => $userMap) {
                if (!isset($ticketMap[$ticketId])) {
                    continue;
                }

                $t = $ticketMap[$ticketId];

                // --- ОСОБЫЙ СЛУЧАЙ: "Передан в SD" ---
                // 1) Время берём суммарно по тикету, но теперь отдельно по воронкам из истории
                // 2) Ответственный/фильтр берём по SD_USER (пользователь из элемента инфоблока),
                //    а не по историческому ASSIGNED_BY_ID
                if ($gKey === 'TO_SD') {
                    // Суммируем по categoryId
                    $secByCat = [];
                    foreach ($userMap as $tmpUserId => $catMap) {
                        if (!is_array($catMap)) {
                            continue;
                        }
                        foreach ($catMap as $catId => $tmpSec) {
                            $catId = (int)$catId;
                            $secByCat[$catId] = ($secByCat[$catId] ?? 0) + (int)$tmpSec;
                        }
                    }

                    foreach ($secByCat as $catId => $secTotal) {
                        $secTotal = (int)$secTotal;
                        if ($secTotal <= 0) {
                            continue;
                        }

                        $categoryIdAtWork = (int)$catId;
                        if ($categoryIdAtWork <= 0) {
                            $categoryIdAtWork = (int)$t['CATEGORY_ID']; // fallback
                        }

                        // фильтр "Воронка" — по факту работы
                        if (!empty($filterState['CATEGORY_ID']) && (int)$filterState['CATEGORY_ID'] !== $categoryIdAtWork) {
                            continue;
                        }

                        $sdUserId = (int)($sdUserByTicketId[(int)$ticketId] ?? 0);

                        // fallback если вдруг не нашли SD_USER у элемента
                        if ($sdUserId <= 0) {
                            $sdUserId = (int)($t['ASSIGNED_BY_ID'] ?? 0);
                        }

                        // фильтр "Ответственный" — по SD_USER
                        if (!empty($filterState['RESPONSIBLE_ID']) && (int)$filterState['RESPONSIBLE_ID'] !== $sdUserId) {
                            continue;
                        }

                        // stageId для SLA (по воронке на момент работы и логической группе)
                        $stageIdForSla = self::resolveStageIdForTicketGroup($categoryIdAtWork, $gKey);

                        $stageBaseSla = $stageIdForSla !== null
                            ? self::getSlaByStageId($stageIdForSla)
                            : null;

                        $slaSec = $stageBaseSla;

                        $resumeEnumIds = $t['RESUME_IDS'] ?? [];
                        if (!empty($resumeEnumIds) && $stageIdForSla) {
                            $resumeEnumId = (int)$resumeEnumIds[0];
                            $slaSec = self::getSlaTimeByResume(
                                $resumeEnumId,
                                $stageIdForSla,
                                (int)($stageBaseSla ?? 0)
                            );
                        }

                        $category_name = $categoryNames[$categoryIdAtWork] ?? ('Воронка #' . $categoryIdAtWork);

                        if ($slaSec !== null && $slaSec < 0) {
                            $slaSec = null;
                        }

                        $diffSec   = null;
                        $diffLabel = '';
                        $diffType  = '';

                        if ($slaSec !== null) {
                            if ($slaSec === 0) {
                                $diffSec   = 0;
                                $diffLabel = '0 сек.';
                                $diffType  = 'zero';
                            } else {
                                $diffSec = $secTotal - $slaSec;

                                if ($diffSec > 0) {
                                    $diffLabel = 'Просрочено на ' . self::formatSeconds($diffSec);
                                    $diffType  = 'over';
                                } elseif ($diffSec < 0) {
                                    $diffLabel = 'Запас ' . self::formatSeconds(-$diffSec);
                                    $diffType  = 'before';
                                } else {
                                    $diffLabel = 'В срок';
                                    $diffType  = 'exact';
                                }
                            }
                        }

                        // В колонке "Ответственный" показываем NAME связанного элемента(ов),
                        // но фильтрация идёт по userId из свойства SD_USER
                        $names = [];
                        foreach (($t['SD_USER_IDS'] ?? []) as $sid) {
                            $sid = (int)$sid;
                            if ($sid <= 0) {
                                continue;
                            }
                            $names[] = $sdNameMap[$sid] ?? ('Элемент #' . $sid);
                        }
                        $assignedName = !empty($names) ? implode(', ', $names) : '—';

                        $rows[] = [
                            'ID'            => $t['ID'],
                            'TITLE'         => $t['TITLE'],
                            'RESUME'        => $t['RESUME'],
                            'CREATED_TIME'  => $t['CREATED_TIME'],

                            // !!! Воронка из истории
                            'CATEGORY_ID'   => $categoryIdAtWork,
                            'CATEGORY_NAME' => $category_name,

                            // для TO_SD — сохраняем userId SD (чтобы фильтр работал правильно),
                            // но имя выводим из элемента инфоблока
                            'ASSIGNED_BY_ID'  => $sdUserId,
                            'ASSIGNED_NAME'   => $assignedName,
                            'ASSIGNED_SOURCE' => 'SD',

                            'TIME_SEC'   => $secTotal,
                            'TIME_HUMAN' => self::formatSeconds($secTotal),

                            'STAGE_KEY'   => $gKey,
                            'STAGE_TITLE' => self::$stageGroups[$gKey]['TITLE'] ?? '',

                            'SLA_SEC'   => $slaSec,
                            'SLA_HUMAN' => $slaSec !== null ? self::formatSeconds($slaSec) : '',

                            'DIFF_SEC'   => $diffSec,
                            'DIFF_LABEL' => $diffLabel,
                            'DIFF_TYPE'  => $diffType,
                        ];
                    }

                    continue;
                }

                // --- ОСТАЛЬНЫЕ СТАДИИ: исторический ответственный + воронка из истории стадии ---
                foreach ($userMap as $userId => $catMap) {
                    $userId = (int)$userId;

                    if (!is_array($catMap)) {
                        continue;
                    }

                    foreach ($catMap as $catId => $sec) {
                        $sec = (int)$sec;
                        if ($sec <= 0) {
                            continue;
                        }

                        $categoryIdAtWork = (int)$catId;
                        if ($categoryIdAtWork <= 0) {
                            $categoryIdAtWork = (int)$t['CATEGORY_ID']; // fallback
                        }

                        // фильтр "Воронка" — по факту работы
                        if (!empty($filterState['CATEGORY_ID']) && (int)$filterState['CATEGORY_ID'] !== $categoryIdAtWork) {
                            continue;
                        }

                        // фильтр "Ответственный" по историческому ответственному
                        if (!empty($filterState['RESPONSIBLE_ID']) && (int)$filterState['RESPONSIBLE_ID'] !== $userId) {
                            continue;
                        }

                        // stageId для SLA (по воронке на момент работы и логической группе)
                        $stageIdForSla = self::resolveStageIdForTicketGroup($categoryIdAtWork, $gKey);

                        $stageBaseSla = $stageIdForSla !== null
                            ? self::getSlaByStageId($stageIdForSla)
                            : null;

                        $slaSec = $stageBaseSla;

                        $resumeEnumIds = $t['RESUME_IDS'] ?? [];
                        if (!empty($resumeEnumIds) && $stageIdForSla) {
                            $resumeEnumId = (int)$resumeEnumIds[0];
                            $slaSec = self::getSlaTimeByResume(
                                $resumeEnumId,
                                $stageIdForSla,
                                (int)($stageBaseSla ?? 0)
                            );
                        }

                        $category_name = $categoryNames[$categoryIdAtWork] ?? ('Воронка #' . $categoryIdAtWork);

                        if ($slaSec !== null && $slaSec < 0) {
                            $slaSec = null;
                        }

                        $diffSec   = null;
                        $diffLabel = '';
                        $diffType  = '';

                        if ($slaSec !== null) {
                            if ($slaSec === 0) {
                                $diffSec   = 0;
                                $diffLabel = '0 сек.';
                                $diffType  = 'zero';
                            } else {
                                $diffSec = $sec - $slaSec;

                                if ($diffSec > 0) {
                                    $diffLabel = 'Просрочено на ' . self::formatSeconds($diffSec);
                                    $diffType  = 'over';
                                } elseif ($diffSec < 0) {
                                    $diffLabel = 'Запас ' . self::formatSeconds(-$diffSec);
                                    $diffType  = 'before';
                                } else {
                                    $diffLabel = 'В срок';
                                    $diffType  = 'exact';
                                }
                            }
                        }

                        $rows[] = [
                            'ID'            => $t['ID'],
                            'TITLE'         => $t['TITLE'],
                            'RESUME'        => $t['RESUME'],
                            'CREATED_TIME'  => $t['CREATED_TIME'],

                            // !!! Воронка из истории
                            'CATEGORY_ID'   => $categoryIdAtWork,
                            'CATEGORY_NAME' => $category_name,

                            'ASSIGNED_BY_ID'  => $userId,
                            'ASSIGNED_NAME'   => '',
                            'ASSIGNED_SOURCE' => 'USER',

                            'TIME_SEC'   => $sec,
                            'TIME_HUMAN' => self::formatSeconds($sec),

                            'STAGE_KEY'   => $gKey,
                            'STAGE_TITLE' => self::$stageGroups[$gKey]['TITLE'] ?? '',

                            'SLA_SEC'   => $slaSec,
                            'SLA_HUMAN' => $slaSec !== null ? self::formatSeconds($slaSec) : '',

                            'DIFF_SEC'   => $diffSec,
                            'DIFF_LABEL' => $diffLabel,
                            'DIFF_TYPE'  => $diffType,
                        ];
                    }
                }
            }
        }

        if (empty($rows)) {
            return ['ROWS' => [], 'RESPONSIBLES' => []];
        }

        // 4) подставляем ФИО исторических ответственных (только для источника USER)
        $userIdsInRows = [];
        foreach ($rows as $r) {
            if (($r['ASSIGNED_SOURCE'] ?? 'USER') === 'USER') {
                $userIdsInRows[(int)$r['ASSIGNED_BY_ID']] = true;
            }
        }

        $fioMap = self::getUsersFioByIds(array_keys($userIdsInRows));

        foreach ($rows as &$r) {
            if (($r['ASSIGNED_SOURCE'] ?? 'USER') === 'USER') {
                $uid = (int)$r['ASSIGNED_BY_ID'];
                $r['ASSIGNED_NAME'] = $fioMap[$uid] ?? ('Пользователь #' . $uid);
            }
            // иначе (TO_SD) имя уже заполнено через элемент инфоблока
        }
        unset($r);

        // 5) сортировка по времени
        usort($rows, static fn($a, $b) => $b['TIME_SEC'] <=> $a['TIME_SEC']);

        return [
            'ROWS'         => $rows,
            // список ответственных именно из отчёта (по userId, чтобы фильтр работал)
            'RESPONSIBLES' => $fioMap,
        ];
    }

    // -------------------------------------------------------
    // ДАННЫЕ ДЛЯ ФИЛЬТРОВ
    // -------------------------------------------------------

    protected function getStageFilterItems(): array
    {
        $items = [];
        foreach (self::$stageGroups as $key => $data) {
            $items[$key] = $data['TITLE'];
        }
        return $items;
    }

    protected function getResumeFilterItems(): array
    {
        return self::getResumeEnumMap();
    }

    // -------------------------------------------------------
    // entry point
    // -------------------------------------------------------

    public function executeComponent()
    {
        $this->checkModules();

        $this->request = Application::getInstance()->getContext()->getRequest();
        self::initStages();

        $filterState = $this->buildFilterState();
        $report      = $this->buildReport($filterState);

        $groupResponsibles  = $this->getResponsiblesFromGroups();
        $reportResponsibles = $report['RESPONSIBLES'] ?? [];

        // объединяем (группы + те, кто реально встречался в истории)
        $responsibleItems = $groupResponsibles + $reportResponsibles;
        asort($responsibleItems, SORT_LOCALE_STRING);

        $this->arResult['FILTER'] = [
            'DATE_FROM' => $filterState['DATE_FROM_UI'],
            'DATE_TO'   => $filterState['DATE_TO_UI'],
            'RESUME'    => [
                'ITEMS'          => $this->getResumeFilterItems(),
                'SELECTED_ITEMS' => $filterState['RESUME_IDS'],
            ],
            'STAGES'    => [
                'ITEMS'    => $this->getStageFilterItems(),
                'SELECTED' => $filterState['STAGE_KEY'],
            ],
            'RESPONSIBLE' => [
                'ITEMS'    => $responsibleItems,
                'SELECTED' => $filterState['RESPONSIBLE_ID'],
            ],
            'CATEGORY' => [
                'ITEMS'    => $this->getCategoryFilterItems(),
                'SELECTED' => $filterState['CATEGORY_ID'],
            ],
        ];

        $this->arResult['ROWS'] = $report['ROWS'] ?? [];

        $this->arResult['EXPORT'] = [
            'URL'      => $this->getPath() . '/excel.php',
            'FILENAME' => 'Отчет_время тикетов в стадии_'.$filterState['DATE_FROM_UI'].'-'.$filterState['DATE_TO_UI'].'.xls',
        ];

        $this->includeComponentTemplate();
    }
}
