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

/**
 * Полностью отдельный компонент-дэшборд по SLA тикетов.
 *
 * Логика расчёта такая же, как в CHfsReportTicketSla,
 * но класс самостоятельный и дополнен агрегатами под дэшборд.
 */
class CHfsDashboardTicketSla extends CBitrixComponent
{
    protected const ENTITY_TYPE_ID = 1050; // Smart-процесс тикетов

    /** @var \Bitrix\Main\HttpRequest */
    protected $request;

    /** Карты стадий по воронкам */
    protected static array $stagesCc          = [];
    protected static array $stagesB2b         = [];
    protected static array $stagesLogistic    = [];
    protected static array $stagesAccounting  = [];
    protected static array $stagesLawyers     = [];
    protected static array $stagesMarketing   = [];

    /**
     * Логические группы стадий:
     *  groupKey => ['TITLE' => 'Новый', 'IDS' => ['DT1050_13:NEW', ...]]
     */
    protected static array $stageGroups = [];

    /** Нормализация названия стадии в groupKey */
    protected static array $titleKeyMap = [
        'Новый'        => 'NEW',
        'В работе'     => 'WORK',
        'Передан в SD' => 'TO_SD',
        'Обработан'    => 'PROCESSED',
    ];

    /** Enum'ы резюме (UF_CRM_6_1740582961, USER_FIELD_ID = 194): [enumId => VALUE] */
    protected static array $resumeEnumMap = [];
    /** Соответствие enum-ID резюме => ID элемента инфоблока "resume" */
    protected static array $resumeElementIdMap = [];

    /** Рабочее время (кеш настроек) */
    protected static ?int $workdayStartHour   = null;
    protected static ?int $workdayStartMinute = null;
    protected static ?int $workdayEndHour     = null;
    protected static ?int $workdayEndMinute   = null;
    protected static ?int $workdayStartSec    = null;
    protected static ?int $workdayEndSec      = null;

    /** Праздники */
    protected static bool  $holidaysLoaded = false;
    protected static array $holidayMap     = []; // 'mm-dd' => true

    /** SLA (HlbTicketSLA) */
    protected static int   $hlIdSLA      = 0;
    protected static bool  $slaLoaded    = false;
    protected static array $slaByStageId = [];

    /** SLA-резид по резюме */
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
     * ID группы по её символьному коду (STRING_ID)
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
     * Все ответственные из групп тикетов:
     * EMPLOYEES_TICKET_CC, EMPLOYEES_TICKET_B2B, EMPLOYEES_TICKET_LOGISTIC, EMPLOYEES_TICKET_ACCOUNTING, EMPLOYEES_TICKET_LAWYERS, EMPLOYEES_TICKET_MARKETING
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
                'UF_STATUS_TICKET_ACCOUNTING',
                'UF_STATUS_TICKET_LAWYERS',
                'UF_STATUS_TICKET_MARKETING',
            ],
            'filter' => [],
        ]);

        while ($row = $res->fetch()) {
            $raw = $row['UF_SLA_TIME'];

            if ($raw === null || $raw === '') {
                continue;
            }

            $sla = (int)$raw;
            if ($sla < 0) {
                continue;
            }

            foreach ([
                         'UF_STATUS_TICKET_CC',
                         'UF_STATUS_TICKET_B2B',
                         'UF_STATUS_TICKET_LOGISTIC',
                         'UF_STATUS_TICKET_ACCOUNTING',
                         'UF_STATUS_TICKET_LAWYERS',
                         'UF_STATUS_TICKET_MARKETING',
                     ] as $field) {
                if (empty($row[$field])) {
                    continue;
                }

                $val = $row[$field];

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
     * Возвращает ID элемента инфоблока "resume" по enum-ID поля резюме.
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
     * SLA-time по резюме + стадии. Если записи нет — дефолтное значение.
     */
    protected static function getSlaTimeByResume(int $resumeId, string $stageId, int $slaTimeDefault): int
    {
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

            if ($raw === null || $raw === '') {
                return $slaTimeDefault;
            }

            $slaTime = (int)$raw;
            if ($slaTime >= 0) {
                return $slaTime;
            }
        }

        return $slaTimeDefault;
    }

    private static function getHlbTicketSLAResume(): int
    {
        if (self::$hlIdSLAResume !== 0) {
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

        return self::$stageGroups[$groupKey]['IDS'][0] ?? null;
    }

    /**
     * Определяем стадии по воронкам и логические группы.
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
            'DT1050_16:UC_07GRQF'   => 'Обработан',
        ];

        // Юристы (CATEGORY_ID = 17)
        self::$stagesLawyers = [
            'DT1050_17:NEW'         => 'Новый',
            'DT1050_17:PREPARATION' => 'В работе',
            'DT1050_17:UC_YHDYE6'   => 'Обработан',
        ];

        // Маркетинг (CATEGORY_ID = 18)
        self::$stagesMarketing = [
            'DT1050_18:NEW'         => 'Новый',
            'DT1050_18:PREPARATION' => 'В работе',
            'DT1050_18:UC_UQSGF5'   => 'Обработан',
        ];

        $maps   = [
            self::$stagesCc,
            self::$stagesB2b,
            self::$stagesLogistic,
            self::$stagesLawyers,
            self::$stagesAccounting,
            self::$stagesMarketing,
        ];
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
                    $key       = date('m-d', $cur);
                    $map[$key] = true;
                }
            } else {
                $one = self::parseHolidayDdMm($part);
                if (!$one) {
                    continue;
                }
                $key       = sprintf('%02d-%02d', $one['m'], $one['d']);
                $map[$key] = true;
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
     * Рабочие секунды между двумя timestamp'ами:
     *  - без выходных
     *  - без праздников
     *  - только в рабочем интервале дня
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
            0,
            0,
            0,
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

            $workStartTs   = $currentDayStart + $workStartSec;
            $workEndTs     = $currentDayStart + $workEndSec;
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

        $stageKey  = trim((string)$this->request->getPost('stage_key'));
        $respId    = (int)$this->request->getPost('responsible');
        $categoryId = (int)$this->request->getPost('category_id');

        $resumeIds = $this->request->getPost('resume');
        if (!is_array($resumeIds)) {
            $resumeIds = [];
        }
        $resumeIds = array_values(array_filter($resumeIds, static fn($v) => (string)$v !== ''));

        return [
            'DATE_FROM_UI'    => $dateFromUi,
            'DATE_TO_UI'      => $dateToUi,
            'DATE_FROM_STR'   => $fromObj->format('d.m.Y H:i:s'),
            'DATE_TO_STR'     => $toObj->format('d.m.Y H:i:s'),
            'PERIOD_FROM_TS'  => $fromObj->getTimestamp(),
            'PERIOD_TO_TS'    => $toObj->getTimestamp(),
            'STAGE_KEY'       => $stageKey,
            'RESPONSIBLE_ID'  => $respId,
            'RESUME_IDS'      => $resumeIds,
            'CATEGORY_ID'     => $categoryId,
        ];
    }

    /**
     * Тикеты по дате и резюме.
     *
     * @return array ['TICKETS' => [...], 'RESPONSIBLES' => [id => 'ФИО']]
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

        if (!empty($filterState['CATEGORY_ID'])) {
            $filter['=CATEGORY_ID'] = (int)$filterState['CATEGORY_ID'];
        }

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
            ],
            'order' => ['CREATED_TIME' => 'ASC'],
        ]);

        $resumeMap = self::getResumeEnumMap();

        $tickets        = [];
        $assignedIdsMap = [];

        foreach ($items as $item) {
            $userId                 = (int)$item->getAssignedById();
            $assignedIdsMap[$userId] = true;
        }

        $responsibles = [];
        if (!empty($assignedIdsMap)) {
            $ids = array_keys($assignedIdsMap);

            $rsUsers = \CUser::GetList(
                $by = 'id',
                $order = 'asc',
                ['ID' => implode('|', $ids)],
                ['FIELDS' => ['ID', 'NAME', 'LAST_NAME']]
            );
            while ($u = $rsUsers->Fetch()) {
                $fio = trim($u['NAME'] . ' ' . $u['LAST_NAME']);
                $responsibles[(int)$u['ID']] = $fio !== '' ? $fio : 'Пользователь #' . $u['ID'];
            }
        }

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
                'ASSIGNED_BY_ID' => $userId,
                'ASSIGNED_NAME'  => $fio,
            ];
        }

        return [
            'TICKETS'      => $tickets,
            'RESPONSIBLES' => $responsibles,
        ];
    }

    /**
     * Рабочее время в секундах по тикетам для выбранных стадий.
     *
     * @param int[] $ticketIds
     * @param array $filterState
     * @param array $stageIdsFilter массив UF_VALUE_FROM (ID стадий)
     *
     * @return array [ticketId => seconds]
     */
    protected function loadStageTime(array $ticketIds, array $filterState, array $stageIdsFilter): array
    {
        if (empty($ticketIds)) {
            return [];
        }

        if (!class_exists('\Hfs\History\Log')) {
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

        $entity          = HighloadBlockTable::compileEntity($hlBlock);
        $entityDataClass = $entity->getDataClass();

        $filter = [
            '=UF_ENTITY_TYPE'  => 'TICKET',
            '=UF_ENTITY_FIELD' => 'STAGE_ID',
            '=UF_ENTITY_ID'    => $ticketIds,
        ];

        if (!empty($stageIdsFilter)) {
            $filter['=UF_VALUE_FROM'] = $stageIdsFilter;
        }

        $res = $entityDataClass::getList([
            'select' => [
                'UF_ENTITY_ID',
                'UF_DATE_FROM',
                'UF_DATE_TO',
                'UF_VALUE_FROM',
            ],
            'filter' => $filter,
            'order'  => ['UF_ENTITY_ID' => 'ASC', 'UF_DATE_FROM' => 'ASC'],
        ]);

        $periodFromTs = (int)$filterState['PERIOD_FROM_TS'];
        $nowTs        = (new DateTime())->getTimestamp();

        $result = [];

        while ($row = $res->fetch()) {
            $ticketId = (int)$row['UF_ENTITY_ID'];

            /** @var DateTime|null $fromObj */
            $fromObj = $row['UF_DATE_FROM'] ?? null;
            /** @var DateTime|null $toObj */
            $toObj   = $row['UF_DATE_TO']   ?? null;

            if (!$fromObj instanceof DateTime) {
                continue;
            }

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

            $diff = self::calcWorkingIntervalSeconds($tsFrom, $tsTo);
            if ($diff <= 0) {
                continue;
            }

            if (!isset($result[$ticketId])) {
                $result[$ticketId] = 0;
            }
            $result[$ticketId] += $diff;
        }

        return $result;
    }

    /**
     * Собирает строки отчёта:
     *  каждая строка = тикет + стадия + рабочее время.
     */
    protected function buildReport(array $filterState): array
    {
        $ticketsResult = $this->loadTickets($filterState);
        $tickets       = $ticketsResult['TICKETS'];
        $responsibles  = $ticketsResult['RESPONSIBLES'];

        if (!empty($filterState['RESPONSIBLE_ID'])) {
            $respId  = (int)$filterState['RESPONSIBLE_ID'];
            $tickets = array_values(array_filter(
                $tickets,
                static fn($t) => (int)$t['ASSIGNED_BY_ID'] === $respId
            ));
        }

        if (empty($tickets)) {
            return ['ROWS' => [], 'RESPONSIBLES' => $responsibles];
        }

        $ticketMap = [];
        foreach ($tickets as $t) {
            $ticketMap[$t['ID']] = $t;
        }
        $ticketIds = array_keys($ticketMap);

        $stageKey     = $filterState['STAGE_KEY'];
        $groupsToCalc = [];

        if ($stageKey !== '' && isset(self::$stageGroups[$stageKey])) {
            $groupsToCalc[$stageKey] = self::$stageGroups[$stageKey]['IDS'];
        } else {
            foreach (self::$stageGroups as $key => $group) {
                $groupsToCalc[$key] = $group['IDS'];
            }
        }

        $rows = [];

        foreach ($groupsToCalc as $gKey => $stageIds) {
            $timeByTicket = $this->loadStageTime($ticketIds, $filterState, $stageIds);

            foreach ($timeByTicket as $ticketId => $sec) {
                if (!isset($ticketMap[$ticketId])) {
                    continue;
                }

                $t = $ticketMap[$ticketId];

                $stageIdForSla = self::resolveStageIdForTicketGroup((int)$t['CATEGORY_ID'], $gKey);

                $stageBaseSla = $stageIdForSla !== null
                    ? self::getSlaByStageId($stageIdForSla)
                    : null;

                $slaSec = $stageBaseSla;

                $resumeEnumIds = $t['RESUME_IDS'] ?? [];
                if (!empty($resumeEnumIds) && $stageIdForSla) {
                    $resumeEnumId = (int)$resumeEnumIds[0];

                    // если базового SLA нет — не подставляем 0, иначе "С SLA" будет считаться некорректно
                    $default = ($stageBaseSla === null) ? -1 : (int)$stageBaseSla;

                    $slaSec = self::getSlaTimeByResume(
                        $resumeEnumId,
                        $stageIdForSla,
                        $default
                    );
                }

                $categoryName = '';
                if ($t['CATEGORY_ID'] == 13) {
                    $categoryName = 'Тикеты-КЦ';
                } elseif ($t['CATEGORY_ID'] == 14) {
                    $categoryName = 'Тикеты-B2B';
                } elseif ($t['CATEGORY_ID'] == 15) {
                    $categoryName = 'Тикеты-Logistic';
                } elseif ($t['CATEGORY_ID'] == 16) {
                    $categoryName = 'Тикеты-Бухгалтерия';
                } elseif ($t['CATEGORY_ID'] == 17) {
                    $categoryName = 'Тикеты-Юристы';
                } elseif ($t['CATEGORY_ID'] == 18) {
                    $categoryName = 'Тикеты-Маркетинг';
                }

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
                    'ID'             => $t['ID'],
                    'TITLE'          => $t['TITLE'],
                    'RESUME'         => $t['RESUME'],
                    'RESUME_IDS'     => $t['RESUME_IDS'] ?? [],
                    'CREATED_TIME'   => $t['CREATED_TIME'],
                    'CATEGORY_ID'    => $t['CATEGORY_ID'],
                    'CATEGORY_NAME'  => $categoryName,
                    'ASSIGNED_BY_ID' => $t['ASSIGNED_BY_ID'],
                    'ASSIGNED_NAME'  => $t['ASSIGNED_NAME'],

                    'TIME_SEC'       => $sec,
                    'TIME_HUMAN'     => self::formatSeconds($sec),

                    'STAGE_KEY'      => $gKey,
                    'STAGE_TITLE'    => self::$stageGroups[$gKey]['TITLE'] ?? '',

                    'SLA_SEC'        => $slaSec,
                    'SLA_HUMAN'      => $slaSec !== null ? self::formatSeconds($slaSec) : '',

                    'DIFF_SEC'       => $diffSec,
                    'DIFF_LABEL'     => $diffLabel,
                    'DIFF_TYPE'      => $diffType,
                ];
            }
        }

        usort($rows, static fn($a, $b) => $b['TIME_SEC'] <=> $a['TIME_SEC']);

        return [
            'ROWS'        => $rows,
            'RESPONSIBLES'=> $responsibles,
        ];
    }

    // -------------------------------------------------------
    // АГРЕГАТЫ ДЛЯ ДЭШБОРДА
    // -------------------------------------------------------

    protected function buildDashboardStats(array $rows): array
    {
        $summary = [
            'TOTAL'            => 0, // уникальные тикеты
            'WITH_SLA'         => 0, // уникальные тикеты, у которых есть SLA хотя бы по одной строке
            'OVERDUE'          => 0, // уникальные тикеты просроченные (если хотя бы одна строка over)
            'IN_TIME'          => 0, // уникальные тикеты в срок (если есть SLA и нет over)
            'TOTAL_TIME_SEC'   => 0, // суммарное время (сумма по тикетам)
            'SUM_DIFF_ABS_SEC' => 0, // суммарное |diff| по тикетам (усредняем потом)
        ];

        $byCategory    = [];
        $byResponsible = [];
        $byStage       = [];
        $byResume      = [];

        $resumeEnumMap = self::getResumeEnumMap();

        // --------------------
        // 1) Собираем тикет-агрегаты (уникально по ID)
        // --------------------
        $tickets = []; // [ticketId => agg]
        foreach ($rows as $row) {
            $ticketId = (int)($row['ID'] ?? 0);
            if ($ticketId <= 0) {
                continue;
            }

            $timeSec    = max(0, (int)($row['TIME_SEC'] ?? 0));
            $slaSec     = $row['SLA_SEC'] ?? null;
            $diffSecRaw = $row['DIFF_SEC'] ?? null;
            $diffType   = (string)($row['DIFF_TYPE'] ?? '');

            $respId   = (int)($row['ASSIGNED_BY_ID'] ?? 0);
            $respName = (string)($row['ASSIGNED_NAME'] ?? ('Пользователь #' . $respId));

            $catId   = (int)($row['CATEGORY_ID'] ?? 0);
            $catName = (string)($row['CATEGORY_NAME'] ?? '');

            $stageKey   = (string)($row['STAGE_KEY'] ?? '');
            $stageTitle = (string)($row['STAGE_TITLE'] ?? $stageKey);

            $resumeIds = $row['RESUME_IDS'] ?? [];
            if (!is_array($resumeIds)) {
                $resumeIds = [];
            }

            if (!isset($tickets[$ticketId])) {
                $tickets[$ticketId] = [
                    'ID'             => $ticketId,
                    'RESP_ID'        => $respId,
                    'RESP_NAME'      => $respName,
                    'CAT_ID'         => $catId,
                    'CAT_NAME'       => $catName,
                    'TIME_SEC_SUM'   => 0,

                    'RESUME_IDS_SET' => [],

                    'HAS_SLA'        => false,
                    'IS_OVERDUE'     => false,

                    'DIFF_ABS_SUM'   => 0,
                    'DIFF_ABS_CNT'   => 0,

                    'OVERDUE_SEC_SUM'=> 0,
                ];
            }

            // суммарное время по тикету (если "Все стадии" — это сумма по стадиям)
            $tickets[$ticketId]['TIME_SEC_SUM'] += $timeSec;

            // резюме: сет
            foreach ($resumeIds as $ridRaw) {
                $rid = (int)$ridRaw;
                if ($rid > 0) {
                    $tickets[$ticketId]['RESUME_IDS_SET'][$rid] = true;
                }
            }

            // SLA по строке
            $hasSlaRow = ($slaSec !== null && $diffSecRaw !== null && $diffType !== '');
            if ($hasSlaRow) {
                $diffSec = (int)$diffSecRaw;

                $tickets[$ticketId]['HAS_SLA'] = true;
                $tickets[$ticketId]['DIFF_ABS_SUM'] += abs($diffSec);
                $tickets[$ticketId]['DIFF_ABS_CNT']++;

                if ($diffType === 'over') {
                    $tickets[$ticketId]['IS_OVERDUE'] = true;
                    $tickets[$ticketId]['OVERDUE_SEC_SUM'] += max(0, $diffSec);
                }
            }

            // --------------------
            // 2) Стадии считаем по уникальным тикетам внутри стадии (но тикет может быть в разных стадиях)
            // --------------------
            if ($stageKey !== '') {
                if (!isset($byStage[$stageKey])) {
                    $byStage[$stageKey] = [
                        'KEY'            => $stageKey,
                        'NAME'           => $stageTitle,
                        'COUNT'          => 0,
                        'OVERDUE'        => 0,
                        'IN_TIME'        => 0,
                        'TOTAL_TIME_SEC' => 0,

                        '_TICKET_SET'    => [],
                        '_WITH_SLA_SET'  => [],
                        '_OVERDUE_SET'   => [],
                    ];
                }

                $byStage[$stageKey]['TOTAL_TIME_SEC'] += $timeSec;
                $byStage[$stageKey]['_TICKET_SET'][$ticketId] = true;

                if ($hasSlaRow) {
                    $byStage[$stageKey]['_WITH_SLA_SET'][$ticketId] = true;
                    if ($diffType === 'over') {
                        $byStage[$stageKey]['_OVERDUE_SET'][$ticketId] = true;
                    }
                }
            }
        }

        // привести резюме-сеты к массивам
        foreach ($tickets as &$t) {
            $t['RESUME_IDS'] = array_keys($t['RESUME_IDS_SET']);
            unset($t['RESUME_IDS_SET']);
        }
        unset($t);

        // --------------------
        // 3) SUMMARY + buckets по категориям/ответственным/резюме (уникально по тикетам)
        // --------------------
        $summary['TOTAL'] = count($tickets);

        $sumTicketAvgDiffAbs = 0;
        $ticketWithSlaCnt    = 0;

        foreach ($tickets as $t) {
            $timeSec = (int)$t['TIME_SEC_SUM'];

            $summary['TOTAL_TIME_SEC'] += $timeSec;

            $hasSla   = (bool)$t['HAS_SLA'];
            $isOver   = (bool)$t['IS_OVERDUE'];
            $catId    = (int)$t['CAT_ID'];
            $catName  = (string)$t['CAT_NAME'];
            $respId   = (int)$t['RESP_ID'];
            $respName = (string)$t['RESP_NAME'];

            // --- категории ---
            if (!isset($byCategory[$catId])) {
                $byCategory[$catId] = [
                    'ID'             => $catId,
                    'NAME'           => $catName,
                    'COUNT'          => 0,
                    'OVERDUE'        => 0,
                    'IN_TIME'        => 0,
                    'TOTAL_TIME_SEC' => 0,
                ];
            }
            $byCategory[$catId]['COUNT']++;
            $byCategory[$catId]['TOTAL_TIME_SEC'] += $timeSec;

            // --- ответственные ---
            if (!isset($byResponsible[$respId])) {
                $byResponsible[$respId] = [
                    'ID'             => $respId,
                    'NAME'           => $respName,
                    'COUNT'          => 0,
                    'OVERDUE'        => 0,
                    'IN_TIME'        => 0,
                    'TOTAL_TIME_SEC' => 0,
                ];
            }
            $byResponsible[$respId]['COUNT']++;
            $byResponsible[$respId]['TOTAL_TIME_SEC'] += $timeSec;

            // --- SLA/просрочки (по тикету) ---
            if ($hasSla) {
                $summary['WITH_SLA']++;

                $avgAbs = $t['DIFF_ABS_CNT'] > 0
                    ? (int)round($t['DIFF_ABS_SUM'] / $t['DIFF_ABS_CNT'])
                    : 0;

                $sumTicketAvgDiffAbs += $avgAbs;
                $ticketWithSlaCnt++;

                if ($isOver) {
                    $summary['OVERDUE']++;
                    $byCategory[$catId]['OVERDUE']++;
                    $byResponsible[$respId]['OVERDUE']++;
                } else {
                    $summary['IN_TIME']++;
                    $byCategory[$catId]['IN_TIME']++;
                    $byResponsible[$respId]['IN_TIME']++;
                }
            }

            // --- по резюме (уникально по тикету) ---
            foreach (($t['RESUME_IDS'] ?? []) as $rid) {
                $rid = (int)$rid;
                if ($rid <= 0) {
                    continue;
                }

                if (!isset($byResume[$rid])) {
                    $name = $resumeEnumMap[(string)$rid] ?? ('ID ' . $rid);
                    $byResume[$rid] = [
                        'ID'              => $rid,
                        'NAME'            => $name,
                        'COUNT'           => 0,
                        'IN_TIME'         => 0,
                        'OVERDUE'         => 0,
                        'WITH_SLA'        => 0,
                        'TOTAL_TIME_SEC'  => 0,
                        'OVERDUE_SEC_SUM' => 0,
                        'BY_CATEGORY'     => [
                            13 => ['ID' => 13, 'OVERDUE' => 0],
                            14 => ['ID' => 14, 'OVERDUE' => 0],
                            15 => ['ID' => 15, 'OVERDUE' => 0],
                            16 => ['ID' => 16, 'OVERDUE' => 0],
                            17 => ['ID' => 17, 'OVERDUE' => 0],
                            18 => ['ID' => 18, 'OVERDUE' => 0],
                        ],
                    ];
                }

                $byResume[$rid]['COUNT']++;
                $byResume[$rid]['TOTAL_TIME_SEC'] += $timeSec;

                if ($hasSla) {
                    $byResume[$rid]['WITH_SLA']++;

                    if ($isOver) {
                        $byResume[$rid]['OVERDUE']++;
                        $byResume[$rid]['OVERDUE_SEC_SUM'] += (int)($t['OVERDUE_SEC_SUM'] ?? 0);

                        if (isset($byResume[$rid]['BY_CATEGORY'][$catId])) {
                            $byResume[$rid]['BY_CATEGORY'][$catId]['OVERDUE']++;
                        }
                    } else {
                        $byResume[$rid]['IN_TIME']++;
                    }
                }
            }
        }

        // --------------------
        // 4) Финализация stage bucket (по сетам)
        // --------------------
        foreach ($byStage as $k => &$s) {
            $withSla = count($s['_WITH_SLA_SET'] ?? []);
            $over    = count($s['_OVERDUE_SET'] ?? []);
            $s['COUNT']   = count($s['_TICKET_SET'] ?? []);
            $s['OVERDUE'] = $over;
            $s['IN_TIME'] = max(0, $withSla - $over);

            unset($s['_TICKET_SET'], $s['_WITH_SLA_SET'], $s['_OVERDUE_SET']);
        }
        unset($s);

        // --------------------
        // 5) SUMMARY derived
        // --------------------
        $summary['TOTAL_TIME_HUMAN'] = self::formatSeconds($summary['TOTAL_TIME_SEC']);

        $summary['OVERDUE_SHARE'] = $summary['WITH_SLA'] > 0
            ? round($summary['OVERDUE'] / $summary['WITH_SLA'] * 100, 1)
            : 0.0;

        $summary['IN_TIME_SHARE'] = $summary['WITH_SLA'] > 0
            ? round($summary['IN_TIME'] / $summary['WITH_SLA'] * 100, 1)
            : 0.0;

        $summary['AVG_TIME_SEC'] = $summary['TOTAL'] > 0
            ? (int)round($summary['TOTAL_TIME_SEC'] / $summary['TOTAL'])
            : 0;
        $summary['AVG_TIME_HUMAN'] = self::formatSeconds($summary['AVG_TIME_SEC']);

        $summary['AVG_DIFF_SEC'] = $ticketWithSlaCnt > 0
            ? (int)round($sumTicketAvgDiffAbs / $ticketWithSlaCnt)
            : 0;
        $summary['AVG_DIFF_HUMAN'] = self::formatSeconds($summary['AVG_DIFF_SEC']);

        // helper для групп
        $finalizeBucket = function (array &$bucket) {
            foreach ($bucket as &$row) {
                $den = (int)$row['IN_TIME'] + (int)$row['OVERDUE'];
                $row['OVERDUE_SHARE'] = $den > 0 ? round($row['OVERDUE'] / $den * 100, 1) : 0.0;
                $row['IN_TIME_SHARE'] = $den > 0 ? round($row['IN_TIME'] / $den * 100, 1) : 0.0;

                $row['AVG_TIME_SEC'] = (int)$row['COUNT'] > 0
                    ? (int)round($row['TOTAL_TIME_SEC'] / $row['COUNT'])
                    : 0;
                $row['AVG_TIME_HUMAN'] = CHfsDashboardTicketSla::formatSeconds($row['AVG_TIME_SEC']);
            }
            unset($row);
        };

        $finalizeBucket($byCategory);
        $finalizeBucket($byResponsible);
        $finalizeBucket($byStage);

        // резюме финализация
        foreach ($byResume as &$r) {
            $r['WITH_SLA'] = (int)$r['IN_TIME'] + (int)$r['OVERDUE'];
            $den = (int)$r['WITH_SLA'];

            $r['OVERDUE_SHARE'] = $den > 0 ? round($r['OVERDUE'] / $den * 100, 1) : 0.0;

            $r['AVG_OVERDUE_SEC'] = (int)$r['OVERDUE'] > 0
                ? (int)round($r['OVERDUE_SEC_SUM'] / $r['OVERDUE'])
                : 0;
            $r['AVG_OVERDUE_HUMAN'] = CHfsDashboardTicketSla::formatSeconds($r['AVG_OVERDUE_SEC']);
        }
        unset($r);

        // сортировки
        uasort($byCategory,    static fn($a, $b) => $b['OVERDUE_SHARE'] <=> $a['OVERDUE_SHARE']);
        uasort($byResponsible, static fn($a, $b) => $b['OVERDUE_SHARE'] <=> $a['OVERDUE_SHARE']);
        uasort($byStage,       static fn($a, $b) => $b['OVERDUE_SHARE'] <=> $a['OVERDUE_SHARE']);

        uasort($byResume, static function ($a, $b) {
            $cmp = $b['AVG_OVERDUE_SEC'] <=> $a['AVG_OVERDUE_SEC'];
            if ($cmp !== 0) return $cmp;
            $cmp = $b['OVERDUE'] <=> $a['OVERDUE'];
            if ($cmp !== 0) return $cmp;
            return $b['COUNT'] <=> $a['COUNT'];
        });

        return [
            'SUMMARY'        => $summary,
            'BY_CATEGORY'    => $byCategory,
            'BY_RESPONSIBLE' => $byResponsible,
            'BY_STAGE'       => $byStage,
            'BY_RESUME'      => $byResume,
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
    // entry point компонента
    // -------------------------------------------------------

    public function executeComponent()
    {
        $this->checkModules();

        $this->request = Application::getInstance()->getContext()->getRequest();
        self::initStages();

        $filterState = $this->buildFilterState();
        $report      = $this->buildReport($filterState);

        $rows      = $report['ROWS'] ?? [];
        $dashboard = $this->buildDashboardStats($rows);

        $groupResponsibles  = $this->getResponsiblesFromGroups();
        $reportResponsibles = $report['RESPONSIBLES'] ?? [];
        $responsibleItems   = $groupResponsibles + $reportResponsibles;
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

        $this->arResult['ROWS']      = $rows;
        $this->arResult['DASHBOARD'] = $dashboard;

        $this->includeComponentTemplate();
    }
}
